<?php
/**
 * Precontractual front renderer.
 *
 * @package WCCFR
 */

namespace WCCFR\Modules\Precontractuel;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Renderer {
	/**
	 * Outputs the product notice.
	 */
	public function output_product_notice(): void {
		if ( ! $this->get_setting_bool( 'display_retractation_product', true ) ) {
			return;
		}

		$html = $this->render_notice( 'product' );

		if ( '' !== $html ) {
			echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
	}

	/**
	 * Outputs the review verification notice.
	 */
	public function output_review_verification_notice(): void {
		if ( ! $this->get_setting_bool( 'display_review_verification_product', true ) ) {
			return;
		}

		$html = $this->render_review_verification_notice();

		if ( '' !== $html ) {
			echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
	}

	/**
	 * Outputs the checkout notice.
	 */
	public function output_checkout_notice(): void {
		if ( ! $this->get_setting_bool( 'display_retractation_checkout', true ) ) {
			return;
		}

		$html = $this->render_notice( 'checkout' );

		if ( '' !== $html ) {
			echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
	}

	/**
	 * Renders the withdrawal notice.
	 */
	public function render_notice( string $context = 'product' ): string {
		$context = sanitize_key( $context );

		if ( ! in_array( $context, array( 'product', 'checkout', 'generic' ), true ) ) {
			$context = 'generic';
		}

		$title = __( 'Droit de rétractation', 'conforme-fr' );
		$text  = __( 'Vous disposez en principe d\'un délai de 14 jours pour exercer votre droit de rétractation après réception de votre commande, sauf exceptions légales applicables.', 'conforme-fr' );

		if ( 'checkout' === $context ) {
			$text = __( 'Avant de valider votre commande, vérifiez les informations relatives au droit de rétractation. Le délai légal est en principe de 14 jours après réception, sauf exceptions applicables.', 'conforme-fr' );
		}

		$download_url = $this->get_download_url();

		ob_start();
		$this->load_template( $context, $title, $text, $download_url );

		return (string) ob_get_clean();
	}

	/**
	 * Renders the review verification notice.
	 */
	public function render_review_verification_notice(): string {
		$text = $this->get_review_verification_method();

		if ( '' === $text ) {
			return '';
		}

		$title = __( 'Vérification des avis clients', 'conforme-fr' );

		ob_start();
		$this->load_review_template( $title, $text );

		return (string) ob_get_clean();
	}

	/**
	 * Returns data used by the Checkout Blocks integration.
	 *
	 * @return array<string, mixed>
	 */
	public function get_checkout_blocks_data(): array {
		return array(
			'enabled'     => $this->get_setting_bool( 'display_retractation_checkout', true ),
			'title'       => __( 'Droit de rétractation', 'conforme-fr' ),
			'text'        => __( 'Avant de valider votre commande, vérifiez les informations relatives au droit de rétractation. Le délai légal est en principe de 14 jours après réception, sauf exceptions applicables.', 'conforme-fr' ),
			'downloadUrl' => $this->get_download_url(),
			'linkLabel'   => __( 'Télécharger le formulaire type de rétractation', 'conforme-fr' ),
		);
	}

	/**
	 * Returns the withdrawal form download URL.
	 */
	public function get_download_url(): string {
		return add_query_arg(
			array(
				'action' => 'wccfr_download_withdrawal_form',
			),
			admin_url( 'admin-post.php' )
		);
	}

	/**
	 * Loads the notice template.
	 */
	private function load_template( string $context, string $title, string $text, string $download_url ): void {
		$template = locate_template( 'wc-conformite-fr/precontractuel/retractation.php' );

		if ( '' === $template ) {
			$template = WCCFR_PATH . 'templates/precontractuel/retractation.php';
		}

		if ( file_exists( $template ) ) {
			require $template;
		}
	}

	/**
	 * Loads the review verification template.
	 */
	private function load_review_template( string $title, string $text ): void {
		$template = locate_template( 'wc-conformite-fr/precontractuel/review-verification.php' );

		if ( '' === $template ) {
			$template = WCCFR_PATH . 'templates/precontractuel/review-verification.php';
		}

		if ( file_exists( $template ) ) {
			require $template;
		}
	}

	/**
	 * Returns a boolean plugin setting.
	 */
	private function get_setting_bool( string $key, bool $default ): bool {
		$settings = get_option( 'wccfr_settings', array() );

		if ( ! is_array( $settings ) || ! array_key_exists( $key, $settings ) ) {
			return $default;
		}

		return ! empty( $settings[ $key ] );
	}

	private function get_review_verification_method(): string {
		$settings = get_option( 'wccfr_settings', array() );

		if ( is_array( $settings ) && isset( $settings['review_verification_method'] ) ) {
			return sanitize_textarea_field( (string) $settings['review_verification_method'] );
		}

		return __( 'Les avis clients affichés sur ce site proviennent de clients ayant passé commande. Ils peuvent faire l\'objet d\'une modération avant publication.', 'conforme-fr' );
	}
}
