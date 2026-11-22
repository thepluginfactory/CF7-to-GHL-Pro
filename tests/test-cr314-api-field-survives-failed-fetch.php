<?php
/**
 * Standalone CLI test (no WordPress needed):
 *   php tests/test-cr314-api-field-survives-failed-fetch.php [path to class-pro-form-settings.php]
 *
 * CR314: a row mapped to a HighLevel custom field (__api_custom__<uuid>) was rendered as a manual
 * __custom__ key whenever the field list could not be loaded (expired cache + failed API call), and
 * saving the form stored it that way, so build_pro_payload sent {key: uuid} and HighLevel dropped it.
 * Renders the REAL panel, posts it back the way a browser would, and saves it with the REAL code.
 */
require __DIR__ . '/admin-stubs.php';

$uuid  = 'aBc123XyZ987';
$saved = array(
	array( 'cf7_field' => 'your-name', 'ghl_field' => 'full_name', 'custom_key' => '', 'fixed_value' => '' ),
	array( 'cf7_field' => 'your-budget', 'ghl_field' => '__api_custom__' . $uuid, 'custom_key' => '', 'fixed_value' => '' ),
	array( 'cf7_field' => 'your-email', 'ghl_field' => '__custom__', 'custom_key' => 'contact.alt_email', 'fixed_value' => '' ),
);

// 1. cache expired and HighLevel answers 429: the field list is empty
$GLOBALS['t_meta'][7]['_cf7_to_ghl_pro_field_mapping'] = $saved;
$GLOBALS['t_transient']  = false;
$GLOBALS['t_remote_get'] = array( 'code' => 429, 'body' => '{"message":"Too many requests"}' );
list( $html ) = t_render_panel();
preg_match( '#<select name="cf7_to_ghl_pro_mapping\[1\]\[ghl_field\]"[^>]*>(.*?)</select>#s', $html, $m );
t_check( 'failed fetch: the saved HighLevel field stays selected',
	(bool) preg_match( "#<option value=\"__api_custom__$uuid\"\\s*selected='selected'#", $m[1] ?? '' ) );
t_check( 'failed fetch: the row is not turned into a manual key',
	false === strpos( $m[1] ?? '', "value=\"__custom__\" selected='selected'" ) );

$_POST = array( 'cf7_to_ghl_nonce' => 'nonce' ) + t_browser_post( $html );
CF7_To_GHL_Pro_Form_Settings::get_instance()->save_field_mapping( new T_Contact_Form() );
$after = $GLOBALS['t_meta'][7]['_cf7_to_ghl_pro_field_mapping'] ?? array();
t_check( 'failed fetch + save: the mapping is stored unchanged', array_column( $after, 'ghl_field' ) === array_column( $saved, 'ghl_field' )
	&& '' === ( $after[1]['custom_key'] ?? 'x' ) );
t_check( 'failed fetch + save: a real manual key row is untouched', 'contact.alt_email' === ( $after[2]['custom_key'] ?? '' ) );

// 2. the field list loads: the real option (with its name) is selected
$GLOBALS['t_meta'][7]['_cf7_to_ghl_pro_field_mapping'] = $saved;
$GLOBALS['t_transient'] = array( array( 'id' => $uuid, 'name' => 'Budget range' ) );
list( $html ) = t_render_panel();
preg_match( '#<select name="cf7_to_ghl_pro_mapping\[1\]\[ghl_field\]"[^>]*>(.*?)</select>#s', $html, $m );
t_check( 'loaded list: the named HighLevel field is selected',
	(bool) preg_match( "#<option value=\"__api_custom__$uuid\"\\s*selected='selected'>Budget range#", $m[1] ?? '' ) );
t_check( 'loaded list: the placeholder option is not shown', false === strpos( $html, 'field list not loaded' ) );

echo 'FAILURES: ' . $GLOBALS['t_fails'] . "\n";
exit( $GLOBALS['t_fails'] ? 1 : 0 );
