<?php
/**
 * Omnibus reference price template.
 *
 * @package WCCFR
 *
 * @var int      $product_id
 * @var float    $reference_price
 * @var float    $current_price
 * @var int|null $discount_percent
 * @var bool     $is_variable
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wccfr-reference-price" data-product-id="<?php echo esc_attr( (string) $product_id ); ?>">
	<span class="wccfr-reference-price__label">
		<?php
		echo esc_html(
			$is_variable
				? __( 'Prix le plus bas des 30 jours précédant la promotion, selon variation :', 'conforme-fr' )
				: __( 'Prix le plus bas des 30 jours précédant la promotion :', 'conforme-fr' )
		);
		?>
	</span>
	<strong class="wccfr-reference-price__amount"><?php echo wp_kses_post( wc_price( $reference_price ) ); ?></strong>
	<?php if ( null !== $discount_percent && $discount_percent > 0 ) : ?>
		<span class="wccfr-reference-price__discount">
			<?php
			echo esc_html(
				sprintf(
					/* translators: %d: discount percentage. */
					__( '-%d %% par rapport au prix de référence', 'conforme-fr' ),
					$discount_percent
				)
			);
			?>
		</span>
	<?php endif; ?>
</div>
