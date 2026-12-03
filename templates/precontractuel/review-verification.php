<?php
/**
 * Review verification notice template.
 *
 * @package WCCFR
 *
 * @var string $title
 * @var string $text
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wccfr-review-verification">
	<strong class="wccfr-review-verification__title"><?php echo esc_html( $title ); ?></strong>
	<p class="wccfr-review-verification__text"><?php echo esc_html( $text ); ?></p>
</div>
