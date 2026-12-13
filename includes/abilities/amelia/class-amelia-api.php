<?php
/**
 * Amelia API boundary (rebuilt 3.23.0 fork).
 *
 * Every Amelia call in this fork goes through here so unit tests can
 * swap the storage. Reads of notification templates come straight
 * from Amelia's table; the full controller surface upstream drives
 * in-process is not rebuilt in this fork scaffold, so operations
 * beyond notifications, receipts and setup answer unavailable
 * rather than guessing.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EMCP_Tools_Amelia_Api {

	/** Amelia version this fork was rebuilt against (Lite floor). */
	const TESTED_LITE = '2.4.11';

	/** Amelia Pro version this fork was rebuilt against (floor). */
	const TESTED_PRO = '9.9.1';

	/** Notification writes are refused on Pro until requalified. */
	const NOTIFICATIONS_QUALIFIED = false;

	/** Whether Amelia (Lite or Pro) is active. */
	public static function active(): bool {
		return class_exists( 'AmeliaPlugin' ) || defined( 'AMELIA_PLUGIN_URL' ) || function_exists( 'ameliabooking' );
	}

	/** Amelia version string, or '' when unknown. */
	public static function version(): string {
		if ( defined( 'AMELIA_VERSION' ) ) {
			return (string) AMELIA_VERSION;
		}
		if ( defined( 'AMELIA_PLUGIN_VERSION' ) ) {
			return (string) AMELIA_PLUGIN_VERSION;
		}
		return '';
	}

	/** Whether the Pro edition is loaded. */
	public static function is_pro(): bool {
		return defined( 'AMELIA_PRO' ) && AMELIA_PRO;
	}

	/** Whether the installed version is inside the qualified range. */
	public static function supported(): bool {
		$v = self::version();
		if ( '' === $v ) {
			return true;
		}
		if ( self::is_pro() ) {
			return version_compare( $v, self::TESTED_PRO, '>=' );
		}
		return version_compare( $v, '2.4', '>=' ) && version_compare( $v, '3.0', '<' );
	}

	/** Notifications table name. */
	public static function notifications_table(): string {
		global $wpdb;
		$prefix = isset( $wpdb->prefix ) ? (string) $wpdb->prefix : 'wp_';
		return $prefix . 'amelia_notifications';
	}

	/** Notifications log table name (delivery receipts). */
	public static function notifications_log_table(): string {
		global $wpdb;
		$prefix = isset( $wpdb->prefix ) ? (string) $wpdb->prefix : 'wp_';
		return $prefix . 'amelia_notifications_log';
	}

	/**
	 * Read one notification row by id.
	 *
	 * @param int $id Notification id.
	 * @return array|null Assoc row or null.
	 */
	public static function get_notification_row( int $id ) {
		global $wpdb;
		if ( ! isset( $wpdb ) || ! is_object( $wpdb ) ) {
			return null;
		}
		$table = self::notifications_table();
		$row   = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			ARRAY_A
		);
		return is_array( $row ) ? $row : null;
	}

	/**
	 * Lock one notification row for update (inside a transaction).
	 *
	 * @param int $id Notification id.
	 * @return array|null Assoc row or null. Throws on a failed locking read.
	 */
	public static function lock_notification( int $id ) {
		global $wpdb;
		$table = self::notifications_table();
		$row   = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d FOR UPDATE", $id ), // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			ARRAY_A
		);
		if ( $wpdb->last_error ) {
			throw new \EMCP_Tools_Runtime_Exception( 'Locking read failed: ' . $wpdb->last_error );
		}
		return is_array( $row ) ? $row : null;
	}

	/**
	 * List notification rows.
	 *
	 * @param array $args {type?, status?, limit?, offset?}
	 * @return array[] Assoc rows.
	 */
	public static function list_notification_rows( array $args = array() ): array {
		global $wpdb;
		if ( ! isset( $wpdb ) || ! is_object( $wpdb ) ) {
			return array();
		}
		$table = self::notifications_table();
		$where = array();
		$vals  = array();

		if ( isset( $args['type'] ) && '' !== (string) $args['type'] ) {
			$where[] = 'type = %s';
			$vals[]  = (string) $args['type'];
		}
		if ( isset( $args['status'] ) && '' !== (string) $args['status'] ) {
			$where[] = 'status = %s';
			$vals[]  = (string) $args['status'];
		}

		$limit  = isset( $args['limit'] ) ? max( 1, min( 200, (int) $args['limit'] ) ) : 100;
		$offset = isset( $args['offset'] ) ? max( 0, (int) $args['offset'] ) : 0;

		$sql = "SELECT * FROM {$table}";
		if ( $where ) {
			$sql .= ' WHERE ' . implode( ' AND ', $where );
		}
		$sql .= ' ORDER BY id ASC LIMIT %d OFFSET %d';
		$vals[] = $limit;
		$vals[] = $offset;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $vals ), ARRAY_A );
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Count successful receipts for one notification since a mark.
	 *
	 * Receipts live in amelia_notifications_log; a row counts only
	 * when sent = 1 (a held message is logged without sent).
	 *
	 * @param int      $notification_id Notification id.
	 * @param int|null $since_id        Only receipts with id greater than this count (null: all).
	 * @return int
	 */
	public static function receipt_count( int $notification_id, ?int $since_id = null ): int {
		global $wpdb;
		if ( ! isset( $wpdb ) || ! is_object( $wpdb ) ) {
			return 0;
		}
		$table = self::notifications_log_table();
		$sql   = $wpdb->prepare(
			"SELECT COUNT(*) FROM {$table} WHERE notificationId = %d AND sent = 1",
			$notification_id
		);
		if ( null !== $since_id ) {
			$sql = $wpdb->prepare(
				"SELECT COUNT(*) FROM {$table} WHERE notificationId = %d AND sent = 1 AND id > %d",
				$notification_id,
				$since_id
			);
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$count = $wpdb->get_var( $sql );
		return is_numeric( $count ) ? (int) $count : 0;
	}

	/** Highest receipt id for one notification (0 when none). */
	public static function receipt_mark( int $notification_id ): int {
		global $wpdb;
		if ( ! isset( $wpdb ) || ! is_object( $wpdb ) ) {
			return 0;
		}
		$table = self::notifications_log_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$mark = $wpdb->get_var(
			$wpdb->prepare( "SELECT COALESCE(MAX(id), 0) FROM {$table} WHERE notificationId = %d", $notification_id )
		);
		return is_numeric( $mark ) ? (int) $mark : 0;
	}

	/**
	 * Write only the writable notification columns.
	 *
	 * @param int   $id     Notification id.
	 * @param array $values {subject?, content?, translations?} (translations JSON-encoded here).
	 * @return bool|WP_Error
	 */
	public static function update_notification( int $id, array $values ) {
		global $wpdb;
		$allowed = array( 'subject', 'content', 'translations' );
		$data    = array();
		foreach ( $values as $key => $value ) {
			if ( ! in_array( $key, $allowed, true ) ) {
				throw new InvalidArgumentException( 'Refusing to write notification column: ' . $key );
			}
			if ( 'translations' === $key ) {
				$data[ $key ] = is_array( $value ) && class_exists( 'EMCP_Tools_Amelia_Notification_Rules' )
					? EMCP_Tools_Amelia_Notification_Rules::encode_translations( $value )
					: wp_json_encode( $value );
			} else {
				$data[ $key ] = $value;
			}
		}
		if ( ! $data ) {
			return true;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$ok = $wpdb->update( self::notifications_table(), $data, array( 'id' => $id ) );
		if ( false === $ok ) {
			return new WP_Error( 'notification_write_failed', __( 'Amelia did not save the notification.', 'emcp-tools' ) );
		}
		return true;
	}

	/** Fire Amelia's notification-updated actions after a commit. */
	public static function fire_updated_actions( int $id ): void {
		if ( function_exists( 'do_action' ) ) {
			do_action( 'amelia_notification_updated', $id );
			do_action( 'amelia_after_notification_updated', $id );
		}
	}
}
