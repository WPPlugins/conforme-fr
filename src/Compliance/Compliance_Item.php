<?php
/**
 * Compliance dashboard item.
 *
 * @package WCCFR
 */

namespace WCCFR\Compliance;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Compliance_Item {
	public const STATUS_OK      = 'ok';
	public const STATUS_WARNING = 'warning';
	public const STATUS_ACTION  = 'action';
	public const STATUS_LOCKED  = 'locked';

	private string $id;

	private string $title;

	private string $status;

	private string $summary;

	private string $details;

	private string $module_id;

	private string $action_label;

	private string $action_url;

	private bool $is_pro;

	/**
	 * @param array<string, mixed> $data Item data.
	 */
	public function __construct( array $data ) {
		$this->id           = sanitize_key( (string) ( $data['id'] ?? '' ) );
		$this->title        = sanitize_text_field( (string) ( $data['title'] ?? '' ) );
		$this->status       = sanitize_key( (string) ( $data['status'] ?? self::STATUS_ACTION ) );
		$this->summary      = sanitize_text_field( (string) ( $data['summary'] ?? '' ) );
		$this->details      = sanitize_textarea_field( (string) ( $data['details'] ?? '' ) );
		$this->module_id    = sanitize_key( (string) ( $data['module_id'] ?? '' ) );
		$this->action_label = sanitize_text_field( (string) ( $data['action_label'] ?? '' ) );
		$this->action_url   = esc_url_raw( (string) ( $data['action_url'] ?? '' ) );
		$this->is_pro       = ! empty( $data['is_pro'] );
	}

	public function get_id(): string {
		return $this->id;
	}

	public function get_title(): string {
		return $this->title;
	}

	public function get_status(): string {
		return $this->status;
	}

	public function get_status_label(): string {
		return match ( $this->status ) {
			self::STATUS_OK => __( 'OK', 'conforme-fr' ),
			self::STATUS_WARNING => __( 'À vérifier', 'conforme-fr' ),
			self::STATUS_LOCKED => __( 'Pro', 'conforme-fr' ),
			default => __( 'Action requise', 'conforme-fr' ),
		};
	}

	public function get_summary(): string {
		return $this->summary;
	}

	public function get_details(): string {
		return $this->details;
	}

	public function get_module_id(): string {
		return $this->module_id;
	}

	public function get_action_label(): string {
		return $this->action_label;
	}

	public function get_action_url(): string {
		return $this->action_url;
	}

	public function is_pro(): bool {
		return $this->is_pro;
	}

	public function counts_towards_score(): bool {
		return self::STATUS_LOCKED !== $this->status;
	}

	public function get_score_value(): int {
		return match ( $this->status ) {
			self::STATUS_OK => 100,
			self::STATUS_WARNING => 50,
			default => 0,
		};
	}
}
