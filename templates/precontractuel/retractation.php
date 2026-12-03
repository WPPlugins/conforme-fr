<?php
/**
 * Withdrawal notice template.
 *
 * @package WCCFR
 *
 * @var string $context
 * @var string $title
 * @var string $text
 * @var string $download_url
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wccfr-retractation wccfr-retractation--<?php echo esc_attr( $context ); ?>">
	<strong class="wccfr-retractation__title"><?php echo esc_html( $title ); ?></strong>
	<p class="wccfr-retractation__text"><?php echo esc_html( $text ); ?></p>
	<a class="wccfr-retractation__link" href="<?php echo esc_url( $download_url ); ?>">
		<?php esc_html_e( 'Télécharger le formulaire type de rétractation', 'conforme-fr' ); ?>
	</a>
</div>
