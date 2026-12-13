<?php
/**
 * Uncode integration (rebuilt 3.23.0 fork, theme options slice).
 *
 * uncode-read / uncode-write for theme options. Wireframes
 * catalogue and preparation are not rebuilt in this fork slice
 * (they need the Wireframes importer substrate): those operations
 * answer unavailable. Pages and Content Blocks go through the
 * WPBakery tools, which are likewise not rebuilt here.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/uncode/class-uncode-options.php';

class EMCP_Tools_Uncode_Integration {

	private const STR_EMCP_TOOLS_UNCODE_READ = 'emcp-tools/uncode-read';
    private const STR_EMCP_TOOLS_UNCODE_WRITE = 'emcp-tools/uncode-write';
    private const STR_NOT_REBUILT_IN_THIS_FORK_SLICE_A = 'Not rebuilt in this fork slice (answers unavailable).';
    private const STR_DESCRIPTION = 'description';
    public function id(): string {
		return 'uncode';
	}

	public function is_available(): bool {
		return EMCP_Tools_Uncode_Options::supported();
	}

	public function get_ability_names(): array {
		return array( self::STR_EMCP_TOOLS_UNCODE_READ, self::STR_EMCP_TOOLS_UNCODE_WRITE );
	}

	private static function read_ops(): array {
		return array(
			'get-context'         => 'Active theme, Uncode version and support state.',
			'list-option-sections' => 'Option sections and their setting ids.',
			'get-options'          => 'Stored option values (optionally one section).',
			'get-option-schema'    => 'Setting definitions with types and choices.',
			'list-wireframes'      => self::STR_NOT_REBUILT_IN_THIS_FORK_SLICE_A,
			'get-wireframe'        => self::STR_NOT_REBUILT_IN_THIS_FORK_SLICE_A,
		);
	}

	private static function write_ops(): array {
		return array(
			'update-options'     => 'Change theme options (type-checked, undoable, CSS rebuilt).',
			'prepare-wireframes' => self::STR_NOT_REBUILT_IN_THIS_FORK_SLICE_A,
		);
	}

	public function register(): void {
		$read_names  = array_keys( self::read_ops() );
		$write_names = array_keys( self::write_ops() );

		emcp_tools_register_ability(
			self::STR_EMCP_TOOLS_UNCODE_READ,
			array(
				'label'               => __( 'Uncode Read', 'emcp-tools' ),
				self::STR_DESCRIPTION         => sprintf(
					/* translators: %s: comma-separated operation names */
					__( 'Read the Uncode context and theme options with types and choices. Wireframes are not rebuilt in this fork slice. Pass operation and arguments, or omit operation for the catalog. Operations: %s.', 'emcp-tools' ),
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
							'type'        => array( 'object', 'null' ),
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
			self::STR_EMCP_TOOLS_UNCODE_WRITE,
			array(
				'label'               => __( 'Uncode Write', 'emcp-tools' ),
				self::STR_DESCRIPTION         => sprintf(
					/* translators: %s: comma-separated operation names */
					__( 'Change Uncode theme options (type-checked, undoable). Wireframes preparation is not rebuilt in this fork slice. Pass operation and arguments, or omit operation for the catalog. Operations: %s.', 'emcp-tools' ),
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
							'type'        => array( 'object', 'null' ),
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
			return $this->catalog( self::STR_EMCP_TOOLS_UNCODE_READ, self::read_ops(), 'read' );
		}

		if ( in_array( $op, array( 'list-wireframes', 'get-wireframe' ), true ) ) {
			return new WP_Error(
				'wireframes_unavailable',
				__( 'Wireframes are not rebuilt in this fork slice. Use Uncode Wireframes in wp-admin, or rebuild the importer substrate.', 'emcp-tools' )
			);
		}

		switch ( $op ) {
			case 'get-context':
				return array(
					'theme'          => function_exists( 'get_template' ) ? get_template() : '',
					'uncode_version' => EMCP_Tools_Uncode_Options::uncode_version(),
					'supported'      => EMCP_Tools_Uncode_Options::supported(),
					'min_version'    => EMCP_Tools_Uncode_Options::MIN_VERSION,
					'settings_count' => count( EMCP_Tools_Uncode_Options::settings() ),
				);

			case 'list-option-sections':
				return array( 'sections' => EMCP_Tools_Uncode_Options::sections() );

			case 'get-options':
				$stored  = EMCP_Tools_Uncode_Options::stored();
				$section = isset( $in['section'] ) ? (string) $in['section'] : '';
				if ( '' !== $section ) {
					$ids     = EMCP_Tools_Uncode_Options::sections()[ $section ] ?? array();
					$stored  = array_intersect_key( $stored, array_flip( $ids ) );
				}
				return array( 'options' => $stored );

			case 'get-option-schema':
				$settings = EMCP_Tools_Uncode_Options::settings();
				$id       = isset( $in['id'] ) ? (string) $in['id'] : '';
				if ( '' !== $id ) {
					if ( ! isset( $settings[ $id ] ) ) {
						return new WP_Error( 'option_unknown', sprintf(
							/* translators: %s: option id */
							__( 'Unknown Uncode option "%s".', 'emcp-tools' ),
							$id
						) );
					}
					return array( 'id' => $id, 'setting' => $settings[ $id ] );
				}
				return array( 'settings' => $settings );

			default:
				return new WP_Error(
					'invalid_operation',
					sprintf(
						/* translators: %s: operation name */
						__( 'Unknown uncode-read operation "%s". Call without operation for the catalog.', 'emcp-tools' ),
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
			return $this->catalog( self::STR_EMCP_TOOLS_UNCODE_WRITE, self::write_ops(), 'write' );
		}

		if ( 'prepare-wireframes' === $op ) {
			return new WP_Error(
				'wireframes_unavailable',
				__( 'Wireframes preparation is not rebuilt in this fork slice.', 'emcp-tools' )
			);
		}

		if ( 'update-options' === $op ) {
			$values = isset( $in['values'] ) && is_array( $in['values'] ) ? $in['values'] : array();
			if ( ! $values ) {
				return new WP_Error( 'options_required', __( 'Pass values: a map of option id to new value.', 'emcp-tools' ) );
			}
			return EMCP_Tools_Uncode_Options::update( $values );
		}

		return new WP_Error(
			'invalid_operation',
			sprintf(
				/* translators: %s: operation name */
				__( 'Unknown uncode-write operation "%s". Call without operation for the catalog.', 'emcp-tools' ),
				$op
			)
		);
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
			self::STR_DESCRIPTION => 'uncode',
			'operations'  => $operations,
		);
	}
}
