<?php
/**
 * Offline modularity, syntax, autoload, zero-eval, and reflection integrity gate for Wave 29 M-117.
 *
 * Run: php tests/test-m117-modularity.php
 *
 * @package WenPai\ICP\Tests
 */

$plugin_root = dirname( __DIR__ );

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', $plugin_root . '/' );
}
if ( ! defined( 'WPICP_PLUGIN_DIR' ) ) {
	define( 'WPICP_PLUGIN_DIR', $plugin_root . '/' );
}

$passed = 0;
$failed = 0;

$check = static function ( $cond, $label ) use ( &$passed, &$failed ) {
	if ( $cond ) {
		++$passed;
		echo "[PASS] {$label}\n";
	} else {
		++$failed;
		echo "[FAIL] {$label}\n";
	}
};

// 1. Line budgets: main classes <= 220L, all split trait files <= 500L.
$main_files = array(
	'src/Compliance/AdLawScanner.php'  => 220,
	'src/Compliance/AccessMonitor.php' => 220,
);

$trait_files = array(
	'src/Compliance/AdLawScannerDictionaryTrait.php' => 500,
	'src/Compliance/AdLawScannerEngineTrait.php'     => 500,
	'src/Compliance/AccessMonitorScheduleTrait.php'  => 500,
	'src/Compliance/AccessMonitorProbeTrait.php'     => 500,
	'src/Compliance/AccessMonitorNetworkTrait.php'   => 500,
);

$all_files = array_merge( $main_files, $trait_files );
foreach ( $all_files as $rel => $budget ) {
	$abs = $plugin_root . '/' . $rel;
	$check( is_file( $abs ), "File exists: {$rel}" );
	if ( is_file( $abs ) ) {
		$line_count = count( file( $abs ) );
		$check( $line_count <= $budget, "{$rel} line count ({$line_count}L) <= {$budget}L" );

		$src = (string) file_get_contents( $abs );
		$check( 0 === preg_match( '/\beval\s*\(/i', $src ), "Zero eval() in {$rel}" );

		$out  = array();
		$code = 0;
		exec( 'php -l ' . escapeshellarg( $abs ) . ' 2>&1', $out, $code );
		$check( 0 === $code, "php -l clean: {$rel}" );
	}
}

// 2. Verify zero non-vendor >750L PHP files under src/.
$over_750 = array();
$it       = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $plugin_root . '/src' ) );
foreach ( $it as $file_info ) {
	if ( ! $file_info->isFile() || 'php' !== $file_info->getExtension() ) {
		continue;
	}
	$abs   = $file_info->getPathname();
	$lines = count( file( $abs ) );
	if ( $lines > 750 ) {
		$over_750[] = ltrim( str_replace( $plugin_root, '', $abs ), '/' ) . "({$lines}L)";
	}
}
$check( empty( $over_750 ), 'Zero >750L PHP files under src/: ' . ( empty( $over_750 ) ? 'clean' : implode( ', ', $over_750 ) ) );

// 3. Standalone require_once loading without PSR-4 autoloader.
require_once $plugin_root . '/src/Compliance/AdLawScanner.php';
require_once $plugin_root . '/src/Compliance/AccessMonitor.php';

$check( class_exists( 'WenPai\\ICP\\Compliance\\AdLawScanner', false ), 'Standalone load WenPai\\ICP\\Compliance\\AdLawScanner' );
$check( class_exists( 'WenPai\\ICP\\Compliance\\AccessMonitor', false ), 'Standalone load WenPai\\ICP\\Compliance\\AccessMonitor' );

// 4. Reflection completeness for AdLawScanner.
$ref_ad = new ReflectionClass( 'WenPai\\ICP\\Compliance\\AdLawScanner' );
$check( '□' === $ref_ad->getConstant( 'MASK_CHAR' ), 'AdLawScanner::MASK_CHAR preserved' );
$check( is_array( $ref_ad->getConstant( 'USER_FACING_ATTRS' ) ), 'AdLawScanner::USER_FACING_ATTRS preserved' );

$expected_ad_public = array(
	'register',
	'filter_scan',
	'scan_with_review',
	'is_enabled',
	'get_site_allowlist',
	'category_label',
	'safe_compounds',
	'dictionary',
	'scan_html',
);
$missing_ad = array();
foreach ( $expected_ad_public as $method ) {
	if ( ! $ref_ad->hasMethod( $method ) ) {
		$missing_ad[] = $method;
		continue;
	}
	$rm = $ref_ad->getMethod( $method );
	if ( ! $rm->isPublic() || ! $rm->isStatic() ) {
		$missing_ad[] = $method . '(visibility/static mismatch)';
	}
}
$check( empty( $missing_ad ), 'AdLawScanner preserves all ' . count( $expected_ad_public ) . ' public static methods' );

// 5. Reflection completeness for AccessMonitor.
$ref_am = new ReflectionClass( 'WenPai\\ICP\\Compliance\\AccessMonitor' );
$check( 'wpicp_access_status' === $ref_am->getConstant( 'STATUS_OPTION' ), 'AccessMonitor::STATUS_OPTION preserved' );
$check( 'wpicp_access_logs' === $ref_am->getConstant( 'LOGS_OPTION' ), 'AccessMonitor::LOGS_OPTION preserved' );
$check( 'wpicp_daily_home_check' === $ref_am->getConstant( 'CRON_HOME_HOOK' ), 'AccessMonitor::CRON_HOME_HOOK preserved' );
$check( 'wpicp_keepalive_probe' === $ref_am->getConstant( 'CRON_PROBE_HOOK' ), 'AccessMonitor::CRON_PROBE_HOOK preserved' );

$expected_am_public = array(
	'register_hooks',
	'register_cron_schedules',
	'cron_recurrence_for',
	'interval_label',
	'provider_label',
	'provider_choices',
	'ensure_schedules',
	'sync_schedules',
	'cron_run_home_check',
	'cron_run_keepalive_probe',
	'last_status',
	'recent_logs',
	'run_all_checks',
	'inspect_homepage_html',
	'check_homepage_url',
	'probe_keepalive_url',
	'resolve_host_ips',
	'parse_expected_ips',
	'any_ip_matches',
	'ip_in_rule',
	'contains_block_phrase',
	'generate_keepalive_html',
);
$missing_am = array();
foreach ( $expected_am_public as $method ) {
	if ( ! $ref_am->hasMethod( $method ) ) {
		$missing_am[] = $method;
		continue;
	}
	$rm = $ref_am->getMethod( $method );
	if ( ! $rm->isPublic() || ! $rm->isStatic() ) {
		$missing_am[] = $method . '(visibility/static mismatch)';
	}
}
$check( empty( $missing_am ), 'AccessMonitor preserves all ' . count( $expected_am_public ) . ' public static methods' );

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit( $failed > 0 ? 1 : 0 );
