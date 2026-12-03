<?php
/**
 * License manager.
 *
 * @package WCCFR
 */

namespace WCCFR\Licensing;

use WCCFR\Api\Api_Response;
use WCCFR\Support\Action_Scheduler;
use WCCFR\Support\Capabilities;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class License_Manager {
	private const DAILY_CHECK_HOOK = 'wccfr_daily_license_check';

	private License_Client $license_client;

	private Action_Scheduler $action_scheduler;

	private Capabilities $capabilities;

	private License_Token_Verifier $token_verifier;

	public function __construct( License_Client $license_client, Action_Scheduler $action_scheduler, Capabilities $capabilities ) {
		$this->license_client   = $license_client;
		$this->action_scheduler = $action_scheduler;
		$this->capabilities     = $capabilities;
		$this->token_verifier   = new License_Token_Verifier();
	}

	/**
	 * Registers license hooks.
	 */
	public function register(): void {
		add_action( 'admin_post_wccfr_activate_license', array( $this, 'handle_activate_license' ) );
		add_action( 'admin_post_wccfr_validate_license', array( $this, 'handle_validate_license' ) );
		add_action( 'admin_post_wccfr_deactivate_license', array( $this, 'handle_deactivate_license' ) );
		add_action( self::DAILY_CHECK_HOOK, array( $this, 'validate_saved_license' ) );

		if ( $this->has_license_key() ) {
			$this->action_scheduler->schedule_recurring( self::DAILY_CHECK_HOOK, DAY_IN_SECONDS );
		}
	}

	/**
	 * Returns the stored license state.
	 */
	public function get_state(): License_State {
		$state = get_option( 'wccfr_license_state', array() );

		return new License_State( is_array( $state ) ? $state : array() );
	}

	/**
	 * Tells whether Pro features can run.
	 */
	public function can_use_pro(): bool {
		$state = $this->get_state();

		return $state->can_use_pro() || $this->has_valid_offline_token( $state );
	}

	/**
	 * Tells whether a specific entitlement is granted, applying the same
	 * resilience rules as can_use_pro() (grace period, offline token) before
	 * checking the feature is actually part of the license's entitlements.
	 */
	public function has_feature( string $feature ): bool {
		if ( ! $this->can_use_pro() ) {
			return false;
		}

		return $this->get_state()->has_feature( $feature );
	}

	/**
	 * Returns the API base URL.
	 */
	public function get_api_base_url(): string {
		$settings = $this->get_settings();

		return isset( $settings['api_base_url'] ) ? (string) $settings['api_base_url'] : WCCFR_API_BASE_URL;
	}

	/**
	 * Handles manual license activation.
	 */
	public function handle_activate_license(): void {
		$this->assert_admin_action( 'wccfr_activate_license' );

		$license_key  = isset( $_POST['wccfr_license_key'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['wccfr_license_key'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce checked by assert_admin_action() above.
		$api_base_url = isset( $_POST['wccfr_api_base_url'] ) ? esc_url_raw( wp_unslash( (string) $_POST['wccfr_api_base_url'] ) ) : WCCFR_API_BASE_URL; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce checked by assert_admin_action() above.

		$this->update_settings(
			array(
				'license_key'  => $license_key,
				'api_base_url' => untrailingslashit( $api_base_url ?: WCCFR_API_BASE_URL ),
			)
		);

		if ( '' === $license_key ) {
			$this->store_state(
				array(
					'status'          => License_State::STATUS_INACTIVE,
					'message'         => __( 'Veuillez renseigner une clé de licence.', 'conforme-fr' ),
					'last_checked_at' => time(),
				)
			);
			$this->redirect_to_settings( 'missing_key' );
		}

		$response = $this->license_client->activate( $license_key );
		$this->store_state_from_response( $response, __( 'Impossible de contacter l\'API Facilitech pendant l\'activation. Vérifiez votre connexion puis réessayez.', 'conforme-fr' ) );

		if ( $this->get_state()->is_valid() ) {
			$this->action_scheduler->schedule_recurring( self::DAILY_CHECK_HOOK, DAY_IN_SECONDS );
			$this->redirect_to_settings( 'activated' );
		}

		$this->redirect_to_settings( 'activation_failed' );
	}

	/**
	 * Handles manual license validation.
	 */
	public function handle_validate_license(): void {
		$this->assert_admin_action( 'wccfr_validate_license' );

		$this->validate_saved_license();

		$this->redirect_to_settings( 'validated' );
	}

	/**
	 * Handles manual license deactivation.
	 */
	public function handle_deactivate_license(): void {
		$this->assert_admin_action( 'wccfr_deactivate_license' );

		$license_key = $this->get_license_key();

		if ( '' !== $license_key ) {
			$this->license_client->deactivate( $license_key );
		}

		$this->update_settings(
			array(
				'license_key' => '',
			)
		);

		$this->store_state(
			array(
				'status'           => License_State::STATUS_DEACTIVATED,
				'plan'             => 'free',
				'expires_at'       => '',
				'message'          => __( 'Licence désactivée localement.', 'conforme-fr' ),
				'last_checked_at'  => time(),
				'token'            => '',
				'public_key'       => '',
				'token_expires_at' => '',
				'token_exp'        => 0,
				'entitlements'     => array(),
			)
		);
		$this->action_scheduler->unschedule_all( self::DAILY_CHECK_HOOK );

		$this->redirect_to_settings( 'deactivated' );
	}

	/**
	 * Validates the saved license key against the API.
	 */
	public function validate_saved_license(): void {
		$license_key = $this->get_license_key();

		if ( '' === $license_key ) {
			$this->store_state(
				array(
					'status'          => License_State::STATUS_INACTIVE,
					'message'         => __( 'Aucune clé de licence enregistrée.', 'conforme-fr' ),
					'last_checked_at' => time(),
				)
			);

			return;
		}

		$response = $this->license_client->validate( $license_key );

		if ( ! $response->is_success() ) {
			$this->store_unreachable_state(
				$response->get_public_error_message( __( 'Impossible de contacter l\'API Facilitech pour vérifier la licence. Le plugin utilisera le jeton local si disponible.', 'conforme-fr' ) )
			);

			return;
		}

		$this->store_state_from_response( $response, __( 'Impossible de contacter l\'API Facilitech pour vérifier la licence. Le plugin utilisera le jeton local si disponible.', 'conforme-fr' ) );
	}

	private function store_state_from_response( Api_Response $response, string $fallback_error_message ): void {
		if ( ! $response->is_success() ) {
			$this->store_unreachable_state( $response->get_public_error_message( $fallback_error_message ) );

			return;
		}

		$data          = $response->get_data();
		$status        = isset( $data['status'] ) ? sanitize_key( (string) $data['status'] ) : License_State::STATUS_INVALID;
		$current_state = $this->get_state()->to_array();

		$this->store_state(
			array(
				'status'           => $status,
				'plan'             => isset( $data['plan'] ) ? sanitize_key( (string) $data['plan'] ) : 'free',
				'expires_at'       => isset( $data['expires_at'] ) ? sanitize_text_field( (string) $data['expires_at'] ) : '',
				'last_checked_at'  => time(),
				'last_valid_at'    => License_State::STATUS_VALID === $status ? time() : absint( $current_state['last_valid_at'] ?? 0 ),
				'message'          => isset( $data['message'] ) ? sanitize_text_field( (string) $data['message'] ) : '',
				'token'            => isset( $data['token'] ) ? sanitize_text_field( (string) $data['token'] ) : '',
				'public_key'       => isset( $data['publicKey'] ) ? (string) $data['publicKey'] : (string) ( $current_state['public_key'] ?? '' ),
				'token_expires_at' => isset( $data['tokenExpiresAt'] ) ? sanitize_text_field( (string) $data['tokenExpiresAt'] ) : '',
				'token_exp'        => isset( $data['tokenExp'] ) ? absint( $data['tokenExp'] ) : 0,
				'entitlements'     => isset( $data['entitlements'] ) && is_array( $data['entitlements'] ) ? $data['entitlements'] : array(),
			)
		);
	}

	private function store_unreachable_state( string $message ): void {
		$current_state = $this->get_state()->to_array();
		$current_state['status']          = License_State::STATUS_UNREACHABLE;
		$current_state['message']         = $message;
		$current_state['last_checked_at'] = time();
		$this->store_state( $current_state );
	}

	public function has_valid_offline_token( ?License_State $state = null ): bool {
		$state ??= $this->get_state();

		return $this->token_verifier->verify( $state, $this->get_current_domain() );
	}

	private function has_license_key(): bool {
		return '' !== $this->get_license_key();
	}

	public function get_license_key(): string {
		$settings = $this->get_settings();

		return isset( $settings['license_key'] ) ? sanitize_text_field( (string) $settings['license_key'] ) : '';
	}

	public function get_current_domain(): string {
		$host = wp_parse_url( home_url(), PHP_URL_HOST );

		return is_string( $host ) ? $host : '';
	}

	private function assert_admin_action( string $nonce_action ): void {
		if ( ! current_user_can( $this->capabilities->manage_plugin() ) ) {
			wp_die( esc_html__( 'Vous n\'avez pas les droits suffisants pour effectuer cette action.', 'conforme-fr' ) );
		}

		check_admin_referer( $nonce_action );
	}

	/**
	 * @return array<string, mixed>
	 */
	private function get_settings(): array {
		$settings = get_option( 'wccfr_settings', array() );

		return is_array( $settings ) ? $settings : array();
	}

	/**
	 * @param array<string, mixed> $updates Settings updates.
	 */
	private function update_settings( array $updates ): void {
		$settings = wp_parse_args(
			$updates,
			$this->get_settings()
		);

		$settings['api_base_url']             = isset( $settings['api_base_url'] ) ? untrailingslashit( esc_url_raw( (string) $settings['api_base_url'] ) ) : WCCFR_API_BASE_URL;
		$settings['license_key']              = isset( $settings['license_key'] ) ? sanitize_text_field( (string) $settings['license_key'] ) : '';
		$settings['delete_data_on_uninstall'] = ! empty( $settings['delete_data_on_uninstall'] ) ? 1 : 0;

		update_option( 'wccfr_settings', $settings, false );
	}

	/**
	 * @param array<string, mixed> $state License state.
	 */
	private function store_state( array $state ): void {
		update_option( 'wccfr_license_state', ( new License_State( $state ) )->to_array(), false );
	}

	private function redirect_to_settings( string $result ): void {
		wp_safe_redirect(
			add_query_arg(
				array(
					'wccfr_license_result' => sanitize_key( $result ),
				),
				admin_url( 'admin.php?page=wccfr-settings' )
			)
		);
		exit;
	}
}
