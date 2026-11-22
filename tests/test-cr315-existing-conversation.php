<?php
/**
 * Standalone CLI test (no WordPress needed):
 *   php tests/test-cr315-existing-conversation.php [path to class-pro-api-handler.php]
 *
 * CR315: a returning visitor already has a HighLevel conversation, so POST /conversations/
 * is refused, and the handler returned there: the form message was never sent. Step 2 does
 * not need step 1's result, so the message must still go out. Loads the REAL Pro handler;
 * HighLevel is stubbed.
 */
if ( 'cli' !== PHP_SAPI ) {
	exit;
}
define( 'ABSPATH', '/tmp/' );
$GLOBALS['t_conv']  = null;   // the reply to POST /conversations/
$GLOBALS['t_calls'] = array();
$GLOBALS['t_logs']  = array();

class WP_Error {
	public $m = '';
	public function __construct( $c = '', $m = '' ) { $this->m = $m; }
	public function get_error_message() { return $this->m; }
}
function add_filter() {}
function add_action() {}
function is_wp_error( $x ) { return $x instanceof WP_Error; }
function wp_json_encode( $x ) { return json_encode( $x ); }
function wp_remote_retrieve_response_code( $r ) { return $r['code']; }
function wp_remote_retrieve_body( $r ) { return $r['body']; }
function wp_remote_post( $url, $args ) {
	$GLOBALS['t_calls'][] = array( $url, json_decode( $args['body'], true ) );
	if ( 'https://services.leadconnectorhq.com/conversations/' === $url ) {
		return $GLOBALS['t_conv'];
	}
	return array( 'code' => 201, 'body' => '{"conversationId":"C1","messageId":"M1"}' );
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
function send( $h, $pending, $conv_reply ) {
	$GLOBALS['t_conv']  = $conv_reply;
	$GLOBALS['t_calls'] = array();
	$GLOBALS['t_logs']  = array();
	$pending->setValue( $h, array( 7 => 'Please call me back' ) );
	$h->send_conversation_message( 'CONTACT1', 7, 'Contact', array(), 'tok' );
	$sent = array_values( array_filter( $GLOBALS['t_calls'], function ( $c ) {
		return 'https://services.leadconnectorhq.com/conversations/messages' === $c[0];
	} ) );
	return $sent;
}

// 1. a first-time contact: conversation created, message sent
$sent = send( $h, $pending, array( 'code' => 201, 'body' => '{"conversation":{"id":"C1"}}' ) );
check( 'new contact: message is sent', 1 === count( $sent ) && 'Please call me back' === $sent[0][1]['message'] );
check( 'new contact: logged as success', 'success' === ( $GLOBALS['t_logs'][0][0] ?? '' ) );

// 2. a returning contact: HighLevel refuses to create a second conversation
$sent = send( $h, $pending, array( 'code' => 400, 'body' => '{"statusCode":400,"message":"Conversation already exists","conversationId":"C0"}' ) );
check( 'returning contact: message is still sent', 1 === count( $sent ) && 'CONTACT1' === $sent[0][1]['contactId']
	&& 'Please call me back' === $sent[0][1]['message'] );
check( 'returning contact: one success log that notes the refused step 1', 1 === count( $GLOBALS['t_logs'] )
	&& 'success' === $GLOBALS['t_logs'][0][0] && 400 === ( $GLOBALS['t_logs'][0][2]['conversation_create_http'] ?? null ) );

// 3. step 1 fails on the network: still try to send
$sent = send( $h, $pending, new WP_Error( 'http', 'timed out' ) );
check( 'step 1 network error: message is still attempted', 1 === count( $sent ) );

// 4. nothing pending for this form: no API calls at all
$GLOBALS['t_calls'] = array();
$h->send_conversation_message( 'CONTACT1', 99, 'Other', array(), 'tok' );
check( 'no conversation_message mapped: no calls', array() === $GLOBALS['t_calls'] );

echo "FAILURES: $fails\n";
exit( $fails ? 1 : 0 );
