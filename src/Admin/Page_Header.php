<?php
/**
 * Header shared by the dashboard and settings screens.
 *
 * @package WCCFR
 */

namespace WCCFR\Admin;

use WCCFR\Licensing\License_State;
use WCCFR\Support\Formatting;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Page_Header {
	/**
	 * Renders the header.
	 *
	 * @param string        $title         Screen title.
	 * @param string        $subtitle      Optional sentence under the title.
	 * @param License_State $license_state Current license.
	 */
	public static function render( string $title, string $subtitle, License_State $license_state ): void {
		$is_paid = $license_state->can_use_pro();
		?>
		<header class="wccfr-ui-header">
			<span class="wccfr-ui-header__logo" aria-hidden="true">
				<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6z"></path><path d="M9 12l2 2 4-4"></path></svg>
			</span>
			<div class="wccfr-ui-header__titles">
				<h1><?php echo esc_html( $title ); ?></h1>
				<?php if ( '' !== $subtitle ) : ?>
					<p><?php echo esc_html( $subtitle ); ?></p>
				<?php endif; ?>
			</div>
			<span class="<?php echo esc_attr( 'wccfr-ui-tag ' . ( $is_paid ? 'wccfr-ui-tag--pro' : 'wccfr-ui-tag--neutral' ) ); ?>">
				<?php
				echo esc_html(
					$is_paid
						/* translators: %s: license plan name. */
						? sprintf( __( 'Formule %s', 'conforme-fr' ), Formatting::plan_label( $license_state->get_plan() ) )
						: __( 'Gratuit', 'conforme-fr' )
				);
				?>
			</span>
			<span class="wccfr-ui-header__spacer"></span>
			<a class="wccfr-ui-header__link" href="<?php echo esc_url( admin_url( 'admin.php?page=wccfr-help' ) ); ?>"><?php esc_html_e( 'Documentation', 'conforme-fr' ); ?></a>
			<a class="wccfr-ui-header__link" href="<?php echo esc_url( WCCFR_CUSTOMER_ACCOUNT_URL ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Mon compte', 'conforme-fr' ); ?></a>
			<?php if ( ! $is_paid ) : ?>
				<a class="wccfr-ui-btn wccfr-ui-btn--pro" href="<?php echo esc_url( WCCFR_PRICING_URL ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Passer à Pro', 'conforme-fr' ); ?></a>
			<?php endif; ?>
		</header>
		<hr class="wp-header-end">
		<?php
	}
}
