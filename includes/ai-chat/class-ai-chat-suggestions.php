<?php
/**
 * Starter suggestions for AI Chat admin and editor panels.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Context-aware starter prompts.
 */
final class EMCP_Tools_AI_Chat_Suggestions {

	/**
	 * Return starter prompt suggestions for a given surface.
	 *
	 * @param string $context Surface identifier (admin|elementor|gutenberg).
	 * @return array<int, array<string, string>>
	 */
	public static function for_context( string $context = 'admin' ): array {
		$common = array(
			array(
				'id'     => 'audit-site',
				'label'  => __( 'Audit site setup', 'emcp-tools' ),
				'prompt' => __( 'Inspect active builders, theme, and MCP tools on this site and summarize any gaps.', 'emcp-tools' ),
			),
			array(
				'id'     => 'draft-landing',
				'label'  => __( 'Draft landing page', 'emcp-tools' ),
				'prompt' => __( 'Create a draft landing page with hero, features, social proof, and CTA sections using flat colors.', 'emcp-tools' ),
			),
			array(
				'id'     => 'seo-check',
				'label'  => __( 'Review SEO metadata', 'emcp-tools' ),
				'prompt' => __( 'List published pages missing meta descriptions or clear H1 headings and suggest fixes.', 'emcp-tools' ),
			),
		);

		if ( 'elementor' === $context ) {
			array_unshift(
				$common,
				array(
					'id'     => 'elementor-section',
					'label'  => __( 'Build hero container', 'emcp-tools' ),
					'prompt' => __( 'Add a responsive Flexbox hero container with a headline, subtitle, and primary CTA button.', 'emcp-tools' ),
				)
			);
		} elseif ( 'gutenberg' === $context ) {
			array_unshift(
				$common,
				array(
					'id'     => 'gutenberg-blocks',
					'label'  => __( 'Structure block pattern', 'emcp-tools' ),
					'prompt' => __( 'Generate a clean two-column feature block layout using core Group and Columns blocks.', 'emcp-tools' ),
				)
			);
		}

		return $common;
	}
}
