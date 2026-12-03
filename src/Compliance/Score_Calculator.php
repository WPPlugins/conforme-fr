<?php
/**
 * Compliance score calculator.
 *
 * @package WCCFR
 */

namespace WCCFR\Compliance;

use WCCFR\Database\Price_History_Table;
use WCCFR\Licensing\License_Manager;
use WCCFR\Module_Loader;
use WCCFR\Modules\Omnibus\Module as Omnibus_Module;
use WCCFR\Modules\Omnibus\Price_History;
use WCCFR\Support\WooCommerce;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Score_Calculator {
	/**
	 * Mentions légales, confidentialité, CGV, retours.
	 */
	private const LEGAL_PAGE_COUNT = 4;

	private WooCommerce $woocommerce;

	private License_Manager $license_manager;

	private Module_Loader $module_loader;

	private Price_History_Table $price_history_table;

	public function __construct( WooCommerce $woocommerce, License_Manager $license_manager, Module_Loader $module_loader, Price_History_Table $price_history_table ) {
		$this->woocommerce         = $woocommerce;
		$this->license_manager     = $license_manager;
		$this->module_loader       = $module_loader;
		$this->price_history_table = $price_history_table;
	}

	/**
	 * Returns the dashboard score.
	 *
	 * @param Compliance_Item[]|null $items Optional already-built item list.
	 */
	public function get_score( ?array $items = null ): int {
		$items = $items ?? $this->get_items();
		$total = 0;
		$count = 0;

		foreach ( $items as $item ) {
			if ( ! $item->counts_towards_score() ) {
				continue;
			}

			$total += $item->get_score_value();
			++$count;
		}

		if ( 0 === $count ) {
			return 0;
		}

		return (int) round( $total / $count );
	}

	/**
	 * Returns all compliance items.
	 *
	 * @return Compliance_Item[]
	 */
	public function get_items(): array {
		return array(
			$this->get_environment_item(),
			$this->get_omnibus_item(),
			$this->get_precontractual_item(),
			$this->get_agec_item(),
			$this->get_accessibility_item(),
			$this->get_legal_pages_item(),
			$this->get_facturio_item(),
		);
	}

	/**
	 * Returns only the items that represent a real compliance obligation,
	 * excluding the technical "WooCommerce environment" item - useful for
	 * a fixed-size obligations grid on the dashboard.
	 *
	 * @param Compliance_Item[]|null $items Optional already-built item list.
	 * @return Compliance_Item[]
	 */
	public function get_obligation_items( ?array $items = null ): array {
		$items = $items ?? $this->get_items();

		return array_values(
			array_filter(
				$items,
				static function ( Compliance_Item $item ): bool {
					return '' !== $item->get_module_id();
				}
			)
		);
	}

	/**
	 * Returns the number of items for a status.
	 *
	 * @param string                 $status Status to count.
	 * @param Compliance_Item[]|null $items  Optional already-built item list.
	 */
	public function count_by_status( string $status, ?array $items = null ): int {
		$items = $items ?? $this->get_items();
		$count = 0;

		foreach ( $items as $item ) {
			if ( $status === $item->get_status() ) {
				++$count;
			}
		}

		return $count;
	}

	private function get_environment_item(): Compliance_Item {
		if ( ! $this->woocommerce->is_active() ) {
			return new Compliance_Item(
				array(
					'id'           => 'woocommerce_environment',
					'title'        => __( 'Environnement WooCommerce', 'conforme-fr' ),
					'status'       => Compliance_Item::STATUS_ACTION,
					'summary'      => __( 'WooCommerce est absent.', 'conforme-fr' ),
					'details'      => __( 'Les modules e-commerce restent inactifs tant que WooCommerce n\'est pas actif.', 'conforme-fr' ),
					'action_label' => __( 'Installer WooCommerce', 'conforme-fr' ),
					'action_url'   => admin_url( 'plugin-install.php?s=woocommerce&tab=search&type=term' ),
				)
			);
		}

		if ( ! $this->woocommerce->is_supported() ) {
			return new Compliance_Item(
				array(
					'id'           => 'woocommerce_environment',
					'title'        => __( 'Environnement WooCommerce', 'conforme-fr' ),
					'status'       => Compliance_Item::STATUS_WARNING,
					'summary'      => $this->woocommerce->get_status_label(),
					'details'      => __( 'La cible conseillée est WooCommerce 8.3 ou plus récente pour HPOS et les blocs modernes.', 'conforme-fr' ),
					'action_label' => __( 'Voir les extensions', 'conforme-fr' ),
					'action_url'   => admin_url( 'plugins.php' ),
				)
			);
		}

		return new Compliance_Item(
			array(
				'id'      => 'woocommerce_environment',
				'title'   => __( 'Environnement WooCommerce', 'conforme-fr' ),
				'status'  => Compliance_Item::STATUS_OK,
				'summary' => $this->woocommerce->get_status_label(),
				'details' => __( 'La base technique est compatible avec les modules e-commerce.', 'conforme-fr' ),
			)
		);
	}

	private function get_omnibus_item(): Compliance_Item {
		if ( ! $this->module_loader->is_enabled( 'omnibus' ) ) {
			return new Compliance_Item(
				array(
					'id'           => 'omnibus_reference_price',
					'module_id'    => 'omnibus',
					'title'        => __( 'Omnibus - prix de référence 30 jours', 'conforme-fr' ),
					'status'       => Compliance_Item::STATUS_ACTION,
					'summary'      => __( 'Le module Omnibus est désactivé.', 'conforme-fr' ),
					'details'      => __( 'Activez le module pour enregistrer l\'historique des prix et afficher la mention réglementaire.', 'conforme-fr' ),
					'action_label' => __( 'Ouvrir les réglages', 'conforme-fr' ),
					'action_url'   => admin_url( 'admin.php?page=wccfr-settings' ),
				)
			);
		}

		if ( ! $this->module_loader->is_booted( 'omnibus' ) ) {
			return new Compliance_Item(
				array(
					'id'           => 'omnibus_reference_price',
					'module_id'    => 'omnibus',
					'title'        => __( 'Omnibus - prix de référence 30 jours', 'conforme-fr' ),
					'status'       => Compliance_Item::STATUS_ACTION,
					'summary'      => __( 'Le module Omnibus ne peut pas démarrer.', 'conforme-fr' ),
					'details'      => __( 'Vérifiez que WooCommerce est actif et suffisamment récent.', 'conforme-fr' ),
					'action_label' => __( 'Voir les réglages', 'conforme-fr' ),
					'action_url'   => admin_url( 'admin.php?page=wccfr-settings' ),
				)
			);
		}

		$missing = $this->get_missing_references();

		if ( $missing['count'] > 0 ) {
			return new Compliance_Item(
				array(
					'id'           => 'omnibus_reference_price',
					'module_id'    => 'omnibus',
					'title'        => __( 'Omnibus - prix de référence 30 jours', 'conforme-fr' ),
					'status'       => Compliance_Item::STATUS_WARNING,
					'summary'      => sprintf(
						/* translators: %s: number of products. */
						_n( '%s promotion sans prix de référence connu.', '%s promotions sans prix de référence connu.', $missing['count'], 'conforme-fr' ),
						number_format_i18n( $missing['count'] )
					),
					'details'      => $this->get_missing_details( $missing['ids'] ),
					'action_label' => __( 'Voir le produit', 'conforme-fr' ),
					'action_url'   => array() !== $missing['ids'] ? (string) get_edit_post_link( $missing['ids'][0], 'url' ) : admin_url( 'edit.php?post_type=product' ),
				)
			);
		}

		$snapshot_count = $this->price_history_table->count();

		if ( $snapshot_count <= 0 ) {
			return new Compliance_Item(
				array(
					'id'           => 'omnibus_reference_price',
					'module_id'    => 'omnibus',
					'title'        => __( 'Omnibus - prix de référence 30 jours', 'conforme-fr' ),
					'status'       => Compliance_Item::STATUS_WARNING,
					'summary'      => __( 'Le module est actif, mais aucun prix n\'a encore été capturé.', 'conforme-fr' ),
					'details'      => __( 'Sauvegardez un produit ou laissez tourner le snapshot initial Action Scheduler.', 'conforme-fr' ),
					'action_label' => __( 'Voir les produits', 'conforme-fr' ),
					'action_url'   => admin_url( 'edit.php?post_type=product' ),
				)
			);
		}

		return new Compliance_Item(
			array(
				'id'           => 'omnibus_reference_price',
				'module_id'    => 'omnibus',
				'title'        => __( 'Omnibus - prix de référence 30 jours', 'conforme-fr' ),
				'status'       => Compliance_Item::STATUS_OK,
				'summary'      => sprintf(
					/* translators: %d: snapshot count. */
					_n( '%d capture de prix enregistrée.', '%d captures de prix enregistrées.', $snapshot_count, 'conforme-fr' ),
					$snapshot_count
				),
				'details'      => $this->get_omnibus_details(),
				'action_label' => __( 'Voir les produits', 'conforme-fr' ),
				'action_url'   => admin_url( 'edit.php?post_type=product' ),
			)
		);
	}

	private function get_omnibus_details(): string {
		if ( ! Omnibus_Module::is_display_enabled() ) {
			return __( 'Affichage automatique désactivé : la mention n\'apparaît que là où vous insérez le shortcode ou le bloc.', 'conforme-fr' );
		}

		$on_sale = $this->count_products_on_sale();

		if ( 0 === $on_sale ) {
			return __( 'Aucun produit en promotion. La mention s\'affichera automatiquement sur les prochains.', 'conforme-fr' );
		}

		return sprintf(
			/* translators: %s: number of products on sale. */
			_n( 'Le prix de référence s\'affiche automatiquement sur %s produit en promotion.', 'Le prix de référence s\'affiche automatiquement sur vos %s produits en promotion.', $on_sale, 'conforme-fr' ),
			number_format_i18n( $on_sale )
		);
	}

	/**
	 * Promotions whose reference price is unknown, as listed by the daily
	 * check of the Omnibus module.
	 *
	 * @return array{count: int, ids: int[]}
	 */
	private function get_missing_references(): array {
		$stored = get_option( Price_History::MISSING_OPTION );

		if ( ! is_array( $stored ) || empty( $stored['count'] ) ) {
			return array(
				'count' => 0,
				'ids'   => array(),
			);
		}

		$ids = array_values(
			array_filter(
				array_map( 'absint', (array) ( $stored['ids'] ?? array() ) ),
				static fn( int $id ): bool => 'publish' === get_post_status( $id )
			)
		);

		return array(
			'count' => max( count( $ids ), (int) $stored['count'] ),
			'ids'   => $ids,
		);
	}

	/**
	 * What to do about promotions without a reference price.
	 *
	 * @param int[] $ids Products on sale without a reference price.
	 */
	private function get_missing_details( array $ids ): string {
		$names = array_map( static fn( int $id ): string => get_the_title( $id ), array_slice( $ids, 0, 3 ) );

		return trim(
			__( 'La mention n\'apparaît pas sur ces produits : leur promotion a commencé avant que le plugin enregistre leur prix, le prix de référence est donc inconnu. Une réduction annoncée sans prix de référence peut être sanctionnée : terminez ces promotions, ou vérifiez leur prix de référence vous-même.', 'conforme-fr' )
			. ( array() !== $names ? ' ' . sprintf( /* translators: %s: product names. */ __( 'Par exemple : %s.', 'conforme-fr' ), implode( ', ', $names ) ) : '' )
		);
	}

	/**
	 * Published products on sale. WooCommerce's own list also holds the IDs of
	 * the variations.
	 */
	private function count_products_on_sale(): int {
		if ( ! function_exists( 'wc_get_product_ids_on_sale' ) ) {
			return 0;
		}

		$ids = array_filter( array_map( 'absint', wc_get_product_ids_on_sale() ) );

		if ( array() === $ids ) {
			return 0;
		}

		$query = new \WP_Query(
			array(
				'post_type'      => 'product',
				'post_status'    => 'publish',
				'post__in'       => $ids,
				'posts_per_page' => 1,
				'fields'         => 'ids',
			)
		);

		return (int) $query->found_posts;
	}

	private function get_precontractual_item(): Compliance_Item {
		if ( ! $this->module_loader->is_enabled( 'precontractuel' ) ) {
			return new Compliance_Item(
				array(
					'id'           => 'precontractual_notice',
					'module_id'    => 'precontractuel',
					'title'        => __( 'Infos avant achat', 'conforme-fr' ),
					'status'       => Compliance_Item::STATUS_ACTION,
					'summary'      => __( 'Le module Infos avant achat est désactivé.', 'conforme-fr' ),
					'details'      => __( 'Ce module couvre la rétractation, le formulaire type, les avis clients et les options payantes présélectionnées.', 'conforme-fr' ),
					'action_label' => __( 'Ouvrir les réglages', 'conforme-fr' ),
					'action_url'   => admin_url( 'admin.php?page=wccfr-settings' ),
				)
			);
		}

		if ( ! $this->module_loader->is_booted( 'precontractuel' ) ) {
			return new Compliance_Item(
				array(
					'id'           => 'precontractual_notice',
					'module_id'    => 'precontractuel',
					'title'        => __( 'Infos avant achat', 'conforme-fr' ),
					'status'       => Compliance_Item::STATUS_ACTION,
					'summary'      => __( 'Le module Infos avant achat ne peut pas démarrer.', 'conforme-fr' ),
					'details'      => __( 'Vérifiez que WooCommerce est actif et suffisamment récent.', 'conforme-fr' ),
					'action_label' => __( 'Voir les réglages', 'conforme-fr' ),
					'action_url'   => admin_url( 'admin.php?page=wccfr-settings' ),
				)
			);
		}

		$scan_result  = get_option( 'wccfr_precontractuel_paid_options_scan', array() );
		$scan_result  = is_array( $scan_result ) ? $scan_result : array();
		$generated_at = isset( $scan_result['generated_at'] ) ? absint( $scan_result['generated_at'] ) : 0;

		// Findings the merchant has explicitly marked "not an anomaly" don't
		// count against the compliance score - see Paid_Options_Admin, which
		// owns the same dismissal option and composite key scheme.
		$findings      = isset( $scan_result['findings'] ) && is_array( $scan_result['findings'] ) ? $scan_result['findings'] : array();
		$dismissed     = get_option( 'wccfr_precontractuel_paid_options_dismissed', array() );
		$dismissed     = is_array( $dismissed ) ? array_map( 'strval', $dismissed ) : array();
		$finding_count = 0;

		foreach ( $findings as $finding ) {
			if ( ! is_array( $finding ) ) {
				continue;
			}

			$key = absint( $finding['product_id'] ?? 0 ) . ':' . absint( $finding['default_variation_id'] ?? 0 );

			if ( ! in_array( $key, $dismissed, true ) ) {
				++$finding_count;
			}
		}

		if ( $generated_at <= 0 ) {
			return new Compliance_Item(
				array(
					'id'           => 'precontractual_notice',
					'module_id'    => 'precontractuel',
					'title'        => __( 'Infos avant achat', 'conforme-fr' ),
					'status'       => Compliance_Item::STATUS_WARNING,
					'summary'      => __( 'Encart rétractation disponible, scan options payantes non lancé.', 'conforme-fr' ),
					'details'      => __( 'Lancez le diagnostic pour vérifier les variations par défaut potentiellement payantes.', 'conforme-fr' ),
					'action_label' => __( 'Lancer le diagnostic', 'conforme-fr' ),
					'action_url'   => admin_url( 'admin.php?page=wccfr-precontractuel' ),
				)
			);
		}

		if ( $finding_count > 0 ) {
			return new Compliance_Item(
				array(
					'id'           => 'precontractual_notice',
					'module_id'    => 'precontractuel',
					'title'        => __( 'Infos avant achat', 'conforme-fr' ),
					'status'       => Compliance_Item::STATUS_WARNING,
					'summary'      => sprintf(
						/* translators: %d: finding count. */
						_n( '%d produit suspect détecté.', '%d produits suspects détectés.', $finding_count, 'conforme-fr' ),
						$finding_count
					),
					'details'      => __( 'Vérifiez les variations par défaut plus chères que l\'option la moins chère.', 'conforme-fr' ),
					'action_label' => __( 'Voir le diagnostic', 'conforme-fr' ),
					'action_url'   => admin_url( 'admin.php?page=wccfr-precontractuel' ),
				)
			);
		}

		return new Compliance_Item(
			array(
				'id'           => 'precontractual_notice',
				'module_id'    => 'precontractuel',
				'title'        => __( 'Infos avant achat', 'conforme-fr' ),
				'status'       => Compliance_Item::STATUS_OK,
				'summary'      => __( 'Encart rétractation, avis clients et diagnostic options OK.', 'conforme-fr' ),
				'details'      => __( 'Checkout classique, checkout blocs, formulaire type et mention avis sont disponibles. Aucun produit suspect dans le dernier scan.', 'conforme-fr' ),
				'action_label' => __( 'Voir le diagnostic', 'conforme-fr' ),
				'action_url'   => admin_url( 'admin.php?page=wccfr-precontractuel' ),
			)
		);
	}

	private function get_agec_item(): Compliance_Item {
		if ( ! $this->license_manager->can_use_pro() ) {
			return new Compliance_Item(
				array(
					'id'           => 'agec_product_data',
					'module_id'    => 'agec',
					'title'        => __( 'AGEC - informations produit', 'conforme-fr' ),
					'status'       => Compliance_Item::STATUS_LOCKED,
					'summary'      => __( 'Fonctionnalité Pro verrouillée.', 'conforme-fr' ),
					'details'      => __( 'Champs Triman, consignes de tri, indices et substances dangereuses.', 'conforme-fr' ),
					'action_label' => __( 'Configurer la licence', 'conforme-fr' ),
					'action_url'   => admin_url( 'admin.php?page=wccfr-settings' ),
					'is_pro'       => true,
				)
			);
		}

		if ( ! $this->module_loader->is_enabled( 'agec' ) ) {
			return new Compliance_Item(
				array(
					'id'           => 'agec_product_data',
					'module_id'    => 'agec',
					'title'        => __( 'AGEC - informations produit', 'conforme-fr' ),
					'status'       => Compliance_Item::STATUS_ACTION,
					'summary'      => __( 'Le module AGEC est désactivé.', 'conforme-fr' ),
					'details'      => __( 'Activez le module pour saisir et afficher les informations environnementales des produits concernés.', 'conforme-fr' ),
					'action_label' => __( 'Ouvrir les réglages', 'conforme-fr' ),
					'action_url'   => admin_url( 'admin.php?page=wccfr-settings' ),
					'is_pro'       => true,
				)
			);
		}

		if ( ! $this->module_loader->is_booted( 'agec' ) ) {
			return new Compliance_Item(
				array(
					'id'           => 'agec_product_data',
					'module_id'    => 'agec',
					'title'        => __( 'AGEC - informations produit', 'conforme-fr' ),
					'status'       => Compliance_Item::STATUS_ACTION,
					'summary'      => __( 'Le module AGEC ne peut pas démarrer.', 'conforme-fr' ),
					'details'      => __( 'Vérifiez que WooCommerce est actif, compatible et que la licence Pro est valide.', 'conforme-fr' ),
					'action_label' => __( 'Voir les réglages', 'conforme-fr' ),
					'action_url'   => admin_url( 'admin.php?page=wccfr-settings' ),
					'is_pro'       => true,
				)
			);
		}

		$has_configured_products = $this->has_agec_product_data();

		if ( ! $has_configured_products ) {
			return new Compliance_Item(
				array(
					'id'           => 'agec_product_data',
					'module_id'    => 'agec',
					'title'        => __( 'AGEC - informations produit', 'conforme-fr' ),
					'status'       => Compliance_Item::STATUS_WARNING,
					'summary'      => __( 'Module actif, aucun produit renseigné.', 'conforme-fr' ),
					'details'      => __( 'Ouvrez un produit puis complétez l\'onglet Données produit > Conformité FR.', 'conforme-fr' ),
					'action_label' => __( 'Importer AGEC', 'conforme-fr' ),
					'action_url'   => admin_url( 'admin.php?page=wccfr-agec' ),
					'is_pro'       => true,
				)
			);
		}

		return new Compliance_Item(
			array(
				'id'           => 'agec_product_data',
				'module_id'    => 'agec',
				'title'        => __( 'AGEC - informations produit', 'conforme-fr' ),
				'status'       => Compliance_Item::STATUS_OK,
				'summary'      => __( 'Au moins un produit contient des données AGEC.', 'conforme-fr' ),
				'details'      => __( 'Le bloc peut s\'afficher automatiquement sur fiche produit, via shortcode ou via bloc Gutenberg.', 'conforme-fr' ),
				'action_label' => __( 'Importer AGEC', 'conforme-fr' ),
				'action_url'   => admin_url( 'admin.php?page=wccfr-agec' ),
				'is_pro'       => true,
			)
		);
	}

	/**
	 * Whether at least one product carries AGEC data.
	 *
	 * The free plugin has no knowledge of the Pro plugin's AGEC meta keys -
	 * it only knows whether *something* answered the question. The Pro
	 * plugin's Agec\Module hooks its own Product_Meta lookup onto this
	 * filter (see Agec\Module::boot()); if the Pro plugin is absent or the
	 * AGEC module hasn't booted, no callback is registered and this
	 * correctly falls back to `false` instead of a fatal "class not found".
	 */
	private function has_agec_product_data(): bool {
		$cached = get_transient( 'wccfr_agec_has_product_data' );

		if ( 'yes' === $cached ) {
			return true;
		}

		if ( 'no' === $cached ) {
			return false;
		}

		$has_data = (bool) apply_filters( 'wccfr_agec_has_product_data', false );

		set_transient( 'wccfr_agec_has_product_data', $has_data ? 'yes' : 'no', 5 * MINUTE_IN_SECONDS );

		return $has_data;
	}

	private function get_accessibility_item(): Compliance_Item {
		if ( ! $this->license_manager->can_use_pro() ) {
			return new Compliance_Item(
				array(
					'id'           => 'accessibility_statement',
					'module_id'    => 'accessibilite',
					'title'        => __( 'Accessibilité RGAA / EAA', 'conforme-fr' ),
					'status'       => Compliance_Item::STATUS_LOCKED,
					'summary'      => __( 'Fonctionnalité Pro verrouillée.', 'conforme-fr' ),
					'details'      => __( 'Déclaration d\'accessibilité, mention de conformité et futur scan assisté.', 'conforme-fr' ),
					'action_label' => __( 'Configurer la licence', 'conforme-fr' ),
					'action_url'   => admin_url( 'admin.php?page=wccfr-settings' ),
					'is_pro'       => true,
				)
			);
		}

		if ( ! $this->module_loader->is_enabled( 'accessibilite' ) ) {
			return new Compliance_Item(
				array(
					'id'           => 'accessibility_statement',
					'module_id'    => 'accessibilite',
					'title'        => __( 'Accessibilité RGAA / EAA', 'conforme-fr' ),
					'status'       => Compliance_Item::STATUS_ACTION,
					'summary'      => __( 'Le module Accessibilité est désactivé.', 'conforme-fr' ),
					'details'      => __( 'Activez le module pour préparer la déclaration d\'accessibilité.', 'conforme-fr' ),
					'action_label' => __( 'Ouvrir les réglages', 'conforme-fr' ),
					'action_url'   => admin_url( 'admin.php?page=wccfr-settings' ),
					'is_pro'       => true,
				)
			);
		}

		if ( ! $this->module_loader->is_booted( 'accessibilite' ) ) {
			return new Compliance_Item(
				array(
					'id'           => 'accessibility_statement',
					'module_id'    => 'accessibilite',
					'title'        => __( 'Accessibilité RGAA / EAA', 'conforme-fr' ),
					'status'       => Compliance_Item::STATUS_ACTION,
					'summary'      => __( 'Le module Accessibilité ne peut pas démarrer.', 'conforme-fr' ),
					'details'      => __( 'Vérifiez que la licence Pro est valide.', 'conforme-fr' ),
					'action_label' => __( 'Voir les réglages', 'conforme-fr' ),
					'action_url'   => admin_url( 'admin.php?page=wccfr-settings' ),
					'is_pro'       => true,
				)
			);
		}

		$settings = get_option( 'wccfr_accessibility_statement', array() );
		$settings = is_array( $settings ) ? $settings : array();
		$page_id  = absint( $settings['statement_page_id'] ?? 0 );
		$scan     = get_option( 'wccfr_accessibility_scan', array() );
		$scan     = is_array( $scan ) ? $scan : array();
		$result   = isset( $scan['result'] ) && is_array( $scan['result'] ) ? $scan['result'] : array();
		$summary  = isset( $result['summary'] ) && is_array( $result['summary'] ) ? $result['summary'] : array();
		$pages    = isset( $result['pages'] ) && is_array( $result['pages'] ) ? $result['pages'] : array();

		if ( $page_id <= 0 || ! get_post( $page_id ) ) {
			return new Compliance_Item(
				array(
					'id'           => 'accessibility_statement',
					'module_id'    => 'accessibilite',
					'title'        => __( 'Accessibilité RGAA / EAA', 'conforme-fr' ),
					'status'       => Compliance_Item::STATUS_WARNING,
					'summary'      => __( 'Déclaration à configurer.', 'conforme-fr' ),
					'details'      => __( 'Renseignez les informations d\'audit puis générez la page de déclaration.', 'conforme-fr' ),
					'action_label' => __( 'Configurer', 'conforme-fr' ),
					'action_url'   => admin_url( 'admin.php?page=wccfr-accessibilite' ),
					'is_pro'       => true,
				)
			);
		}

		if ( array() === $pages ) {
			return new Compliance_Item(
				array(
					'id'           => 'accessibility_statement',
					'module_id'    => 'accessibilite',
					'title'        => __( 'Accessibilité RGAA / EAA', 'conforme-fr' ),
					'status'       => Compliance_Item::STATUS_ACTION,
					'summary'      => __( 'Déclaration générée, scan à lancer.', 'conforme-fr' ),
					'details'      => __( 'Lancez le scan automatique pour obtenir une première liste de corrections prioritaires.', 'conforme-fr' ),
					'action_label' => __( 'Lancer le scan', 'conforme-fr' ),
					'action_url'   => admin_url( 'admin.php?page=wccfr-accessibilite' ),
					'is_pro'       => true,
				)
			);
		}

		$issue_count    = absint( $summary['issueCount'] ?? 0 );
		$critical_count = absint( $summary['criticalCount'] ?? 0 );

		if ( $issue_count > 0 ) {
			return new Compliance_Item(
				array(
					'id'           => 'accessibility_statement',
					'module_id'    => 'accessibilite',
					'title'        => __( 'Accessibilité RGAA / EAA', 'conforme-fr' ),
					'status'       => Compliance_Item::STATUS_WARNING,
					'summary'      => sprintf(
						/* translators: 1: issue count, 2: critical issue count. */
						__( 'Scan terminé : %1$d points détectés, dont %2$d critiques.', 'conforme-fr' ),
						$issue_count,
						$critical_count
					),
					'details'      => __( 'Consultez les résultats du scan automatique et corrigez les points prioritaires. Un audit RGAA complet reste nécessaire pour valider la conformité.', 'conforme-fr' ),
					'action_label' => __( 'Voir les résultats', 'conforme-fr' ),
					'action_url'   => admin_url( 'admin.php?page=wccfr-accessibilite' ),
					'is_pro'       => true,
				)
			);
		}

		return new Compliance_Item(
			array(
				'id'           => 'accessibility_statement',
				'module_id'    => 'accessibilite',
				'title'        => __( 'Accessibilité RGAA / EAA', 'conforme-fr' ),
				'status'       => Compliance_Item::STATUS_OK,
				'summary'      => __( 'Déclaration générée et scan automatique sans signal prioritaire.', 'conforme-fr' ),
				'details'      => __( 'Le scan automatique ne détecte pas de point prioritaire. Un audit RGAA complet reste nécessaire pour valider la conformité.', 'conforme-fr' ),
				'action_label' => __( 'Voir la déclaration', 'conforme-fr' ),
				'action_url'   => get_edit_post_link( $page_id ) ?: admin_url( 'admin.php?page=wccfr-accessibilite' ),
				'is_pro'       => true,
			)
		);
	}

	private function get_legal_pages_item(): Compliance_Item {
		$data = array(
			'id'           => 'legal_pages',
			'module_id'    => 'legal_pages',
			'title'        => __( 'Pages légales', 'conforme-fr' ),
			'details'      => __( 'Modèles de mentions légales, CGV, confidentialité et retours, à relire avant publication.', 'conforme-fr' ),
			'action_label' => __( 'Ouvrir les réglages', 'conforme-fr' ),
			'action_url'   => admin_url( 'admin.php?page=wccfr-settings' ),
			'is_pro'       => true,
		);

		if ( ! $this->license_manager->has_feature( 'legal_templates' ) ) {
			return new Compliance_Item(
				array_merge(
					$data,
					array(
						'status'       => Compliance_Item::STATUS_LOCKED,
						'summary'      => __( 'Fonctionnalité Pro verrouillée.', 'conforme-fr' ),
						'action_label' => __( 'Configurer la licence', 'conforme-fr' ),
					)
				)
			);
		}

		if ( ! $this->module_loader->is_booted( 'legal_pages' ) ) {
			return new Compliance_Item(
				array_merge(
					$data,
					array(
						'status'  => Compliance_Item::STATUS_ACTION,
						'summary' => $this->module_loader->is_enabled( 'legal_pages' )
							? __( 'Le module Pages légales ne peut pas démarrer.', 'conforme-fr' )
							: __( 'Le module Pages légales est désactivé.', 'conforme-fr' ),
					)
				)
			);
		}

		$page_ids  = get_option( 'wccfr_legal_pages_page_ids', array() );
		$page_ids  = is_array( $page_ids ) ? array_filter( array_map( 'absint', $page_ids ) ) : array();
		$published = count( array_filter( $page_ids, static fn( int $page_id ): bool => 'publish' === get_post_status( $page_id ) ) );
		$data      = array_merge(
			$data,
			array(
				'action_label' => __( 'Voir les pages', 'conforme-fr' ),
				'action_url'   => admin_url( 'admin.php?page=wccfr-legal-pages' ),
			)
		);

		if ( $published < self::LEGAL_PAGE_COUNT ) {
			return new Compliance_Item(
				array_merge(
					$data,
					array(
						'status'  => Compliance_Item::STATUS_WARNING,
						/* translators: 1: published pages, 2: total. */
						'summary' => sprintf( __( 'Pages légales en ligne : %1$d sur %2$d.', 'conforme-fr' ), $published, self::LEGAL_PAGE_COUNT ),
					)
				)
			);
		}

		return new Compliance_Item(
			array_merge(
				$data,
				array(
					'status'  => Compliance_Item::STATUS_OK,
					'summary' => __( 'Vos pages légales sont en ligne.', 'conforme-fr' ),
					'details' => __( 'Vos pages légales sont en ligne. Relisez-les quand votre activité ou un modèle change.', 'conforme-fr' ),
				)
			)
		);
	}

	/**
	 * The Facturio module lives in its own companion plugin
	 * (wc-conformite-fr-facturio) since the 2026-08 extraction, so this
	 * plugin has no direct class to query. It asks via a filter instead,
	 * the same cross-plugin pattern already used for AGEC product data
	 * (see has_agec_product_data()) - if the companion plugin isn't
	 * installed or hasn't booted, no callback answers and this falls back
	 * to "not installed" rather than a fatal error.
	 */
	private function get_facturio_item(): Compliance_Item {
		if ( ! $this->license_manager->has_feature( 'facturio_validation' ) ) {
			return new Compliance_Item(
				array(
					'id'           => 'facturio_electronic_invoicing',
					'module_id'    => 'facturio',
					'title'        => __( 'Facturation électronique', 'conforme-fr' ),
					'status'       => Compliance_Item::STATUS_LOCKED,
					'summary'      => __( 'Fonctionnalité du plan Facturation, verrouillée.', 'conforme-fr' ),
					'details'      => __( 'Génération, validation et numérotation légale des factures Factur-X.', 'conforme-fr' ),
					'action_label' => __( 'Configurer la licence', 'conforme-fr' ),
					'action_url'   => admin_url( 'admin.php?page=wccfr-settings' ),
					'is_pro'       => true,
				)
			);
		}

		/**
		 * Filters the Facturio module's dashboard status.
		 *
		 * @param array<string, mixed>|null $status Null when the Facturio
		 *                                           companion plugin hasn't
		 *                                           registered a listener
		 *                                           (not installed/booted).
		 */
		$status = apply_filters( 'wccfr_facturio_dashboard_status', null );

		if ( ! is_array( $status ) ) {
			return new Compliance_Item(
				array(
					'id'           => 'facturio_electronic_invoicing',
					'module_id'    => 'facturio',
					'title'        => __( 'Facturation électronique', 'conforme-fr' ),
					'status'       => Compliance_Item::STATUS_ACTION,
					'summary'      => __( 'Le plugin compagnon Facturation électronique n\'est pas installé.', 'conforme-fr' ),
					'details'      => __( 'Téléchargez-le depuis votre espace client puis activez-le en plus de ce plugin.', 'conforme-fr' ),
					'action_label' => __( 'Ouvrir mon compte', 'conforme-fr' ),
					'action_url'   => WCCFR_CUSTOMER_ACCOUNT_URL,
					'is_pro'       => true,
				)
			);
		}

		if ( empty( $status['configured'] ) ) {
			return new Compliance_Item(
				array(
					'id'           => 'facturio_electronic_invoicing',
					'module_id'    => 'facturio',
					'title'        => __( 'Facturation électronique', 'conforme-fr' ),
					'status'       => Compliance_Item::STATUS_WARNING,
					'summary'      => __( 'Numérotation légale à configurer.', 'conforme-fr' ),
					'details'      => __( 'Réglez le préfixe et le compteur de départ avant la première émission de l\'année.', 'conforme-fr' ),
					'action_label' => __( 'Configurer', 'conforme-fr' ),
					'action_url'   => admin_url( 'admin.php?page=wccfr-facturio' ),
					'is_pro'       => true,
				)
			);
		}

		$document_count = absint( $status['document_count'] ?? 0 );

		return new Compliance_Item(
			array(
				'id'           => 'facturio_electronic_invoicing',
				'module_id'    => 'facturio',
				'title'        => __( 'Facturation électronique', 'conforme-fr' ),
				'status'       => Compliance_Item::STATUS_OK,
				'summary'      => sprintf(
					/* translators: %d: number of issued documents. */
					_n( 'Numérotation configurée, %d document émis.', 'Numérotation configurée, %d documents émis.', $document_count, 'conforme-fr' ),
					$document_count
				),
				'details'      => __( 'Chaque facture et avoir Factur-X reste validé et numéroté avant émission.', 'conforme-fr' ),
				'action_label' => __( 'Voir les documents', 'conforme-fr' ),
				'action_url'   => admin_url( 'admin.php?page=wccfr-facturio' ),
				'is_pro'       => true,
			)
		);
	}
}
