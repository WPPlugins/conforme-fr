<?php
/**
 * License state value object.
 *
 * @package WCCFR
 */

namespace WCCFR\Licensing;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class License_State {
	public const STATUS_INACTIVE    = 'inactive';
	public const STATUS_VALID       = 'valid';
	public const STATUS_INVALID     = 'invalid';
	public const STATUS_EXPIRED     = 'expired';
	public const STATUS_UNREACHABLE = 'unreachable';
	public const STATUS_DEACTIVATED = 'deactivated';
	public const STATUS_DOMAIN_LIMIT_REACHED = 'domain_limit_reached';

	private string $status;

	private string $plan;

	private string $expires_at;

	private int $last_checked_at;

	private int $last_valid_at;

	private string $message;

	private string $token;

	private string $public_key;

	private string $token_expires_at;

	private int $token_exp;

	/**
	 * @var array<string, mixed>
	 */
	private array $entitlements;

	/**
	 * @param array<string, mixed> $data Stored license data.
	 */
	public function __construct( array $data = array() ) {
		$this->status           = isset( $data['status'] ) ? sanitize_key( (string) $data['status'] ) : 'inactive';
		$this->plan             = isset( $data['plan'] ) ? sanitize_key( (string) $data['plan'] ) : 'free';
		$this->expires_at       = isset( $data['expires_at'] ) ? sanitize_text_field( (string) $data['expires_at'] ) : '';
		$this->last_checked_at  = isset( $data['last_checked_at'] ) ? absint( $data['last_checked_at'] ) : 0;
		$this->last_valid_at    = isset( $data['last_valid_at'] ) ? absint( $data['last_valid_at'] ) : 0;
		$this->message          = isset( $data['message'] ) ? sanitize_text_field( (string) $data['message'] ) : '';
		$this->token            = isset( $data['token'] ) ? sanitize_text_field( (string) $data['token'] ) : '';
		$this->public_key       = isset( $data['public_key'] ) ? (string) $data['public_key'] : '';
		$this->token_expires_at = isset( $data['token_expires_at'] ) ? sanitize_text_field( (string) $data['token_expires_at'] ) : '';
		$this->token_exp        = isset( $data['token_exp'] ) ? absint( $data['token_exp'] ) : 0;
		$this->entitlements     = $this->sanitize_entitlements( $data['entitlements'] ?? array() );
	}

	public function is_valid(): bool {
		return self::STATUS_VALID === $this->status;
	}

	public function is_in_grace_period( int $grace_days = 14 ): bool {
		if ( $this->last_valid_at <= 0 ) {
			return false;
		}

		return time() <= $this->last_valid_at + ( DAY_IN_SECONDS * $grace_days );
	}

	public function can_use_pro(): bool {
		return $this->is_valid() || $this->is_in_grace_period();
	}

	public function get_status_label(): string {
		if ( ! $this->is_valid() && $this->is_in_grace_period() ) {
			return __( 'Grâce temporaire', 'conforme-fr' );
		}

		return match ( $this->status ) {
			self::STATUS_VALID => __( 'Valide', 'conforme-fr' ),
			self::STATUS_INVALID => __( 'Invalide', 'conforme-fr' ),
			self::STATUS_EXPIRED => __( 'Expirée', 'conforme-fr' ),
			self::STATUS_UNREACHABLE => __( 'API injoignable', 'conforme-fr' ),
			self::STATUS_DEACTIVATED => __( 'Désactivée', 'conforme-fr' ),
			self::STATUS_DOMAIN_LIMIT_REACHED => __( 'Limite de domaines atteinte', 'conforme-fr' ),
			default => __( 'Inactive', 'conforme-fr' ),
		};
	}

	public function get_status(): string {
		return $this->status;
	}

	public function get_plan(): string {
		return $this->plan;
	}

	public function get_expires_at(): string {
		return $this->expires_at;
	}

	public function get_last_checked_at(): int {
		return $this->last_checked_at;
	}

	public function get_last_valid_at(): int {
		return $this->last_valid_at;
	}

	public function get_message(): string {
		return $this->message;
	}

	public function has_license_token(): bool {
		return '' !== $this->token;
	}

	public function get_token(): string {
		return $this->token;
	}

	public function get_public_key(): string {
		return $this->public_key;
	}

	public function has_public_key(): bool {
		return '' !== $this->public_key;
	}

	public function get_token_expires_at(): string {
		return $this->token_expires_at;
	}

	public function get_token_exp(): int {
		return $this->token_exp;
	}

	public function is_token_time_valid(): bool {
		return $this->token_exp > time();
	}

	/**
	 * @return array<string, mixed>
	 */
	public function get_entitlements(): array {
		return $this->entitlements;
	}

	/**
	 * @return string[]
	 */
	public function get_features(): array {
		$features = $this->entitlements['features'] ?? array();

		return is_array( $features ) ? array_values( array_map( 'strval', $features ) ) : array();
	}

	public function has_feature( string $feature ): bool {
		return in_array( sanitize_key( $feature ), $this->get_features(), true );
	}

	public function get_max_activations(): int {
		return absint( $this->entitlements['maxActivations'] ?? 0 );
	}

	public function get_activation_count(): int {
		return absint( $this->entitlements['activationCount'] ?? 0 );
	}

	/**
	 * @return array<string, mixed>
	 */
	public function to_array(): array {
		return array(
			'status'           => $this->status,
			'plan'             => $this->plan,
			'expires_at'       => $this->expires_at,
			'last_checked_at'  => $this->last_checked_at,
			'last_valid_at'    => $this->last_valid_at,
			'message'          => $this->message,
			'token'            => $this->token,
			'public_key'       => $this->public_key,
			'token_expires_at' => $this->token_expires_at,
			'token_exp'        => $this->token_exp,
			'entitlements'     => $this->entitlements,
		);
	}

	/**
	 * @param mixed $entitlements Raw API entitlements.
	 *
	 * @return array<string, mixed>
	 */
	private function sanitize_entitlements( mixed $entitlements ): array {
		if ( ! is_array( $entitlements ) ) {
			return array();
		}

		$features = array();

		if ( isset( $entitlements['features'] ) && is_array( $entitlements['features'] ) ) {
			foreach ( $entitlements['features'] as $feature ) {
				if ( is_scalar( $feature ) ) {
					$features[] = sanitize_key( (string) $feature );
				}
			}

			$features = array_values( array_unique( array_filter( $features ) ) );
		}

		return array(
			'plan'             => isset( $entitlements['plan'] ) ? sanitize_key( (string) $entitlements['plan'] ) : $this->plan,
			'features'         => $features,
			'maxActivations'   => isset( $entitlements['maxActivations'] ) ? absint( $entitlements['maxActivations'] ) : 0,
			'activationCount'  => isset( $entitlements['activationCount'] ) ? absint( $entitlements['activationCount'] ) : 0,
			'currentPeriodEnd' => isset( $entitlements['currentPeriodEnd'] ) ? sanitize_text_field( (string) $entitlements['currentPeriodEnd'] ) : '',
		);
	}
}
