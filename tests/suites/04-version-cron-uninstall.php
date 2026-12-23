<?php
/**
 * Wave 2 W2-1 regression tests:
 *  1. Honest 1.1.0 version parity across plugin header, constant, readme.txt, and templates.
 *  2. Deactivation hook cleanup of all 3 active WP-Cron hooks + 2 legacy WP-Cron hooks (single-site & Multisite).
 *  3. Uninstall handler unconditional WP-Cron & transient cleanup before `clean_on_uninstall` early return,
 *     plus full plugin option removal when `clean_on_uninstall` is enabled while preserving `zh_cn_l10n_icp_num`.
 *
 * @package WenPai\ICP\Tests
 */

// -----------------------------------------------------------------------------
// 17. Version 1.1.0 & Header / I18n Metadata Parity
// -----------------------------------------------------------------------------
wpicp_assert( defined( 'WPICP_VERSION' ) && '1.1.0' === WPICP_VERSION, 'WPICP_VERSION constant is 1.1.0' );
wpicp_assert( 'builtin-1.1' === \WenPai\ICP\Compliance\WordYeahClient::BUILTIN_VER, 'WordYeahClient::BUILTIN_VER uses builtin-1.1' );

$wpicp_main_src   = (string) file_get_contents( $plugin_root . '/wpicp.php' );
$wpicp_readme_src = (string) file_get_contents( $plugin_root . '/readme.txt' );
$wpicp_md_src     = (string) file_get_contents( $plugin_root . '/README.md' );
$wpicp_tools_src  = (string) file_get_contents( $plugin_root . '/templates/admin/tools.php' );

wpicp_assert( 1 === preg_match( '/^\s*\*\s*Plugin Name:\s*文派备案\s*$/mu', $wpicp_main_src ), 'wpicp.php Plugin Name is pure Chinese 文派备案' );
wpicp_assert( 1 === preg_match( '/^\s*\*\s*Version:\s*1\.1\.0\s*$/m', $wpicp_main_src ), 'wpicp.php header Version is 1.1.0' );
wpicp_assert( 1 === preg_match( '/^\s*\*\s*Tested up to:\s*7\.2\s*$/m', $wpicp_main_src ), 'wpicp.php header Tested up to is 7.2' );
wpicp_assert( 1 === preg_match( '/^\s*\*\s*Requires PHP:\s*7\.4\s*$/m', $wpicp_main_src ), 'wpicp.php header Requires PHP is 7.4' );
wpicp_assert( 1 === preg_match( '/^\s*\*\s*Text Domain:\s*wpicp\s*$/m', $wpicp_main_src ), 'wpicp.php header declares Text Domain: wpicp' );
wpicp_assert( 1 === preg_match( '/^\s*\*\s*Domain Path:\s*\/languages\s*$/m', $wpicp_main_src ), 'wpicp.php header declares Domain Path: /languages' );

wpicp_assert( 1 === preg_match( '/^Stable tag:\s*1\.1\.0\s*$/m', $wpicp_readme_src ), 'readme.txt Stable tag is 1.1.0' );
wpicp_assert( 1 === preg_match( '/^Requires PHP:\s*7\.4\s*$/m', $wpicp_readme_src ), 'readme.txt Requires PHP is 7.4' );
wpicp_assert( 1 === preg_match( '/^Tested up to:\s*7\.2\s*$/m', $wpicp_readme_src ), 'readme.txt Tested up to is 7.2' );
wpicp_assert( 1 === preg_match( '/^=\s*1\.1\.0\s*=\s*$/m', $wpicp_readme_src ), 'readme.txt top Changelog section is 1.1.0' );
wpicp_assert( false === strpos( $wpicp_readme_src, '4.0' ), 'readme.txt contains zero 4.0 version claims' );
wpicp_assert( false === strpos( $wpicp_md_src, '4.0' ), 'README.md contains zero 4.0 version claims' );
wpicp_assert( false === strpos( $wpicp_tools_src, '4.0' ), 'templates/admin/tools.php contains zero 4.0 version claims' );
$wpicp_manifest_json = json_decode( (string) file_get_contents( $plugin_root . '/wenpai-plugin.json' ), true );
wpicp_assert( is_array( $wpicp_manifest_json ) && '1.1.0' === ( $wpicp_manifest_json['version'] ?? '' ), 'wenpai-plugin.json version is 1.1.0' );
$wpicp_changelog_src = (string) file_get_contents( $plugin_root . '/CHANGELOG.md' );
wpicp_assert( false === strpos( $wpicp_changelog_src, '4.0' ), 'CHANGELOG.md contains zero 4.0 version claims' );

// -----------------------------------------------------------------------------
// 18. Deactivation Hook Cleans All 3 Active + 2 Legacy WP-Cron Hooks
// -----------------------------------------------------------------------------
$wpicp_expected_crons = array(
	'wpicp_daily_home_check',
	'wpicp_keepalive_probe',
	'wpicp_wordyeah_sync',
	'wpicp_daily_status_check',
	'wpicp_weekly_compliance_check',
	'wenpai_core_usage_beacon_wpicp',
);

$wpicp_main_file = $plugin_root . '/wpicp.php';
wpicp_assert(
	isset( $GLOBALS['_test_deactivation_hooks'][ $wpicp_main_file ] ) && is_callable( $GLOBALS['_test_deactivation_hooks'][ $wpicp_main_file ] ),
	'wpicp.php registers a callable deactivation hook'
);

// 18a. Single-site deactivation.
$GLOBALS['_test_is_multisite']          = false;
$GLOBALS['_test_cleared_crons']         = array();
$GLOBALS['_test_cleared_crons_by_blog'] = array();
call_user_func( $GLOBALS['_test_deactivation_hooks'][ $wpicp_main_file ], false );

foreach ( $wpicp_expected_crons as $wpicp_cron_name ) {
	wpicp_assert(
		in_array( $wpicp_cron_name, $GLOBALS['_test_cleared_crons'], true ),
		"Single-site deactivation clears Cron hook: {$wpicp_cron_name}"
	);
}

// 18b. Multisite network-wide deactivation clears all subsites.
$GLOBALS['_test_is_multisite']          = true;
$GLOBALS['_test_sites']                 = array( 1, 2 );
$GLOBALS['_test_cleared_crons']         = array();
$GLOBALS['_test_cleared_crons_by_blog'] = array();
call_user_func( $GLOBALS['_test_deactivation_hooks'][ $wpicp_main_file ], true );

foreach ( array( 1, 2 ) as $wpicp_test_bid ) {
	$wpicp_blog_crons = $GLOBALS['_test_cleared_crons_by_blog'][ $wpicp_test_bid ] ?? array();
	foreach ( $wpicp_expected_crons as $wpicp_cron_name ) {
		wpicp_assert(
			in_array( $wpicp_cron_name, $wpicp_blog_crons, true ),
			"Network deactivation clears Cron hook {$wpicp_cron_name} on blog {$wpicp_test_bid}"
		);
	}
}
$GLOBALS['_test_is_multisite'] = false;

// -----------------------------------------------------------------------------
// 19. Uninstall Handler Hygiene (`clean_on_uninstall` false vs. true)
// -----------------------------------------------------------------------------
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	define( 'WP_UNINSTALL_PLUGIN', true );
}

// 19a. Single-site uninstall with `clean_on_uninstall = false`:
// Must unconditionally clear all 5 Cron hooks and transients while preserving filing options!
$GLOBALS['_test_is_multisite']  = false;
$GLOBALS['_test_cleared_crons'] = array();
$GLOBALS['_test_options']       = array(
	'wpicp_settings'      => array(
		'icp_number'         => '京ICP备20260001号-1',
		'clean_on_uninstall' => false,
	),
	'wpicp_audit_summary' => array( 'total_hits' => 2 ),
	'wpicp_ms_store'       => array( 'icp_number' => '京ICP备20260001号-1' ),
	'wpicp_telemetry_opt_in' => 1,
	'_wpicp_demo_state'   => array( 'state' => 'demo' ),
	'zh_cn_l10n_icp_num'  => '京ICP备20260001号-1',
);
$GLOBALS['_test_transients'] = array(
	'wpicp_access_alert_sent' => 1,
	'wpicp_sensitive_words'   => array( 'foo' ),
);
$wpicp_upd_plugin_key             = 'wpicp/wpicp.php';
$wpicp_upd_neg_key                = 'wenpai_upd_neg_' . md5( $wpicp_upd_plugin_key );
$wpicp_upd_inf_key                = 'wenpai_upd_inf_' . md5( $wpicp_upd_plugin_key );
$wpicp_upd_lat_key                = 'wenpai_upd_int_lat_' . substr( md5( $wpicp_upd_plugin_key ), 0, 16 );
$wpicp_upd_pkg_url                = 'https://updates.wenpai.net/releases/wpicp-1.1.1.zip';
$wpicp_upd_rec_key                = 'wenpai_upd_int_' . substr( hash( 'sha256', $wpicp_upd_plugin_key . '|' . $wpicp_upd_pkg_url ), 0, 20 );
$GLOBALS['_test_site_transients'] = array(
	$wpicp_upd_neg_key => 1,
	$wpicp_upd_inf_key => array( 'version' => '1.1.1' ),
	$wpicp_upd_lat_key => array( 'package' => $wpicp_upd_pkg_url ),
	$wpicp_upd_rec_key => array( 'sha256' => 'abc' ),
);

require $plugin_root . '/uninstall.php';

foreach ( $wpicp_expected_crons as $wpicp_cron_name ) {
	wpicp_assert(
		in_array( $wpicp_cron_name, $GLOBALS['_test_cleared_crons'], true ),
		"Uninstall (clean_on_uninstall=false) unconditionally clears Cron hook: {$wpicp_cron_name}"
	);
}
wpicp_assert(
	false === get_transient( 'wpicp_access_alert_sent' ) && false === get_transient( 'wpicp_sensitive_words' ),
	'Uninstall (clean_on_uninstall=false) unconditionally deletes site transients'
);
wpicp_assert(
	false === get_site_transient( $wpicp_upd_neg_key )
	&& false === get_site_transient( $wpicp_upd_inf_key )
	&& false === get_site_transient( $wpicp_upd_lat_key )
	&& false === get_site_transient( $wpicp_upd_rec_key ),
	'Uninstall (clean_on_uninstall=false) unconditionally deletes updater site transients'
);
wpicp_assert(
	is_array( get_option( 'wpicp_settings', null ) ) && '京ICP备20260001号-1' === get_option( 'wpicp_settings' )['icp_number'],
	'Uninstall (clean_on_uninstall=false) strictly preserves wpicp_settings filing data'
);
wpicp_assert(
	'京ICP备20260001号-1' === get_option( 'zh_cn_l10n_icp_num' ),
	'Uninstall (clean_on_uninstall=false) preserves WordPress Core zh_cn_l10n_icp_num'
);
wpicp_assert(
	false === get_option( 'wpicp_telemetry_opt_in', false )
	&& false === get_option( '_wpicp_demo_state', false ),
	'Uninstall (clean_on_uninstall=false) unconditionally clears telemetry opt-in and demo state'
);

// 19b. Multisite uninstall: blog 1 keeps data (`clean_on_uninstall = false`), blog 2 purges (`clean_on_uninstall = true`).
$GLOBALS['_test_is_multisite']          = true;
$GLOBALS['_test_sites']                 = array( 1, 2 );
$GLOBALS['_test_blog_id']               = 1;
$GLOBALS['_test_blog_stack']            = array();
$GLOBALS['_test_cleared_crons']         = array();
$GLOBALS['_test_cleared_crons_by_blog'] = array();
$GLOBALS['_test_site_options']          = array(
	'wpicp_network_settings'       => array( 'clean_on_uninstall' => true ),
	'wpicp_ms_store'               => array( '_network_locked' => array( 'icp_number' ) ),
	'wenpai_core_hide_subsite_menu_wpicp' => true,
	'wpicp_legacy_takeover_notice' => 1,
);
$GLOBALS['_test_options'] = array(
	'wpicp_settings'     => array(
		'icp_number'         => '沪ICP备20260001号',
		'clean_on_uninstall' => false,
	),
	'zh_cn_l10n_icp_num' => '沪ICP备20260001号',
);
$GLOBALS['_test_transients'] = array( 'wpicp_access_alert_sent' => 1 );
$GLOBALS['_test_blogs']      = array(
	1 => array(
		'options'    => $GLOBALS['_test_options'],
		'transients' => $GLOBALS['_test_transients'],
	),
	2 => array(
		'options'    => array(
			'wpicp_settings'               => array(
				'icp_number'         => '粤ICP备20260002号',
				'clean_on_uninstall' => true,
			),
			'wpicp_ms_store'               => array( 'footer_style' => 'badges' ),
			'wpicp_audit_summary'          => array( 'total_hits' => 1 ),
			'wpicp_migrated_at'            => 1700000000,
			'wpicp_legacy_takeover_notice' => 1,
			'wpicp_wordyeah_rules'         => array( 'version' => '2026.12' ),
			'wpicp_access_status'          => array( 'ok' => true ),
			'wpicp_access_logs'            => array(),
			'wpicp_access_fail_count'      => 0,
			'zh_cn_l10n_icp_num'           => '粤ICP备20260002号',
		),
		'transients' => array(
			'wpicp_access_alert_sent' => 1,
			'wpicp_sensitive_words'   => array( 'bar' ),
		),
	),
);

require $plugin_root . '/uninstall.php';

wpicp_assert(
	false === get_site_option( 'wpicp_network_settings', false )
	&& false === get_site_option( 'wpicp_ms_store', false )
	&& false === get_site_option( 'wenpai_core_hide_subsite_menu_wpicp', false )
	&& false === get_site_option( 'wpicp_legacy_takeover_notice', false ),
	'Multisite uninstall deletes network options when network clean_on_uninstall is true'
);
wpicp_assert(
	6 === count( array_intersect( $wpicp_expected_crons, $GLOBALS['_test_cleared_crons_by_blog'][1] ?? array() ) )
	&& empty( $GLOBALS['_test_blogs'][1]['transients'] )
	&& isset( $GLOBALS['_test_blogs'][1]['options']['wpicp_settings'] ),
	'Multisite uninstall clears crons and transients on blog 1 while preserving its wpicp_settings'
);
wpicp_assert(
	6 === count( array_intersect( $wpicp_expected_crons, $GLOBALS['_test_cleared_crons_by_blog'][2] ?? array() ) )
	&& empty( $GLOBALS['_test_blogs'][2]['transients'] )
	&& ! isset( $GLOBALS['_test_blogs'][2]['options']['wpicp_settings'] )
	&& ! isset( $GLOBALS['_test_blogs'][2]['options']['wpicp_ms_store'] )
	&& ! isset( $GLOBALS['_test_blogs'][2]['options']['wpicp_wordyeah_rules'] )
	&& ! isset( $GLOBALS['_test_blogs'][2]['options']['wpicp_access_status'] )
	&& '粤ICP备20260002号' === ( $GLOBALS['_test_blogs'][2]['options']['zh_cn_l10n_icp_num'] ?? '' ),
	'Multisite uninstall purges plugin options on blog 2 (clean_on_uninstall=true) while preserving Core zh_cn_l10n_icp_num'
);
$GLOBALS['_test_is_multisite'] = false;
