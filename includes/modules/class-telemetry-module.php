<?php
/**
 * Usage Telemetry module (rebuilt 3.23.0 fork).
 *
 * Applying a template or copying a prompt sends an anonymous usage
 * event (type, slug and category) to emcptools.com, feeding the
 * library usage counts. On by default; off means no usage event
 * leaves the site. The on-site activity counter and the global
 * counts on the Templates screen keep working either way.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EMCP_Tools_Telemetry_Module extends EMCP_Tools_Module {

	public function id(): string {
		return 'usage-telemetry';
	}

	public function title(): string {
		return __( 'Usage Telemetry', 'emcp-tools' );
	}

	public function description(): string {
		return __( 'Sends an anonymous event (type, slug and category only) when a template is applied or a prompt is copied, feeding the library usage counts. Turn off and no usage event leaves the site.', 'emcp-tools' );
	}

	public function tier(): string {
		return 'pro';
	}

	public function default_active(): bool {
		return true;
	}

	public function is_available(): bool {
		return true;
	}

	/** Whether the module is on (static read for call sites). */
	public static function is_enabled(): bool {
		$active = (array) get_option( self::OPTION_ACTIVE, array() );
		return in_array( 'usage-telemetry', $active, true );
	}

	public function register(): void {
		// The recorder checks is_enabled() at send time; nothing to wire.
	}

	public function render_settings(): void {
		?>
		<p class="description">
			<?php esc_html_e( 'Events carry only a type, a slug and a category: no site URL, no content, no identifiers. Applied templates and copied prompts are counted anonymously either way on this site.', 'emcp-tools' ); ?>
		</p>
		<?php
	}
}

/**
 * Anonymous usage recorder.
 *
 * One outbound event per apply/copy, only while the module is on.
 * Fire-and-forget: a slow or refusing endpoint never blocks the
 * apply or the copy.
 */
class EMCP_Tools_Usage_Telemetry {

	const ENDPOINT = 'https://emcptools.com/api/emcp/usage-event';

	/**
	 * Record one anonymous usage event.
	 *
	 * @param string $type     templates|prompts.
	 * @param string $slug     Item slug.
	 * @param string $category Item category.
	 * @return bool Whether an event was sent.
	 */
	public static function record( string $type, string $slug, string $category ): bool {
		if ( '' === $type || '' === $slug ) {
			return false;
		}

		// On-site counter keeps working regardless of whether outbound telemetry is enabled.
		self::bump_local( $type, $slug, $category );

		if ( ! EMCP_Tools_Telemetry_Module::is_enabled() ) {
			return false;
		}

		$args = array(
			'timeout'     => 3,
			'blocking'    => false,
			'user-agent'  => 'EMCP-Tools-Telemetry/1.0',
			'headers'     => array( 'Content-Type' => 'application/json' ),
			'body'        => wp_json_encode(
				array(
					'type'     => sanitize_key( $type ),
					'slug'     => sanitize_key( $slug ),
					'category' => sanitize_key( $category ),
				)
			),
		);
		$endpoint = apply_filters( 'emcp_tools_usage_telemetry_endpoint', self::ENDPOINT );
		// Non-blocking by design: failures are silent and never retried inline.
		if ( function_exists( 'wp_remote_post' ) ) {
			wp_remote_post( $endpoint, $args ); // phpcs:ignore WordPressVIPMinimum.Functions.RestrictedFunctions.wp_remote_post_wp_remote_post
		}

		return true;
	}

	/** On-site per-item counters (option, capped keys). */
	public static function bump_local( string $type, string $slug, string $category ): void {
		$key  = 'emcp_tools_usage_counts';
		$rows = get_option( $key, array() );
		if ( ! is_array( $rows ) ) {
			$rows = array();
		}
		$row_key = $type . '|' . $category . '|' . $slug;
		$rows[ $row_key ] = ( isset( $rows[ $row_key ] ) ? (int) $rows[ $row_key ] : 0 ) + 1;
		if ( count( $rows ) > 500 ) {
			$rows = array_slice( $rows, -500, null, true );
		}
		update_option( $key, $rows, false );
	}

	/** Local count for one item (0 when never used on this site). */
	public static function local_count( string $type, string $slug, string $category ): int {
		$rows = get_option( 'emcp_tools_usage_counts', array() );
		if ( ! is_array( $rows ) ) {
			return 0;
		}
		$row_key = $type . '|' . $category . '|' . $slug;
		return isset( $rows[ $row_key ] ) ? (int) $rows[ $row_key ] : 0;
	}
}
