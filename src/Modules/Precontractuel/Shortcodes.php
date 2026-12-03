<?php
/**
 * Precontractual shortcodes.
 *
 * @package WCCFR
 */

namespace WCCFR\Modules\Precontractuel;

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

		add_shortcode( 'wccfr_retractation', array( $this, 'render_retractation' ) );
		add_shortcode( 'wccfr_verification_avis', array( $this, 'render_review_verification' ) );
	}

	/**
	 * Renders the withdrawal notice shortcode.
	 *
	 * @param array<string, mixed>|string $atts Shortcode attributes.
	 */
	public function render_retractation( array|string $atts = array() ): string {
		$atts = shortcode_atts(
			array(
				'context' => 'generic',
			),
			is_array( $atts ) ? $atts : array(),
			'wccfr_retractation'
		);

		return $this->renderer->render_notice( (string) ( $atts['context'] ?? 'generic' ) );
	}

	/**
	 * Renders the review verification notice shortcode.
	 */
	public function render_review_verification(): string {
		return $this->renderer->render_review_verification_notice();
	}
}
