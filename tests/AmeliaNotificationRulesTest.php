<?php
/**
 * Amelia notification rules (rebuilt fork): validate, merge, kses shape, SMS length.
 *
 * @package EMCP_Tools
 */

require_once dirname( __DIR__ ) . '/includes/abilities/amelia/class-amelia-notification-rules.php';

class AmeliaNotificationRulesTest extends \PHPUnit\Framework\TestCase {

	private function row(): array {
		return array(
			'id'           => 7,
			'subject'      => 'Old subject',
			'content'      => 'Old body',
			'translations' => array(
				array( 'lang' => 'fr', 'subject' => 'Sujet', 'content' => 'Corps' ),
				array( 'lang' => 'de', 'subject' => 'Betreff', 'content' => null ),
			),
		);
	}

	public function test_empty_update_is_refused(): void {
		$result = EMCP_Tools_Amelia_Notification_Rules::validate( $this->row(), array() );
		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'notification_empty', $result->get_error_code() );
	}

	public function test_subject_only_merges(): void {
		$merged = EMCP_Tools_Amelia_Notification_Rules::validate( $this->row(), array( 'subject' => 'New subject' ) );
		$this->assertSame( array( 'subject' => 'New subject' ), $merged );
	}

	public function test_empty_translation_string_is_refused(): void {
		$result = EMCP_Tools_Amelia_Notification_Rules::validate(
			$this->row(),
			array(
				'translations' => array(
					array( 'lang' => 'fr', 'subject' => '' ),
				),
			)
		);
		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'notification_empty_translation', $result->get_error_code() );
	}

	public function test_null_translation_removes_field_and_language(): void {
		$merged = EMCP_Tools_Amelia_Notification_Rules::validate(
			$this->row(),
			array(
				'translations' => array(
					array( 'lang' => 'fr', 'subject' => null, 'content' => null ),
					array( 'lang' => 'de', 'content' => 'Neuer Text' ),
				),
			)
		);
		$this->assertIsArray( $merged );
		$this->assertSame(
			array(
				array( 'lang' => 'de', 'subject' => 'Betreff', 'content' => 'Neuer Text' ),
			),
			$merged['translations']
		);
	}

	public function test_new_language_is_appended(): void {
		$merged = EMCP_Tools_Amelia_Notification_Rules::validate(
			$this->row(),
			array(
				'translations' => array(
					array( 'lang' => 'es', 'content' => 'Texto' ),
				),
			)
		);
		$this->assertIsArray( $merged );
		$langs = array_column( $merged['translations'], 'lang' );
		$this->assertContains( 'es', $langs );
	}

	public function test_decode_translations_json_and_array(): void {
		$json    = '[{"lang":"fr","subject":"S","content":"C"}]';
		$decoded = EMCP_Tools_Amelia_Notification_Rules::decode_translations( $json );
		$this->assertSame( 'fr', $decoded[0]['lang'] );

		// Native Amelia format: {"subject":{"fr":"Sujet"},"content":{"fr":"Corps"}}
		$native         = '{"subject":{"fr":"Sujet"},"content":{"fr":"Corps"}}';
		$decoded_native = EMCP_Tools_Amelia_Notification_Rules::decode_translations( $native );
		$this->assertSame( array( array( 'lang' => 'fr', 'subject' => 'Sujet', 'content' => 'Corps' ) ), $decoded_native );

		$reencoded = json_decode( EMCP_Tools_Amelia_Notification_Rules::encode_translations( $decoded_native ), true );
		$this->assertSame( array( 'subject' => array( 'fr' => 'Sujet' ), 'content' => array( 'fr' => 'Corps' ) ), $reencoded );

		$this->assertSame( array(), EMCP_Tools_Amelia_Notification_Rules::decode_translations( 'not json' ) );
		$this->assertSame( array(), EMCP_Tools_Amelia_Notification_Rules::decode_translations( null ) );
	}

	public function test_kses_shape_counts_comments_and_trailing_tag(): void {
		$strip_all        = static function ( $text ) { return strip_tags( $text ); };
		$keep             = static function ( $text ) { return $text; };
		$with_comment     = 'Hi <!--[if mso]><v:roundrect><![endif]--> there';
		$unfinished       = 'Hello <stro';
		$this->assertTrue( EMCP_Tools_Amelia_Notification_Rules::kses_keeps( $with_comment, $keep ) );
		$this->assertFalse( EMCP_Tools_Amelia_Notification_Rules::kses_keeps( $with_comment, $strip_all ) );
		$this->assertTrue( EMCP_Tools_Amelia_Notification_Rules::kses_keeps( $unfinished, $keep ) );
		$this->assertFalse( EMCP_Tools_Amelia_Notification_Rules::kses_keeps( $unfinished, $strip_all ) );
		$this->assertTrue( EMCP_Tools_Amelia_Notification_Rules::kses_keeps( 'Plain text only', $strip_all ) );
	}

	public function test_sms_length_segments(): void {
		$this->assertSame( 0, EMCP_Tools_Amelia_Notification_Rules::sms_length( null, '' ) );
		$this->assertSame( 1, EMCP_Tools_Amelia_Notification_Rules::sms_length( null, str_repeat( 'a', 160 ) ) );
		$this->assertSame( 2, EMCP_Tools_Amelia_Notification_Rules::sms_length( null, str_repeat( 'a', 161 ) ) );
		// Non-GSM characters switch to UCS-2 sizing (70 single, 67 concatenated).
		$this->assertSame( 1, EMCP_Tools_Amelia_Notification_Rules::sms_length( null, str_repeat( '€', 70 ) ) );
		$this->assertSame( 2, EMCP_Tools_Amelia_Notification_Rules::sms_length( null, str_repeat( '€', 71 ) ) );
	}

	public function test_privileged_detection(): void {
		$strip_all = static function ( $text ) { return strip_tags( $text ); };
		$row       = array( 'subject' => '<b>Hi</b>', 'content' => 'plain', 'translations' => array() );
		$this->assertTrue( EMCP_Tools_Amelia_Notification_Rules::is_privileged( $row, $strip_all ) );

		$strip_onerror = static function ( $text ) { return str_replace( ' onerror="alert(1)"', '', $text ); };
		$this->assertFalse( EMCP_Tools_Amelia_Notification_Rules::kses_keeps( '<img src="x" onerror="alert(1)">', $strip_onerror ) );

		$row2 = array( 'subject' => 'Hi', 'content' => 'plain', 'translations' => array() );
		$this->assertFalse( EMCP_Tools_Amelia_Notification_Rules::is_privileged( $row2, $strip_all ) );
	}
}
