<?php
/**
 * Amelia writer for notification templates (rebuilt 3.23.0 fork).
 *
 * update_notification(): lease amelia-notification-{id}, then one
 * History transaction that locks the row, rebuilds the merge from
 * the locked row, writes only subject/content/translations, reads
 * back and records History type amelia-notification. Amelia's
 * actions fire after commit.
 *
 * undo_notification(): its own path (the generic whole-row restore
 * never runs for this type). Refuses privileged before-text without
 * unfiltered_html, force included, and refuses on Pro.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-amelia-notification-rules.php';

class EMCP_Tools_Amelia_Writer {

	private const STR_NOTIFICATION = 'notification';
    private const STR_TRANSLATIONS = 'translations';
    private const STR_UNFILTERED_HTML = 'unfiltered_html';
    private const STR_PRIVILEGED = 'privileged';
    private const STR_AFTER_HASH = 'after_hash';
    private const STR_ROLLBACK_FAILED = 'rollback_failed';
    const TYPE = 'amelia-notification';

	/** Lease name for a notification id. */
	public static function lease_name( int $id ): string {
		return 'amelia-notification-' . $id;
	}

	/** Lease owner string for this process. */
	private static function owner(): string {
		return 'emcp-' . getmypid() . '-' . wp_generate_password( 8, false );
	}

	/** Kses callable for this request. */
	private static function kses(): callable {
		if ( function_exists( 'wp_kses_post' ) ) {
			return 'wp_kses_post';
		}
		return static function ( $text ) {
			return $text;
		};
	}

	/**
	 * Update one notification template.
	 *
	 * @param int   $id   Notification id.
	 * @param array $args {subject?, content?, translations?, expected_version?}
	 * @return array|WP_Error {notification, columns, warnings, privileged, history_id}
	 */
	public static function update_notification( int $id, array $args ) {
		if ( ! EMCP_Tools_Amelia_Api::active() ) {
			return new WP_Error( 'plugin_inactive', __( 'Amelia is not active.', 'emcp-tools' ) );
		}
		if ( EMCP_Tools_Amelia_Api::is_pro() && ! EMCP_Tools_Amelia_Api::NOTIFICATIONS_QUALIFIED ) {
			return new WP_Error(
				'notifications_unqualified',
				__( 'Notification edits on Amelia Pro are not qualified in this build yet. Reads still work.', 'emcp-tools' )
			);
		}

		$lease = new EMCP_Tools_Lease();
		$owner = self::owner();
		$name  = self::lease_name( $id );

		if ( ! $lease->acquire( $name, $owner, 120 ) ) {
			return new WP_Error(
				'amelia_busy',
				__( 'Another process is changing this notification. Try again in a moment.', 'emcp-tools' ),
				array( 'status' => 409 )
			);
		}

		try {
			$result = EMCP_Tools_Change_Log::transaction(
				static function () use ( $id, $args ) {
					return self::update_locked( $id, $args );
				}
			);
		} finally {
			$lease->release( $name, $owner );
		}

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		// Amelia's actions fire after the commit, never inside it.
		if ( isset( $result[self::STR_NOTIFICATION]['id'] ) ) {
			try {
				EMCP_Tools_Amelia_Api::fire_updated_actions( (int) $result[self::STR_NOTIFICATION]['id'] );
			} catch ( Throwable $e ) {
				$result['warning'] = 'amelia_after_save_error';
			}
		}

		return $result;
	}

	/**
	 * The locked update, run inside the History transaction.
	 *
	 * @param int   $id   Notification id.
	 * @param array $args Request arguments.
	 * @return array|WP_Error
	 */
	private static function update_locked( int $id, array $args ) {
		try {
			$row = EMCP_Tools_Amelia_Api::lock_notification( $id );
		} catch ( Throwable $e ) {
			return new WP_Error( 'notification_lock_failed', $e->getMessage() );
		}
		if ( null === $row ) {
			return new WP_Error( 'notification_not_found', __( 'No such notification.', 'emcp-tools' ) );
		}

		$stored = EMCP_Tools_Amelia_Notification_Rules::decode_translations( $row[self::STR_TRANSLATIONS] ?? null );
		$row_for_merge = $row;
		$row_for_merge[self::STR_TRANSLATIONS] = $stored;

		$merged = EMCP_Tools_Amelia_Notification_Rules::validate( $row_for_merge, $args );
		if ( is_wp_error( $merged ) ) {
			return $merged;
		}

		// WhatsApp, custom and linked notifications are refused.
		$type        = (string) ( $row['type'] ?? '' );
		$custom_name = trim( (string) ( $row['customName'] ?? '' ) );
		if ( in_array( $type, array( 'whatsapp', 'custom' ), true ) || '' !== $custom_name || ! empty( $row['linked'] ) ) {
			return new WP_Error(
				'notification_not_editable',
				__( 'WhatsApp, custom and linked notifications cannot be edited here.', 'emcp-tools' )
			);
		}

		$kses = self::kses();
		$privileged = EMCP_Tools_Amelia_Notification_Rules::is_privileged( $merged, $kses );
		if ( $privileged && ! current_user_can( self::STR_UNFILTERED_HTML ) ) {
			return new WP_Error(
				'privileged_content',
				__( 'This text contains markup that would be stripped for a user without unfiltered_html. Ask an administrator.', 'emcp-tools' )
			);
		}

		$before = array(
			'subject'      => isset( $row['subject'] ) ? (string) $row['subject'] : null,
			'content'      => isset( $row['content'] ) ? (string) $row['content'] : null,
			self::STR_TRANSLATIONS => $stored,
		);
		$changed = array();
		foreach ( $merged as $key => $value ) {
			if ( $before[ $key ] !== $value ) {
				$changed[] = $key;
			}
		}
		if ( ! $changed ) {
			return array(
				self::STR_NOTIFICATION => self::present( $row ),
				'columns'      => array(),
				'warnings'     => array(),
				self::STR_PRIVILEGED   => $privileged,
				'changed'      => false,
			);
		}

		$write = EMCP_Tools_Amelia_Api::update_notification( $id, $merged );
		if ( is_wp_error( $write ) ) {
			return $write;
		}

		// Read back inside the transaction; a mismatch rolls back.
		try {
			$after = EMCP_Tools_Amelia_Api::lock_notification( $id );
		} catch ( Throwable $e ) {
			return new WP_Error( 'notification_readback_failed', $e->getMessage() );
		}
		if ( null === $after ) {
			return new WP_Error( 'notification_readback_failed', __( 'The notification could not be read back after saving.', 'emcp-tools' ) );
		}
		foreach ( $changed as $key ) {
			$after_val = ( self::STR_TRANSLATIONS === $key )
				? EMCP_Tools_Amelia_Notification_Rules::decode_translations( $after[self::STR_TRANSLATIONS] ?? null )
				: (string) ( $after[ $key ] ?? '' );
			if ( $after_val !== $merged[ $key ] ) {
				return new WP_Error( 'notification_verify_failed', __( 'The saved notification does not match what was sent.', 'emcp-tools' ) );
			}
		}

		$log_mark = EMCP_Tools_Amelia_Api::receipt_mark( $id );

		$rb = array(
			'type'          => self::TYPE,
			'id'            => $id,
			'before'        => $before,
			'columns'       => $changed,
			'log_mark'      => $log_mark,
			self::STR_PRIVILEGED    => $privileged,
			'transactional' => true,
		);
		$rb[self::STR_AFTER_HASH] = self::hash_columns( $merged, $changed );

		$history_id = EMCP_Tools_Change_Log::record( array(
			'domain'   => 'amelia',
			'action'   => 'update-notification',
			'target'   => '#' . $id,
			'summary'  => sprintf(
				/* translators: %d: notification id */
				__( 'Updated Amelia notification #%d', 'emcp-tools' ),
				$id
			),
			'rollback' => $rb,
		) );
		if ( '' === $history_id && ! EMCP_Tools_Change_Log::$suppress ) {
			return new WP_Error( 'history_record_failed', __( 'Could not record notification update in History.', 'emcp-tools' ) );
		}

		return array(
			self::STR_NOTIFICATION => self::present( $after ),
			'columns'      => $changed,
			'warnings'     => EMCP_Tools_Amelia_Notification_Rules::warnings( $merged, $kses ),
			self::STR_PRIVILEGED   => $privileged,
			'changed'      => true,
			'history_id'   => $history_id,
		);
	}

	/**
	 * Undo one amelia-notification entry.
	 *
	 * @param array $rb    Rollback ref.
	 * @param bool  $force Skip the after-hash check.
	 * @return true|WP_Error
	 */
	public static function undo_notification( array $rb, bool $force = false ) {
		if ( EMCP_Tools_Amelia_Api::is_pro() && ! EMCP_Tools_Amelia_Api::NOTIFICATIONS_QUALIFIED ) {
			return new WP_Error(
				'notifications_unqualified',
				__( 'Notification undo on Amelia Pro is not qualified in this build yet.', 'emcp-tools' )
			);
		}

		$id      = (int) ( $rb['id'] ?? 0 );
		$before  = isset( $rb['before'] ) && is_array( $rb['before'] ) ? $rb['before'] : array();
		$columns = isset( $rb['columns'] ) && is_array( $rb['columns'] ) ? $rb['columns'] : array();
		if ( $id <= 0 || ! $columns ) {
			return new WP_Error( self::STR_ROLLBACK_FAILED, __( 'Cannot undo this notification change.', 'emcp-tools' ) );
		}

		// Privileged before-text needs unfiltered_html, force included.
		$kses = self::kses();
		if ( ! empty( $rb[self::STR_PRIVILEGED] ) && ! current_user_can( self::STR_UNFILTERED_HTML ) ) {
			return new WP_Error(
				'cannot_rollback_target',
				__( 'You do not have permission to restore privileged notification text.', 'emcp-tools' )
			);
		}
		$restore = array();
		foreach ( $columns as $key ) {
			$restore[ $key ] = $before[ $key ] ?? null;
		}
		if ( EMCP_Tools_Amelia_Notification_Rules::is_privileged( $restore, $kses ) && ! current_user_can( self::STR_UNFILTERED_HTML ) ) {
			return new WP_Error(
				'cannot_rollback_target',
				__( 'You do not have permission to restore privileged notification text.', 'emcp-tools' )
			);
		}

		$tx_fn = static function () use ( $id, $before, $columns, $force, $rb ) {
				try {
					$row = EMCP_Tools_Amelia_Api::lock_notification( $id );
				} catch ( Throwable $e ) {
					return new WP_Error( self::STR_ROLLBACK_FAILED, $e->getMessage() );
				}
				if ( null === $row ) {
					return new WP_Error( self::STR_ROLLBACK_FAILED, __( 'The notification no longer exists.', 'emcp-tools' ) );
				}

				if ( ! $force && isset( $rb[self::STR_AFTER_HASH] ) ) {
					$current = array();
					foreach ( $columns as $key ) {
						$current[ $key ] = ( self::STR_TRANSLATIONS === $key )
							? EMCP_Tools_Amelia_Notification_Rules::decode_translations( $row[self::STR_TRANSLATIONS] ?? null )
							: (string) ( $row[ $key ] ?? '' );
					}
					if ( self::hash_columns( $current, $columns ) !== (string) $rb[self::STR_AFTER_HASH] ) {
						return new WP_Error(
							'conflict',
							__( 'This notification changed since the edit. Pass force to overwrite anyway.', 'emcp-tools' )
						);
					}
				}

				$values = array();
				foreach ( $columns as $key ) {
					$values[ $key ] = $before[ $key ] ?? null;
					if ( null === $values[ $key ] && self::STR_TRANSLATIONS !== $key ) {
						$values[ $key ] = '';
					}
				}
				$write = EMCP_Tools_Amelia_Api::update_notification( $id, $values );
				if ( is_wp_error( $write ) ) {
					return $write;
				}
				return true;
			};
		$result = EMCP_Tools_Change_Log::in_transaction() ? $tx_fn() : EMCP_Tools_Change_Log::transaction( $tx_fn );

		return is_wp_error( $result ) ? $result : true;
	}

	/** Present a stored row in the read shape. */
	public static function present( array $row ): array {
		return array(
			'id'           => (int) ( $row['id'] ?? 0 ),
			'type'         => isset( $row['type'] ) ? (string) $row['type'] : '',
			'name'         => isset( $row['name'] ) ? (string) $row['name'] : '',
			'subject'      => isset( $row['subject'] ) ? (string) $row['subject'] : '',
			'content'      => isset( $row['content'] ) ? (string) $row['content'] : '',
			self::STR_TRANSLATIONS => EMCP_Tools_Amelia_Notification_Rules::decode_translations( $row[self::STR_TRANSLATIONS] ?? null ),
			'status'       => isset( $row['status'] ) ? (string) $row['status'] : '',
		);
	}

	/** Fingerprint of the given columns. */
	public static function hash_columns( array $values, array $columns ): string {
		$subset = array();
		foreach ( $columns as $key ) {
			$subset[ $key ] = $values[ $key ] ?? null;
		}
		return hash( 'sha256', (string) wp_json_encode( $subset ) );
	}
}
