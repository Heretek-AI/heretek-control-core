<?php
/**
 * Dedicated runtime exception for EMCP Tools.
 *
 * @package EMCP_Tools
 * @since   3.23.3
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Domain runtime exception extending RuntimeException for backward-compatible catch blocks.
 */
class EMCP_Tools_Runtime_Exception extends \RuntimeException {
}
