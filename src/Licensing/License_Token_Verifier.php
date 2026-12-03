<?php
/**
 * Offline license token verifier.
 *
 * @package WCCFR
 */

namespace WCCFR\Licensing;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class License_Token_Verifier {
	/**
	 * Verifies an RS256 license token for the current site domain.
	 */
	public function verify( License_State $state, string $expected_domain ): bool {
		if ( '' === $state->get_token() || '' === $state->get_public_key() ) {
			return false;
		}

		if ( ! function_exists( 'openssl_verify' ) ) {
			return false;
		}

		$parts = explode( '.', $state->get_token() );

		if ( 3 !== count( $parts ) ) {
			return false;
		}

		$header  = $this->decode_json_part( $parts[0] );
		$payload = $this->decode_json_part( $parts[1] );

		if ( ! is_array( $header ) || ! is_array( $payload ) ) {
			return false;
		}

		if ( 'RS256' !== ( $header['alg'] ?? '' ) ) {
			return false;
		}

		if ( empty( $payload['exp'] ) || absint( $payload['exp'] ) <= time() ) {
			return false;
		}

		if ( ! isset( $payload['domain'] ) || $this->normalize_domain( (string) $payload['domain'] ) !== $this->normalize_domain( $expected_domain ) ) {
			return false;
		}

		$signature = $this->base64_url_decode( $parts[2] );

		if ( false === $signature ) {
			return false;
		}

		$verified = openssl_verify(
			$parts[0] . '.' . $parts[1],
			$signature,
			$state->get_public_key(),
			OPENSSL_ALGO_SHA256
		);

		return 1 === $verified;
	}

	/**
	 * @return array<string, mixed>|null
	 */
	private function decode_json_part( string $part ): ?array {
		$decoded = $this->base64_url_decode( $part );

		if ( false === $decoded ) {
			return null;
		}

		$data = json_decode( $decoded, true );

		return is_array( $data ) ? $data : null;
	}

	/**
	 * @return string|false
	 */
	private function base64_url_decode( string $value ): string|false {
		$remainder = strlen( $value ) % 4;

		if ( $remainder > 0 ) {
			$value .= str_repeat( '=', 4 - $remainder );
		}

		return base64_decode( strtr( $value, '-_', '+/' ), true );
	}

	private function normalize_domain( string $domain ): string {
		$domain = strtolower( trim( $domain ) );
		$domain = preg_replace( '#^https?://#', '', $domain ) ?? $domain;
		$domain = explode( '/', $domain )[0];
		$domain = explode( ':', $domain )[0];
		$domain = preg_replace( '/^www\./', '', $domain ) ?? $domain;

		return trim( $domain, '.' );
	}
}
