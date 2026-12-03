<?php
/**
 * Admin dashboard page.
 *
 * @package WCCFR
 */

namespace WCCFR\Admin;

use WCCFR\Compliance\Compliance_Item;
use WCCFR\Compliance\Locked_Preview;
use WCCFR\Compliance\Score_Calculator;
use WCCFR\Licensing\License_Manager;
use WCCFR\Licensing\License_State;
use WCCFR\Modules\Precontractuel\Paid_Options_Admin;
use WCCFR\Support\Capabilities;
use WCCFR\Support\Formatting;
use WCCFR\Support\WooCommerce;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Legal reference shown on each obligation tile, and the estimated minutes
 * to resolve one item - both indicative, not a substitute for legal advice
 * (see the honest "limite" copy already used across the plugin's
 * marketing/help content).
 */
final class Dashboard_Page {
	private const MINUTES_PER_ITEM     = 1;
	private const MAX_FINDINGS         = 3;
	private const INTRO_ACTION         = 'wccfr_dismiss_dashboard_intro';
	private const INTRO_DISMISSED_META = 'wccfr_dashboard_intro_dismissed';

	/**
	 * @var array<string, string>
	 */
	private const LEGAL_REFERENCES = array(
		'omnibus'        => 'Code conso. art. L112-1-1',
		'precontractuel' => 'Code conso. art. L221-5',
		'agec'           => 'Loi AGEC n° 2020-105',
		'accessibilite'  => 'Directive (UE) 2019/882',
		'legal_pages'    => 'LCEN n° 2004-575, art. 1-1 et 19',
		'facturio'       => 'Ord. n° 2021-1190',
	);

	private Capabilities $capabilities;

	private WooCommerce $woocommerce;

	private License_Manager $license_manager;

	private Score_Calculator $score_calculator;

	private Paid_Options_Admin $paid_options;

	private Locked_Preview $locked_preview;

	public function __construct( Capabilities $capabilities, WooCommerce $woocommerce, License_Manager $license_manager, Score_Calculator $score_calculator, Paid_Options_Admin $paid_options, Locked_Preview $locked_preview ) {
		$this->capabilities     = $capabilities;
		$this->woocommerce      = $woocommerce;
		$this->license_manager  = $license_manager;
		$this->score_calculator = $score_calculator;
		$this->paid_options     = $paid_options;
		$this->locked_preview   = $locked_preview;
	}

	/**
	 * Registers hooks.
	 */
	public function register(): void {
		add_action( 'admin_post_' . self::INTRO_ACTION, array( $this, 'handle_dismiss_intro' ) );
	}

	/**
	 * Hides the introduction for the current user.
	 */
	public function handle_dismiss_intro(): void {
		if ( ! current_user_can( $this->capabilities->manage_plugin() ) ) {
			wp_die( esc_html__( 'Vous n\'avez pas les droits suffisants pour effectuer cette action.', 'conforme-fr' ) );
		}

		check_admin_referer( self::INTRO_ACTION );
		update_user_meta( get_current_user_id(), self::INTRO_DISMISSED_META, 1 );
		wp_safe_redirect( admin_url( 'admin.php?page=wccfr' ) );
		exit;
	}

	/**
	 * Renders the dashboard.
	 */
	public function render(): void {
		if ( ! current_user_can( $this->capabilities->manage_plugin() ) ) {
			wp_die( esc_html__( 'Vous n\'avez pas les droits suffisants pour accéder à cette page.', 'conforme-fr' ) );
		}

		$this->paid_options->refresh_outdated_result();

		$license_state = $this->license_manager->get_state();
		$items         = $this->score_calculator->get_items();
		$obligations   = $this->score_calculator->get_obligation_items( $items );
		$todo_items    = $this->get_todo_items( $items );
		$locked_count  = $this->count_by_state( $obligations, 'locked' );
		$findings      = $this->paid_options->get_active_findings();
		$todo_count    = $this->count_todo_rows( $todo_items, $findings );
		?>
		<div class="wrap wccfr-admin wccfr-ui wccfr-ui-dashboard">
			<?php Page_Header::render( __( 'Conformité FR', 'conforme-fr' ), '', $license_state ); ?>
			<?php $this->paid_options->render_notice(); ?>
			<?php $this->render_intro(); ?>
			<?php $this->render_hero( $this->score_calculator->get_score( $items ), $obligations, $todo_items, $todo_count, $license_state ); ?>
			<?php $this->render_todo( $todo_items, $findings, $todo_count ); ?>
			<?php $this->render_obligations( $obligations, $locked_count ); ?>

			<?php if ( $locked_count > 0 ) : ?>
				<?php $this->render_upsell(); ?>
			<?php endif; ?>

			<?php $this->render_footer(); ?>
		</div>
		<?php
	}

	private function render_intro(): void {
		if ( get_user_meta( get_current_user_id(), self::INTRO_DISMISSED_META, true ) ) {
			return;
		}
		?>
		<section class="wccfr-ui-card wccfr-ui-intro" aria-label="<?php esc_attr_e( 'Prise en main', 'conforme-fr' ); ?>">
			<div class="wccfr-ui-intro__lead">
				<strong><?php esc_html_e( 'Bienvenue — comment lire cette page', 'conforme-fr' ); ?></strong>
				<span><?php esc_html_e( 'Trois repères pour démarrer en 1 minute.', 'conforme-fr' ); ?></span>
			</div>
			<ol class="wccfr-ui-intro__steps">
				<li><strong><?php esc_html_e( '1. Le score', 'conforme-fr' ); ?></strong><?php esc_html_e( 'Un indicateur sur les obligations suivies, pas une certification.', 'conforme-fr' ); ?></li>
				<li><strong><?php esc_html_e( '2. À corriger', 'conforme-fr' ); ?></strong><?php esc_html_e( 'Ce qui demande une action, avec la correction proposée.', 'conforme-fr' ); ?></li>
				<li><strong><?php esc_html_e( '3. Les obligations', 'conforme-fr' ); ?></strong><?php esc_html_e( 'Le détail par loi, avec une référence indicative.', 'conforme-fr' ); ?></li>
			</ol>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::INTRO_ACTION ); ?>">
				<?php wp_nonce_field( self::INTRO_ACTION ); ?>
				<button type="submit" class="wccfr-ui-btn wccfr-ui-btn--outline"><?php esc_html_e( 'J\'ai compris', 'conforme-fr' ); ?></button>
			</form>
		</section>
		<?php
	}

	/**
	 * @param int               $score         Score on the followed obligations.
	 * @param Compliance_Item[] $obligations   The six obligations.
	 * @param Compliance_Item[] $todo_items    Items needing an action.
	 * @param int               $todo_count    Points listed under "À corriger".
	 * @param License_State     $license_state Current license.
	 */
	private function render_hero( int $score, array $obligations, array $todo_items, int $todo_count, License_State $license_state ): void {
		$ok     = $this->count_by_state( $obligations, 'ok' );
		$todo   = $this->count_by_state( $obligations, 'warning' );
		$locked = $this->count_by_state( $obligations, 'locked' );
		$total  = count( $obligations );
		?>
		<section class="wccfr-ui-hero" aria-label="<?php esc_attr_e( 'État de conformité', 'conforme-fr' ); ?>">
			<div class="wccfr-ui-hero__body">
				<div class="wccfr-ui-hero__score"><strong><?php echo esc_html( (string) $score ); ?></strong><span>/100</span></div>
				<div class="wccfr-ui-hero__summary">
					<p class="wccfr-ui-hero__kicker">
						<?php
						echo esc_html(
							$locked > 0
								/* translators: 1: followed obligations, 2: total obligations. */
								? sprintf( __( 'Score sur %1$d obligations suivies, sur %2$d', 'conforme-fr' ), $total - $locked, $total )
								/* translators: %d: total obligations. */
								: sprintf( __( 'Score sur les %d obligations', 'conforme-fr' ), $total )
						);
						?>
					</p>
					<h2><?php echo esc_html( $this->get_headline( $todo_items ) ); ?><br><?php echo esc_html( $this->get_subheadline( $todo_count, $locked ) ); ?></h2>
					<ul class="wccfr-ui-hero__legend">
						<li><span class="wccfr-ui-dot is-ok" aria-hidden="true"></span><?php echo esc_html( sprintf( /* translators: %d: count. */ _n( '%d en place', '%d en place', $ok, 'conforme-fr' ), $ok ) ); ?></li>
						<li><span class="wccfr-ui-dot is-warning" aria-hidden="true"></span><?php echo esc_html( sprintf( /* translators: %d: count. */ __( '%d à corriger', 'conforme-fr' ), $todo ) ); ?></li>
						<?php if ( $locked > 0 ) : ?>
							<li><span class="wccfr-ui-dot is-locked" aria-hidden="true"></span><?php echo esc_html( sprintf( /* translators: %d: count. */ _n( '%d disponible avec une licence', '%d disponibles avec une licence', $locked, 'conforme-fr' ), $locked ) ); ?></li>
						<?php endif; ?>
					</ul>
				</div>
				<?php $this->render_hero_aside( $license_state, $total, $locked ); ?>
			</div>

			<ul class="wccfr-ui-segments" aria-label="<?php esc_attr_e( 'Statut des obligations', 'conforme-fr' ); ?>">
				<?php foreach ( $obligations as $item ) : ?>
					<?php $state = $this->get_state( $item ); ?>
					<li class="<?php echo esc_attr( 'wccfr-ui-segment is-' . $state ); ?>">
						<span class="wccfr-ui-segment__bar" aria-hidden="true"></span>
						<span class="wccfr-ui-segment__label">
							<?php
							if ( 'locked' === $state ) {
								$this->render_lock_icon();
							}

							echo esc_html( $this->get_short_label( $item ) );
							?>
							<span class="screen-reader-text"><?php echo esc_html( ' : ' . $this->get_state_label( $item ) ); ?></span>
						</span>
					</li>
				<?php endforeach; ?>
			</ul>

			<div class="wccfr-ui-hero__actions">
				<?php if ( $todo_count > 0 ) : ?>
					<a class="wccfr-ui-btn wccfr-ui-btn--light" href="#wccfr-a-corriger">
						<?php echo esc_html( _n( 'Corriger le point en attente', 'Corriger les points en attente', $todo_count, 'conforme-fr' ) ); ?>
						<span class="wccfr-ui-count"><?php echo esc_html( (string) $todo_count ); ?></span>
					</a>
				<?php endif; ?>
				<?php if ( $locked > 0 ) : ?>
					<a class="wccfr-ui-btn wccfr-ui-btn--ghost" href="#wccfr-pro"><?php echo esc_html( sprintf( /* translators: %d: count. */ _n( 'Suivre %d autre obligation', 'Suivre les %d autres obligations', $locked, 'conforme-fr' ), $locked ) ); ?></a>
				<?php endif; ?>
				<span class="wccfr-ui-hero__live"><span class="wccfr-ui-dot is-ok" aria-hidden="true"></span><?php esc_html_e( 'Calculé à chaque chargement', 'conforme-fr' ); ?></span>
			</div>
		</section>
		<?php
	}

	private function render_hero_aside( License_State $license_state, int $total, int $locked ): void {
		if ( $locked > 0 && ! $license_state->can_use_pro() ) {
			?>
			<div class="wccfr-ui-hero__aside">
				<span><?php esc_html_e( 'Avec une licence', 'conforme-fr' ); ?></span>
				<strong><?php echo esc_html( sprintf( /* translators: %d: count. */ __( '%d obligations suivies', 'conforme-fr' ), $total ) ); ?></strong>
				<span><?php esc_html_e( 'Les modules Pro et Facturation complètent les modules gratuits.', 'conforme-fr' ); ?></span>
			</div>
			<?php
			return;
		}

		if ( ! $license_state->can_use_pro() ) {
			return;
		}

		$expires = $license_state->get_expires_at();
		?>
		<div class="wccfr-ui-hero__aside">
			<span><?php esc_html_e( 'Votre licence', 'conforme-fr' ); ?></span>
			<strong><?php echo esc_html( Formatting::plan_label( $license_state->get_plan() ) ); ?></strong>
			<span>
				<?php
				echo esc_html(
					'' !== $expires
						/* translators: %s: date. */
						? sprintf( __( 'Jusqu\'au %s.', 'conforme-fr' ), Formatting::date_only( $expires ) )
						: $license_state->get_status_label()
				);
				?>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=wccfr-settings#wccfr-license' ) ); ?>"><?php esc_html_e( 'Gérer', 'conforme-fr' ); ?></a>
			</span>
		</div>
		<?php
	}

	/**
	 * @param Compliance_Item[]                $todo_items Items needing an action.
	 * @param array<int, array<string, mixed>> $findings   Products with a misleading preselection.
	 * @param int                              $todo_count Points to fix.
	 */
	private function render_todo( array $todo_items, array $findings, int $todo_count ): void {
		?>
		<section id="wccfr-a-corriger" class="wccfr-ui-section" aria-labelledby="wccfr-a-corriger-title">
			<div class="wccfr-ui-section__head">
				<h2 id="wccfr-a-corriger-title"><?php esc_html_e( 'À corriger', 'conforme-fr' ); ?></h2>
				<?php if ( $todo_count > 0 ) : ?>
					<span><?php echo esc_html( sprintf( /* translators: %d: minutes. */ __( 'Environ %d min', 'conforme-fr' ), $todo_count * self::MINUTES_PER_ITEM ) ); ?></span>
				<?php endif; ?>
			</div>

			<?php if ( array() === $todo_items ) : ?>
				<div class="wccfr-ui-card wccfr-ui-todo is-empty">
					<strong><?php esc_html_e( 'Rien à corriger pour le moment.', 'conforme-fr' ); ?></strong>
					<span><?php esc_html_e( 'Les obligations suivies ne signalent aucun point.', 'conforme-fr' ); ?></span>
				</div>
			<?php endif; ?>

			<?php
			foreach ( $todo_items as $item ) {
				if ( $this->is_split_by_product( $item, $findings ) ) {
					foreach ( array_slice( $findings, 0, self::MAX_FINDINGS ) as $finding ) {
						$this->render_finding( $finding );
					}

					if ( count( $findings ) > self::MAX_FINDINGS ) {
						$others = count( $findings ) - self::MAX_FINDINGS;
						printf(
							'<a class="wccfr-ui-more" href="%1$s">%2$s</a>',
							esc_url( admin_url( 'admin.php?page=wccfr-precontractuel' ) ),
							/* translators: %d: count. */
							esc_html( sprintf( _n( 'Voir %d autre produit →', 'Voir les %d autres produits →', $others, 'conforme-fr' ), $others ) )
						);
					}

					continue;
				}

				$this->render_todo_item( $item );
			}
			?>
		</section>
		<?php
	}

	private function render_todo_item( Compliance_Item $item ): void {
		?>
		<article class="wccfr-ui-card wccfr-ui-todo">
			<?php $this->render_warning_icon(); ?>
			<div class="wccfr-ui-todo__text">
				<span class="wccfr-ui-todo__source"><?php echo esc_html( $this->get_source( $item->get_title(), $item->get_module_id() ) ); ?></span>
				<h3><?php echo esc_html( $item->get_summary() ); ?></h3>
				<?php if ( '' !== $item->get_details() ) : ?>
					<p><?php echo esc_html( $item->get_details() ); ?></p>
				<?php endif; ?>
			</div>
			<?php if ( '' !== $item->get_action_url() && '' !== $item->get_action_label() ) : ?>
				<div class="wccfr-ui-todo__actions">
					<a class="wccfr-ui-btn wccfr-ui-btn--dark" href="<?php echo esc_url( $item->get_action_url() ); ?>"><?php echo esc_html( $item->get_action_label() ); ?></a>
				</div>
			<?php endif; ?>
		</article>
		<?php
	}

	/**
	 * One product whose preselected variation costs more than the price shown
	 * in the shop's lists.
	 *
	 * @param array<string, mixed> $finding Scanner finding.
	 */
	private function render_finding( array $finding ): void {
		$fix = $this->paid_options->get_fix_description( $finding );
		$url = esc_url_raw( (string) ( $finding['product_permalink'] ?? '' ) );
		?>
		<article class="wccfr-ui-card wccfr-ui-todo">
			<?php $this->render_warning_icon(); ?>
			<div class="wccfr-ui-todo__text">
				<span class="wccfr-ui-todo__source"><?php echo esc_html( $this->get_source( __( 'Infos avant achat', 'conforme-fr' ), 'precontractuel' ) ); ?></span>
				<h3><?php echo esc_html( $this->paid_options->get_finding_summary( $finding ) ); ?></h3>
				<p>
					<?php esc_html_e( 'Vos listes affichent le prix le plus bas, mais le client arrive sur une option plus chère.', 'conforme-fr' ); ?>
					<?php echo esc_html( $fix ); ?>
				</p>
			</div>
			<div class="wccfr-ui-todo__actions">
				<?php if ( '' !== $fix ) : ?>
					<?php $this->paid_options->render_action_form( $finding, Paid_Options_Admin::FIX_ACTION, __( 'Corriger automatiquement', 'conforme-fr' ), 'wccfr-ui-btn wccfr-ui-btn--dark' ); ?>
				<?php endif; ?>
				<?php if ( '' !== $url ) : ?>
					<a class="wccfr-ui-btn wccfr-ui-btn--outline" href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Voir le produit', 'conforme-fr' ); ?></a>
				<?php endif; ?>
				<?php $this->paid_options->render_action_form( $finding, Paid_Options_Admin::DISMISS_ACTION, __( 'Ignorer', 'conforme-fr' ), 'wccfr-ui-btn wccfr-ui-btn--text' ); ?>
			</div>
		</article>
		<?php
	}

	/**
	 * @param Compliance_Item[] $obligations  The six obligations.
	 * @param int               $locked_count How many are not followed.
	 */
	private function render_obligations( array $obligations, int $locked_count ): void {
		$total    = count( $obligations );
		$followed = $total - $locked_count;
		?>
		<section class="wccfr-ui-section" aria-labelledby="wccfr-obligations-title">
			<div class="wccfr-ui-section__head">
				<h2 id="wccfr-obligations-title"><?php echo esc_html( sprintf( /* translators: %d: count. */ __( 'Vos %d obligations', 'conforme-fr' ), $total ) ); ?></h2>
				<span>
					<?php
					/* translators: %d: count. */
					echo esc_html( sprintf( _n( '%d suivie', '%d suivies', $followed, 'conforme-fr' ), $followed ) );

					if ( $locked_count > 0 ) {
						/* translators: %d: count. */
						echo esc_html( ' · ' . sprintf( _n( '%d en aperçu', '%d en aperçu', $locked_count, 'conforme-fr' ), $locked_count ) );
					}
					?>
				</span>
			</div>
			<div class="wccfr-ui-grid">
				<?php
				foreach ( $obligations as $item ) {
					$this->render_obligation( $item );
				}
				?>
			</div>
		</section>
		<?php
	}

	private function render_obligation( Compliance_Item $item ): void {
		$state     = $this->get_state( $item );
		$reference = self::LEGAL_REFERENCES[ $item->get_module_id() ] ?? '';
		?>
		<article class="<?php echo esc_attr( 'wccfr-ui-card wccfr-ui-obligation is-' . $state ); ?>">
			<div class="wccfr-ui-obligation__head">
				<h3><?php echo esc_html( $item->get_title() ); ?></h3>
				<span class="<?php echo esc_attr( 'wccfr-ui-tag wccfr-ui-tag--' . $state ); ?>">
					<?php
					if ( 'locked' === $state ) {
						$this->render_lock_icon();
					}

					echo esc_html( $this->get_state_label( $item ) );
					?>
				</span>
			</div>

			<?php if ( 'locked' === $state ) : ?>
				<?php $preview = $this->locked_preview->get( $item->get_module_id() ); ?>
				<div class="wccfr-ui-preview">
					<span><?php esc_html_e( 'Aperçu', 'conforme-fr' ); ?></span>
					<strong><?php echo esc_html( $preview['finding'] ); ?></strong>
					<p><?php echo esc_html( $preview['fix'] ); ?></p>
				</div>
			<?php else : ?>
				<p class="wccfr-ui-obligation__text"><?php echo esc_html( 'ok' === $state && '' !== $item->get_details() ? $item->get_details() : $item->get_summary() ); ?></p>
			<?php endif; ?>

			<div class="wccfr-ui-obligation__foot">
				<span><?php echo esc_html( $reference ); ?></span>
				<?php if ( 'locked' === $state ) : ?>
					<a class="is-pro" href="#wccfr-pro"><?php esc_html_e( 'Débloquer →', 'conforme-fr' ); ?></a>
				<?php elseif ( '' !== $item->get_action_url() && '' !== $item->get_action_label() ) : ?>
					<a href="<?php echo esc_url( $item->get_action_url() ); ?>"><?php echo esc_html( $item->get_action_label() . ' →' ); ?></a>
				<?php endif; ?>
			</div>
		</article>
		<?php
	}

	private function render_upsell(): void {
		?>
		<section id="wccfr-pro" class="wccfr-ui-upsell" aria-labelledby="wccfr-pro-title">
			<div class="wccfr-ui-upsell__text">
				<p class="wccfr-ui-hero__kicker"><?php esc_html_e( 'Licences Conforme WP', 'conforme-fr' ); ?></p>
				<h2 id="wccfr-pro-title"><?php esc_html_e( 'Suivez les six obligations depuis le même écran.', 'conforme-fr' ); ?></h2>
				<ul>
					<li><?php esc_html_e( 'Pro : AGEC, accessibilité et pages légales', 'conforme-fr' ); ?></li>
					<li><?php esc_html_e( 'Facturation : factures Factur-X et numérotation', 'conforme-fr' ); ?></li>
					<li><?php esc_html_e( 'Tout inclus : Pro et Facturation', 'conforme-fr' ); ?></li>
					<li><?php esc_html_e( 'Mises à jour et support en français', 'conforme-fr' ); ?></li>
				</ul>
			</div>
			<div class="wccfr-ui-upsell__offer">
				<p><?php esc_html_e( 'À partir de', 'conforme-fr' ); ?> <strong>59 €</strong> <?php esc_html_e( 'HT / an', 'conforme-fr' ); ?></p>
				<span><?php esc_html_e( 'Abonnement annuel, résiliable à tout moment avant l\'échéance.', 'conforme-fr' ); ?></span>
				<a class="wccfr-ui-btn wccfr-ui-btn--pro" href="<?php echo esc_url( WCCFR_PRICING_URL ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Comparer les offres', 'conforme-fr' ); ?></a>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=wccfr-settings#wccfr-license' ) ); ?>"><?php esc_html_e( 'J\'ai déjà une clé', 'conforme-fr' ); ?></a>
			</div>
		</section>
		<?php
	}

	private function render_footer(): void {
		$version = $this->woocommerce->get_version();
		?>
		<footer class="wccfr-ui-footer">
			<span><?php echo esc_html( 'WooCommerce ' . ( '' !== $version ? $version : $this->woocommerce->get_status_label() ) ); ?></span>
			<span><?php echo esc_html( sprintf( /* translators: %s: version. */ __( 'Conformité FR %s', 'conforme-fr' ), WCCFR_VERSION ) ); ?></span>
			<span class="wccfr-ui-header__spacer"></span>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=wccfr-help' ) ); ?>"><?php esc_html_e( 'Shortcodes', 'conforme-fr' ); ?></a>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=wccfr-help' ) ); ?>"><?php esc_html_e( 'Aide et support', 'conforme-fr' ); ?></a>
		</footer>
		<?php
	}

	private function render_lock_icon(): void {
		echo '<svg aria-hidden="true" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round"><rect x="5" y="11" width="14" height="10" rx="2"></rect><path d="M8 11V7a4 4 0 0 1 8 0v4"></path></svg>';
	}

	private function render_warning_icon(): void {
		echo '<span class="wccfr-ui-todo__icon" aria-hidden="true"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 9v4M12 17h.01"></path><path d="M10.3 3.9L2 18a2 2 0 0 0 1.7 3h16.6a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z"></path></svg></span>';
	}

	private function get_source( string $title, string $module_id ): string {
		$reference = self::LEGAL_REFERENCES[ $module_id ] ?? '';

		return '' !== $reference ? $title . ' · ' . $reference : $title;
	}

	/**
	 * Items needing an action, most urgent first. A locked one is not: it is
	 * already visible in the obligations grid.
	 *
	 * @param Compliance_Item[] $items All items.
	 *
	 * @return Compliance_Item[]
	 */
	private function get_todo_items( array $items ): array {
		$todo = array_values(
			array_filter( $items, fn( Compliance_Item $item ): bool => 'warning' === $this->get_state( $item ) )
		);

		usort(
			$todo,
			static fn( Compliance_Item $a, Compliance_Item $b ): int => ( Compliance_Item::STATUS_ACTION === $b->get_status() ) <=> ( Compliance_Item::STATUS_ACTION === $a->get_status() )
		);

		return $todo;
	}

	/**
	 * The products found by the scan are listed one by one, instead of the
	 * item that sums them up.
	 *
	 * @param array<int, array<string, mixed>> $findings Active findings.
	 */
	private function is_split_by_product( Compliance_Item $item, array $findings ): bool {
		return 'precontractuel' === $item->get_module_id() && Compliance_Item::STATUS_WARNING === $item->get_status() && array() !== $findings;
	}

	/**
	 * @param Compliance_Item[]                $todo_items Items needing an action.
	 * @param array<int, array<string, mixed>> $findings   Active findings.
	 */
	private function count_todo_rows( array $todo_items, array $findings ): int {
		$count = 0;

		foreach ( $todo_items as $item ) {
			$count += $this->is_split_by_product( $item, $findings ) ? count( $findings ) : 1;
		}

		return $count;
	}

	/**
	 * @param Compliance_Item[] $items Items to count among.
	 * @param string            $state Visual state.
	 */
	private function count_by_state( array $items, string $state ): int {
		return count( array_filter( $items, fn( Compliance_Item $item ): bool => $state === $this->get_state( $item ) ) );
	}

	/**
	 * @param Compliance_Item[] $todo_items Items needing an action.
	 */
	private function get_headline( array $todo_items ): string {
		foreach ( $todo_items as $item ) {
			if ( Compliance_Item::STATUS_ACTION === $item->get_status() ) {
				return __( 'Une action est nécessaire.', 'conforme-fr' );
			}
		}

		return __( 'Vos bases sont en place.', 'conforme-fr' );
	}

	private function get_subheadline( int $todo, int $locked ): string {
		$parts = array(
			0 === $todo
				? __( 'Aucun point à corriger', 'conforme-fr' )
				/* translators: %d: count. */
				: sprintf( _n( '%d point à corriger', '%d points à corriger', $todo, 'conforme-fr' ), $todo ),
		);

		if ( $locked > 0 ) {
			/* translators: %d: count. */
			$parts[] = sprintf( _n( '%d obligation non suivie', '%d obligations non suivies', $locked, 'conforme-fr' ), $locked );
		}

		return implode( ', ', $parts ) . '.';
	}

	private function get_state( Compliance_Item $item ): string {
		return match ( $item->get_status() ) {
			Compliance_Item::STATUS_OK => 'ok',
			Compliance_Item::STATUS_LOCKED => 'locked',
			default => 'warning',
		};
	}

	/**
	 * "En place", not "Conforme": the checks cover part of each obligation.
	 */
	private function get_state_label( Compliance_Item $item ): string {
		return match ( $this->get_state( $item ) ) {
			'ok' => __( 'En place', 'conforme-fr' ),
			'locked' => 'facturio' === $item->get_module_id() ? __( 'Facturation', 'conforme-fr' ) : __( 'Pro', 'conforme-fr' ),
			default => __( 'À corriger', 'conforme-fr' ),
		};
	}

	/**
	 * Full module titles don't fit under six thin segments.
	 */
	private function get_short_label( Compliance_Item $item ): string {
		$labels = array(
			'omnibus'        => __( 'Omnibus', 'conforme-fr' ),
			'precontractuel' => __( 'Infos achat', 'conforme-fr' ),
			'agec'           => __( 'AGEC', 'conforme-fr' ),
			'accessibilite'  => __( 'Accessibilité', 'conforme-fr' ),
			'legal_pages'    => __( 'Pages légales', 'conforme-fr' ),
			'facturio'       => __( 'Facturation', 'conforme-fr' ),
		);

		return $labels[ $item->get_module_id() ] ?? $item->get_title();
	}
}
