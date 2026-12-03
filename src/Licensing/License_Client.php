<?php
/**
 * License API client.
 *
 * @package WCCFR
 */

namespace WCCFR\Licensing;

use WCCFR\Api\Api_Client;
use WCCFR\Api\Api_Response;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class License_Client {
	private Api_Client $api_client;

	public function __construct( Api_Client $api_client ) {
		$this->api_client = $api_client;
	}

	public function activate( string $license_key ): Api_Response {
		return $this->api_client->request(
			'POST',
			'/licenses/activate',
			$this->get_license_payload( $license_key )
		);
	}

	public function validate( string $license_key ): Api_Response {
		return $this->api_client->request(
			'POST',
			'/licenses/validate',
			$this->get_license_payload( $license_key )
		);
	}

	public function deactivate( string $license_key ): Api_Response {
		return $this->api_client->request(
			'POST',
			'/licenses/deactivate',
			$this->get_license_payload( $license_key )
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	private function get_license_payload( string $license_key ): array {
		$site_url = home_url();

		return array(
			'license_key'    => $license_key,
			'site_url'       => $site_url,
			'domain'         => $this->get_domain_from_url( $site_url ),
			'admin_url'      => admin_url(),
			'plugin_version' => WCCFR_VERSION,
			'wp_version'     => get_bloginfo( 'version' ),
			'wc_version'     => defined( 'WC_VERSION' ) ? WC_VERSION : '',
			'php_version'    => PHP_VERSION,
			'is_multisite'   => is_multisite(),
			'is_local'       => $this->is_local_environment(),
		);
	}

	private function get_domain_from_url( string $url ): string {
		$host = wp_parse_url( $url, PHP_URL_HOST );

		return is_string( $host ) ? strtolower( $host ) : '';
	}

	private function is_local_environment(): bool {
		if ( \function_exists( 'wp_is_local_environment' ) ) {
			return \wp_is_local_environment();
		}

		if ( \function_exists( 'wp_get_environment_type' ) ) {
			return 'local' === \wp_get_environment_type();
		}

		$domain = $this->get_domain_from_url( home_url() );

		if ( '' === $domain ) {
			return false;
		}

		return in_array( $domain, array( 'localhost', '127.0.0.1', '::1' ), true )
			|| str_ends_with( $domain, '.test' )
			|| str_ends_with( $domain, '.local' )
			|| str_ends_with( $domain, '.localhost' );
	}
}
