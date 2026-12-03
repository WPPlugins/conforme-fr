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
		$content   = $this->get_form_html( $site_name );

		nocache_headers();
		header( 'Content-Type: text/html; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="formulaire-retractation.html"' );
		header( 'X-Content-Type-Options: nosniff' );

		echo $content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		exit;
	}

	/**
	 * Returns the form HTML.
	 */
	private function get_form_html( string $site_name ): string {
		$site_name = esc_html( $site_name );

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
	<p>À l\'attention de ' . $site_name . ' :</p>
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
