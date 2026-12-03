<?php
/**
 * Scanner for preselected paid options.
 *
 * @package WCCFR
 */

namespace WCCFR\Modules\Precontractuel;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Paid_Options_Scanner {
	private const STATUSES = array( 'publish', 'private', 'draft' );

	/**
	 * Raised whenever a stored result lacks something the screens now display.
	 */
	private const RESULT_SCHEMA = 2;

	/**
	 * Runs the scanner.
	 *
	 * @return array<string, mixed>
	 */
	public function scan(): array {
		$findings        = array();
		$passed          = array();
		$variable_count  = 0;
		$variation_count = 0;

		if ( function_exists( 'wc_get_products' ) ) {
			$scan = $this->scan_variable_products();

			$findings        = $scan['findings'];
			$passed          = $scan['passed'];
			$variable_count  = $scan['variable_count'];
			$variation_count = $scan['variation_count'];
		}

		/**
		 * Allows integrations to add findings for product add-on plugins.
		 *
		 * @param array<int, array<string, mixed>> $findings Findings.
		 */
		$findings = apply_filters( 'wccfr_precontractuel_paid_option_findings', $findings );
		$findings = is_array( $findings ) ? array_values( $findings ) : array();

		return array(
			'schema'          => self::RESULT_SCHEMA,
			'generated_at'    => time(),
			'finding_count'   => count( $findings ),
			'findings'        => $findings,
			'passed'          => $passed,
			'passed_count'    => count( $passed ),
			'variable_count'  => $variable_count,
			'variation_count' => $variation_count,
			'simple_count'    => $this->count_products( 'simple' ),
			'total_count'     => $this->count_products( '' ),
		);
	}

	/**
	 * Returns the latest stored scanner result.
	 *
	 * @return array<string, mixed>
	 */
	public function get_latest_result(): array {
		$result = get_option( 'wccfr_precontractuel_paid_options_scan', array() );

		return is_array( $result ) ? $result : array();
	}

	/**
	 * Whether a stored result was written by a version that did not record
	 * everything the screens display. False when nothing was ever scanned.
	 */
	public function is_latest_result_outdated(): bool {
		$result = $this->get_latest_result();

		return array() !== $result && absint( $result['schema'] ?? 0 ) < self::RESULT_SCHEMA;
	}

	/**
	 * The stored result, marked as current.
	 *
	 * @return array<string, mixed>
	 */
	public function get_latest_result_as_current(): array {
		return array_merge( $this->get_latest_result(), array( 'schema' => self::RESULT_SCHEMA ) );
	}

	/**
	 * Default attributes that would clear an anomaly on this product: the
	 * cheapest option, or none when that option cannot be bought. Null when
	 * the product has no anomaly.
	 *
	 * @param mixed $product WooCommerce product.
	 *
	 * @return array<string, string>|null
	 */
	public function get_suggested_defaults( mixed $product ): ?array {
		if ( ! $this->is_variable_product( $product ) ) {
			return null;
		}

		$evaluation = $this->evaluate_variable_product( $product );

		if ( 'anomaly' !== $evaluation['status'] ) {
			return null;
		}

		$lowest = wc_get_product( absint( $evaluation['data']['lowest_variation_id'] ?? 0 ) );

		if ( ! $this->is_variation( $lowest ) || ! $lowest->is_purchasable() || ! $lowest->is_in_stock() ) {
			return array();
		}

		return array_filter(
			array_map( 'strval', $lowest->get_attributes() ),
			static fn( string $value ): bool => '' !== $value
		);
	}

	/**
	 * Scans native WooCommerce variable products.
	 *
	 * @return array{findings:array<int,array<string,mixed>>,passed:array<int,array<string,mixed>>,variable_count:int,variation_count:int}
	 */
	private function scan_variable_products(): array {
		$findings        = array();
		$passed          = array();
		$variable_count  = 0;
		$variation_count = 0;
		$page            = 1;
		$per_page        = 100;

		do {
			$products = wc_get_products(
				array(
					'type'   => array( 'variable' ),
					'status' => self::STATUSES,
					'limit'  => $per_page,
					'page'   => $page,
					'return' => 'objects',
				)
			);

			foreach ( $products as $product ) {
				if ( ! $this->is_variable_product( $product ) ) {
					continue;
				}

				++$variable_count;

				$evaluation = $this->evaluate_variable_product( $product );

				$variation_count += $evaluation['variation_count'];

				if ( 'anomaly' === $evaluation['status'] ) {
					$findings[] = $evaluation['data'];
				} elseif ( 'compliant' === $evaluation['status'] ) {
					$passed[] = $evaluation['data'];
				}
			}

			++$page;
		} while ( count( $products ) === $per_page );

		return array(
			'findings'        => $findings,
			'passed'          => $passed,
			'variable_count'  => $variable_count,
			'variation_count' => $variation_count,
		);
	}

	/**
	 * Counts products of a given type (or every type when '' is passed).
	 */
	private function count_products( string $type ): int {
		if ( ! function_exists( 'wc_get_products' ) ) {
			return 0;
		}

		$args = array(
			'status' => self::STATUSES,
			'limit'  => -1,
			'return' => 'ids',
		);

		if ( '' !== $type ) {
			$args['type'] = array( $type );
		}

		return count( wc_get_products( $args ) );
	}

	/**
	 * Evaluates one variable product: an anomaly when its default variation
	 * costs more than the cheapest one, compliant otherwise.
	 *
	 * @param mixed $product WooCommerce variable product.
	 *
	 * @return array{status:string,variation_count:int,data?:array<string,mixed>}
	 */
	private function evaluate_variable_product( mixed $product ): array {
		$raw_defaults = $product->get_default_attributes();
		$defaults     = $this->normalize_attributes( $raw_defaults );

		$lowest_price      = null;
		$lowest_variation  = null;
		$default_price     = null;
		$default_variation = null;
		$variation_count   = 0;

		foreach ( $product->get_children() as $variation_id ) {
			$variation = wc_get_product( (int) $variation_id );

			if ( ! $this->is_variation( $variation ) ) {
				continue;
			}

			$price = $variation->get_price( 'edit' );

			if ( '' === $price ) {
				continue;
			}

			++$variation_count;
			$price = (float) $price;

			if ( null === $lowest_price || $price < $lowest_price ) {
				$lowest_price     = $price;
				$lowest_variation = $variation;
			}

			if ( array() !== $defaults && $this->variation_matches_defaults( $variation, $defaults ) ) {
				$default_price     = $price;
				$default_variation = $variation;
			}
		}

		if ( null === $lowest_price ) {
			return array(
				'status'          => 'skip',
				'variation_count' => $variation_count,
			);
		}

		$has_default = array() !== $defaults && is_object( $default_variation );

		if ( $has_default && $default_price > $lowest_price + 0.000001 ) {
			$product_id   = (int) $product->get_id();
			$variation_id = (int) $default_variation->get_id();

			return array(
				'status'          => 'anomaly',
				'variation_count' => $variation_count,
				'data'            => array(
					'type'                    => 'variable_default_paid_option',
					'severity'                => 'warning',
					'product_id'              => $product_id,
					'product_name'            => $product->get_name(),
					'product_sku'             => (string) $product->get_sku(),
					'product_edit_url'        => get_edit_post_link( $product_id, '' ),
					'product_permalink'       => get_permalink( $product_id ),
					'variation_count'         => $variation_count,
					'default_variation_id'    => $variation_id,
					'default_price'           => $default_price,
					'default_selection_label' => $this->describe_variation( $product, $default_variation ),
					'lowest_variation_id'     => (int) $lowest_variation->get_id(),
					'lowest_price'            => $lowest_price,
					'lowest_selection_label'  => $this->describe_variation( $product, $lowest_variation ),
					'currency'                => function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : '',
					'message'                 => __( 'Une variation par défaut semble plus chère que l\'option la moins chère.', 'conforme-fr' ),
				),
			);
		}

		$product_id = (int) $product->get_id();

		return array(
			'status'          => 'compliant',
			'variation_count' => $variation_count,
			'data'            => array(
				'product_id'         => $product_id,
				'product_name'       => $product->get_name(),
				'product_edit_url'   => get_edit_post_link( $product_id, '' ),
				'price'              => $has_default ? $default_price : $lowest_price,
				'selection_label'    => $has_default ? $this->describe_variation( $product, $default_variation ) : __( 'Aucune présélection', 'conforme-fr' ),
			),
		);
	}

	/**
	 * Builds a human-readable "Attribute: Value" summary for a variation,
	 * resolving global (taxonomy) attribute labels and term names instead of
	 * showing the raw slugs used internally for comparison.
	 *
	 * @param mixed $product   WooCommerce variable product.
	 * @param mixed $variation WooCommerce product variation.
	 */
	private function describe_variation( mixed $product, mixed $variation ): string {
		$attributes = $variation->get_attributes();

		if ( ! is_array( $attributes ) || array() === $attributes ) {
			return __( 'Aucune présélection', 'conforme-fr' );
		}

		$product_attributes = array();

		foreach ( $product->get_attributes() as $name => $attribute ) {
			$product_attributes[ sanitize_title( (string) $name ) ] = $attribute;
		}

		$parts = array();

		foreach ( $attributes as $name => $value ) {
			$value = (string) $value;

			if ( '' === $value ) {
				continue;
			}

			$key        = sanitize_title( str_replace( 'attribute_', '', (string) $name ) );
			$definition = $product_attributes[ $key ] ?? null;

			if ( $definition instanceof \WC_Product_Attribute && $definition->is_taxonomy() ) {
				$label       = wc_attribute_label( $definition->get_name(), $product );
				$term        = get_term_by( 'slug', $value, $definition->get_name() );
				$value_label = $term instanceof \WP_Term ? $term->name : $value;
			} else {
				$label       = $definition instanceof \WC_Product_Attribute ? wc_attribute_label( $definition->get_name(), $product ) : ucfirst( str_replace( '-', ' ', $key ) );
				$value_label = $value;
			}

			$parts[] = trim( (string) $label ) . ' : ' . trim( (string) $value_label );
		}

		return array() === $parts ? __( 'Aucune présélection', 'conforme-fr' ) : implode( ', ', $parts );
	}

	/**
	 * Checks whether a variation matches product defaults.
	 *
	 * @param mixed                $variation WooCommerce variation.
	 * @param array<string,string> $defaults  Normalized defaults.
	 */
	private function variation_matches_defaults( mixed $variation, array $defaults ): bool {
		$attributes = $this->normalize_attributes( $variation->get_attributes() );

		foreach ( $defaults as $key => $value ) {
			if ( '' === $value ) {
				continue;
			}

			if ( ! isset( $attributes[ $key ] ) || $attributes[ $key ] !== $value ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Normalizes WooCommerce attribute arrays.
	 *
	 * @param array<string, mixed> $attributes Raw attributes.
	 *
	 * @return array<string, string>
	 */
	private function normalize_attributes( array $attributes ): array {
		$normalized = array();

		foreach ( $attributes as $key => $value ) {
			$key   = sanitize_title( str_replace( 'attribute_', '', (string) $key ) );
			$value = sanitize_title( (string) $value );

			if ( '' !== $key ) {
				$normalized[ $key ] = $value;
			}
		}

		return $normalized;
	}

	/**
	 * Checks whether the object looks like a variable product.
	 */
	private function is_variable_product( mixed $product ): bool {
		return is_object( $product )
			&& method_exists( $product, 'is_type' )
			&& method_exists( $product, 'get_default_attributes' )
			&& method_exists( $product, 'get_children' )
			&& $product->is_type( 'variable' );
	}

	/**
	 * Checks whether the object looks like a variation.
	 */
	private function is_variation( mixed $variation ): bool {
		return is_object( $variation )
			&& method_exists( $variation, 'get_id' )
			&& method_exists( $variation, 'get_price' )
			&& method_exists( $variation, 'get_attributes' );
	}
}
