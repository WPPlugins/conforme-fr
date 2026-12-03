<?php
/**
 * What the free plugin can honestly say about an obligation it does not follow.
 *
 * @package WCCFR
 */

namespace WCCFR\Compliance;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Only facts read on this site. Anything that would need the paid module to be
 * known is described as not followed, never guessed.
 */
final class Locked_Preview {
	/**
	 * @param string $module_id Module identifier.
	 *
	 * @return array{finding:string,fix:string}
	 */
	public function get( string $module_id ): array {
		return match ( $module_id ) {
			'agec' => array(
				'finding' => $this->get_agec_finding(),
				'fix'     => __( 'Pro ajoute les champs Triman, consignes de tri et substances aux fiches concernées.', 'conforme-fr' ),
			),
			'accessibilite' => array(
				'finding' => $this->get_accessibility_finding(),
				'fix'     => __( 'Pro prépare le document à publier et scanne vos pages.', 'conforme-fr' ),
			),
			'legal_pages' => array(
				'finding' => $this->get_legal_pages_finding(),
				'fix'     => __( 'Pro prépare mentions légales, CGV, confidentialité et retours, à relire avant publication.', 'conforme-fr' ),
			),
			'facturio' => array(
				'finding' => __( 'Le format de vos factures n\'est pas suivi.', 'conforme-fr' ),
				'fix'     => __( 'Le module Facturation émet des factures Factur-X avec une numérotation continue.', 'conforme-fr' ),
			),
			default => array(
				'finding' => __( 'Cette obligation n\'est pas suivie.', 'conforme-fr' ),
				'fix'     => '',
			),
		};
	}

	private function get_agec_finding(): string {
		$counts   = wp_count_posts( 'product' );
		$products = absint( $counts->publish ?? 0 );

		if ( 0 === $products ) {
			return __( 'Aucun produit publié pour le moment.', 'conforme-fr' );
		}

		return sprintf(
			/* translators: %s: number of published products. */
			_n( 'Informations de tri non suivies sur votre %s produit.', 'Informations de tri non suivies sur vos %s produits.', $products, 'conforme-fr' ),
			number_format_i18n( $products )
		);
	}

	private function get_accessibility_finding(): string {
		$pages = get_posts(
			array(
				'post_type'      => 'page',
				'post_status'    => 'publish',
				'posts_per_page' => 1,
				's'              => 'accessibilit',
				'search_columns' => array( 'post_title' ),
			)
		);

		if ( array() === $pages ) {
			return __( 'Aucune page publiée sur l\'accessibilité.', 'conforme-fr' );
		}

		return sprintf(
			/* translators: %s: page title. */
			__( 'Page trouvée : « %s ». Son contenu n\'est pas suivi.', 'conforme-fr' ),
			wp_strip_all_tags( get_the_title( $pages[0] ) )
		);
	}

	private function get_legal_pages_finding(): string {
		$terms   = $this->get_published_page( absint( get_option( 'woocommerce_terms_page_id', 0 ) ) );
		$privacy = $this->get_published_page( absint( get_option( 'wp_page_for_privacy_policy', 0 ) ) );

		if ( null === $terms ) {
			return __( 'Aucune page de CGV publiée n\'est choisie dans WooCommerce.', 'conforme-fr' );
		}

		if ( null === $privacy ) {
			return __( 'Aucune page de confidentialité publiée n\'est choisie dans WordPress.', 'conforme-fr' );
		}

		return sprintf(
			/* translators: %s: date. */
			__( 'CGV : dernière modification le %s.', 'conforme-fr' ),
			get_the_modified_date( 'j F Y', $terms )
		);
	}

	private function get_published_page( int $page_id ): ?\WP_Post {
		$page = $page_id > 0 ? get_post( $page_id ) : null;

		return $page instanceof \WP_Post && 'publish' === $page->post_status ? $page : null;
	}
}
