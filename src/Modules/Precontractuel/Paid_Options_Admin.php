<?php
/**
 * Admin UI for preselected paid options scanner.
 *
 * @package WCCFR
 */

namespace WCCFR\Modules\Precontractuel;

use WCCFR\Support\Action_Scheduler;
use WCCFR\Support\Capabilities;
use WCCFR\Support\Formatting;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Paid_Options_Admin {
	private const PAGE_SLUG        = 'wccfr-precontractuel';
	private const SCAN_ACTION      = 'wccfr_scan_paid_options';
	private const SCAN_HOOK        = 'wccfr_precontractuel_paid_options_scan_cron';
	public const DISMISS_ACTION    = 'wccfr_dismiss_paid_option';
	public const FIX_ACTION        = 'wccfr_fix_paid_option';
	private const RESTORE_ACTION   = 'wccfr_restore_paid_option';
	private const UNDO_ACTION      = 'wccfr_undo_paid_option';
	private const UNDO_TRANSIENT   = 'wccfr_paid_option_undo_';
	private const UNDOABLE_RESULTS = array( 'fixed', 'fixed_none', 'dismissed' );
	private const MAX_LISTED       = 50;
	private const RESULT_OPTION    = 'wccfr_precontractuel_paid_options_scan';
	private const DISMISSED_OPTION = 'wccfr_precontractuel_paid_options_dismissed';
	private const SCAN_HOUR        = 3;

	private Paid_Options_Scanner $scanner;

	private Capabilities $capabilities;

	private Action_Scheduler $action_scheduler;

	public function __construct( Paid_Options_Scanner $scanner, Capabilities $capabilities, Action_Scheduler $action_scheduler ) {
		$this->scanner          = $scanner;
		$this->capabilities     = $capabilities;
		$this->action_scheduler = $action_scheduler;
	}

	/**
	 * Registers admin hooks.
	 */
	public function register(): void {
		add_action( 'admin_post_' . self::SCAN_ACTION, array( $this, 'handle_scan' ) );
		add_action( 'admin_post_' . self::DISMISS_ACTION, array( $this, 'handle_dismiss' ) );
		add_action( 'admin_post_' . self::RESTORE_ACTION, array( $this, 'handle_restore' ) );
		add_action( 'admin_post_' . self::FIX_ACTION, array( $this, 'handle_fix' ) );
		add_action( 'admin_post_' . self::UNDO_ACTION, array( $this, 'handle_undo' ) );
		add_action( self::SCAN_HOOK, array( $this, 'run_scan' ) );
		add_action( 'wccfr_deactivate', array( $this, 'unschedule' ) );

		$this->action_scheduler->schedule_daily_at( self::SCAN_HOOK, self::SCAN_HOUR );
	}

	/**
	 * Unschedules the nightly scan.
	 */
	public function unschedule(): void {
		$this->action_scheduler->unschedule_all( self::SCAN_HOOK );
	}

	/**
	 * Runs the scanner and stores the result, pruning stale dismissals.
	 */
	public function run_scan(): void {
		$result   = $this->scanner->scan();
		$findings = isset( $result['findings'] ) && is_array( $result['findings'] ) ? $result['findings'] : array();

		update_option( self::RESULT_OPTION, $result, false );
		$this->prune_dismissed( $findings );
	}

	/**
	 * Runs the scanner once after an update, when the stored result cannot be
	 * displayed properly. Marked first: a catalog too large to be scanned in
	 * one page load must not block the screen again, the nightly scan will do.
	 */
	public function refresh_outdated_result(): void {
		if ( ! $this->scanner->is_latest_result_outdated() ) {
			return;
		}

		update_option( self::RESULT_OPTION, $this->scanner->get_latest_result_as_current(), false );
		$this->run_scan();
	}

	/**
	 * Runs the scanner from the "Lancer le diagnostic" button.
	 */
	public function handle_scan(): void {
		$this->assert_admin_action( self::SCAN_ACTION );
		$this->run_scan();
		$this->redirect( 'done' );
	}

	/**
	 * Marks one finding as reviewed and not an anomaly.
	 */
	public function handle_dismiss(): void {
		$this->assert_admin_action( self::DISMISS_ACTION );

		$key = isset( $_POST['wccfr_finding_key'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['wccfr_finding_key'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce checked by assert_admin_action() above.

		if ( 1 === preg_match( '/^\d+:\d+$/', $key ) ) {
			$dismissed   = $this->get_dismissed_keys();
			$dismissed[] = $key;
			update_option( self::DISMISSED_OPTION, array_values( array_unique( $dismissed ) ), false );

			foreach ( $this->get_dismissed_findings() as $finding ) {
				if ( $this->finding_key( $finding ) === $key ) {
					$this->store_undo(
						array(
							'type' => 'dismiss',
							'key'  => $key,
							'name' => sanitize_text_field( (string) ( $finding['product_name'] ?? '' ) ),
						)
					);
				}
			}
		}

		$this->redirect( 'dismissed' );
	}

	/**
	 * Restores a previously dismissed finding.
	 */
	public function handle_restore(): void {
		$this->assert_admin_action( self::RESTORE_ACTION );

		$key       = isset( $_POST['wccfr_finding_key'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['wccfr_finding_key'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce checked by assert_admin_action() above.
		$dismissed = array_values( array_diff( $this->get_dismissed_keys(), array( $key ) ) );

		update_option( self::DISMISSED_OPTION, $dismissed, false );
		$this->redirect( 'restored' );
	}

	/**
	 * Preselects the cheapest option of one product. The stored scan may be a
	 * day old: the product is evaluated again before anything is changed.
	 */
	public function handle_fix(): void {
		$this->assert_admin_action( self::FIX_ACTION );

		$key        = isset( $_POST['wccfr_finding_key'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['wccfr_finding_key'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce checked by assert_admin_action() above.
		$product_id = absint( strtok( $key, ':' ) );
		$product    = $product_id > 0 && function_exists( 'wc_get_product' ) ? wc_get_product( $product_id ) : null;

		if ( ! is_object( $product ) || ! current_user_can( 'edit_post', $product_id ) ) {
			$this->redirect( 'fix_failed' );
		}

		$defaults = $this->scanner->get_suggested_defaults( $product );

		if ( null === $defaults ) {
			$this->run_scan();
			$this->redirect( 'fix_useless' );
		}

		$previous = $product->get_default_attributes( 'edit' );

		$product->set_default_attributes( $defaults );
		$product->save();
		$this->store_undo(
			array(
				'type'     => 'fix',
				'key'      => $key,
				'name'     => $product->get_name(),
				'previous' => $previous,
				'applied'  => $product->get_default_attributes( 'edit' ),
			)
		);
		$this->run_scan();
		$this->redirect( array() === $defaults ? 'fixed_none' : 'fixed' );
	}

	/**
	 * Findings the merchant has not dismissed.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function get_active_findings(): array {
		$result    = $this->scanner->get_latest_result();
		$findings  = isset( $result['findings'] ) && is_array( $result['findings'] ) ? $result['findings'] : array();
		$dismissed = $this->get_dismissed_keys();

		return array_values(
			array_filter(
				$findings,
				fn( mixed $finding ): bool => is_array( $finding ) && ! in_array( $this->finding_key( $finding ), $dismissed, true )
			)
		);
	}

	/**
	 * What the fix button would do, empty when there is nothing to fix. Only
	 * native variations can be: findings added by other plugins through the
	 * filter describe something else.
	 *
	 * @param array<string, mixed> $finding Finding data.
	 */
	public function get_fix_description( array $finding ): string {
		$product_id = absint( $finding['product_id'] ?? 0 );

		if ( 'variable_default_paid_option' !== ( $finding['type'] ?? '' ) || ! current_user_can( 'edit_post', $product_id ) ) {
			return '';
		}

		$defaults = function_exists( 'wc_get_product' ) ? $this->scanner->get_suggested_defaults( wc_get_product( $product_id ) ) : null;

		if ( null === $defaults ) {
			return '';
		}

		if ( array() === $defaults ) {
			return __( 'Correction proposée : ne plus présélectionner d\'option, car la moins chère n\'est pas disponible.', 'conforme-fr' );
		}

		$label = $this->get_selection_label( $finding, 'lowest_selection_label' );

		if ( '' === $label ) {
			return __( 'Correction proposée : présélectionner l\'option la moins chère.', 'conforme-fr' );
		}

		return sprintf(
			/* translators: %s: option. */
			__( 'Correction proposée : présélectionner %s.', 'conforme-fr' ),
			$label
		);
	}

	/**
	 * One sentence naming the product, its preselected option and the cheapest
	 * one. Options are left unnamed when the finding does not name them.
	 *
	 * @param array<string, mixed> $finding Finding data.
	 */
	public function get_finding_summary( array $finding ): string {
		$product       = sanitize_text_field( (string) ( $finding['product_name'] ?? '' ) );
		$default_label = $this->get_selection_label( $finding, 'default_selection_label' );
		$lowest_label  = $this->get_selection_label( $finding, 'lowest_selection_label' );
		$default_price = $this->format_price( (float) ( $finding['default_price'] ?? 0 ) );
		$lowest_price  = $this->format_price( (float) ( $finding['lowest_price'] ?? 0 ) );

		if ( '' === $default_label || '' === $lowest_label ) {
			return sprintf(
				/* translators: 1: product, 2: price of the preselected option, 3: price of the cheapest option. */
				__( '« %1$s » présélectionne une option à %2$s, alors qu\'une autre est à %3$s.', 'conforme-fr' ),
				$product,
				$default_price,
				$lowest_price
			);
		}

		return sprintf(
			/* translators: 1: product, 2: preselected option, 3: its price, 4: cheapest option, 5: its price. */
			__( '« %1$s » présélectionne %2$s à %3$s, alors que %4$s est à %5$s.', 'conforme-fr' ),
			$product,
			$default_label,
			$default_price,
			$lowest_label,
			$lowest_price
		);
	}

	/**
	 * Name of an option, empty when the finding has none.
	 *
	 * @param array<string, mixed> $finding Finding data.
	 * @param string               $key     Label key.
	 */
	private function get_selection_label( array $finding, string $key ): string {
		$label = sanitize_text_field( (string) ( $finding[ $key ] ?? '' ) );

		return __( 'Aucune présélection', 'conforme-fr' ) === $label ? '' : $label;
	}

	private function format_price( float $price ): string {
		return function_exists( 'wc_price' )
			? html_entity_decode( wp_strip_all_tags( wc_price( $price ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' )
			: number_format_i18n( $price, 2 );
	}

	/**
	 * Renders a one-button form.
	 *
	 * @param array<string, mixed> $finding Finding data.
	 * @param string               $action  FIX_ACTION, DISMISS_ACTION or RESTORE_ACTION.
	 * @param string               $label   Button label.
	 * @param string               $classes Button classes.
	 * @param string               $return  Screen to come back to: "dashboard" or "diagnostic".
	 */
	public function render_action_form( array $finding, string $action, string $label, string $classes, string $return = 'dashboard' ): void {
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="<?php echo esc_attr( $action ); ?>">
			<input type="hidden" name="wccfr_finding_key" value="<?php echo esc_attr( $this->finding_key( $finding ) ); ?>">
			<input type="hidden" name="wccfr_return" value="<?php echo esc_attr( $return ); ?>">
			<?php wp_nonce_field( $action ); ?>
			<button class="<?php echo esc_attr( $classes ); ?>" type="submit"><?php echo esc_html( $label ); ?></button>
		</form>
		<?php
	}

	/**
	 * Renders the diagnostics page.
	 */
	public function render(): void {
		if ( ! current_user_can( $this->capabilities->manage_plugin() ) ) {
			wp_die( esc_html__( 'Vous n\'avez pas les droits suffisants pour accéder à cette page.', 'conforme-fr' ) );
		}

		$this->refresh_outdated_result();

		$result       = $this->scanner->get_latest_result();
		$passed       = isset( $result['passed'] ) && is_array( $result['passed'] ) ? array_values( array_filter( $result['passed'], 'is_array' ) ) : array();
		$generated_at = absint( $result['generated_at'] ?? 0 );
		$findings     = $this->get_active_findings();
		$dismissed    = $this->get_dismissed_findings();
		?>
		<div class="wrap wccfr-admin wccfr-ui wccfr-ui-stack wccfr-ui-infos">
			<?php $this->render_topbar( $generated_at ); ?>
			<hr class="wp-header-end">
			<?php
			$this->render_notice();
			$this->render_hero( $findings, $passed, $dismissed, $generated_at );
			$this->render_results( $findings, $passed, $dismissed, $generated_at );
			$this->render_why();
			?>
			<footer class="wccfr-ui-footer">
				<span><?php esc_html_e( 'Périmètre : produits variables publiés, privés et brouillons', 'conforme-fr' ); ?></span>
				<span><?php echo esc_html( sprintf( /* translators: %d: hour. */ __( 'Diagnostic automatique chaque nuit à %dh00', 'conforme-fr' ), self::SCAN_HOUR ) ); ?></span>
				<span class="wccfr-ui-header__spacer"></span>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=wccfr-help#options-tierces' ) ); ?>"><?php esc_html_e( 'Plugin d\'options tiers ? Voir l\'aide', 'conforme-fr' ); ?></a>
			</footer>
		</div>
		<?php
	}

	private function render_topbar( int $generated_at ): void {
		$is_enabled = $this->is_module_enabled();
		$status     = $is_enabled ? __( 'Module actif', 'conforme-fr' ) : __( 'Module désactivé', 'conforme-fr' );

		if ( $generated_at > 0 ) {
			/* translators: %s: date of the last scan. */
			$status .= ' · ' . sprintf( __( 'dernier diagnostic %s', 'conforme-fr' ), $this->format_scan_date( $generated_at ) );
		}
		?>
		<div class="wccfr-ui-topbar">
			<a class="wccfr-ui-topbar__back" href="<?php echo esc_url( admin_url( 'admin.php?page=wccfr' ) ); ?>"><?php esc_html_e( '← Tableau de bord', 'conforme-fr' ); ?></a>
			<span class="wccfr-ui-header__spacer"></span>
			<span class="wccfr-ui-topbar__status"><span class="<?php echo esc_attr( 'wccfr-ui-dot ' . ( $is_enabled ? 'is-ok' : 'is-off' ) ); ?>" aria-hidden="true"></span><?php echo esc_html( $status ); ?></span>
			<?php $this->render_scan_form( $generated_at > 0 ? __( 'Relancer maintenant', 'conforme-fr' ) : __( 'Lancer le diagnostic', 'conforme-fr' ), 'wccfr-ui-btn wccfr-ui-btn--outline' ); ?>
		</div>
		<?php
	}

	private function render_scan_form( string $label, string $classes ): void {
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="<?php echo esc_attr( self::SCAN_ACTION ); ?>">
			<?php wp_nonce_field( self::SCAN_ACTION ); ?>
			<button class="<?php echo esc_attr( $classes ); ?>" type="submit"><?php echo esc_html( $label ); ?></button>
		</form>
		<?php
	}

	/**
	 * @param array<int, array<string, mixed>> $findings     Findings to fix.
	 * @param array<int, array<string, mixed>> $passed       Products without a gap.
	 * @param array<int, array<string, mixed>> $dismissed    Findings ignored by the merchant.
	 * @param int                              $generated_at Date of the last scan, or 0.
	 */
	private function render_hero( array $findings, array $passed, array $dismissed, int $generated_at ): void {
		$count = count( $findings );

		if ( 0 === $generated_at ) {
			$headline = __( 'Lancez un premier diagnostic pour vérifier le prix de vos options.', 'conforme-fr' );
		} elseif ( $count > 0 ) {
			$headline = sprintf(
				/* translators: %d: number of products to fix. */
				_n( '%d produit affiche un prix que le client n\'obtient pas sans changer d\'option.', '%d produits affichent un prix que le client n\'obtient pas sans changer d\'option.', $count, 'conforme-fr' ),
				$count
			);
		} elseif ( array() !== $dismissed ) {
			$headline = __( 'Aucun produit à corriger.', 'conforme-fr' );
		} else {
			$headline = __( 'Aucun écart de prix détecté sur vos produits variables.', 'conforme-fr' );
		}

		$stats = array(
			array( 'is-warning', $count, __( 'À corriger', 'conforme-fr' ) ),
			array( 'is-ok', count( $passed ), _n( 'Produit conforme', 'Produits conformes', count( $passed ), 'conforme-fr' ) ),
			array( 'is-off', count( $dismissed ), _n( 'Ignoré volontairement', 'Ignorés volontairement', count( $dismissed ), 'conforme-fr' ) ),
		);
		?>
		<section class="wccfr-ui-hero wccfr-ui-hero--page" aria-labelledby="wccfr-infos-title">
			<div class="wccfr-ui-hero__lead">
				<p class="wccfr-ui-hero__kicker"><?php esc_html_e( 'Infos avant achat · prix des options', 'conforme-fr' ); ?></p>
				<h1 id="wccfr-infos-title"><?php echo esc_html( $headline ); ?></h1>
				<p><?php esc_html_e( 'Le prix affiché en premier doit être un prix que le client peut réellement obtenir sur la fiche produit.', 'conforme-fr' ); ?></p>
			</div>
			<ul class="wccfr-ui-stats">
				<?php foreach ( $stats as list( $class, $value, $label ) ) : ?>
					<li class="<?php echo esc_attr( $class ); ?>"><strong><?php echo esc_html( number_format_i18n( $value ) ); ?></strong><span><?php echo esc_html( $label ); ?></span></li>
				<?php endforeach; ?>
			</ul>
		</section>
		<?php
	}

	/**
	 * @param array<int, array<string, mixed>> $findings     Findings to fix.
	 * @param array<int, array<string, mixed>> $passed       Products without a gap.
	 * @param array<int, array<string, mixed>> $dismissed    Findings ignored by the merchant.
	 * @param int                              $generated_at Date of the last scan, or 0.
	 */
	private function render_results( array $findings, array $passed, array $dismissed, int $generated_at ): void {
		$tabs = array(
			/* translators: %d: count. */
			'fix'     => sprintf( __( 'À corriger (%d)', 'conforme-fr' ), count( $findings ) ),
			/* translators: %d: count. */
			'ok'      => sprintf( __( 'Conformes (%d)', 'conforme-fr' ), count( $passed ) ),
			/* translators: %d: count. */
			'ignored' => sprintf( __( 'Ignorés (%d)', 'conforme-fr' ), count( $dismissed ) ),
		);
		?>
		<section id="resultats" class="wccfr-ui-section" aria-labelledby="wccfr-infos-results">
			<div class="wccfr-ui-section__head">
				<h2 id="wccfr-infos-results"><?php esc_html_e( 'Résultats', 'conforme-fr' ); ?></h2>
				<span class="wccfr-ui-header__spacer"></span>
				<span class="wccfr-ui-tabs" role="group" aria-label="<?php esc_attr_e( 'Filtrer les résultats', 'conforme-fr' ); ?>" data-wccfr-tabs="results">
					<?php foreach ( $tabs as $tab => $label ) : ?>
						<button type="button" data-wccfr-tab="<?php echo esc_attr( $tab ); ?>" aria-pressed="<?php echo 'fix' === $tab ? 'true' : 'false'; ?>"><?php echo esc_html( $label ); ?></button>
					<?php endforeach; ?>
				</span>
			</div>

			<div class="wccfr-ui-section" data-wccfr-panel-of="results" data-wccfr-panel="fix">
				<?php
				$this->render_done( count( $findings ), $generated_at );

				foreach ( $findings as $finding ) {
					$this->render_issue( $finding );
				}
				?>
			</div>

			<div data-wccfr-panel-of="results" data-wccfr-panel="ok" hidden><?php $this->render_passed( $passed ); ?></div>
			<div data-wccfr-panel-of="results" data-wccfr-panel="ignored" hidden><?php $this->render_dismissed( $dismissed ); ?></div>
		</section>
		<?php
	}

	/**
	 * Confirms the last action, with a way back, or that nothing is left to fix.
	 */
	private function render_done( int $remaining, int $generated_at ): void {
		$result = isset( $_GET['wccfr_scan_result'] ) ? sanitize_key( wp_unslash( (string) $_GET['wccfr_scan_result'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$undo   = in_array( $result, self::UNDOABLE_RESULTS, true ) ? $this->get_undo() : array();

		if ( array() === $undo && ( $remaining > 0 || 0 === $generated_at ) ) {
			return;
		}

		if ( array() === $undo ) {
			$title = __( 'Aucun produit à corriger', 'conforme-fr' );
		} elseif ( 'dismiss' === $undo['type'] ) {
			/* translators: %s: product. */
			$title = sprintf( __( '« %s » est marqué comme volontaire', 'conforme-fr' ), $undo['name'] );
		} else {
			/* translators: %s: product. */
			$title = sprintf( __( 'Correction appliquée sur « %s »', 'conforme-fr' ), $undo['name'] );
		}

		$text = $remaining > 0
			/* translators: %d: number of products. */
			? sprintf( _n( 'Il reste %d produit à corriger.', 'Il reste %d produits à corriger.', $remaining, 'conforme-fr' ), $remaining )
			/* translators: %d: hour. */
			: sprintf( __( 'Le diagnostic est relancé chaque nuit à %dh00.', 'conforme-fr' ), self::SCAN_HOUR );

		if ( 'fixed_none' === $result && array() !== $undo ) {
			$text = __( 'L\'option la moins chère n\'est pas disponible : plus aucune option n\'est présélectionnée.', 'conforme-fr' ) . ' ' . $text;
		}
		?>
		<div class="wccfr-ui-card wccfr-ui-done" role="status">
			<span class="wccfr-ui-done__icon" aria-hidden="true"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12l5 5L20 7"></path></svg></span>
			<div><strong><?php echo esc_html( $title ); ?></strong><p><?php echo esc_html( $text ); ?></p></div>
			<?php if ( array() !== $undo ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="<?php echo esc_attr( self::UNDO_ACTION ); ?>">
					<?php wp_nonce_field( self::UNDO_ACTION ); ?>
					<button class="wccfr-ui-btn wccfr-ui-btn--outline" type="submit"><?php esc_html_e( 'Annuler', 'conforme-fr' ); ?></button>
				</form>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * One product to fix.
	 *
	 * @param array<string, mixed> $finding Finding data.
	 */
	private function render_issue( array $finding ): void {
		$product_id    = absint( $finding['product_id'] ?? 0 );
		$name          = sanitize_text_field( (string) ( $finding['product_name'] ?? '' ) );
		$sku           = sanitize_text_field( (string) ( $finding['product_sku'] ?? '' ) );
		$variations    = absint( $finding['variation_count'] ?? 0 );
		$default_price = (float) ( $finding['default_price'] ?? 0 );
		$lowest_price  = (float) ( $finding['lowest_price'] ?? 0 );
		$is_native     = 'variable_default_paid_option' === ( $finding['type'] ?? '' );
		$fix           = $this->get_fix_description( $finding );
		// Not the stored addresses: the nightly scan runs without a user, who
		// could not edit anything.
		$edit_url = $product_id > 0 ? (string) get_edit_post_link( $product_id, '' ) : '';
		$view_url = $product_id > 0 && 'publish' === get_post_status( $product_id ) ? (string) get_permalink( $product_id ) : '';
		$image    = $product_id > 0 ? get_the_post_thumbnail( $product_id, 'thumbnail', array( 'alt' => '' ) ) : '';

		/* translators: %s: SKU or product id. */
		$reference = sprintf( __( 'Réf. %s', 'conforme-fr' ), '' !== $sku ? $sku : '#' . $product_id );

		if ( $variations > 0 ) {
			/* translators: %d: number of variations. */
			$reference .= ' · ' . sprintf( _n( '%d variation', '%d variations', $variations, 'conforme-fr' ), $variations );
		}
		?>
		<article class="wccfr-ui-card wccfr-ui-issue">
			<div class="wccfr-ui-issue__body">
				<span class="wccfr-ui-issue__image" aria-hidden="true"><?php echo wp_kses_post( $image ); ?></span>
				<div class="wccfr-ui-issue__name">
					<h3><?php echo esc_html( $name ); ?> <span class="wccfr-ui-tag wccfr-ui-tag--small wccfr-ui-tag--warning"><?php esc_html_e( 'À corriger', 'conforme-fr' ); ?></span></h3>
					<p>
						<?php echo esc_html( $reference ); ?>
						<?php if ( '' !== $view_url ) : ?>
							· <a href="<?php echo esc_url( $view_url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'voir la fiche', 'conforme-fr' ); ?><span class="screen-reader-text"> <?php echo esc_html( $name ); ?></span></a>
						<?php endif; ?>
					</p>
				</div>
				<?php if ( $lowest_price > 0 && $default_price > $lowest_price ) : ?>
					<dl class="wccfr-ui-gap">
						<div>
							<dt><?php esc_html_e( 'Prix annoncé en liste', 'conforme-fr' ); ?></dt>
							<dd><?php echo esc_html( $this->format_price( $lowest_price ) ); ?></dd>
							<dd><?php echo esc_html( $this->get_selection_label( $finding, 'lowest_selection_label' ) ); ?></dd>
						</div>
						<div class="is-warning">
							<dt><?php esc_html_e( 'Présélectionné sur la fiche', 'conforme-fr' ); ?></dt>
							<dd><?php echo esc_html( $this->format_price( $default_price ) ); ?></dd>
							<dd><?php echo esc_html( $this->get_selection_label( $finding, 'default_selection_label' ) ); ?></dd>
						</div>
						<div class="is-warning">
							<dt><?php esc_html_e( 'Écart', 'conforme-fr' ); ?></dt>
							<dd><?php echo esc_html( '+' . $this->format_price( $default_price - $lowest_price ) ); ?></dd>
							<dd><?php echo esc_html( sprintf( /* translators: %s: percentage. */ __( 'soit +%s %%', 'conforme-fr' ), number_format_i18n( ( $default_price - $lowest_price ) / $lowest_price * 100 ) ) ); ?></dd>
						</div>
					</dl>
				<?php endif; ?>
			</div>
			<div class="wccfr-ui-issue__foot">
				<p>
					<?php
					if ( '' !== $fix ) {
						echo esc_html( $fix . ' ' . __( 'Rien d\'autre ne change sur le produit.', 'conforme-fr' ) );
					} elseif ( $is_native ) {
						esc_html_e( 'Ce produit a changé depuis le diagnostic : relancez-le pour vérifier.', 'conforme-fr' );
					} else {
						echo esc_html( sanitize_text_field( (string) ( $finding['message'] ?? __( 'Signalé par une autre extension.', 'conforme-fr' ) ) ) );
					}
					?>
				</p>
				<div class="wccfr-ui-issue__actions">
					<?php $this->render_action_form( $finding, self::DISMISS_ACTION, __( 'Ce n\'est pas une anomalie', 'conforme-fr' ), 'wccfr-ui-btn wccfr-ui-btn--text', 'diagnostic' ); ?>
					<?php if ( '' !== $edit_url ) : ?>
						<a class="wccfr-ui-btn wccfr-ui-btn--outline" href="<?php echo esc_url( $edit_url ); ?>"><?php esc_html_e( 'Corriger à la main', 'conforme-fr' ); ?></a>
					<?php endif; ?>
					<?php
					if ( '' !== $fix ) {
						$this->render_action_form( $finding, self::FIX_ACTION, __( 'Appliquer la correction', 'conforme-fr' ), 'wccfr-ui-btn wccfr-ui-btn--dark', 'diagnostic' );
					}
					?>
				</div>
			</div>
		</article>
		<?php
	}

	/**
	 * @param array<int, array<string, mixed>> $passed Products without a gap.
	 */
	private function render_passed( array $passed ): void {
		$shown  = array_slice( $passed, 0, self::MAX_LISTED );
		$others = count( $passed ) - count( $shown );
		?>
		<div class="wccfr-ui-card wccfr-ui-list">
			<?php foreach ( $shown as $entry ) : ?>
				<?php
				$label = $this->get_selection_label( $entry, 'selection_label' );
				$price = $this->format_price( (float) ( $entry['price'] ?? 0 ) );
				?>
				<div>
					<span class="wccfr-ui-list__name"><?php echo esc_html( sanitize_text_field( (string) ( $entry['product_name'] ?? '' ) ) ); ?></span>
					<span class="wccfr-ui-list__detail"><?php echo esc_html( '' !== $label ? $label . ' · ' . $price : __( 'Sans présélection', 'conforme-fr' ) ); ?></span>
					<span class="wccfr-ui-tag wccfr-ui-tag--small wccfr-ui-tag--ok"><?php esc_html_e( 'Conforme', 'conforme-fr' ); ?></span>
				</div>
			<?php endforeach; ?>
			<p>
				<?php
				if ( array() === $passed ) {
					esc_html_e( 'Aucun produit variable contrôlé pour le moment.', 'conforme-fr' );
				} elseif ( $others > 0 ) {
					/* translators: %d: number of products. */
					echo esc_html( sprintf( _n( 'et %d autre produit conforme', 'et %d autres produits conformes', $others, 'conforme-fr' ), $others ) );
				} else {
					esc_html_e( 'Conforme : l\'option présélectionnée n\'est pas plus chère que le prix annoncé.', 'conforme-fr' );
				}
				?>
			</p>
		</div>
		<?php
	}

	/**
	 * @param array<int, array<string, mixed>> $dismissed Findings ignored by the merchant.
	 */
	private function render_dismissed( array $dismissed ): void {
		?>
		<div class="wccfr-ui-card wccfr-ui-list">
			<?php foreach ( $dismissed as $finding ) : ?>
				<?php
				$label = $this->get_selection_label( $finding, 'default_selection_label' );
				$price = $this->format_price( (float) ( $finding['default_price'] ?? 0 ) );
				?>
				<div>
					<span class="wccfr-ui-list__name"><?php echo esc_html( sanitize_text_field( (string) ( $finding['product_name'] ?? '' ) ) ); ?></span>
					<span class="wccfr-ui-list__detail"><?php echo esc_html( '' !== $label ? $label . ' · ' . $price : __( 'Marqué comme volontaire', 'conforme-fr' ) ); ?></span>
					<span class="wccfr-ui-tag wccfr-ui-tag--small wccfr-ui-tag--neutral"><?php esc_html_e( 'Ignoré', 'conforme-fr' ); ?></span>
					<?php $this->render_action_form( $finding, self::RESTORE_ACTION, __( 'Signaler à nouveau', 'conforme-fr' ), 'wccfr-ui-btn wccfr-ui-btn--text', 'diagnostic' ); ?>
				</div>
			<?php endforeach; ?>
			<p>
				<?php
				echo esc_html(
					array() === $dismissed
						? __( 'Aucun produit ignoré.', 'conforme-fr' )
						: __( 'Les produits ignorés ne sont plus signalés, sauf si leur présélection change.', 'conforme-fr' )
				);
				?>
			</p>
		</div>
		<?php
	}

	private function render_why(): void {
		?>
		<details class="wccfr-ui-card wccfr-ui-panel wccfr-ui-panel--tight wccfr-ui-advanced">
			<summary>
				<svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><path d="M9 6l6 6-6 6"></path></svg>
				<strong><?php esc_html_e( 'Pourquoi ce contrôle ?', 'conforme-fr' ); ?></strong>
				<span><?php esc_html_e( 'Pratiques commerciales trompeuses · information sur les prix', 'conforme-fr' ); ?></span>
			</summary>
			<div class="wccfr-ui-prose">
				<p><?php esc_html_e( 'Sur un produit à variations, WooCommerce affiche en liste le prix le plus bas. Si la fiche présélectionne une variation plus chère, le client arrive sur un prix qu\'il ne peut pas obtenir sans changer d\'option.', 'conforme-fr' ); ?></p>
				<p><?php esc_html_e( 'Le contrôle ne juge pas votre politique tarifaire : une présélection haut de gamme reste possible si le prix affiché en liste est cohérent. Dans ce cas, marquez le produit « Ce n\'est pas une anomalie ».', 'conforme-fr' ); ?></p>
			</div>
		</details>
		<?php
	}

	/**
	 * Renders the result of the last action. Those that can be undone are
	 * confirmed next to the results instead, on the diagnostics page.
	 */
	public function render_notice(): void {
		if ( ! isset( $_GET['wccfr_scan_result'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}

		$result = sanitize_key( wp_unslash( (string) $_GET['wccfr_scan_result'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$page   = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( (string) $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if ( self::PAGE_SLUG === $page && in_array( $result, self::UNDOABLE_RESULTS, true ) && array() !== $this->get_undo() ) {
			return;
		}

		$messages = array(
			'done'         => __( 'Diagnostic terminé.', 'conforme-fr' ),
			'dismissed'    => __( 'Produit écarté du diagnostic.', 'conforme-fr' ),
			'restored'     => __( 'Produit réintégré au diagnostic.', 'conforme-fr' ),
			'fixed'        => __( 'L\'option la moins chère est maintenant présélectionnée.', 'conforme-fr' ),
			'fixed_none'   => __( 'L\'option la moins chère n\'est pas disponible : plus aucune option n\'est présélectionnée.', 'conforme-fr' ),
			'fix_useless'  => __( 'Ce produit a changé depuis le diagnostic : il n\'y a plus rien à corriger.', 'conforme-fr' ),
			'fix_failed'   => __( 'La correction n\'a pas pu être appliquée.', 'conforme-fr' ),
			'undone'       => __( 'Correction annulée : la présélection précédente est rétablie.', 'conforme-fr' ),
			'undo_changed' => __( 'Le produit a été modifié depuis : la correction n\'a pas été annulée.', 'conforme-fr' ),
			'undo_expired' => __( 'Il n\'y a plus rien à annuler.', 'conforme-fr' ),
		);

		if ( ! isset( $messages[ $result ] ) ) {
			return;
		}

		$is_warning = in_array( $result, array( 'fix_failed', 'undo_changed', 'undo_expired' ), true );

		printf(
			'<div class="notice %1$s is-dismissible"><p>%2$s</p></div>',
			$is_warning ? 'notice-warning' : 'notice-success',
			esc_html( $messages[ $result ] )
		);
	}

	/**
	 * @return array<int, array<string, mixed>>
	 */
	private function get_dismissed_findings(): array {
		$result    = $this->scanner->get_latest_result();
		$findings  = isset( $result['findings'] ) && is_array( $result['findings'] ) ? $result['findings'] : array();
		$dismissed = $this->get_dismissed_keys();

		return array_values(
			array_filter(
				$findings,
				fn( mixed $finding ): bool => is_array( $finding ) && in_array( $this->finding_key( $finding ), $dismissed, true )
			)
		);
	}

	private function format_scan_date( int $timestamp ): string {
		$time = wp_date( 'G\hi', $timestamp );
		$day  = wp_date( 'Y-m-d', $timestamp );

		if ( wp_date( 'Y-m-d' ) === $day ) {
			/* translators: %s: time. */
			return sprintf( __( 'aujourd\'hui à %s', 'conforme-fr' ), $time );
		}

		if ( wp_date( 'Y-m-d', time() - DAY_IN_SECONDS ) === $day ) {
			/* translators: %s: time. */
			return sprintf( __( 'hier à %s', 'conforme-fr' ), $time );
		}

		/* translators: %s: date and time. */
		return sprintf( __( 'le %s', 'conforme-fr' ), Formatting::timestamp( $timestamp ) );
	}

	/**
	 * Remembers the last action for an hour, so that it can be undone.
	 *
	 * @param array<string, mixed> $undo Type, finding key, product name and previous state.
	 */
	private function store_undo( array $undo ): void {
		set_transient( self::UNDO_TRANSIENT . get_current_user_id(), $undo, HOUR_IN_SECONDS );
	}

	/**
	 * @return array<string, mixed> Empty when there is nothing to undo.
	 */
	private function get_undo(): array {
		$undo = get_transient( self::UNDO_TRANSIENT . get_current_user_id() );

		return is_array( $undo ) && isset( $undo['type'], $undo['name'], $undo['key'] ) ? $undo : array();
	}

	/**
	 * Takes back the last correction or dismissal. A product changed since
	 * then is left as it is.
	 */
	public function handle_undo(): void {
		$this->assert_admin_action( self::UNDO_ACTION );

		$undo = $this->get_undo();
		delete_transient( self::UNDO_TRANSIENT . get_current_user_id() );

		if ( array() === $undo ) {
			$this->redirect( 'undo_expired' );
		}

		if ( 'dismiss' === $undo['type'] ) {
			update_option( self::DISMISSED_OPTION, array_values( array_diff( $this->get_dismissed_keys(), array( (string) $undo['key'] ) ) ), false );
			$this->redirect( 'restored' );
		}

		$product_id = absint( strtok( (string) $undo['key'], ':' ) );
		$product    = function_exists( 'wc_get_product' ) ? wc_get_product( $product_id ) : null;

		if ( ! is_object( $product ) || ! current_user_can( 'edit_post', $product_id ) ) {
			$this->redirect( 'fix_failed' );
		}

		if ( $product->get_default_attributes( 'edit' ) != ( $undo['applied'] ?? null ) ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseNotEqual -- Same pairs, in any order.
			$this->redirect( 'undo_changed' );
		}

		$product->set_default_attributes( (array) ( $undo['previous'] ?? array() ) );
		$product->save();
		$this->run_scan();
		$this->redirect( 'undone' );
	}

	/**
	 * Builds the composite key used to persist a dismissal.
	 *
	 * @param array<string, mixed> $finding Finding data.
	 */
	private function finding_key( array $finding ): string {
		return absint( $finding['product_id'] ?? 0 ) . ':' . absint( $finding['default_variation_id'] ?? 0 );
	}

	/**
	 * @return string[]
	 */
	private function get_dismissed_keys(): array {
		$keys = get_option( self::DISMISSED_OPTION, array() );

		return is_array( $keys ) ? array_values( array_map( 'strval', $keys ) ) : array();
	}

	/**
	 * Drops dismissals that no longer match a current finding, so the
	 * dismissed list can't silently grow forever or keep suppressing an
	 * anomaly that has since changed shape (different default variation).
	 *
	 * @param array<int, array<string, mixed>> $findings Current scan findings.
	 */
	private function prune_dismissed( array $findings ): void {
		$valid = array();

		foreach ( $findings as $finding ) {
			if ( is_array( $finding ) ) {
				$valid[] = $this->finding_key( $finding );
			}
		}

		update_option( self::DISMISSED_OPTION, array_values( array_intersect( $this->get_dismissed_keys(), $valid ) ), false );
	}

	/**
	 * Whether the Precontractuel module is currently enabled in settings.
	 */
	private function is_module_enabled(): bool {
		$enabled = get_option( 'wccfr_enabled_modules', array( 'omnibus', 'precontractuel' ) );

		return in_array( 'precontractuel', is_array( $enabled ) ? $enabled : array(), true );
	}

	private function assert_admin_action( string $action ): void {
		if ( ! current_user_can( $this->capabilities->manage_plugin() ) ) {
			wp_die( esc_html__( 'Vous n\'avez pas les droits suffisants pour effectuer cette action.', 'conforme-fr' ) );
		}

		check_admin_referer( $action );
	}

	private function redirect( string $result ): void {
		$return = isset( $_POST['wccfr_return'] ) ? sanitize_key( wp_unslash( (string) $_POST['wccfr_return'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'              => 'dashboard' === $return ? 'wccfr' : self::PAGE_SLUG,
					'wccfr_scan_result' => sanitize_key( $result ),
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}
}
