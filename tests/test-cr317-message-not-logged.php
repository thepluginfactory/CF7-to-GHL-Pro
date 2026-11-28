<?php
/**
 * Standalone CLI test (no WordPress needed):
 *   php tests/test-cr317-message-not-logged.php [path to class-pro-api-handler.php]
 *
 * CR317: every successful conversation send wrote the visitor's full message text, plus the whole
 * API response, to the plugin log. The log now keeps the message length and the HighLevel ids only;
 * the message itself still goes to HighLevel unchanged. Loads the REAL Pro handler; HighLevel is stubbed.
 */
if ( 'cli' !== PHP_SAPI ) {
	exit;
}
define( 'ABSPATH', '/tmp/' );
$GLOBALS['t_calls'] = array();
$GLOBALS['t_logs']  = array();
$GLOBALS['t_msg']   = null;

function add_filter() {}
function add_action() {}
function is_wp_error( $x ) { return false; }
function wp_json_encode( $x ) { return json_encode( $x ); }
function wp_remote_retrieve_response_code( $r ) { return $r['code']; }
function wp_remote_retrieve_body( $r ) { return $r['body']; }
function wp_remote_post( $url, $args ) {
	$GLOBALS['t_calls'][] = array( $url, json_decode( $args['body'], true ) );
	if ( 'https://services.leadconnectorhq.com/conversations/' === $url ) {
		return array( 'code' => 201, 'body' => '{"conversation":{"id":"C1"}}' );
	}
	return $GLOBALS['t_msg'];
}
class CF7_To_GHL_Settings {
	public static function get_setting( $k ) { return 'loc1'; }
}
class CF7_To_GHL_Logger {
	public static function log( $level, $message, $data = array() ) { $GLOBALS['t_logs'][] = array( $level, $message, $data ); }
}

require isset( $argv[1] ) ? $argv[1] : dirname( __DIR__ ) . '/cf7-to-highlevel-pro/includes/class-pro-api-handler.php';

$h       = CF7_To_GHL_Pro_API_Handler::get_instance();
$pending = new ReflectionProperty( $h, 'pending_conversations' );
if ( PHP_VERSION_ID < 80100 ) {
	$pending->setAccessible( true );
}
$fails = 0;
function check( $name, $ok ) {
	global $fails;
	echo ( $ok ? 'PASS ' : 'FAIL ' ) . $name . "\n";
	$fails += $ok ? 0 : 1;
}
$text = 'My landlord has not fixed the mold for 3 months, my number is 555-0142';
function send( $h, $pending, $text, $msg_reply ) {
	$GLOBALS['t_msg']   = $msg_reply;
	$GLOBALS['t_calls'] = array();
	$GLOBALS['t_logs']  = array();
	$pending->setValue( $h, array( 7 => $text ) );
	$h->send_conversation_message( 'CONTACT1', 7, 'Contact', array(), 'tok' );
	return json_encode( $GLOBALS['t_logs'] );
}

// 1. a successful send
$log = send( $h, $pending, $text, array( 'code' => 201, 'body' => json_encode( array(
	'conversationId' => 'CONV9', 'messageId' => 'MSG9', 'message' => $text, 'msg' => array( 'body' => $text ),
) ) ) );
$sent = end( $GLOBALS['t_calls'] );
check( 'the message still goes to HighLevel unchanged', $text === ( $sent[1]['message'] ?? '' ) );
check( 'success log does not contain the message text', false === strpos( $log, 'landlord' ) && false === strpos( $log, '555-0142' ) );
check( 'success log keeps contact, conversation and message ids', 'success' === ( $GLOBALS['t_logs'][0][0] ?? '' )
	&& 'CONTACT1' === ( $GLOBALS['t_logs'][0][2]['contact_id'] ?? '' )
	&& 'CONV9' === ( $GLOBALS['t_logs'][0][2]['conversation_id'] ?? '' )
	&& 'MSG9' === ( $GLOBALS['t_logs'][0][2]['message_id'] ?? '' ) );
check( 'success log notes the message length', strlen( $text ) === ( $GLOBALS['t_logs'][0][2]['message_length'] ?? null ) );

// 2. a failed send still logs HighLevel's error
send( $h, $pending, $text, array( 'code' => 422, 'body' => '{"statusCode":422,"message":"contactId is invalid"}' ) );
check( 'error log keeps HighLevel error text', 'error' === ( $GLOBALS['t_logs'][0][0] ?? '' )
	&& false !== strpos( json_encode( $GLOBALS['t_logs'] ), 'contactId is invalid' ) );

echo "FAILURES: $fails\n";
exit( $fails ? 1 : 0 );
