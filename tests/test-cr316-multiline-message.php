<?php
/**
 * Standalone CLI test, run against WordPress core's REAL sanitizers:
 *   WP_FORMATTING=/path/to/wp-includes/formatting.php php tests/test-cr316-multiline-message.php [path to class-pro-api-handler.php]
 *
 * CR316: every mapped value went through sanitize_text_field, which merges a textarea's lines
 * into one, so a multi-line message reached HighLevel (contact note / conversation) as one run-on
 * line. message and conversation_message now keep their line breaks; tags are still stripped and
 * every other field is still one line.
 */
if ( 'cli' !== PHP_SAPI ) {
	exit;
}
$formatting = getenv( 'WP_FORMATTING' );
if ( ! $formatting || ! is_readable( $formatting ) ) {
	fwrite( STDERR, "Set WP_FORMATTING to a WordPress wp-includes/formatting.php\n" );
	exit( 2 );
}
define( 'ABSPATH', '/tmp/' );
function get_option( $k, $d = false ) { return 'blog_charset' === $k ? 'UTF-8' : $d; }
function apply_filters( $tag, $value ) { return $value; }
function add_filter() {}
function add_action() {}
require $formatting;
if ( ! function_exists( 'is_utf8_charset' ) ) {
	function is_utf8_charset( $c = null ) { return true; } // wp-includes/functions.php
}
if ( ! function_exists( 'wp_is_valid_utf8' ) ) {
	function wp_is_valid_utf8( $s ) { return mb_check_encoding( $s, 'UTF-8' ); } // wp-includes/utf8.php (WP 6.9+)
}

class CF7_To_GHL_Pro_Form_Settings {
	public static function get_form_mapping( $form_id ) {
		return array(
			array( 'cf7_field' => 'your-name', 'ghl_field' => 'full_name' ),
			array( 'cf7_field' => 'your-message', 'ghl_field' => 'message' ),
			array( 'cf7_field' => 'your-message', 'ghl_field' => 'conversation_message' ),
			array( 'cf7_field' => 'your-company', 'ghl_field' => 'companyName' ),
		);
	}
}
class CF7_To_GHL_API_Handler {
	public static function get_instance() { return new self(); }
	public function split_name( $n ) { $p = explode( ' ', $n, 2 ); return array( 'first' => $p[0], 'last' => $p[1] ?? '' ); }
}

require isset( $argv[1] ) ? $argv[1] : dirname( __DIR__ ) . '/cf7-to-highlevel-pro/includes/class-pro-api-handler.php';

$h       = CF7_To_GHL_Pro_API_Handler::get_instance();
$payload = $h->build_pro_payload( array( 'locationId' => 'loc', 'source' => 'Web' ), 7, array(
	'your-name'    => 'Sam Lee',
	'your-message' => "Hi,\nwe need three rooms painted.\n\nCall after 5pm. <b>Thanks</b>",
	'your-company' => "Lee\nPainting",
), array() );
$pending = new ReflectionProperty( $h, 'pending_conversations' );
if ( PHP_VERSION_ID < 80100 ) {
	$pending->setAccessible( true );
}
$conv = $pending->getValue( $h )[7] ?? '';
$note = $payload['customFields'][0]['field_value'] ?? '';
$want = "Hi,\nwe need three rooms painted.\n\nCall after 5pm. Thanks";

$fails = 0;
function check( $name, $ok ) {
	global $fails;
	echo ( $ok ? 'PASS ' : 'FAIL ' ) . $name . "\n";
	$fails += $ok ? 0 : 1;
}
check( 'message custom field keeps its line breaks', $want === $note );
check( 'conversation message keeps its line breaks', $want === $conv );
check( 'tags are still stripped from the message', false === strpos( $note . $conv, '<b>' ) );
check( 'a one-line field (companyName) is still one line', 'Lee Painting' === ( $payload['companyName'] ?? '' ) );
check( 'name is still split', 'Sam' === ( $payload['firstName'] ?? '' ) && 'Lee' === ( $payload['lastName'] ?? '' ) );

echo "FAILURES: $fails\n";
exit( $fails ? 1 : 0 );
