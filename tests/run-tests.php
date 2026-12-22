<?php
/**
 * Automated unit & integration test suite for WPICP.
 *
 * Covers:
 *  1. Ad-Law offline scanner (45 triggers, 30 safe compounds, allowlist, script/style stripping, attributes).
 *  2. ICP & MPS parsers + 100% HTTPS official preset badges.
 *  3. Legacy `wpicp-license` 17-option lossless migration & auto-deactivation.
 *  4. Bidirectional sync with `zh_cn_l10n_icp_num`, `cn_icp`, and `cn_ga` (re-entrancy safe).
 *  5. Multisite `allow_subsite_override` enforcement & inheritance.
 *  6. `[wpicp]` + 12 legacy shortcodes + zero inline `style` attributes.
 *  7. 4 WenPai suite filter contracts (`wenpai_plugin_display`, `wpcy_service_status`, `wenpai_site_compliance`, `wenpai_ad_law_scan`).
 *  8. Self-audit of `readme.txt` and `README.md` against Ad-Law dictionary.
 *
 * @package WenPai\ICP\Tests
 */

$plugin_root = dirname( __DIR__ );

define( 'ABSPATH', $plugin_root . '/' );
if ( ! defined( 'HOUR_IN_SECONDS' ) ) {
	define( 'HOUR_IN_SECONDS', 3600 );
	define( 'DAY_IN_SECONDS', 86400 );
}

$GLOBALS['_test_options']        = array();
$GLOBALS['_test_site_options']   = array();
$GLOBALS['_test_filters']        = array();
$GLOBALS['_test_shortcodes']     = array();
$GLOBALS['_test_active_plugins'] = array();
$GLOBALS['_test_is_multisite']   = false;
$GLOBALS['_test_is_net_admin']   = false;

require_once __DIR__ . '/suites/00-wp-stubs.php';

// Boot WPICP.
require_once $plugin_root . '/wpicp.php';
do_action( 'plugins_loaded' );
do_action( 'init' );

$passed = 0;
$failed = 0;

function wpicp_assert( $cond, $label ) {
	global $passed, $failed;
	if ( $cond ) {
		++$passed;
	} else {
		++$failed;
		fwrite( STDERR, "FAIL: {$label}\n" );
	}
}

require __DIR__ . '/suites/01-scanner-migration-shortcodes.php';
require __DIR__ . '/suites/02-modules-wpmind.php';
require __DIR__ . '/suites/03-l0-diagnostics-v015.php';
require __DIR__ . '/suites/04-version-cron-uninstall.php';

if ( $failed > 0 ) {
	fwrite( STDERR, "FAILED: {$failed} failed, {$passed} passed\n" );
	exit( 1 );
}

echo "PASS: wpicp test suite ({$passed} assertions, 0 failed)\n";
