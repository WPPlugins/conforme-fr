<?php
/**
 * Admin help page.
 *
 * @package WCCFR
 */

namespace WCCFR\Admin;

use WCCFR\Licensing\License_Manager;
use WCCFR\Module_Loader;
use WCCFR\Support\Capabilities;
use WCCFR\Support\Formatting;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Help_Page {
	private Capabilities $capabilities;

	private License_Manager $license_manager;

	private Module_Loader $module_loader;

	public function __construct( Capabilities $capabilities, License_Manager $license_manager, Module_Loader $module_loader ) {
		$this->capabilities    = $capabilities;
		$this->license_manager = $license_manager;
		$this->module_loader   = $module_loader;
	}

	/**
	 * Renders the help page.
	 */
	public function render(): void {
		if ( ! current_user_can( $this->capabilities->manage_plugin() ) ) {
			wp_die( esc_html__( 'Vous n\'avez pas les droits suffisants pour accéder à cette page.', 'conforme-fr' ) );
		}
		?>
		<div class="wrap wccfr-admin wccfr-ui wccfr-ui-stack wccfr-ui-help" data-wccfr-search>
			<hr class="wp-header-end">
			<?php
			$this->render_hero();
			$this->render_starts();
			$this->render_shortcodes();
			$this->render_blocks();
			$this->render_faq();
			?>
			<p class="wccfr-ui-card wccfr-ui-none" data-wccfr-search-empty hidden role="status"><?php esc_html_e( 'Aucun résultat. Essayez un autre mot, ou écrivez au support.', 'conforme-fr' ); ?></p>
			<?php $this->render_support(); ?>
			<footer class="wccfr-ui-footer">
				<span><?php echo esc_html( sprintf( /* translators: %s: version. */ __( 'Conformité FR %s', 'conforme-fr' ), WCCFR_VERSION ) ); ?></span>
				<span class="wccfr-ui-header__spacer"></span>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=wccfr-settings' ) ); ?>"><?php esc_html_e( 'Réglages', 'conforme-fr' ); ?></a>
				<a href="<?php echo esc_url( WCCFR_FAQ_URL ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Toutes les questions fréquentes', 'conforme-fr' ); ?></a>
			</footer>
		</div>
		<?php
	}

	private function render_hero(): void {
		?>
		<section class="wccfr-ui-hero wccfr-ui-hero--page" aria-labelledby="wccfr-help-title">
			<div class="wccfr-ui-hero__row">
				<div class="wccfr-ui-hero__lead">
					<p class="wccfr-ui-hero__kicker"><?php esc_html_e( 'Aide', 'conforme-fr' ); ?></p>
					<h1 id="wccfr-help-title"><?php esc_html_e( 'Comment pouvons-nous vous aider ?', 'conforme-fr' ); ?></h1>
				</div>
				<a class="wccfr-ui-hero__link" href="#support"><?php esc_html_e( 'Contacter le support →', 'conforme-fr' ); ?></a>
			</div>
			<label class="wccfr-ui-search">
				<span class="screen-reader-text"><?php esc_html_e( 'Rechercher dans l\'aide', 'conforme-fr' ); ?></span>
				<svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><circle cx="11" cy="11" r="7"></circle><path d="M20 20l-3.5-3.5"></path></svg>
				<input type="search" data-wccfr-search-input placeholder="<?php esc_attr_e( 'Rechercher un shortcode, un bloc, une question…', 'conforme-fr' ); ?>">
			</label>
			<div class="wccfr-ui-chipline">
				<span><?php esc_html_e( 'Fréquent :', 'conforme-fr' ); ?></span>
				<a href="#omnibus-elementor"><?php esc_html_e( 'Prix Omnibus avec Elementor', 'conforme-fr' ); ?></a>
				<a href="#mention-absente"><?php esc_html_e( 'La mention ne s\'affiche pas', 'conforme-fr' ); ?></a>
				<a href="#options-tierces"><?php esc_html_e( 'Plugins d\'options produit', 'conforme-fr' ); ?></a>
			</div>
		</section>
		<?php
	}

	private function render_starts(): void {
		?>
		<section class="wccfr-ui-grid" aria-labelledby="wccfr-help-start" data-wccfr-search-hide>
			<h2 id="wccfr-help-start" class="screen-reader-text"><?php esc_html_e( 'Démarrer selon votre outil', 'conforme-fr' ); ?></h2>
			<a class="wccfr-ui-card wccfr-ui-start" href="<?php echo esc_url( admin_url( 'admin.php?page=wccfr-settings#wccfr-mentions' ) ); ?>">
				<span class="wccfr-ui-start__icon is-auto" aria-hidden="true"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12l5 5L20 7"></path></svg></span>
				<span><strong><?php esc_html_e( 'Automatique (recommandé)', 'conforme-fr' ); ?></strong><span><?php esc_html_e( 'Rien à coller : choisissez la position dans Réglages.', 'conforme-fr' ); ?></span></span>
			</a>
			<a class="wccfr-ui-card wccfr-ui-start" href="#blocs">
				<span class="wccfr-ui-start__icon is-blocks" aria-hidden="true"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="7" rx="1.5"></rect><rect x="14" y="3" width="7" height="7" rx="1.5"></rect><rect x="3" y="14" width="7" height="7" rx="1.5"></rect><rect x="14" y="14" width="7" height="7" rx="1.5"></rect></svg></span>
				<span><strong><?php esc_html_e( 'Éditeur de blocs', 'conforme-fr' ); ?></strong><span><?php esc_html_e( 'Ajoutez les blocs Conformité FR depuis l\'inserteur.', 'conforme-fr' ); ?></span></span>
			</a>
			<a class="wccfr-ui-card wccfr-ui-start" href="#shortcodes">
				<span class="wccfr-ui-start__icon is-builder" aria-hidden="true"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M4 4h16v16H4z"></path><path d="M9 8v8M13 8h4M13 12h4M13 16h4"></path></svg></span>
				<span><strong><?php esc_html_e( 'Elementor et builders', 'conforme-fr' ); ?></strong><span><?php esc_html_e( 'Collez un shortcode dans le widget prévu pour cela.', 'conforme-fr' ); ?></span></span>
			</a>
		</section>
		<?php
	}

	private function render_shortcodes(): void {
		$filters = array(
			'all'  => __( 'Tous', 'conforme-fr' ),
			'free' => __( 'Gratuits', 'conforme-fr' ),
			'pro'  => __( 'Pro', 'conforme-fr' ),
		);
		?>
		<section id="shortcodes" class="wccfr-ui-card wccfr-ui-panel" aria-labelledby="wccfr-help-shortcodes" data-wccfr-search-section>
			<div class="wccfr-ui-panel__head">
				<div>
					<h2 id="wccfr-help-shortcodes"><?php esc_html_e( 'Shortcodes', 'conforme-fr' ); ?></h2>
					<p><?php esc_html_e( 'À coller dans une page, un widget ou un module de builder.', 'conforme-fr' ); ?></p>
				</div>
				<span class="wccfr-ui-tabs" role="group" aria-label="<?php esc_attr_e( 'Filtrer les shortcodes', 'conforme-fr' ); ?>">
					<?php foreach ( $filters as $value => $label ) : ?>
						<button type="button" data-wccfr-filter="<?php echo esc_attr( $value ); ?>" aria-pressed="<?php echo 'all' === $value ? 'true' : 'false'; ?>"><?php echo esc_html( $label ); ?></button>
					<?php endforeach; ?>
				</span>
			</div>
			<ul class="wccfr-ui-codes">
				<?php foreach ( $this->get_shortcodes() as $shortcode ) : ?>
					<li data-wccfr-search-item data-wccfr-plan="<?php echo esc_attr( $shortcode['pro'] ? 'pro' : 'free' ); ?>">
						<span class="wccfr-ui-code">
							<code><?php echo esc_html( $shortcode['code'] ); ?></code>
							<button type="button" data-wccfr-copy-text="<?php echo esc_attr( $shortcode['code'] ); ?>"><?php esc_html_e( 'Copier', 'conforme-fr' ); ?><span class="screen-reader-text"> <?php echo esc_html( $shortcode['code'] ); ?></span></button>
						</span>
						<span class="wccfr-ui-codes__text">
							<span><?php echo esc_html( $shortcode['description'] ); ?></span>
							<small><?php echo esc_html( $shortcode['params'] ); ?></small>
						</span>
						<span class="<?php echo esc_attr( 'wccfr-ui-tag wccfr-ui-tag--small wccfr-ui-tag--' . ( $shortcode['pro'] ? 'pro' : 'ok' ) ); ?>"><?php echo esc_html( $shortcode['pro'] ? __( 'Pro', 'conforme-fr' ) : __( 'Gratuit', 'conforme-fr' ) ); ?></span>
					</li>
				<?php endforeach; ?>
			</ul>
		</section>
		<?php
	}

	private function render_blocks(): void {
		?>
		<section id="blocs" class="wccfr-ui-card wccfr-ui-panel" aria-labelledby="wccfr-help-blocks" data-wccfr-search-section>
			<div class="wccfr-ui-panel__head">
				<div>
					<h2 id="wccfr-help-blocks"><?php esc_html_e( 'Blocs Gutenberg', 'conforme-fr' ); ?></h2>
					<p><?php esc_html_e( 'Dans l\'éditeur, tapez « / » puis « Conformité » pour les retrouver.', 'conforme-fr' ); ?></p>
				</div>
			</div>
			<ul class="wccfr-ui-blocks">
				<?php foreach ( $this->get_blocks() as $block ) : ?>
					<li class="<?php echo esc_attr( $block['pro'] ? 'is-pro' : '' ); ?>" data-wccfr-search-item>
						<?php echo esc_html( $block['name'] ); ?>
						<?php if ( $block['pro'] ) : ?>
							<span><?php esc_html_e( 'Pro', 'conforme-fr' ); ?></span>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ul>
		</section>
		<?php
	}

	private function render_faq(): void {
		?>
		<section id="faq" class="wccfr-ui-card wccfr-ui-panel" aria-labelledby="wccfr-help-faq" data-wccfr-search-section>
			<h2 id="wccfr-help-faq"><?php esc_html_e( 'Questions fréquentes', 'conforme-fr' ); ?></h2>
			<div class="wccfr-ui-faq">
				<?php foreach ( $this->get_questions() as $id => $question ) : ?>
					<details id="<?php echo esc_attr( $id ); ?>" data-wccfr-search-item>
						<summary><?php echo esc_html( $question['question'] ); ?><svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><path d="M6 9l6 6 6-6"></path></svg></summary>
						<p><?php echo wp_kses( $question['answer'], array( 'code' => array() ) ); ?></p>
					</details>
				<?php endforeach; ?>
			</div>
		</section>
		<?php
	}

	private function render_support(): void {
		?>
		<section id="support" class="wccfr-ui-card wccfr-ui-panel wccfr-ui-support" aria-labelledby="wccfr-help-support">
			<div>
				<h2 id="wccfr-help-support"><?php esc_html_e( 'Vous ne trouvez pas la réponse ?', 'conforme-fr' ); ?></h2>
				<p><?php esc_html_e( 'Le support répond en français. Joignez les infos système pour une réponse plus rapide : elles ne contiennent pas votre clé de licence.', 'conforme-fr' ); ?></p>
			</div>
			<button type="button" class="wccfr-ui-btn wccfr-ui-btn--outline" data-wccfr-copy-text="<?php echo esc_attr( $this->get_system_info() ); ?>"><?php esc_html_e( 'Copier les infos système', 'conforme-fr' ); ?></button>
			<a class="wccfr-ui-btn wccfr-ui-btn--dark" href="<?php echo esc_url( WCCFR_SUPPORT_URL ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Contacter le support', 'conforme-fr' ); ?></a>
		</section>
		<?php
	}

	/**
	 * @return array<int, array{code:string,description:string,params:string,pro:bool}>
	 */
	private function get_shortcodes(): array {
		$none       = __( 'Sans paramètre', 'conforme-fr' );
		$product_id = __( 'Option : product_id="123" pour un produit précis', 'conforme-fr' );

		return array(
			array(
				'code'        => '[wccfr_prix_reference]',
				'description' => __( 'Prix de référence Omnibus du produit.', 'conforme-fr' ),
				'params'      => $product_id,
				'pro'         => false,
			),
			array(
				'code'        => '[wccfr_retractation]',
				'description' => __( 'Encart du droit de rétractation.', 'conforme-fr' ),
				'params'      => __( 'Option : context="checkout" pour le texte affiché à la commande', 'conforme-fr' ),
				'pro'         => false,
			),
			array(
				'code'        => '[wccfr_verification_avis]',
				'description' => __( 'Méthode de vérification des avis clients.', 'conforme-fr' ),
				'params'      => $none,
				'pro'         => false,
			),
			array(
				'code'        => '[wccfr_agec]',
				'description' => __( 'Informations environnementales AGEC du produit.', 'conforme-fr' ),
				'params'      => $product_id,
				'pro'         => true,
			),
			array(
				'code'        => '[wccfr_legal_page slug="mentions-legales"]',
				'description' => __( 'Dernier texte relu d\'une page légale.', 'conforme-fr' ),
				'params'      => __( 'slug : mentions-legales, politique-confidentialite, conditions-generales-vente ou retours-retractation', 'conforme-fr' ),
				'pro'         => true,
			),
			array(
				'code'        => '[wccfr_declaration_accessibilite]',
				'description' => __( 'Déclaration d\'accessibilité configurée.', 'conforme-fr' ),
				'params'      => $none,
				'pro'         => true,
			),
			array(
				'code'        => '[wccfr_mention_accessibilite]',
				'description' => __( 'Mention compacte d\'accessibilité.', 'conforme-fr' ),
				'params'      => $none,
				'pro'         => true,
			),
		);
	}

	/**
	 * Same titles as each block.json.
	 *
	 * @return array<int, array{name:string,pro:bool}>
	 */
	private function get_blocks(): array {
		return array(
			array(
				'name' => __( 'Prix de référence Omnibus', 'conforme-fr' ),
				'pro'  => false,
			),
			array(
				'name' => __( 'Droit de rétractation', 'conforme-fr' ),
				'pro'  => false,
			),
			array(
				'name' => __( 'Vérification des avis', 'conforme-fr' ),
				'pro'  => false,
			),
			array(
				'name' => __( 'Page légale', 'conforme-fr' ),
				'pro'  => true,
			),
			array(
				'name' => __( 'Informations AGEC', 'conforme-fr' ),
				'pro'  => true,
			),
			array(
				'name' => __( 'Déclaration d\'accessibilité', 'conforme-fr' ),
				'pro'  => true,
			),
			array(
				'name' => __( 'Mention accessibilité', 'conforme-fr' ),
				'pro'  => true,
			),
		);
	}

	/**
	 * @return array<string, array{question:string,answer:string}>
	 */
	private function get_questions(): array {
		return array(
			'omnibus-elementor' => array(
				'question' => __( 'Comment afficher le prix Omnibus dans une fiche Elementor ?', 'conforme-fr' ),
				'answer'   => __( 'Dans votre modèle de fiche produit, ajoutez un widget « Code court » avec <code>[wccfr_prix_reference]</code>. Désactivez ensuite la mention automatique dans Réglages, pour ne pas l\'afficher deux fois. Hors d\'une fiche produit, précisez le produit : <code>[wccfr_prix_reference product_id="123"]</code>.', 'conforme-fr' ),
			),
			'mention-absente'   => array(
				'question' => __( 'La mention Omnibus ne s\'affiche pas sur ma fiche produit', 'conforme-fr' ),
				'answer'   => __( 'Elle n\'apparaît que sur les produits en promotion. Vérifiez que le module et la mention sont activés dans Réglages, puis que votre thème utilise les emplacements WooCommerce standards. Sinon, utilisez le shortcode ou le bloc.', 'conforme-fr' ),
			),
			'options-tierces'   => array(
				'question' => __( 'Mes options produit viennent d\'un autre plugin : sont-elles détectées ?', 'conforme-fr' ),
				'answer'   => __( 'Le diagnostic couvre les variations natives de WooCommerce. Pour un plugin d\'options tiers, une intégration est nécessaire : votre développeur peut utiliser le filtre <code>wccfr_precontractuel_paid_option_findings</code>.', 'conforme-fr' ),
			),
			'position-mentions' => array(
				'question' => __( 'Où régler la position des mentions sur la fiche produit ?', 'conforme-fr' ),
				'answer'   => __( 'Dans Réglages › Mentions sur la boutique. Un aperçu montre le résultat en direct.', 'conforme-fr' ),
			),
			'garantie'          => array(
				'question' => __( 'Le plugin garantit-il ma conformité juridique ?', 'conforme-fr' ),
				'answer'   => __( 'Non. Il automatise des mentions et signale des écarts, mais la validation finale reste celle du marchand ou de son conseil.', 'conforme-fr' ),
			),
		);
	}

	/**
	 * What the support needs to know. Never the license key.
	 */
	private function get_system_info(): string {
		$license_state = $this->license_manager->get_state();
		$theme         = wp_get_theme();
		$modules       = array_filter(
			array_keys( $this->module_loader->all() ),
			fn( string $id ): bool => $this->module_loader->is_booted( $id )
		);

		$lines = array(
			'Conformité FR'     => WCCFR_VERSION,
			'Conformité FR Pro' => defined( 'WCCFR_PRO_VERSION' ) ? WCCFR_PRO_VERSION : __( 'non installé', 'conforme-fr' ),
			'Facturation'       => defined( 'WCCFR_FACTURIO_VERSION' ) ? WCCFR_FACTURIO_VERSION : __( 'non installé', 'conforme-fr' ),
			'WordPress'         => get_bloginfo( 'version' ),
			'WooCommerce'       => defined( 'WC_VERSION' ) ? WC_VERSION : __( 'non installé', 'conforme-fr' ),
			'PHP'               => PHP_VERSION,
			'Thème'             => trim( $theme->get( 'Name' ) . ' ' . $theme->get( 'Version' ) ),
			'Langue'            => get_locale(),
			'Domaine'           => $this->license_manager->get_current_domain(),
			'Licence'           => $license_state->get_status_label() . ' (' . Formatting::plan_label( $license_state->get_plan() ) . ')',
			'Modules chargés'   => array() !== $modules ? implode( ', ', $modules ) : __( 'aucun', 'conforme-fr' ),
		);

		return implode(
			"\n",
			array_map(
				static fn( string $name, string $value ): string => $name . ' : ' . $value,
				array_keys( $lines ),
				array_map( 'strval', $lines )
			)
		);
	}
}
