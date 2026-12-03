<?php
/**
 * Omnibus reference price, computed from the price history.
 *
 * @package WCCFR
 */

namespace WCCFR\Modules\Omnibus;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The reference price is the lowest price applied during the 30 days before
 * the price reduction started (Code de la consommation, art. L112-1-1). With
 * successive reductions, the reduction started with the first one.
 *
 * Pure calculation on the stored history: no WordPress call, so that the
 * rule can be tested on its own. When the history cannot tell, the answer is
 * "unknown" (null), never a guess.
 */
final class Reference_Price {
	private const EPSILON = 0.000001;

	private const DAY = 86400;

	/**
	 * Reference price of the current reduction, or null when unknown.
	 *
	 * @param array<int, array<string, mixed>> $rows        History rows: product_id, price, regular_price,
	 *                                                      recorded_at ('Y-m-d H:i:s', UTC), id. Any order.
	 * @param int                              $now         Current timestamp.
	 * @param int|null                         $sale_from   Start of the sale as WooCommerce knows it, if any.
	 * @param int                              $window_days Length of the reference period.
	 */
	public static function calculate( array $rows, int $now, ?int $sale_from = null, int $window_days = 30 ): ?float {
		$groups = self::group( $rows, $now );

		if ( array() === $groups ) {
			return null;
		}

		$start  = self::reduction_start( $groups, $now, $sale_from );
		$opens  = $start - ( $window_days * self::DAY );
		$prices = array();

		foreach ( $groups as $history ) {
			$in_force = null;

			foreach ( $history as $row ) {
				if ( $row['time'] <= $opens ) {
					// Still applied when the period opens.
					$in_force = $row['price'];
					continue;
				}

				if ( $row['time'] >= $start ) {
					break;
				}

				$prices[] = $row['price'];
			}

			if ( null !== $in_force ) {
				$prices[] = $in_force;
			}
		}

		return array() === $prices ? null : min( $prices );
	}

	/**
	 * When the current reduction started: WooCommerce's own date if it gives
	 * one, otherwise the first row of the uninterrupted run of reduced prices
	 * that the history ends with. A history that holds nothing but reduced
	 * prices starts there too: the period before it is empty, the reference
	 * stays unknown.
	 *
	 * @param array<int, array<int, array<string, mixed>>> $groups    Rows by product, oldest first.
	 * @param int                                          $now       Current timestamp.
	 * @param int|null                                     $sale_from Start of the sale as WooCommerce knows it.
	 */
	private static function reduction_start( array $groups, int $now, ?int $sale_from ): int {
		if ( null !== $sale_from && $sale_from <= $now ) {
			return $sale_from;
		}

		$starts = array();

		foreach ( $groups as $history ) {
			$start = null;

			for ( $index = count( $history ) - 1; $index >= 0 && $history[ $index ]['reduced']; --$index ) {
				$start = $history[ $index ]['time'];
			}

			if ( null !== $start ) {
				$starts[] = $start;
			}
		}

		// Nothing recorded says a reduction started: it starts now.
		return array() === $starts ? $now : min( $starts );
	}

	/**
	 * Rows by product, oldest first, ignoring rows from the future.
	 *
	 * @param array<int, array<string, mixed>> $rows History rows.
	 * @param int                              $now  Current timestamp.
	 *
	 * @return array<int, array<int, array<string, mixed>>>
	 */
	private static function group( array $rows, int $now ): array {
		$groups = array();

		foreach ( $rows as $row ) {
			$time = strtotime( (string) ( $row['recorded_at'] ?? '' ) . ' UTC' );

			if ( false === $time || $time > $now || ! is_numeric( $row['price'] ?? null ) ) {
				continue;
			}

			$price   = (float) $row['price'];
			$regular = is_numeric( $row['regular_price'] ?? null ) ? (float) $row['regular_price'] : null;

			$groups[ (int) ( $row['product_id'] ?? 0 ) ][] = array(
				'id'      => (int) ( $row['id'] ?? 0 ),
				'time'    => $time,
				'price'   => $price,
				'reduced' => null !== $regular && $price < $regular - self::EPSILON,
			);
		}

		foreach ( $groups as &$history ) {
			usort(
				$history,
				static fn( array $left, array $right ): int => array( $left['time'], $left['id'] ) <=> array( $right['time'], $right['id'] )
			);
		}

		unset( $history );

		return $groups;
	}
}
