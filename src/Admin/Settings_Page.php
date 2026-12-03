<?php
/**
 * Settings page.
 *
 * @package WCCFR
 */

namespace WCCFR\Admin;

use WCCFR\Licensing\License_Manager;
use WCCFR\Licensing\License_State;
use WCCFR\Module_Loader;
use WCCFR\Support\Capabilities;
use WCCFR\Support\Formatting;
use WCCFR\Support\Product_Page_Positions;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Settings_Page {
	/**
	 * Modules the free plugin registers itself - anything else in
	 * Module_Loader::all() was added by a companion plugin via the
	 * 'wccfr_modules' filter, so it gets the "Pro" badge instead of
	 * "Inclus".
	 *
	 * @var string[]
	 */
	private const FREE_MODULE_IDS = array( 'omnibus', 'precontractuel' );

	private Capabilities $capabilities;

	private License_Manager $license_manager;

	private Module_Loader $module_loader;

	public function __construct( Capabilities $capabilities, License_Manager $license_manager, Module_Loader $module_loader ) {
		$this->capabilities     = $capabilities;
		$this->license_manager = $license_manager;
		$this->module_loader   = $module_loader;
	}

	/**
	 * Registers settings.
	 */
	public function register_settings(): void {
		register_setting(
			'wccfr_settings',
			'wccfr_settings',
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize_settings' ),
				'default'           => array(),
			)
		);

		register_setting(
			'wccfr_settings',
			'wccfr_enabled_modules',
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize_modules' ),
				'default'           => array( 'omnibus', 'precontractuel' ),
			)
		);
	}

	/**
	 * Sanitizes plugin settings.
	 *
	 * @param mixed $value Raw option value.
	 *
	 * @return array<string, mixed>
	 */
	public function sanitize_settings( mixed $value ): array {
		$value = is_array( $value ) ? $value : array();

		$current      = get_option( 'wccfr_settings', array() );
		$current      = is_array( $current ) ? $current : array();
		$api_base_url = isset( $value['api_base_url'] ) ? esc_url_raw( (string) $value['api_base_url'] ) : WCCFR_API_BASE_URL;
		$omnibus_position = Product_Page_Positions::sanitize(
			$value['omnibus_product_position'] ?? ( $current['omnibus_product_position'] ?? Product_Page_Positions::DEFAULT_OMNIBUS ),
			Product_Page_Positions::DEFAULT_OMNIBUS
		);
		$retractation_position = Product_Page_Positions::sanitize(
			$value['retractation_product_position'] ?? ( $current['retractation_product_position'] ?? Product_Page_Positions::DEFAULT_RETRACTATION ),
			Product_Page_Positions::DEFAULT_RETRACTATION
		);
		$review_position = Product_Page_Positions::sanitize(
			$value['review_verification_product_position'] ?? ( $current['review_verification_product_position'] ?? Product_Page_Positions::DEFAULT_REVIEW ),
			Product_Page_Positions::DEFAULT_REVIEW
		);
		$agec_position = Product_Page_Positions::sanitize(
			$value['agec_product_position'] ?? ( $current['agec_product_position'] ?? Product_Page_Positions::DEFAULT_AGEC ),
			Product_Page_Positions::DEFAULT_AGEC
		);

		return array(
			'api_base_url'                         => untrailingslashit( $api_base_url ?: WCCFR_API_BASE_URL ),
			'license_key'                          => isset( $value['license_key'] ) ? sanitize_text_field( (string) $value['license_key'] ) : sanitize_text_field( (string) ( $current['license_key'] ?? '' ) ),
			'delete_data_on_uninstall'             => ! empty( $value['delete_data_on_uninstall'] ) ? 1 : 0,
			// Added after the others: absent must keep the current choice, since
			// this also runs when the license code updates the option.
			'display_omnibus_product'              => ! empty( $value['display_omnibus_product'] ?? $current['display_omnibus_product'] ?? 1 ) ? 1 : 0,
			'omnibus_product_position'             => $omnibus_position,
			'display_retractation_product'         => ! empty( $value['display_retractation_product'] ) ? 1 : 0,
			'retractation_product_position'        => $retractation_position,
			'display_retractation_checkout'        => ! empty( $value['display_retractation_checkout'] ) ? 1 : 0,
			'display_review_verification_product'  => ! empty( $value['display_review_verification_product'] ) ? 1 : 0,
			'review_verification_product_position' => $review_position,
			'review_verification_method'           => isset( $value['review_verification_method'] ) ? sanitize_textarea_field( (string) $value['review_verification_method'] ) : $this->get_default_review_verification_method(),
			'display_agec_product'                 => ! empty( $value['display_agec_product'] ) ? 1 : 0,
			'agec_product_position'                => $agec_position,
		);
	}

	/**
	 * Sanitizes enabled modules.
	 *
	 * @param mixed $value Raw option value.
	 *
	 * @return string[]
	 */
	public function sanitize_modules( mixed $value ): array {
		if ( ! is_array( $value ) ) {
			return array();
		}

		// A companion plugin deactivated for a while keeps its modules enabled.
		$available = array_merge( array_keys( $this->module_loader->all() ), array_keys( $this->get_known_modules() ) );
		$enabled   = array();

		foreach ( $value as $module_id ) {
			$module_id = sanitize_key( (string) $module_id );

			if ( in_array( $module_id, $available, true ) ) {
				$enabled[] = $module_id;
			}
		}

		return array_values( array_unique( $enabled ) );
	}

	/**
	 * Renders the settings page.
	 */
	public function render(): void {
		if ( ! current_user_can( $this->capabilities->manage_plugin() ) ) {
			wp_die( esc_html__( 'Vous n\'avez pas les droits suffisants pour accéder à cette page.', 'conforme-fr' ) );
		}

		$settings      = get_option( 'wccfr_settings', array() );
		$settings      = is_array( $settings ) ? $settings : array();
		$license_state = $this->license_manager->get_state();
		$modules       = $this->get_module_rows( $license_state );
		$enabled_count = count( array_filter( $modules, static fn( array $module ): bool => $module['enabled'] && $module['available'] ) );
		$has_license   = $license_state->can_use_pro();
		?>
		<div class="wrap wccfr-admin wccfr-ui wccfr-ui-settings">
			<?php Page_Header::render( __( 'Réglages', 'conforme-fr' ), __( 'Les valeurs par défaut conviennent à la plupart des boutiques.', 'conforme-fr' ), $license_state ); ?>
			<?php $this->render_license_notice(); ?>
			<?php settings_errors(); ?>

			<div class="wccfr-ui-layout">
				<nav class="wccfr-ui-nav" aria-label="<?php esc_attr_e( 'Sections des réglages', 'conforme-fr' ); ?>" data-wccfr-nav>
					<a href="#wccfr-license" class="is-active"><?php esc_html_e( 'Licence', 'conforme-fr' ); ?> <span class="<?php echo esc_attr( 'wccfr-ui-dot ' . ( $has_license ? 'is-ok' : 'is-off' ) ); ?>" aria-hidden="true"></span></a>
					<a href="#wccfr-modules"><?php esc_html_e( 'Modules', 'conforme-fr' ); ?> <span data-wccfr-module-count><?php echo esc_html( $enabled_count . '/' . count( $modules ) ); ?></span></a>
					<a href="#wccfr-mentions"><?php esc_html_e( 'Mentions boutique', 'conforme-fr' ); ?></a>
					<a href="#wccfr-system"><?php esc_html_e( 'Avancé', 'conforme-fr' ); ?></a>
					<a href="#wccfr-danger" class="is-danger"><?php esc_html_e( 'Zone sensible', 'conforme-fr' ); ?></a>
				</nav>

				<div class="wccfr-ui-main" data-wccfr-sections>
					<?php $this->render_license_section( $settings, $license_state ); ?>

					<form id="wccfr-settings-form" method="post" action="options.php" data-wccfr-dirty-form>
						<?php settings_fields( 'wccfr_settings' ); ?>
						<?php $this->render_modules_section( $modules ); ?>
						<?php $this->render_mentions_section( $settings ); ?>
						<?php $this->render_system_section( $settings, $license_state ); ?>
						<?php $this->render_danger_section( $settings ); ?>

						<div class="wccfr-ui-savebar">
							<span class="wccfr-ui-savebar__state" role="status">
								<span class="is-dirty" hidden><span class="wccfr-ui-dot is-warning" aria-hidden="true"></span><?php esc_html_e( 'Modifications non enregistrées', 'conforme-fr' ); ?></span>
								<span class="is-clean"><?php esc_html_e( '✓ Tout est enregistré', 'conforme-fr' ); ?></span>
							</span>
							<button type="reset" class="wccfr-ui-btn wccfr-ui-btn--text"><?php esc_html_e( 'Annuler', 'conforme-fr' ); ?></button>
							<button type="submit" class="wccfr-ui-btn wccfr-ui-btn--dark"><?php esc_html_e( 'Enregistrer', 'conforme-fr' ); ?></button>
						</div>
					</form>

					<?php // Submitted by buttons of the "Avancé" section: a form cannot hold another one. ?>
					<form id="wccfr-validate-license" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="wccfr_validate_license">
						<?php wp_nonce_field( 'wccfr_validate_license' ); ?>
					</form>
					<form id="wccfr-deactivate-license" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="wccfr_deactivate_license">
						<?php wp_nonce_field( 'wccfr_deactivate_license' ); ?>
					</form>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * @param array<string, mixed> $settings      Plugin settings.
	 * @param License_State        $license_state Current license.
	 */
	private function render_license_section( array $settings, License_State $license_state ): void {
		$has_key      = '' !== $this->license_manager->get_license_key();
		$is_connected = $license_state->can_use_pro();
		$expires_at   = $license_state->get_expires_at();
		$max          = $license_state->get_max_activations();
		$features     = $this->get_feature_labels( $license_state->get_features() );
		?>
		<section id="wccfr-license" class="wccfr-ui-card wccfr-ui-panel" aria-labelledby="wccfr-license-title">
			<div class="wccfr-ui-panel__head">
				<div>
					<h2 id="wccfr-license-title"><?php esc_html_e( 'Licence', 'conforme-fr' ); ?></h2>
					<p>
						<?php
						echo esc_html(
							$is_connected
								? __( 'Cette boutique est connectée à votre compte. Vérifiée automatiquement chaque jour.', 'conforme-fr' )
								: __( 'Les modules gratuits fonctionnent sans licence. Une clé débloque les modules payants de votre formule.', 'conforme-fr' )
						);
						?>
					</p>
				</div>
				<?php if ( $has_key ) : ?>
					<span class="<?php echo esc_attr( 'wccfr-ui-tag wccfr-ui-tag--' . ( $license_state->is_valid() ? 'ok' : 'warning' ) ); ?>"><?php echo esc_html( $license_state->is_valid() ? __( 'Active', 'conforme-fr' ) : $license_state->get_status_label() ); ?></span>
				<?php endif; ?>
			</div>

			<?php if ( $is_connected ) : ?>
				<dl class="wccfr-ui-facts">
					<div><dt><?php esc_html_e( 'Formule', 'conforme-fr' ); ?></dt><dd><?php echo esc_html( Formatting::plan_label( $license_state->get_plan() ) ); ?></dd></div>
					<div><dt><?php esc_html_e( 'Renouvellement', 'conforme-fr' ); ?></dt><dd><?php echo esc_html( '' !== $expires_at ? Formatting::date_only( $expires_at ) : __( 'Non renseigné', 'conforme-fr' ) ); ?></dd></div>
					<div>
						<dt><?php esc_html_e( 'Sites activés', 'conforme-fr' ); ?></dt>
						<dd>
							<?php
							echo esc_html(
								$max > 0
									/* translators: 1: activated sites, 2: maximum. */
									? sprintf( __( '%1$d sur %2$d', 'conforme-fr' ), $license_state->get_activation_count(), $max )
									: __( 'Non applicable', 'conforme-fr' )
							);
							?>
						</dd>
					</div>
				</dl>

				<?php if ( array() !== $features ) : ?>
					<ul class="wccfr-ui-chips">
						<?php foreach ( $features as $label ) : ?>
							<li><?php echo esc_html( '✓ ' . $label ); ?></li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
			<?php endif; ?>

			<?php if ( $has_key ) : ?>
				<div class="wccfr-ui-license-foot">
					<code><?php echo esc_html( sprintf( /* translators: %s: masked license key. */ __( 'Clé : %s', 'conforme-fr' ), $this->mask_key( $this->license_manager->get_license_key() ) ) ); ?></code>
					<span class="wccfr-ui-header__spacer"></span>
					<a href="<?php echo esc_url( WCCFR_CUSTOMER_ACCOUNT_URL ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Gérer l\'abonnement →', 'conforme-fr' ); ?></a>
				</div>
			<?php endif; ?>

			<?php if ( $has_key ) : ?>
				<details class="wccfr-ui-change-key">
					<summary class="wccfr-ui-btn wccfr-ui-btn--outline"><?php esc_html_e( 'Changer de clé', 'conforme-fr' ); ?></summary>
					<?php $this->render_license_form( $settings ); ?>
				</details>
			<?php else : ?>
				<?php $this->render_license_form( $settings ); ?>
			<?php endif; ?>
		</section>
		<?php
	}

	/**
	 * The saved key is never printed back: only a new one can be typed.
	 *
	 * @param array<string, mixed> $settings Plugin settings.
	 */
	private function render_license_form( array $settings ): void {
		?>
		<form class="wccfr-ui-license-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="wccfr_activate_license">
			<input type="hidden" name="wccfr_api_base_url" value="<?php echo esc_attr( $this->get_api_base_url( $settings ) ); ?>">
			<?php wp_nonce_field( 'wccfr_activate_license' ); ?>
			<label for="wccfr-license-key"><?php esc_html_e( 'Clé de licence', 'conforme-fr' ); ?></label>
			<div class="wccfr-ui-license-form__row">
				<input id="wccfr-license-key" type="text" autocomplete="off" spellcheck="false" required name="wccfr_license_key" value="">
				<button type="submit" class="wccfr-ui-btn wccfr-ui-btn--dark"><?php esc_html_e( 'Activer', 'conforme-fr' ); ?></button>
			</div>
			<p><?php esc_html_e( 'Elle figure dans l\'email de confirmation et dans', 'conforme-fr' ); ?> <a href="<?php echo esc_url( WCCFR_CUSTOMER_ACCOUNT_URL ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'votre espace client', 'conforme-fr' ); ?></a>.</p>
		</form>
		<?php
	}

	/**
	 * @param array<int, array<string, mixed>> $modules Rows from get_module_rows().
	 */
	private function render_modules_section( array $modules ): void {
		?>
		<section id="wccfr-modules" class="wccfr-ui-card wccfr-ui-panel" aria-labelledby="wccfr-modules-title">
			<div class="wccfr-ui-panel__head">
				<div>
					<h2 id="wccfr-modules-title"><?php esc_html_e( 'Modules', 'conforme-fr' ); ?></h2>
					<p><?php esc_html_e( 'Activez seulement ce dont votre boutique a besoin. Un module désactivé n\'affiche plus rien sur la boutique et garde ses réglages.', 'conforme-fr' ); ?></p>
				</div>
			</div>
			<input type="hidden" name="wccfr_enabled_modules[]" value="">
			<div class="wccfr-ui-modules">
				<?php foreach ( $modules as $module ) : ?>
					<div class="<?php echo esc_attr( 'wccfr-ui-module' . ( $module['available'] ? '' : ' is-unavailable' ) ); ?>">
						<?php
						if ( $module['available'] ) {
							$this->render_switch( 'wccfr_enabled_modules[]', $module['id'], $module['enabled'], $module['name'], 'data-wccfr-module-switch' );
						} else {
							// Keeps the choice for the day the module is available again.
							if ( $module['enabled'] ) {
								echo '<input type="hidden" name="wccfr_enabled_modules[]" value="' . esc_attr( $module['id'] ) . '">';
							}

							echo '<span class="wccfr-ui-switch is-disabled" aria-hidden="true"><span class="wccfr-ui-switch__track"><span></span></span></span>';
						}
						?>
						<div class="wccfr-ui-module__text">
							<strong><?php echo esc_html( $module['name'] ); ?> <span class="<?php echo esc_attr( 'wccfr-ui-tag wccfr-ui-tag--small wccfr-ui-tag--' . ( $module['free'] ? 'ok' : 'locked' ) ); ?>"><?php echo esc_html( $module['tag'] ); ?></span></strong>
							<span><?php echo esc_html( $module['description'] ); ?></span>
							<?php if ( '' !== $module['hint'] ) : ?>
								<em><?php echo esc_html( $module['hint'] ); ?></em>
							<?php endif; ?>
						</div>
					</div>
				<?php endforeach; ?>
			</div>
		</section>
		<?php
	}

	/**
	 * @param array<string, mixed> $settings Plugin settings.
	 */
	private function render_mentions_section( array $settings ): void {
		$mentions = $this->get_mentions( $settings );
		?>
		<section id="wccfr-mentions" class="wccfr-ui-card wccfr-ui-panel" aria-labelledby="wccfr-mentions-title">
			<div class="wccfr-ui-panel__head">
				<div>
					<h2 id="wccfr-mentions-title"><?php esc_html_e( 'Mentions sur la boutique', 'conforme-fr' ); ?></h2>
					<p><?php esc_html_e( 'Choisissez où chaque mention apparaît sur la fiche produit. L\'aperçu se met à jour en direct.', 'conforme-fr' ); ?></p>
				</div>
			</div>

			<div class="wccfr-ui-mentions">
				<div class="wccfr-ui-mentions__list">
					<?php foreach ( $mentions as $key => $mention ) : ?>
						<div class="wccfr-ui-mention" data-wccfr-mention="<?php echo esc_attr( $key ); ?>">
							<?php $this->render_switch( 'wccfr_settings[' . $mention['display'] . ']', '1', $mention['enabled'], $mention['name'], 'data-wccfr-mention-switch', true ); ?>
							<div class="wccfr-ui-mention__text">
								<strong>
									<?php echo esc_html( $mention['name'] ); ?>
									<?php if ( $mention['pro'] ) : ?>
										<span class="wccfr-ui-tag wccfr-ui-tag--small wccfr-ui-tag--locked"><?php esc_html_e( 'Pro', 'conforme-fr' ); ?></span>
									<?php endif; ?>
								</strong>
								<span><?php echo esc_html( $mention['description'] ); ?></span>
								<?php if ( 'retractation' === $key ) : ?>
									<label class="wccfr-ui-check">
										<input type="hidden" name="wccfr_settings[display_retractation_checkout]" value="0">
										<input type="checkbox" name="wccfr_settings[display_retractation_checkout]" value="1" <?php checked( $this->get_setting_bool( $settings, 'display_retractation_checkout', true ) ); ?>>
										<?php esc_html_e( 'Afficher aussi lors du paiement', 'conforme-fr' ); ?>
									</label>
								<?php elseif ( 'review' === $key ) : ?>
									<details class="wccfr-ui-inline-details">
										<summary><?php esc_html_e( 'Modifier le texte affiché', 'conforme-fr' ); ?></summary>
										<textarea rows="4" name="wccfr_settings[review_verification_method]" aria-label="<?php esc_attr_e( 'Texte sur la vérification des avis', 'conforme-fr' ); ?>"><?php echo esc_textarea( (string) ( $settings['review_verification_method'] ?? $this->get_default_review_verification_method() ) ); ?></textarea>
									</details>
								<?php endif; ?>
							</div>
							<label class="wccfr-ui-position">
								<span><?php esc_html_e( 'Position', 'conforme-fr' ); ?></span>
								<?php
								$this->render_position_select(
									'wccfr-position-' . $key,
									'wccfr_settings[' . $mention['position_key'] . ']',
									$mention['position'],
									Product_Page_Positions::choices()
								);
								?>
							</label>
						</div>
					<?php endforeach; ?>

					<p class="wccfr-ui-mentions__note">
						<?php esc_html_e( 'Insertion manuelle possible avec les shortcodes', 'conforme-fr' ); ?>
						<code>[wccfr_prix_reference]</code> <code>[wccfr_agec]</code> ·
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=wccfr-help' ) ); ?>"><?php esc_html_e( 'tous les shortcodes', 'conforme-fr' ); ?></a>
					</p>
				</div>

				<?php $this->render_product_preview( $mentions ); ?>
			</div>
		</section>
		<?php
	}

	/**
	 * A made-up product, to show where the mentions land. settings.js moves
	 * each mention into the slot of its position.
	 *
	 * @param array<string, array<string, mixed>> $mentions Mentions.
	 */
	private function render_product_preview( array $mentions ): void {
		$slots = array();

		foreach ( array_keys( Product_Page_Positions::choices() ) as $position ) {
			$slots[ $position ] = '';
		}

		foreach ( $mentions as $key => $mention ) {
			$slots[ $mention['position'] ] .= sprintf(
				'<div class="wccfr-ui-product__mention is-%1$s" data-wccfr-preview="%1$s"%2$s>%3$s</div>',
				esc_attr( $key ),
				$mention['enabled'] ? '' : ' hidden',
				esc_html( $mention['sample'] )
			);
		}

		$slot = static function ( string $position ) use ( $slots ): void {
			// Built above from escaped parts.
			echo '<div data-wccfr-slot="' . esc_attr( $position ) . '">' . ( $slots[ $position ] ?? '' ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		};
		?>
		<aside class="wccfr-ui-product" aria-label="<?php esc_attr_e( 'Aperçu de la fiche produit', 'conforme-fr' ); ?>">
			<div class="wccfr-ui-product__title"><span><?php esc_html_e( 'Aperçu fiche produit', 'conforme-fr' ); ?></span><span><?php esc_html_e( 'Exemple', 'conforme-fr' ); ?></span></div>
			<div class="wccfr-ui-product__card">
				<div class="wccfr-ui-product__image" aria-hidden="true"></div>
				<?php $slot( 'summary_before_title' ); ?>
				<strong><?php esc_html_e( 'Sweat Bio', 'conforme-fr' ); ?></strong>
				<?php $slot( 'summary_after_title' ); ?>
				<div><b>39,90 €</b> <s>49,90 €</s></div>
				<?php $slot( 'summary_after_price' ); ?>
				<span class="wccfr-ui-product__muted"><?php esc_html_e( 'Description courte du produit.', 'conforme-fr' ); ?></span>
				<?php $slot( 'summary_after_excerpt' ); ?>
				<div class="wccfr-ui-product__button"><?php esc_html_e( 'Ajouter au panier', 'conforme-fr' ); ?></div>
				<?php $slot( 'summary_after_add_to_cart' ); ?>
				<span class="wccfr-ui-product__muted"><?php esc_html_e( 'UGS : SB-01 · Catégorie : Sweats', 'conforme-fr' ); ?></span>
				<?php $slot( 'summary_after_meta' ); ?>
				<?php $slot( 'after_summary_before_tabs' ); ?>
				<div class="wccfr-ui-product__tabs"><b><?php esc_html_e( 'Description', 'conforme-fr' ); ?></b><span><?php esc_html_e( 'Avis', 'conforme-fr' ); ?></span></div>
				<?php $slot( 'after_summary_after_tabs' ); ?>
			</div>
		</aside>
		<?php
	}

	/**
	 * @param array<string, mixed> $settings      Plugin settings.
	 * @param License_State        $license_state Current license.
	 */
	private function render_system_section( array $settings, License_State $license_state ): void {
		?>
		<section id="wccfr-system" class="wccfr-ui-card wccfr-ui-panel wccfr-ui-panel--tight">
			<details class="wccfr-ui-advanced">
				<summary>
					<svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><path d="M9 6l6 6-6 6"></path></svg>
					<strong><?php esc_html_e( 'Paramètres avancés', 'conforme-fr' ); ?></strong>
					<span><?php esc_html_e( 'À modifier uniquement à la demande du support', 'conforme-fr' ); ?></span>
				</summary>
				<div class="wccfr-ui-advanced__body">
					<label class="wccfr-ui-field" for="wccfr-api-base-url">
						<?php esc_html_e( 'URL de l\'API', 'conforme-fr' ); ?>
						<input id="wccfr-api-base-url" type="url" name="wccfr_settings[api_base_url]" value="<?php echo esc_attr( $this->get_api_base_url( $settings ) ); ?>">
					</label>

					<dl class="wccfr-ui-diag" id="wccfr-diagnostic">
						<div><dt><?php esc_html_e( 'Version du plugin', 'conforme-fr' ); ?></dt><dd><?php echo esc_html( WCCFR_VERSION ); ?></dd></div>
						<div><dt><?php esc_html_e( 'Domaine', 'conforme-fr' ); ?></dt><dd><?php echo esc_html( $this->license_manager->get_current_domain() ); ?></dd></div>
						<div><dt><?php esc_html_e( 'Licence', 'conforme-fr' ); ?></dt><dd><?php echo esc_html( $license_state->get_status_label() ); ?></dd></div>
						<div><dt><?php esc_html_e( 'Dernière vérification', 'conforme-fr' ); ?></dt><dd><?php echo esc_html( Formatting::timestamp( $license_state->get_last_checked_at() ) ); ?></dd></div>
						<div><dt><?php esc_html_e( 'Réponse de l\'API', 'conforme-fr' ); ?></dt><dd><?php echo esc_html( '' !== $license_state->get_message() ? $license_state->get_message() : '—' ); ?></dd></div>
						<div><dt><?php esc_html_e( 'Jeton local', 'conforme-fr' ); ?></dt><dd><?php echo esc_html( $this->get_token_status_label( $license_state ) ); ?></dd></div>
						<div><dt><?php esc_html_e( 'Vérification hors-ligne', 'conforme-fr' ); ?></dt><dd><?php echo esc_html( $this->get_offline_status_label( $license_state ) ); ?></dd></div>
						<div><dt><?php esc_html_e( 'Droits', 'conforme-fr' ); ?></dt><dd><?php echo esc_html( array() !== $license_state->get_features() ? implode( ', ', $license_state->get_features() ) : __( 'Aucun', 'conforme-fr' ) ); ?></dd></div>
					</dl>

					<div class="wccfr-ui-advanced__actions">
						<button type="button" class="wccfr-ui-btn wccfr-ui-btn--outline" data-wccfr-copy-diagnostic="#wccfr-diagnostic"><?php esc_html_e( 'Copier les infos pour le support', 'conforme-fr' ); ?></button>
						<?php if ( '' !== $this->license_manager->get_license_key() ) : ?>
							<button type="submit" form="wccfr-validate-license" class="wccfr-ui-btn wccfr-ui-btn--outline"><?php esc_html_e( 'Vérifier la licence maintenant', 'conforme-fr' ); ?></button>
							<button type="submit" form="wccfr-deactivate-license" class="wccfr-ui-btn wccfr-ui-btn--outline"><?php esc_html_e( 'Désactiver sur ce domaine', 'conforme-fr' ); ?></button>
						<?php endif; ?>
					</div>
				</div>
			</details>
		</section>
		<?php
	}

	/**
	 * @param array<string, mixed> $settings Plugin settings.
	 */
	private function render_danger_section( array $settings ): void {
		$is_on = ! empty( $settings['delete_data_on_uninstall'] );
		?>
		<section id="wccfr-danger" class="wccfr-ui-card wccfr-ui-panel wccfr-ui-panel--danger" aria-labelledby="wccfr-danger-title">
			<div>
				<h2 id="wccfr-danger-title"><?php esc_html_e( 'Zone sensible', 'conforme-fr' ); ?></h2>
				<p><?php esc_html_e( 'Par défaut, vos réglages et l\'historique des prix sont conservés si vous désinstallez le plugin. L\'historique des prix de référence ne peut pas être reconstitué une fois supprimé.', 'conforme-fr' ); ?></p>
			</div>
			<details class="wccfr-ui-danger"<?php echo $is_on ? ' open' : ''; ?>>
				<summary class="wccfr-ui-btn wccfr-ui-btn--danger"><?php esc_html_e( 'Supprimer les données à la désinstallation…', 'conforme-fr' ); ?></summary>
				<label class="wccfr-ui-check">
					<input type="checkbox" name="wccfr_settings[delete_data_on_uninstall]" value="1" <?php checked( $is_on ); ?>>
					<?php esc_html_e( 'Oui, supprimer définitivement les réglages et l\'historique des prix quand le plugin sera désinstallé.', 'conforme-fr' ); ?>
				</label>
			</details>
		</section>
		<?php
	}

	/**
	 * A checkbox shown as a switch. With an "off" value, the field is always
	 * sent, so that unchecked is not mistaken for absent.
	 */
	private function render_switch( string $name, string $value, bool $checked, string $label, string $data_attribute, bool $send_off = false ): void {
		if ( $send_off ) {
			echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="0">';
		}

		printf(
			'<label class="wccfr-ui-switch"><input type="checkbox" role="switch" name="%1$s" value="%2$s" aria-label="%3$s" %4$s %5$s><span class="wccfr-ui-switch__track" aria-hidden="true"><span></span></span></label>',
			esc_attr( $name ),
			esc_attr( $value ),
			esc_attr( $label ),
			esc_attr( $data_attribute ),
			checked( $checked, true, false )
		);
	}

	/**
	 * The six known modules, whether or not their plugin is installed, then
	 * any other one registered by an extension.
	 *
	 * @return array<int, array{id:string,name:string,description:string,free:bool,tag:string,hint:string,enabled:bool,available:bool}>
	 */
	private function get_module_rows( License_State $license_state ): array {
		$registered = $this->module_loader->all();
		$known      = $this->get_known_modules();
		$plan       = Formatting::plan_label( $license_state->get_plan() );
		$rows       = array();

		foreach ( array_unique( array_merge( array_keys( $known ), array_keys( $registered ) ) ) as $id ) {
			$module    = $registered[ $id ] ?? null;
			$free      = in_array( $id, self::FREE_MODULE_IDS, true );
			$available = null !== $module && $module->is_available();
			$hint      = '';

			if ( null === $module ) {
				$hint = __( 'Plugin compagnon non installé.', 'conforme-fr' );
			} elseif ( ! $available ) {
				$hint = $free ? __( 'Nécessite WooCommerce.', 'conforme-fr' ) : __( 'Non compris dans la licence actuelle.', 'conforme-fr' );
			}

			$paid_tag = 'facturio' === $id ? __( 'Facturation', 'conforme-fr' ) : __( 'Pro', 'conforme-fr' );

			$rows[] = array(
				'id'          => (string) $id,
				'name'        => $known[ $id ]['name'] ?? ( null !== $module ? $module->get_label() : (string) $id ),
				'description' => $known[ $id ]['description'] ?? '',
				'free'        => $free,
				/* translators: %s: license plan. */
				'tag'         => $free ? __( 'Gratuit', 'conforme-fr' ) : ( $available && $license_state->can_use_pro() ? sprintf( __( 'Inclus dans %s', 'conforme-fr' ), $plan ) : $paid_tag ),
				'hint'        => $hint,
				'enabled'     => $this->module_loader->is_enabled( (string) $id ),
				'available'   => $available,
			);
		}

		return $rows;
	}

	/**
	 * @return array<string, array{name:string,description:string}>
	 */
	private function get_known_modules(): array {
		return array(
			'omnibus'        => array(
				'name'        => __( 'Omnibus — prix de référence', 'conforme-fr' ),
				'description' => __( 'Prix le plus bas des 30 derniers jours.', 'conforme-fr' ),
			),
			'precontractuel' => array(
				'name'        => __( 'Infos avant achat', 'conforme-fr' ),
				'description' => __( 'Rétractation, avis clients et prix affichés par défaut.', 'conforme-fr' ),
			),
			'agec'           => array(
				'name'        => __( 'AGEC — infos produit', 'conforme-fr' ),
				'description' => __( 'Triman, consignes de tri, substances.', 'conforme-fr' ),
			),
			'accessibilite'  => array(
				'name'        => __( 'Accessibilité RGAA / EAA', 'conforme-fr' ),
				'description' => __( 'Document à publier et scan des pages.', 'conforme-fr' ),
			),
			'legal_pages'    => array(
				'name'        => __( 'Pages légales', 'conforme-fr' ),
				'description' => __( 'Mentions légales, CGV, confidentialité, retours.', 'conforme-fr' ),
			),
			'facturio'       => array(
				'name'        => __( 'Facturation électronique', 'conforme-fr' ),
				'description' => __( 'Factures Factur-X et numérotation continue.', 'conforme-fr' ),
			),
		);
	}

	/**
	 * @param array<string, mixed> $settings Plugin settings.
	 *
	 * @return array<string, array{name:string,description:string,sample:string,pro:bool,display:string,enabled:bool,position_key:string,position:string}>
	 */
	private function get_mentions( array $settings ): array {
		$mentions = array(
			'omnibus'      => array(
				'name'         => __( 'Prix de référence Omnibus', 'conforme-fr' ),
				'description'  => __( 'Le prix le plus bas des 30 derniers jours, sur les produits en promotion.', 'conforme-fr' ),
				'sample'       => __( 'Prix le plus bas des 30 derniers jours : 44,90 €', 'conforme-fr' ),
				'pro'          => false,
				'display'      => 'display_omnibus_product',
				'position_key' => 'omnibus_product_position',
				'default'      => Product_Page_Positions::DEFAULT_OMNIBUS,
			),
			'retractation' => array(
				'name'         => __( 'Droit de rétractation', 'conforme-fr' ),
				'description'  => __( 'Le délai et le formulaire type.', 'conforme-fr' ),
				'sample'       => __( 'Droit de rétractation : 14 jours · formulaire type', 'conforme-fr' ),
				'pro'          => false,
				'display'      => 'display_retractation_product',
				'position_key' => 'retractation_product_position',
				'default'      => Product_Page_Positions::DEFAULT_RETRACTATION,
			),
			'review'       => array(
				'name'         => __( 'Vérification des avis clients', 'conforme-fr' ),
				'description'  => __( 'Explique comment les avis sont contrôlés.', 'conforme-fr' ),
				'sample'       => __( 'Avis clients : comment ils sont contrôlés', 'conforme-fr' ),
				'pro'          => false,
				'display'      => 'display_review_verification_product',
				'position_key' => 'review_verification_product_position',
				'default'      => Product_Page_Positions::DEFAULT_REVIEW,
			),
			'agec'         => array(
				'name'         => __( 'Informations AGEC produit', 'conforme-fr' ),
				'description'  => __( 'Indices, consignes de tri, environnement.', 'conforme-fr' ),
				'sample'       => __( 'Recyclable · à déposer dans le bac de tri', 'conforme-fr' ),
				'pro'          => true,
				'display'      => 'display_agec_product',
				'position_key' => 'agec_product_position',
				'default'      => Product_Page_Positions::DEFAULT_AGEC,
			),
		);

		foreach ( $mentions as $key => $mention ) {
			$mentions[ $key ]['enabled']  = $this->get_setting_bool( $settings, $mention['display'], true );
			$mentions[ $key ]['position'] = $this->get_product_position_setting( $settings, $mention['position_key'], $mention['default'] );
		}

		return $mentions;
	}

	private function mask_key( string $key ): string {
		return '••••-••••-' . substr( $key, -4 );
	}

	/**
	 * @param array<string, mixed> $settings Plugin settings.
	 */
	private function get_api_base_url( array $settings ): string {
		return (string) ( $settings['api_base_url'] ?? WCCFR_API_BASE_URL );
	}

	private function get_token_status_label( License_State $license_state ): string {
		if ( ! $license_state->has_license_token() ) {
			return __( 'Absent', 'conforme-fr' );
		}

		return $license_state->is_token_time_valid()
			? __( 'Présent et non expiré', 'conforme-fr' )
			: __( 'Présent mais expiré', 'conforme-fr' );
	}

	private function get_offline_status_label( License_State $license_state ): string {
		if ( ! $license_state->has_public_key() ) {
			return __( 'Clé publique absente', 'conforme-fr' );
		}

		return $this->license_manager->has_valid_offline_token( $license_state )
			? __( 'Signature valide', 'conforme-fr' )
			: __( 'Signature invalide ou jeton expiré', 'conforme-fr' );
	}

	/**
	 * Renders a license action notice.
	 */
	private function render_license_notice(): void {
		$result = isset( $_GET['wccfr_license_result'] ) ? sanitize_key( wp_unslash( (string) $_GET['wccfr_license_result'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only: picks which message to show.

		if ( '' === $result ) {
			return;
		}

		$messages = array(
			'activated'         => array( 'success', __( 'Licence activée.', 'conforme-fr' ) ),
			'activation_failed' => array( 'error', __( 'Activation impossible. Vérifiez la clé ou la disponibilité de l\'API.', 'conforme-fr' ) ),
			'missing_key'       => array( 'warning', __( 'Veuillez renseigner une clé de licence.', 'conforme-fr' ) ),
			'validated'         => array( 'success', __( 'Vérification de licence terminée.', 'conforme-fr' ) ),
			'deactivated'       => array( 'success', __( 'Licence désactivée localement.', 'conforme-fr' ) ),
		);

		if ( empty( $messages[ $result ] ) ) {
			return;
		}

		$type    = $messages[ $result ][0];
		$message = $messages[ $result ][1];

		printf(
			'<div class="notice notice-%1$s"><p>%2$s</p></div>',
			esc_attr( $type ),
			esc_html( $message )
		);
	}

	/**
	 * Renders each raw entitlement key (as returned by the API) as a
	 * human-readable label for the "what your plan includes" tokens -
	 * skips values this list doesn't know, such as features the API already
	 * returns but the plugins do not offer yet.
	 *
	 * @param string[] $features Feature keys.
	 * @return string[]
	 */
	private function get_feature_labels( array $features ): array {
		$labels = array(
			'pro_updates'         => __( 'Mises à jour Pro', 'conforme-fr' ),
			'legal_templates'     => __( 'Modèles de pages légales', 'conforme-fr' ),
			'accessibility_scan'  => __( "Scan d'accessibilité", 'conforme-fr' ),
			'declaration_pdf'     => __( 'Déclaration PDF', 'conforme-fr' ),
			'agency_license'      => __( 'Multi-sites agence', 'conforme-fr' ),
			'agec_module'         => __( 'Mentions AGEC', 'conforme-fr' ),
			'facturio_validation' => __( 'Factures électroniques', 'conforme-fr' ),
		);

		return array_values( array_intersect_key( $labels, array_flip( $features ) ) );
	}

	/**
	 * Returns a boolean setting with a default.
	 *
	 * @param array<string, mixed> $settings Settings.
	 */
	private function get_setting_bool( array $settings, string $key, bool $default ): bool {
		if ( ! array_key_exists( $key, $settings ) ) {
			return $default;
		}

		return ! empty( $settings[ $key ] );
	}

	/**
	 * Returns a stored product position with a default.
	 *
	 * @param array<string, mixed> $settings Settings.
	 */
	private function get_product_position_setting( array $settings, string $key, string $default ): string {
		return Product_Page_Positions::sanitize( $settings[ $key ] ?? $default, $default );
	}

	/**
	 * Renders a product position select.
	 *
	 * @param array<string, string> $choices Position labels.
	 */
	private function render_position_select( string $id, string $name, string $selected, array $choices ): void {
		?>
		<select id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>">
			<?php foreach ( $choices as $value => $label ) : ?>
				<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $selected, $value ); ?>>
					<?php echo esc_html( $label ); ?>
				</option>
			<?php endforeach; ?>
		</select>
		<?php
	}

	private function get_default_review_verification_method(): string {
		return __( 'Les avis clients affichés sur ce site proviennent de clients ayant passé commande. Ils peuvent faire l\'objet d\'une modération avant publication.', 'conforme-fr' );
	}
}
