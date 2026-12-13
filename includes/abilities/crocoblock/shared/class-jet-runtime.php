<?php
/**
 * Shared Crocoblock JetEngine runtime helpers (Pro).
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class EMCP_Tools_Jet_Runtime {

	public static function jetengine_available(): bool {
		return class_exists( 'Jet_Engine' ) || defined( 'JET_ENGINE_VERSION' );
	}

	public static function jetengine_version(): string {
		return defined( 'JET_ENGINE_VERSION' ) ? (string) JET_ENGINE_VERSION : '';
	}
}
