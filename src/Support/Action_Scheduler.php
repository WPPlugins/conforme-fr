<?php
/**
 * Action Scheduler wrapper.
 *
 * @package WCCFR
 */

namespace WCCFR\Support;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Action_Scheduler {
	/**
	 * Returns whether Action Scheduler is available.
	 */
	public function is_available(): bool {
		return function_exists( 'as_schedule_recurring_action' )
			&& function_exists( 'as_next_scheduled_action' )
			&& function_exists( 'as_unschedule_all_actions' );
	}

	/**
	 * Schedules a recurring action when Action Scheduler is present.
	 *
	 * @param string $hook      Action hook.
	 * @param int    $interval  Interval in seconds.
	 * @param array  $args      Action arguments.
	 * @param string $group     Action group.
	 */
	public function schedule_recurring( string $hook, int $interval, array $args = array(), string $group = 'wccfr' ): void {
		$this->when_ready(
			static function () use ( $hook, $interval, $args, $group ): void {
				if ( ! as_next_scheduled_action( $hook, $args, $group ) ) {
					as_schedule_recurring_action( time() + $interval, $interval, $hook, $args, $group );
				}
			}
		);
	}

	/**
	 * Schedules a recurring action to first run at the next occurrence of a
	 * given hour (site time zone), then every 24 hours after that - used for
	 * "runs every night" diagnostics where the exact hour is part of what's
	 * communicated to the merchant.
	 *
	 * @param string $hook  Action hook.
	 * @param int    $hour  Hour of day (0-23, site time zone) to run at.
	 * @param array  $args  Action arguments.
	 * @param string $group Action group.
	 */
	public function schedule_daily_at( string $hook, int $hour, array $args = array(), string $group = 'wccfr' ): void {
		$this->when_ready(
			static function () use ( $hook, $hour, $args, $group ): void {
				if ( as_next_scheduled_action( $hook, $args, $group ) ) {
					return;
				}

				$timezone = function_exists( 'wp_timezone' ) ? wp_timezone() : new \DateTimeZone( 'UTC' );
				$next_run = new \DateTimeImmutable( 'today ' . sprintf( '%02d:00:00', max( 0, min( 23, $hour ) ) ), $timezone );

				if ( $next_run->getTimestamp() <= time() ) {
					$next_run = $next_run->modify( '+1 day' );
				}

				as_schedule_recurring_action( $next_run->getTimestamp(), DAY_IN_SECONDS, $hook, $args, $group );
			}
		);
	}

	/**
	 * Queues a one-off async action when available.
	 *
	 * @param string $hook  Action hook.
	 * @param array  $args  Action arguments.
	 * @param string $group Action group.
	 */
	public function enqueue_async( string $hook, array $args = array(), string $group = 'wccfr' ): void {
		$this->when_ready(
			static function () use ( $hook, $args, $group ): void {
				as_enqueue_async_action( $hook, $args, $group );
			}
		);
	}

	/**
	 * Runs a callback once Action Scheduler accepts calls. The plugin boots on
	 * plugins_loaded, before its data store exists: called that early, its
	 * functions do nothing but log a notice, and no job is ever scheduled.
	 * Never runs when Action Scheduler is absent.
	 *
	 * @param callable $callback Callback.
	 */
	private function when_ready( callable $callback ): void {
		if ( did_action( 'action_scheduler_init' ) ) {
			$callback();

			return;
		}

		add_action( 'action_scheduler_init', $callback );
	}

	/**
	 * Unschedules all actions for a hook.
	 */
	public function unschedule_all( string $hook, string $group = 'wccfr' ): void {
		if ( ! $this->is_available() ) {
			return;
		}

		as_unschedule_all_actions( $hook, array(), $group );
	}
}
