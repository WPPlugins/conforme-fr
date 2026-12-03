<?php
/**
 * Omnibus front renderer.
 *
 * @package WCCFR
 */

namespace WCCFR\Modules\Omnibus;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Renderer {
	private Price_History $price_history;

	public function __construct( Price_History $price_history ) {
		$this->price_history = $price_history;
	}

	/**
	 * Outputs the reference price for the current product.
	 */
	public function output_for_current_product(): void {
		$html = $this->render_for_current_product();

		if ( '' !== $html ) {
			echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
	}

	/**
	 * Renders the reference price for the current product.
	 */
	public function render_for_current_product(): string {
		global $product;

		if ( ! $this->is_product( $product ) ) {
			return '';
		}

		return $this->render_for_product( $product );
	}

	/**
	 * Renders the reference price for a product ID.
	 */
	public function render_for_product_id( int $product_id ): string {
		if ( $product_id <= 0 || ! function_exists( 'wc_get_product' ) ) {
			return '';
		}

		$product = wc_get_product( $product_id );

		if ( ! $this->is_product( $product ) ) {
			return '';
		}

		return $this->render_for_product( $product );
	}

	/**
	 * Renders the reference price for a WooCommerce product.
	 *
	 * @param mixed $product WooCommerce product object.
	 */
	public function render_for_product( mixed $product ): string {
		if ( ! $this->is_product( $product ) || ! $product->is_on_sale() ) {
			return '';
		}

		$current_price = $product->get_price( 'edit' );

		if ( '' === $current_price ) {
			return '';
		}

		$reference_price = $this->price_history->get_reference_price( $product );

		if ( null === $reference_price ) {
			return '';
		}

		// Shown as the shop shows its prices, with or without tax, so that the
		// reference compares with the struck-through price next to it.
		$reference_price  = $this->to_display_price( $product, $reference_price );
		$current_price    = $this->to_display_price( $product, (float) $current_price );
		$discount_percent = null;

		if ( $reference_price > 0 && $reference_price > $current_price ) {
			$discount_percent = (int) round( ( ( $reference_price - $current_price ) / $reference_price ) * 100 );
		}

		$is_variable = $product->is_type( 'variable' );
		$product_id  = (int) $product->get_id();

		ob_start();
		$this->load_template( $product, $product_id, $reference_price, $current_price, $discount_percent, $is_variable );

		return (string) ob_get_clean();
	}

	/**
	 * Loads the reference price template.
	 *
	 * @param mixed    $product          WooCommerce product object.
	 * @param int      $product_id       Product ID.
	 * @param float    $reference_price  Reference price.
	 * @param float    $current_price    Current price.
	 * @param int|null $discount_percent Discount percent.
	 * @param bool     $is_variable      Whether product is variable.
	 */
	private function load_template( mixed $product, int $product_id, float $reference_price, float $current_price, ?int $discount_percent, bool $is_variable ): void {
		$template = locate_template( 'wc-conformite-fr/omnibus/reference-price.php' );

		if ( '' === $template ) {
			$template = WCCFR_PATH . 'templates/omnibus/reference-price.php';
		}

		if ( file_exists( $template ) ) {
			require $template;
		}
	}

	/**
	 * A price as the shop displays it, with or without tax (WooCommerce
	 * setting). The history stores prices as they were entered.
	 *
	 * @param mixed $product WooCommerce product object.
	 * @param float $price   Price as entered.
	 */
	private function to_display_price( mixed $product, float $price ): float {
		if ( ! function_exists( 'wc_get_price_to_display' ) ) {
			return $price;
		}

		return (float) wc_get_price_to_display(
			$product,
			array(
				'price' => $price,
				'qty'   => 1,
			)
		);
	}

	/**
	 * Checks whether the object looks like a WooCommerce product.
	 */
	private function is_product( mixed $product ): bool {
		return is_object( $product )
			&& method_exists( $product, 'get_id' )
			&& method_exists( $product, 'get_price' )
			&& method_exists( $product, 'is_on_sale' )
			&& method_exists( $product, 'is_type' );
	}
}
