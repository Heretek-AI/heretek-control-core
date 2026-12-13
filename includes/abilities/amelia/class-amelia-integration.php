<?php
/**
 * Amelia integration (rebuilt 3.23.0 fork, notifications slice).
 *
 * Two dispatcher tools, amelia-read and amelia-write, following the
 * fork's Analytics pattern. This fork rebuild covers the
 * notification operations (list-notifications, get-notification,
 * update-notification) and get-setup; the remaining catalogued
 * operations answer unavailable until the full controller stack is
 * rebuilt, so the tools never pretend to do work they cannot do.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-amelia-api.php';
require_once __DIR__ . '/class-amelia-writer.php';
require_once __DIR__ . '/class-amelia-notification-rules.php';

class EMCP_Tools_Amelia_Integration {

	private const STR_EMCP_TOOLS_AMELIA_READ = 'emcp-tools/amelia-read';
    private const STR_EMCP_TOOLS_AMELIA_WRITE = 'emcp-tools/amelia-write';
    private const STR_DESCRIPTION = 'description';
    /** Whether Amelia is active. */
	public static function amelia_active(): bool {
		return EMCP_Tools_Amelia_Api::active();
	}

	/** Registered ability names. */
	public function get_ability_names(): array {
		return array( self::STR_EMCP_TOOLS_AMELIA_READ, self::STR_EMCP_TOOLS_AMELIA_WRITE );
	}

	private static function read_ops(): array {
		return array(
			'get-setup'          => 'Amelia version, edition and notification counts.',
			'list-notifications' => 'List notification templates (id, type, name, status).',
			'get-notification'   => 'Read one notification template with its translations.',
		);
	}

	private static function write_ops(): array {
		return array(
			'update-notification' => 'Change a notification template subject, content or translations. Undoable; ships disabled.',
		);
	}

	/** Register both dispatchers. Flat schemas only: providers refuse a top-level anyOf. */
	public function register(): void {
		$read_names  = array_keys( self::read_ops() );
		$write_names = array_keys( self::write_ops() );

		emcp_tools_register_ability(
			self::STR_EMCP_TOOLS_AMELIA_READ,
			array(
				'label'               => __( 'Amelia Read', 'emcp-tools' ),
				self::STR_DESCRIPTION         => sprintf(
					/* translators: %s: comma-separated operation names */
					__( 'Read Amelia setup and notification templates. Pass operation and arguments, or omit operation for the catalog. Operations: %s.', 'emcp-tools' ),
					implode( ', ', $read_names )
				),
				'category'            => 'emcp-tools',
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'operation' => array(
							'type'        => 'string',
							'enum'        => $read_names,
							self::STR_DESCRIPTION => __( 'The read operation to run.', 'emcp-tools' ),
						),
						'arguments' => array(
							'type'        => 'object',
							self::STR_DESCRIPTION => __( 'Arguments passed to the chosen operation.', 'emcp-tools' ),
						),
					),
				),
				'output_schema'       => array( 'type' => 'object' ),
				'permission_callback' => array( $this, 'can_read' ),
				'execute_callback'    => array( $this, 'execute_read' ),
				'meta'                => array(
					'annotations'  => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ),
					'show_in_rest' => true,
				),
			)
		);

		emcp_tools_register_ability(
			self::STR_EMCP_TOOLS_AMELIA_WRITE,
			array(
				'label'               => __( 'Amelia Write', 'emcp-tools' ),
				self::STR_DESCRIPTION         => sprintf(
					/* translators: %s: comma-separated operation names */
					__( 'Change Amelia notification templates, with History undo. Pass operation and arguments, or omit operation for the catalog. Operations: %s.', 'emcp-tools' ),
					implode( ', ', $write_names )
				),
				'category'            => 'emcp-tools',
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'operation' => array(
							'type'        => 'string',
							'enum'        => $write_names,
							self::STR_DESCRIPTION => __( 'The write operation to run.', 'emcp-tools' ),
						),
						'arguments' => array(
							'type'        => 'object',
							self::STR_DESCRIPTION => __( 'Arguments passed to the chosen operation.', 'emcp-tools' ),
						),
					),
				),
				'output_schema'       => array( 'type' => 'object' ),
				'permission_callback' => array( $this, 'can_write' ),
				'execute_callback'    => array( $this, 'execute_write' ),
				'meta'                => array(
					'annotations'  => array( 'readonly' => false, 'destructive' => false, 'idempotent' => false ),
					'show_in_rest' => true,
				),
			)
		);
	}

	public function can_read(): bool {
		return current_user_can( 'manage_options' );
	}

	public function can_write(): bool {
		return current_user_can( 'manage_options' );
	}

	/** @param array $args Operation envelope. @return array|WP_Error */
	public function execute_read( array $args ) {
		$op = trim( (string) ( $args['operation'] ?? '' ) );
		$in = isset( $args['arguments'] ) && is_array( $args['arguments'] ) ? $args['arguments'] : array();

		if ( '' === $op ) {
			return $this->catalog( self::STR_EMCP_TOOLS_AMELIA_READ, self::read_ops(), 'read' );
		}

		switch ( $op ) {
			case 'get-setup':
				return array(
					'active'         => EMCP_Tools_Amelia_Api::active(),
					'version'        => EMCP_Tools_Amelia_Api::version(),
					'is_pro'         => EMCP_Tools_Amelia_Api::is_pro(),
					'supported'      => EMCP_Tools_Amelia_Api::supported(),
					'tested_version' => EMCP_Tools_Amelia_Api::is_pro() ? EMCP_Tools_Amelia_Api::TESTED_PRO : EMCP_Tools_Amelia_Api::TESTED_LITE,
					'notifications_qualified' => EMCP_Tools_Amelia_Api::NOTIFICATIONS_QUALIFIED,
				);

			case 'list-notifications':
				$rows = EMCP_Tools_Amelia_Api::list_notification_rows( $in );
				return array(
					'notifications' => array_map(
						static function ( $row ) {
							$p = EMCP_Tools_Amelia_Writer::present( $row );
							unset( $p['content'], $p['translations'] );
							return $p;
						},
						$rows
					),
					'count'         => count( $rows ),
				);

			case 'get-notification':
				$id = isset( $in['id'] ) ? (int) $in['id'] : 0;
				if ( $id <= 0 ) {
					return new WP_Error( 'notification_id_required', __( 'Pass the notification id.', 'emcp-tools' ) );
				}
				$row = EMCP_Tools_Amelia_Api::get_notification_row( $id );
				if ( null === $row ) {
					return new WP_Error( 'notification_not_found', __( 'No such notification.', 'emcp-tools' ) );
				}
				$present = EMCP_Tools_Amelia_Writer::present( $row );
				$present['receipts'] = EMCP_Tools_Amelia_Api::receipt_count( $id );
				return $present;

			default:
				return new WP_Error(
					'invalid_operation',
					sprintf(
						/* translators: %s: operation name */
						__( 'Unknown amelia-read operation "%s". Call without operation for the catalog. This fork rebuild currently covers get-setup, list-notifications and get-notification.', 'emcp-tools' ),
						$op
					)
				);
		}
	}

	/** @param array $args Operation envelope. @return array|WP_Error */
	public function execute_write( array $args ) {
		$op = trim( (string) ( $args['operation'] ?? '' ) );
		$in = isset( $args['arguments'] ) && is_array( $args['arguments'] ) ? $args['arguments'] : array();

		if ( '' === $op ) {
			return $this->catalog( self::STR_EMCP_TOOLS_AMELIA_WRITE, self::write_ops(), 'write' );
		}

		switch ( $op ) {
			case 'update-notification':
				$id = isset( $in['id'] ) ? (int) $in['id'] : 0;
				if ( $id <= 0 ) {
					return new WP_Error( 'notification_id_required', __( 'Pass the notification id.', 'emcp-tools' ) );
				}
				unset( $in['id'] );
				return EMCP_Tools_Amelia_Writer::update_notification( $id, $in );

			default:
				return new WP_Error(
					'invalid_operation',
					sprintf(
						/* translators: %s: operation name */
						__( 'Unknown amelia-write operation "%s". Call without operation for the catalog. This fork rebuild currently covers update-notification.', 'emcp-tools' ),
						$op
					)
				);
		}
	}

	private function catalog( string $tool, array $ops, string $mode ): array {
		$operations = array();
		foreach ( $ops as $name => $description ) {
			$operations[ $name ] = array(
				'mode'        => $mode,
				self::STR_DESCRIPTION => $description,
			);
		}
		return array(
			'tool'        => $tool,
			self::STR_DESCRIPTION => 'amelia',
			'operations'  => $operations,
		);
	}
}
