<?php
/**
 * Shared display formatting helpers.
 *
 * @package WCCFR
 */

namespace WCCFR\Support;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Centralizes date/time rendering so every admin screen shows dates the
 * same way - a fixed French style ("7 juillet 2027 à 15h44"), rather than
 * raw values as received from the API (e.g. "2027-07-07T08:18:44.000Z")
 * or whatever the site's own date_format/time_format options happen to be.
 */
final class Formatting {
	/**
	 * Formats an ISO-8601 (or any strtotime()-parsable) date string.
	 *
	 * Falls back to the original value unchanged if it cannot be parsed,
	 * rather than hiding a genuinely malformed value behind a generic
	 * placeholder.
	 */
	public static function datetime( string $value ): string {
		if ( '' === $value ) {
			return '';
		}

		$timestamp = strtotime( $value );

		return false !== $timestamp ? self::timestamp( $timestamp ) : $value;
	}

	/**
	 * Formats a Unix timestamp as "7 juillet 2027 à 15h44" - a fixed French
	 * style deliberately independent of the site's own date_format/
	 * time_format options, so this plugin's dates read the same regardless
	 * of how the rest of the WordPress install is configured.
	 */
	public static function timestamp( int $timestamp ): string {
		if ( $timestamp <= 0 ) {
			return __( 'Jamais', 'conforme-fr' );
		}

		return wp_date( 'j F Y \à G\hi', $timestamp );
	}

	/**
	 * Same as datetime(), but date only (no time-of-day) - for expiry dates
	 * and other cases where the exact hour isn't meaningful to a merchant.
	 * Same fixed French style as timestamp(), e.g. "7 juillet 2027".
	 */
	public static function date_only( string $value ): string {
		if ( '' === $value ) {
			return '';
		}

		$timestamp = strtotime( $value );

		if ( false === $timestamp ) {
			return $value;
		}

		return wp_date( 'j F Y', $timestamp );
	}

	/**
	 * Renders a license plan slug (as returned by the API) as the display
	 * name used on conforme-wp.fr, falling back to the raw slug for any
	 * value this list doesn't know about yet.
	 *
	 * @param string $plan Raw plan slug (e.g. "pro", "agency").
	 */
	public static function plan_label( string $plan ): string {
		$labels = array(
			'pro'         => __( 'Pro', 'conforme-fr' ),
			'facturation' => __( 'Facturation électronique', 'conforme-fr' ),
			'complete'    => __( 'Tout inclus', 'conforme-fr' ),
			'agency'      => __( 'Agence', 'conforme-fr' ),
			'free'        => __( 'Gratuit', 'conforme-fr' ),
		);

		return $labels[ $plan ] ?? ucfirst( $plan );
	}

	/**
	 * Renders how far a date string is from now ("dans 10 mois" / "il y a
	 * 2 jours"), using WordPress's own localized human_time_diff() so it
	 * follows the site's language without a translation of our own.
	 */
	public static function relative_to_now( string $value ): string {
		if ( '' === $value ) {
			return '';
		}

		$timestamp = strtotime( $value );

		if ( false === $timestamp ) {
			return '';
		}

		$now  = time();
		$diff = human_time_diff( $now, $timestamp );

		return $timestamp >= $now
			/* translators: %s: duration, such as "3 jours". */
			? sprintf( __( 'dans %s', 'conforme-fr' ), $diff )
			/* translators: %s: duration, such as "3 jours". */
			: sprintf( __( 'il y a %s', 'conforme-fr' ), $diff );
	}
}
