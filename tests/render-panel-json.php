<?php
/**
 * Helper for test-cr313-add-row-index.js: renders the REAL mapping panel for a form with three
 * saved rows and prints {"rows": [<tr> html...], "script": <footer JS>} as JSON.
 *   php tests/render-panel-json.php [path to class-pro-form-settings.php]
 */
require __DIR__ . '/admin-stubs.php';

$GLOBALS['t_meta'][7]['_cf7_to_ghl_pro_field_mapping'] = array(
	array( 'cf7_field' => 'your-name', 'ghl_field' => 'full_name', 'custom_key' => '', 'fixed_value' => '' ),
	array( 'cf7_field' => 'your-email', 'ghl_field' => 'email', 'custom_key' => '', 'fixed_value' => '' ),
	array( 'cf7_field' => 'your-budget', 'ghl_field' => '__custom__', 'custom_key' => 'contact.budget', 'fixed_value' => '' ),
);
$GLOBALS['t_transient'] = array();
list( $html, $footer ) = t_render_panel();
preg_match( '#<tbody>(.*?)</tbody>#s', $html, $tb );
preg_match_all( '#<tr>.*?</tr>#s', $tb[1], $rows );
preg_match( '#<script[^>]*>(.*?)</script>#s', $footer, $js );
echo json_encode( array( 'rows' => $rows[0], 'script' => $js[1] ) );
