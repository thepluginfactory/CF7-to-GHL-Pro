<?php
/**
 * Minimal WordPress stubs so the standalone admin tests can load the REAL
 * class-pro-form-settings.php, render the CF7 panel and save it back.
 * State: $GLOBALS['t_meta'] (post meta), $GLOBALS['t_transient'], $GLOBALS['t_remote_get'].
 */
if ( 'cli' !== PHP_SAPI ) {
	exit;
}
define( 'ABSPATH', '/tmp/' );
define( 'HOUR_IN_SECONDS', 3600 );
$GLOBALS['t_meta']       = array();
$GLOBALS['t_transient']  = false;
$GLOBALS['t_remote_get'] = null;

class WP_Error {
	public $m = '';
	public function __construct( $c = '', $m = '' ) { $this->m = $m; }
	public function get_error_message() { return $this->m; }
}
function add_action() {}
function add_filter() {}
function __( $t, $d = '' ) { return $t; }
function esc_html( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES ); }
function esc_attr( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES ); }
function esc_js( $t ) { return addslashes( (string) $t ); }
function esc_html__( $t, $d = '' ) { return esc_html( $t ); }
function esc_attr__( $t, $d = '' ) { return esc_attr( $t ); }
function esc_html_e( $t, $d = '' ) { echo esc_html( $t ); }
function esc_attr_e( $t, $d = '' ) { echo esc_attr( $t ); }
function selected( $a, $b = true, $echo = true ) {
	$r = ( (string) $a === (string) $b ) ? " selected='selected'" : '';
	if ( $echo ) {
		echo $r;
	}
	return $r;
}
function wp_json_encode( $x ) { return json_encode( $x ); }
function wp_create_nonce( $a ) { return 'nonce'; }
function wp_verify_nonce( $n, $a ) { return true; }
function sanitize_key( $k ) { return strtolower( preg_replace( '/[^a-z0-9_\-]/i', '', $k ) ); }
function sanitize_text_field( $s ) { return trim( preg_replace( '/\s+/', ' ', strip_tags( (string) $s ) ) ); }
function wp_unslash( $v ) { return $v; }
function get_post_meta( $id, $k, $single = false ) { return $GLOBALS['t_meta'][ $id ][ $k ] ?? ''; }
function update_post_meta( $id, $k, $v ) { $GLOBALS['t_meta'][ $id ][ $k ] = $v; }
function delete_post_meta( $id, $k ) { unset( $GLOBALS['t_meta'][ $id ][ $k ] ); }
function get_transient( $k ) { return $GLOBALS['t_transient']; }
function set_transient( $k, $v, $e = 0 ) { $GLOBALS['t_transient'] = $v; }
function is_wp_error( $x ) { return $x instanceof WP_Error; }
function wp_remote_get( $url, $args = array() ) { return $GLOBALS['t_remote_get']; }
function wp_remote_retrieve_response_code( $r ) { return $r['code']; }
function wp_remote_retrieve_body( $r ) { return $r['body']; }
class CF7_To_GHL_Settings {
	public static function get_setting( $k, $d = '' ) { return 'set'; }
}
class CF7_To_GHL_Logger {
	public static function log( $level, $message, $data = array() ) {}
}
class T_Contact_Form {
	public function id() { return 7; }
	public function scan_form_tags() {
		$tags = array();
		foreach ( array( 'your-name', 'your-email', 'your-budget' ) as $n ) {
			$tags[] = (object) array( 'basetype' => 'text', 'name' => $n );
		}
		return $tags;
	}
}

require isset( $argv[1] ) ? $argv[1] : dirname( __DIR__ ) . '/cf7-to-highlevel-pro/includes/class-pro-form-settings.php';

/** Render the panel (and its footer script) for form 7. */
function t_render_panel() {
	$s = CF7_To_GHL_Pro_Form_Settings::get_instance();
	ob_start();
	$s->render_field_mapping_panel( new T_Contact_Form() );
	$html = ob_get_clean();
	ob_start();
	$s->print_footer_js();
	return array( $html, ob_get_clean() );
}

/** What a browser would post for the rendered table: each select's selected option, each input's value. */
function t_browser_post( $html ) {
	$post = array();
	preg_match_all( '#<select name="([^"]+)"[^>]*>(.*?)</select>#s', $html, $sel, PREG_SET_ORDER );
	foreach ( $sel as $m ) {
		$val = preg_match( "#<option value=\"([^\"]*)\"\\s*selected='selected'#", $m[2], $o ) ? $o[1]
			: ( preg_match( '#<option value="([^"]*)"#', $m[2], $o ) ? $o[1] : '' );
		$post[ $m[1] ] = html_entity_decode( $val, ENT_QUOTES );
	}
	preg_match_all( '#<input type="text"\s+name="([^"]+)"[^>]*value="([^"]*)"#s', $html, $inp, PREG_SET_ORDER );
	foreach ( $inp as $m ) {
		$post[ $m[1] ] = html_entity_decode( $m[2], ENT_QUOTES );
	}
	$out = array();
	foreach ( $post as $name => $val ) {
		parse_str( $name . '=' . rawurlencode( $val ), $one );
		$out = array_replace_recursive( $out, $one );
	}
	return $out;
}

$GLOBALS['t_fails'] = 0;
function t_check( $name, $ok ) {
	echo ( $ok ? 'PASS ' : 'FAIL ' ) . $name . "\n";
	$GLOBALS['t_fails'] += $ok ? 0 : 1;
}
