<?php
/**
 * GenerateBlocks catalog metadata.
 *
 * @package EMCP_Tools
 * @since   3.4.0
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

class EMCP_Tools_GenerateBlocks_Catalog {
	private const STR_GENERATEBLOCKS = 'generateblocks';
    const PLUGIN_FILE = 'generateblocks/plugin.php';

	public static function is_active(): bool {
		return defined( 'GENERATEBLOCKS_VERSION' )
			|| class_exists( 'GenerateBlocks' )
			|| ( function_exists( 'is_plugin_active' ) && is_plugin_active( self::PLUGIN_FILE ) );
	}

	public static function get_blocks(): array {
		return array(
			'generateblocks/container' => array( 'title' => 'Container', 'category' => self::STR_GENERATEBLOCKS ),
			'generateblocks/grid'      => array( 'title' => 'Grid', 'category' => self::STR_GENERATEBLOCKS ),
			'generateblocks/headline'  => array( 'title' => 'Headline', 'category' => self::STR_GENERATEBLOCKS ),
			'generateblocks/button'    => array( 'title' => 'Button', 'category' => self::STR_GENERATEBLOCKS ),
			'generateblocks/image'     => array( 'title' => 'Image', 'category' => self::STR_GENERATEBLOCKS ),
			'generateblocks/query-loop'=> array( 'title' => 'Query Loop', 'category' => self::STR_GENERATEBLOCKS ),
		);
	}
}
