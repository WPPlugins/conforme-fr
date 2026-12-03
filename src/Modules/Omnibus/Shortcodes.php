<?php
/**
 * Omnibus shortcodes.
 *
 * @package WCCFR
 */

namespace WCCFR\Modules\Omnibus;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Shortcodes {
	private Renderer $renderer;

	public function __construct( Renderer $renderer ) {
		$this->renderer = $renderer;
	}

	/**
	 * Registers shortcodes.
	 */
	public function register(): void {
		if ( ! function_exists( 'add_shortcode' ) ) {
			return;
		}

		add_shortcode( 'wccfr_prix_reference', array( $this, 'render_reference_price' ) );
	}

	/**
	 * Renders the Omnibus reference price shortcode.
	 *
	 * @param array<string, mixed>|string $atts    Shortcode attributes.
	 * @param string|null                 $content Shortcode content.
	 * @param string                      $tag     Shortcode tag.
	 */
	public function render_reference_price( array|string $atts = array(), ?string $content = null, string $tag = 'wccfr_prix_reference' ): string {
		$atts = shortcode_atts(
			array(
				'id'         => 0,
				'product_id' => 0,
				'post_id'    => 0,
				'debug'      => 0,
			),
			is_array( $atts ) ? $atts : array(),
			$tag
		);

		$product_id = $this->resolve_product_id( $atts );

		if ( $product_id > 0 ) {
			$html = $this->renderer->render_for_product_id( $product_id );

			if ( '' !== $html ) {
				return $html;
			}

			return $this->render_debug_message(
				$atts,
				sprintf(
					/* translators: %d: product ID. */
					__( 'Aucun affichage Omnibus pour le produit #%d. Vérifiez que le produit existe, qu\'il est en promotion et qu\'un ancien prix a été capturé.', 'conforme-fr' ),
					$product_id
				)
			);
		}

		$html = $this->renderer->render_for_current_product();

		if ( '' !== $html ) {
			return $html;
		}

		return $this->render_debug_message(
			$atts,
			__( 'Aucun produit cible. Utilisez par exemple [wccfr_prix_reference product_id="16"].', 'conforme-fr' )
		);
	}

	/**
	 * Resolves the product ID from shortcode attributes.
	 *
	 * @param array<string, mixed> $atts Shortcode attributes.
	 */
	private function resolve_product_id( array $atts ): int {
		foreach ( array( 'product_id', 'id', 'post_id' ) as $key ) {
			$product_id = absint( $atts[ $key ] ?? 0 );

			if ( $product_id > 0 ) {
				return $product_id;
			}
		}

		return 0;
	}

	/**
	 * Renders a diagnostic message only for administrators who asked for it.
	 *
	 * @param array<string, mixed> $atts    Shortcode attributes.
	 * @param string               $message Diagnostic message.
	 */
	private function render_debug_message( array $atts, string $message ): string {
		if ( empty( $atts['debug'] ) || ! current_user_can( 'manage_options' ) ) {
			return '';
		}

		return sprintf(
			'<p class="wccfr-reference-price wccfr-reference-price--debug">%s</p>',
			esc_html( $message )
		);
	}
}
