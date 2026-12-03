<?php
/**
 * API response value object.
 *
 * @package WCCFR
 */

namespace WCCFR\Api;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Api_Response {
	private int $status_code;

	/**
	 * Decoded API body.
	 *
	 * @var array<string, mixed>
	 */
	private array $data;

	private string $error_message;

	/**
	 * @param array<string, mixed> $data Decoded API body.
	 */
	public function __construct( int $status_code, array $data = array(), string $error_message = '' ) {
		$this->status_code    = $status_code;
		$this->data           = $data;
		$this->error_message  = $error_message;
	}

	public function is_success(): bool {
		return $this->status_code >= 200 && $this->status_code < 300 && '' === $this->error_message;
	}

	public function get_status_code(): int {
		return $this->status_code;
	}

	/**
	 * @return array<string, mixed>
	 */
	public function get_data(): array {
		return $this->data;
	}

	public function get_error_message(): string {
		return $this->error_message;
	}

	public function get_public_error_message( string $fallback ): string {
		if ( $this->status_code <= 0 || '' !== $this->error_message ) {
			return $fallback;
		}

		$message = $this->data['message'] ?? '';

		if ( is_array( $message ) ) {
			$message = implode( ' ', array_map( 'strval', $message ) );
		}

		if ( is_scalar( $message ) && '' !== trim( (string) $message ) ) {
			return sanitize_text_field( (string) $message );
		}

		return $fallback;
	}
}
