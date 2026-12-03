<?php
/**
 * Withdrawal form download.
 *
 * @package WCCFR
 */

namespace WCCFR\Modules\Precontractuel;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Form_Download {
	/**
	 * Registers download hooks.
	 */
	public function register(): void {
		add_action( 'admin_post_wccfr_download_withdrawal_form', array( $this, 'download' ) );
		add_action( 'admin_post_nopriv_wccfr_download_withdrawal_form', array( $this, 'download' ) );
	}

	/**
	 * Streams the withdrawal form as an HTML file.
	 */
	public function download(): void {
		$site_name = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$content   = $this->get_form_html( $this->get_trader( $site_name ) );

		nocache_headers();
		header( 'Content-Type: text/html; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="formulaire-retractation.html"' );
		header( 'X-Content-Type-Options: nosniff' );

		echo $content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		exit;
	}

	/**
	 * Who the form is sent to. The model form (Code de la consommation,
	 * annex to art. R221-1) names the trader, their postal address and, when
	 * there is one, their email: the store address and sender email set in
	 * WooCommerce.
	 *
	 * @param string $site_name Site name.
	 */
	private function get_trader( string $site_name ): string {
		$city    = trim( get_option( 'woocommerce_store_postcode', '' ) . ' ' . get_option( 'woocommerce_store_city', '' ) );
		$country = $this->get_country_name();
		$email   = sanitize_email( (string) get_option( 'woocommerce_email_from_address', get_option( 'admin_email', '' ) ) );
		$parts   = array_filter(
			array(
				$site_name,
				(string) get_option( 'woocommerce_store_address', '' ),
				(string) get_option( 'woocommerce_store_address_2', '' ),
				$city,
				$country,
				$email,
			),
			static fn( string $part ): bool => '' !== trim( $part )
		);

		return implode( ', ', array_map( 'trim', $parts ) );
	}

	/**
	 * Country of the store, left out when it is France.
	 */
	private function get_country_name(): string {
		$code = strtoupper( (string) strtok( (string) get_option( 'woocommerce_default_country', '' ), ':' ) );

		if ( '' === $code || 'FR' === $code || ! function_exists( 'WC' ) || ! isset( WC()->countries ) ) {
			return '';
		}

		$countries = WC()->countries->get_countries();

		return (string) ( $countries[ $code ] ?? '' );
	}

	/**
	 * Returns the form HTML.
	 *
	 * @param string $trader Name, address and email of the store.
	 */
	private function get_form_html( string $trader ): string {
		$trader = esc_html( $trader );

		return '<!doctype html>
<html lang="fr">
<head>
	<meta charset="utf-8">
	<title>Formulaire de rétractation</title>
	<style>
		body{font-family:Arial,sans-serif;line-height:1.5;margin:32px;max-width:780px}
		h1{font-size:24px}
		.field{border-bottom:1px solid #222;display:inline-block;min-width:280px}
	</style>
</head>
<body>
	<h1>Formulaire type de rétractation</h1>
	<p>Veuillez compléter et renvoyer le présent formulaire uniquement si vous souhaitez vous rétracter du contrat.</p>
	<p>À l\'attention de ' . $trader . ' :</p>
	<p>Je vous notifie par la présente ma rétractation du contrat portant sur la vente du bien ou de la prestation de service ci-dessous :</p>
	<p><span class="field">&nbsp;</span></p>
	<p>Commande le : <span class="field">&nbsp;</span></p>
	<p>Reçu le : <span class="field">&nbsp;</span></p>
	<p>Nom du consommateur : <span class="field">&nbsp;</span></p>
	<p>Adresse du consommateur : <span class="field">&nbsp;</span></p>
	<p>Date : <span class="field">&nbsp;</span></p>
	<p>Signature du consommateur, uniquement en cas de notification papier :</p>
	<p><span class="field">&nbsp;</span></p>
</body>
</html>';
	}
}
