<?php
/**
 * Facilitech API client.
 *
 * @package WCCFR
 */

namespace WCCFR\Api;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Api_Client {
	private const TIMEOUT = 15;

	/**
	 * Sends a request to the Facilitech API.
	 *
	 * @param string               $method HTTP method.
	 * @param string               $path   API path.
	 * @param array<string, mixed> $body   JSON body.
	 */
	public function request( string $method, string $path, array $body = array() ): Api_Response {
		$url = $this->build_url( $path );

		$args = array(
			'method'      => strtoupper( $method ),
			'timeout'     => self::TIMEOUT,
			'redirection' => 3,
			'headers'     => array(
				'Accept'       => 'application/json',
				'Content-Type' => 'application/json; charset=utf-8',
				'User-Agent'   => 'WC-Conformite-FR/' . WCCFR_VERSION . '; ' . home_url(),
			),
		);

		if ( array() !== $body ) {
			$args['body'] = wp_json_encode( $body );
		}

		$response = wp_remote_request( $url, $args );

		if ( is_wp_error( $response ) ) {
			return new Api_Response( 0, array(), $response->get_error_message() );
		}

		$status_code = (int) wp_remote_retrieve_response_code( $response );
		$raw_body    = (string) wp_remote_retrieve_body( $response );
		$data        = json_decode( $raw_body, true );

		if ( ! is_array( $data ) ) {
			$data = array();
		}

		return new Api_Response( $status_code, $data );
	}

	/**
	 * Returns the configured base URL.
	 */
	public function get_base_url(): string {
		$settings = get_option( 'wccfr_settings', array() );

		if ( is_array( $settings ) && ! empty( $settings['api_base_url'] ) ) {
			return untrailingslashit( esc_url_raw( (string) $settings['api_base_url'] ) );
		}

		return WCCFR_API_BASE_URL;
	}

	private function build_url( string $path ): string {
		return $this->get_base_url() . '/' . ltrim( $path, '/' );
	}
}
