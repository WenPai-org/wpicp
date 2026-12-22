<?php
/**
 * Golden Template v0.16.2 + Plugin Core v0.2.0 offline unit suite for WPICP:
 *  1. Multisite M1 (MultisiteOptionStore, scope banner, provenance badges, lock tamper guard, hide subsite menu, wp_delete_site, uninstall)
 *  2. SuiteRegistrar M1 + D-54 Opt-In Telemetry (UsageBeacon default OFF, zero PII, white-label suppression)
 *  3. Demo-Data Fixture Pack (DemoCatalog, DemoFixtures, DemoCliCommand, production guard, idempotent backup/reset)
 *  4. Declarative Tushuo Recipe (.tushuo/wpicp.json + .distignore exclusion)
 *
 * @package WenPai\ICP\Tests
 */
declare(strict_types=1);
$plugin_root = dirname( __DIR__ );
define( 'ABSPATH', $plugin_root . '/' );
define( 'WENPAI_CORE_UNIT_TEST', true );
if ( ! defined( 'HOUR_IN_SECONDS' ) ) {
	define( 'HOUR_IN_SECONDS', 3600 );
	define( 'DAY_IN_SECONDS', 86400 );
	define( 'WEEK_IN_SECONDS', 604800 );
}
require_once __DIR__ . '/suites/04-golden-wp-stubs.php';
require_once $plugin_root . '/wpicp.php';
do_action( 'plugins_loaded' );
do_action( 'init' );
add_filter(
	'wenpai_core_pre_resolve_host',
	static function () {
		return array( '93.184.216.34' );
	}
);
$passed = 0;
$failed = 0;
$expect = static function ( bool $cond, string $label ) use ( &$passed, &$failed ): void {
	if ( $cond ) {
		++$passed;
	} else {
		++$failed;
		fwrite( STDERR, "[FAIL] {$label}\n" );
	}
};
use WenPai\ICP\Admin\AdminPage;
use WenPai\ICP\Admin\MultisiteUI;
use WenPai\ICP\Admin\Telemetry;
use WenPai\ICP\Demo\DemoCatalog;
use WenPai\ICP\Demo\DemoCliCommand;
use WenPai\ICP\Demo\DemoFixtures;
use WenPai\ICP\Options\MultisiteStore;
use WenPai\ICP\Options\SettingsStore;
use WenPai\PluginCore\Ecosystem\SuiteRegistrar;
// 1. WP-CLI Registration & SuiteRegistrar M1 + D-54 Telemetry Opt-In
$expect( isset( $GLOBALS['_test_cli_cmds']['wpicp demo'] ), 'WP-CLI registers wpicp demo command' );
$diag = apply_filters( 'wenpai_site_diagnostics', array() );
$expect(
	isset( $diag['wpicp']['multisite'] )
	&& 'M1' === $diag['wpicp']['multisite']['profile']
	&& 'network_default_site_override' === $diag['wpicp']['multisite']['mode'],
	'SuiteRegistrar exposes multisite M1 profile and mode in wenpai_site_diagnostics'
);
$expect( false === Telemetry::is_opted_in(), 'Telemetry opt-in defaults strictly to false' );
$beacon = SuiteRegistrar::beacon( 'wpicp' );
$expect( null !== $beacon, 'SuiteRegistrar provisions UsageBeacon instance for wpicp' );
$expect( 'wenpai_core_usage_beacon_wpicp' === $beacon->cron_hook(), 'UsageBeacon uses canonical wenpai_core_usage_beacon_wpicp cron hook' );
// Opted out: zero HTTP, zero scheduled cron.
$beacon->register_cron();
$expect( false === wp_next_scheduled( 'wenpai_core_usage_beacon_wpicp' ), 'UsageBeacon does not schedule cron when opted out' );
$expect( is_wp_error( $beacon->send() ) && false === $beacon->can_send(), 'UsageBeacon refuses send and emits zero HTTP when opted out' );
$expect( 0 === count( $GLOBALS['_test_http_posts'] ), 'Zero outbound HTTP requests when telemetry is opted out' );
// Help page renders D-54 telemetry opt-in toggle in normal mode and suppresses it in white-label mode.
$settings = AdminPage::get_settings_instance( false );
$display  = AdminPage::display_meta();
$shell    = AdminPage::shell_args( 'help' );
ob_start();
require $plugin_root . '/templates/admin/help.php';
$help_html = (string) ob_get_clean();
$expect(
	false !== strpos( $help_html, 'wpicp_telemetry_opt_in' )
	&& false !== strpos( $help_html, 'wpicp_save_telemetry' ),
	'Help page renders D-54 telemetry_opt_in card'
);
add_filter(
	'wenpai_plugin_display',
	static function ( $meta, $slug ) {
		if ( 'wpicp' === $slug ) {
			$meta['brand']      = '企业内控合规';
			$meta['whitelabel'] = true;
		}
		return $meta;
	},
	10,
	2
);
$display = AdminPage::display_meta();
$shell   = AdminPage::shell_args( 'help' );
ob_start();
require $plugin_root . '/templates/admin/help.php';
$help_wl = (string) ob_get_clean();
$expect( false === strpos( $help_wl, 'wpicp_telemetry_opt_in' ), 'Help page suppresses telemetry_opt_in card under white-label mode' );
remove_all_filters( 'wenpai_plugin_display' );
Telemetry::reset_for_tests();
SuiteRegistrar::reset_for_tests();
Telemetry::init();
$beacon = SuiteRegistrar::beacon( 'wpicp' );
// Opt-in enabled: payload contains zero PII/filing numbers/contacts and targets canonical endpoint.
SettingsStore::save_site(
	array(
		'icp_number'           => '粤ICP备20260088号-1',
		'public_security_code' => '44030502008899',
		'company_legal_name'   => '深圳市私人主体有限公司',
		'report_email'         => 'private-dpo@example.com',
		'report_phone'         => '13812345678',
		'auto_footer'          => true,
		'module_adlaw'         => true,
	)
);
Telemetry::set_opt_in( true );
$expect( true === Telemetry::is_opted_in(), 'Telemetry::set_opt_in(true) persists enabled state' );
$expect( false !== wp_next_scheduled( 'wenpai_core_usage_beacon_wpicp' ), 'UsageBeacon schedules weekly cron once opted in' );
$payload      = $beacon->build_payload();
$payload_json = (string) json_encode( $payload, JSON_UNESCAPED_UNICODE );
$expect(
	'wpicp' === ( $payload['extra']['plugin_slug'] ?? '' )
	&& in_array( 'icp_configured', $payload['extra']['enabled_features'] ?? array(), true )
	&& in_array( 'module_adlaw', $payload['extra']['enabled_features'] ?? array(), true )
	&& false === strpos( $payload_json, '20260088' )
	&& false === strpos( $payload_json, '44030502008899' )
	&& false === strpos( $payload_json, '深圳市私人主体' )
	&& false === strpos( $payload_json, 'private-dpo' )
	&& false === strpos( $payload_json, '13812345678' )
	&& false === strpos( $payload_json, 'example.com' ),
	'UsageBeacon payload contains strictly anonymous feature flags and zero PII/filing numbers/domain'
);
$send_res = $beacon->send();
$expect( is_array( $send_res ) && ! is_wp_error( $send_res ), 'UsageBeacon send succeeds when opted in' );
$expect(
	1 === count( $GLOBALS['_test_http_posts'] )
	&& Telemetry::ENDPOINT_URL === $GLOBALS['_test_http_posts'][0]['url'],
	'UsageBeacon posts exclusively to canonical telemetry endpoint'
);
Telemetry::set_opt_in( false );
$expect( false === Telemetry::is_opted_in() && false === $beacon->can_send() && false === wp_next_scheduled( 'wenpai_core_usage_beacon_wpicp' ), 'Telemetry::set_opt_in(false) disables UsageBeacon and clears cron' );
// 2. Multisite M1 Governance: Inheritance, Fine-Grained Lock, Tamper Guard, UI & Menu Hide
$GLOBALS['_test_is_multisite'] = true;
$GLOBALS['_test_is_net_admin'] = true;
MultisiteStore::reset_for_tests();
MultisiteStore::register_cleanup_hook();
SettingsStore::save_network(
	array(
		'icp_number'             => '京ICP备20260100号-1',
		'company_legal_name'     => '文派网络集团示范主体',
		'footer_style'           => 'standard',
		'auto_footer'            => true,
		'allow_subsite_override' => true,
	)
);
MultisiteStore::set_locked_keys( array( 'icp_number', 'company_legal_name' ) );
$expect(
	array( 'icp_number', 'company_legal_name' ) === MultisiteStore::get_locked_keys(),
	'MultisiteStore persists fine-grained locked keys in network store'
);
// Render Network Admin settings view: scope banner + lock toggles + hide subsite menu row.
$settings = AdminPage::get_settings_instance( true );
$display  = AdminPage::display_meta();
$shell    = AdminPage::shell_args( 'settings' );
$_GET     = array( 'section' => 'filing' );
ob_start();
require $plugin_root . '/templates/admin/settings.php';
$net_filing_html = (string) ob_get_clean();
$expect(
	false !== strpos( $net_filing_html, 'wenpai-ms-scope' )
	&& false !== strpos( $net_filing_html, '_wenpai_locked_keys[]' ),
	'Network Admin filing settings renders multisite_scope_banner and network_lock_toggle controls'
);
$_GET = array( 'section' => 'display' );
ob_start();
require $plugin_root . '/templates/admin/settings.php';
$net_display_html = (string) ob_get_clean();
$expect(
	false !== strpos( $net_display_html, '_wenpai_hide_subsite_menu' ),
	'Network Admin display settings renders network_hide_subsite_menu_row'
);
// Switch to Blog 2 as subsite admin: test inheritance, override, provenance badges, and tamper guard.
$GLOBALS['_test_is_net_admin']   = false;
$GLOBALS['_test_is_super_admin'] = false;
switch_to_blog( 2 );
$eff_inherited = SettingsStore::effective();
$expect(
	'京ICP备20260100号-1' === $eff_inherited['icp_number']
	&& 'standard' === $eff_inherited['footer_style'],
	'Subsite blog 2 inherits network defaults before local customization'
);
$expect( 'network_locked' === MultisiteUI::field_provenance( 'icp_number' ), 'Locked key reports network_locked provenance' );
$expect( 'network_default' === MultisiteUI::field_provenance( 'footer_style' ), 'Unset subsite key reports network_default provenance' );
// Attempt tampered subsite save changing locked icp_number + unlocked footer_style.
SettingsStore::save_site(
	array(
		'icp_number'   => '沪ICP备99999999号-9',
		'footer_style' => 'badges',
	)
);
$eff_after = SettingsStore::effective();
$expect(
	'京ICP备20260100号-1' === $eff_after['icp_number']
	&& 'badges' === $eff_after['footer_style'],
	'Server-side tamper protection blocks subsite overwrite of locked icp_number while allowing unlocked footer_style'
);
$expect( 'site_override' === MultisiteUI::field_provenance( 'footer_style' ), 'Customized unlocked subsite key reports site_override provenance' );
// Direct update_option tamper attempt via pre_update_option_wpicp_settings filter.
update_option(
	SettingsStore::OPTION_SITE,
	array(
		'icp_number'   => '川ICP备88888888号-8',
		'footer_style' => 'minimal',
	)
);
$raw_site_2 = get_option( SettingsStore::OPTION_SITE, array() );
$expect(
	! isset( $raw_site_2['icp_number'] ) && 'minimal' === ( $raw_site_2['footer_style'] ?? '' ),
	'pre_update_option_wpicp_settings strips tampered locked key from raw subsite option payload'
);
// Render Subsite settings view: scope banner + provenance badges (全网锁定 / 继承全网 / 子站自定义) + disabled locked inputs.
$settings = AdminPage::get_settings_instance( false );
$shell    = AdminPage::shell_args( 'settings' );
$_GET     = array( 'section' => 'filing' );
ob_start();
require $plugin_root . '/templates/admin/settings.php';
$sub_filing_html = (string) ob_get_clean();
$expect(
	false !== strpos( $sub_filing_html, '全网锁定' )
	&& false !== strpos( $sub_filing_html, '继承全网' )
	&& false !== strpos( $sub_filing_html, 'disabled="disabled"' ),
	'Subsite filing settings renders 全网锁定 and 继承全网 provenance badges and disables locked inputs'
);
$_GET = array( 'section' => 'display' );
ob_start();
require $plugin_root . '/templates/admin/settings.php';
$sub_display_html = (string) ob_get_clean();
$expect( false !== strpos( $sub_display_html, '子站自定义' ), 'Subsite display settings renders 子站自定义 provenance badge' );
// Subsite menu visibility policy: hides for subsite admin, stays visible for Super Admin.
$GLOBALS['_test_is_net_admin']   = true;
$GLOBALS['_test_is_super_admin'] = true;
MultisiteStore::set_subsite_menu_hidden( true );
$expect( true === MultisiteStore::is_subsite_menu_hidden(), 'Network policy stores hide_subsite_menu=true' );
$GLOBALS['_test_is_net_admin']   = false;
$GLOBALS['_test_is_super_admin'] = false;
$expect( true === MultisiteStore::should_hide_subsite_menu(), 'should_hide_subsite_menu() returns true for ordinary subsite admin' );
\Wenpai_Admin_Menu::reset_for_tests();
AdminPage::register_site_menu();
$expect( false === \Wenpai_Admin_Menu::owns_page( 'wpicp' ), 'AdminPage::register_site_menu omits menu when hidden for subsite admin' );
$GLOBALS['_test_is_super_admin'] = true;
$expect( false === MultisiteStore::should_hide_subsite_menu(), 'should_hide_subsite_menu() stays false for Super Admin' );
AdminPage::register_site_menu();
$expect( ! false === \Wenpai_Admin_Menu::owns_page( 'wpicp' ), 'Super Admin retains subsite menu visibility even when hidden from subsite admins' );
MultisiteStore::set_subsite_menu_hidden( false );
restore_current_blog();
// wp_delete_site per-site cleanup hook removes blog 2 options without touching blog 1.
do_action( 'wp_delete_site', (object) array( 'blog_id' => 2 ) );
$expect(
	! isset( $GLOBALS['_test_blogs'][2][ SettingsStore::OPTION_SITE ] ),
	'wp_delete_site cleanup removes deleted subsite wpicp_settings option'
);
// 3. Demo-Data Fixture Pack (DEMO-STD-2026-21)
$GLOBALS['_test_is_multisite'] = false;
MultisiteStore::reset_for_tests();
delete_option( 'wpicp_audit_summary' );
SettingsStore::save_site(
	array(
		'icp_number'         => '浙ICP备20240555号-1',
		'company_legal_name' => '杭州原有客户站点主体',
		'footer_style'       => 'minimal',
	)
);
// Production environment guard blocks seed & reset without --allow-prod.
$GLOBALS['_test_env_type'] = 'production';
$prod_err                  = DemoFixtures::seed( 'demo', false );
$expect( is_wp_error( $prod_err ) && 'wpicp_demo_prod_blocked' === $prod_err->get_error_code(), 'DemoFixtures::seed refuses production without --allow-prod' );
$prod_rst_err = DemoFixtures::reset( false );
$expect( is_wp_error( $prod_rst_err ), 'DemoFixtures::reset refuses production without --allow-prod' );
$GLOBALS['_test_env_type'] = 'local';
$cli                       = new DemoCliCommand();
foreach ( array( 'empty', 'demo', 'error', 'multisite' ) as $st ) {
	$cli->seed( array(), array( 'state' => $st ) );
	$cur_status = DemoFixtures::status();
	$expect(
		true === $cur_status['active'] && $st === $cur_status['state'] && true === $cur_status['has_backup'],
		"DemoCliCommand seeds state={$st} while preserving single initial backup snapshot"
	);
}
$cli->status( array(), array( 'format' => 'json' ) );
$expect( false !== strpos( \WP_CLI::$last_line, '"state":"multisite"' ), 'DemoCliCommand::status outputs JSON status' );
$cli->reset( array(), array() );
$after_reset = DemoFixtures::status();
$restored    = get_option( SettingsStore::OPTION_SITE, array() );
$expect(
	false === $after_reset['active']
	&& false === $after_reset['has_backup']
	&& '浙ICP备20240555号-1' === ( $restored['icp_number'] ?? '' )
	&& '杭州原有客户站点主体' === ( $restored['company_legal_name'] ?? '' )
	&& false === get_option( 'wpicp_audit_summary', false ),
	'DemoCliCommand::reset restores exact pre-demo options and removes newly seeded keys'
);
$leaked_demo = array_filter(
	array_keys( $GLOBALS['_test_options'] ),
	static function ( string $k ): bool {
		return 0 === strpos( $k, '_wpicp_demo_' );
	}
);
$expect( array() === $leaked_demo, 'DemoFixtures::reset leaves zero _wpicp_demo_* keys behind' );
// 4. Uninstall Cleanup (Single-Site + Multisite) & Declarative Tushuo Recipe
$GLOBALS['_test_is_multisite'] = true;
update_site_option( SettingsStore::OPTION_NETWORK, array( 'clean_on_uninstall' => true ) );
update_site_option( MultisiteStore::STORE_OPTION, array( '_network_locked' => array( 'icp_number' ) ) );
update_site_option( 'wenpai_core_hide_subsite_menu_wpicp', true );
foreach ( array( 1, 2 ) as $bid ) {
	switch_to_blog( $bid );
	update_option( SettingsStore::OPTION_SITE, array( 'clean_on_uninstall' => true ) );
	update_option( MultisiteStore::STORE_OPTION, array( 'footer_style' => 'badges' ) );
	update_option( Telemetry::OPT_IN_OPTION, 1 );
	update_option( DemoFixtures::STATE_OPTION, array( 'state' => 'demo' ) );
	restore_current_blog();
}
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	define( 'WP_UNINSTALL_PLUGIN', true );
}
require $plugin_root . '/uninstall.php';
$expect(
	false === get_site_option( SettingsStore::OPTION_NETWORK, false )
	&& false === get_site_option( MultisiteStore::STORE_OPTION, false )
	&& false === get_site_option( 'wenpai_core_hide_subsite_menu_wpicp', false )
	&& ! isset( $GLOBALS['_test_blogs'][1][ SettingsStore::OPTION_SITE ] )
	&& ! isset( $GLOBALS['_test_blogs'][2][ SettingsStore::OPTION_SITE ] )
	&& ! isset( $GLOBALS['_test_blogs'][1][ Telemetry::OPT_IN_OPTION ] )
	&& ! isset( $GLOBALS['_test_blogs'][2][ DemoFixtures::STATE_OPTION ] ),
	'uninstall.php cleans network + per-site multisite store, telemetry opt-in, and demo keys'
);
$tushuo_path = $plugin_root . '/.tushuo/wpicp.json';
$expect( is_readable( $tushuo_path ), '.tushuo/wpicp.json exists' );
$recipe = json_decode( (string) file_get_contents( $tushuo_path ), true );
$expect(
	is_array( $recipe )
	&& 'wpicp' === ( $recipe['plugin'] ?? '' )
	&& 'tutorial' === ( $recipe['preset'] ?? '' )
	&& isset( $recipe['wpAdminPath'] )
	&& false === strpos( (string) $recipe['wpAdminPath'], 'http' )
	&& ! empty( $recipe['shots'] )
	&& is_array( $recipe['shots'] ),
	'.tushuo/wpicp.json parses cleanly with plugin=wpicp, preset=tutorial, portable wpAdminPath, and shots[]'
);
$has_masks = false;
foreach ( $recipe['shots'] as $shot ) {
	if ( ! empty( $shot['masks'] ) ) {
		$has_masks = true;
	}
	$expect(
		! empty( $shot['name'] )
		&& ! empty( $shot['title'] )
		&& ! empty( $shot['caption'] )
		&& ! empty( $shot['marks'] ),
		'Tushuo shot ' . ( $shot['name'] ?? '?' ) . ' defines name, title, caption, and marks'
	);
}
$expect( $has_masks, '.tushuo/wpicp.json includes blur masks for sensitive fields' );
$distignore = (string) file_get_contents( $plugin_root . '/.distignore' );
$expect(
	1 === preg_match( '/^\.tushuo\/?$/m', trim( $distignore ) ),
	'.distignore excludes .tushuo from release archives'
);
if ( $failed > 0 ) {
	fwrite( STDERR, "FAILED: {$failed} failed, {$passed} passed\n" );
	exit( 1 );
}
echo "PASS: unit-golden-template-v0162 ({$passed} assertions, 0 failed)\n";
