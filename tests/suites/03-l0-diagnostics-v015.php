<?php
/**
 * L0 suite contracts (`wenpai_site_diagnostics`, `wenpai_plugin_display`,
 * `wpcy_service_status`, `wenpai_admin_menu`) and kit v0.15.0 compatibility tests.
 *
 * @package WenPai\ICP\Tests
 */

// Reset any white-label filter registered by earlier suite files.
remove_all_filters( 'wenpai_plugin_display' );
remove_all_filters( 'wpmind_is_available' );
$GLOBALS['wp_version'] = '6.8.1';

// -----------------------------------------------------------------------------
// 13. L0 Contract: `wenpai_site_diagnostics` & `wenpai_admin_ui_site_diagnostics`
// -----------------------------------------------------------------------------
wpicp_assert( has_filter( 'wenpai_site_diagnostics' ), 'L0 registers wenpai_site_diagnostics filter' );
wpicp_assert( has_filter( 'wenpai_admin_ui_site_diagnostics' ), 'L0 registers wenpai_admin_ui_site_diagnostics alias' );

// 13a. Unconfigured defaults report warn status and zero secrets.
$GLOBALS['_test_options'][ \WenPai\ICP\Options\SettingsStore::OPTION_SITE ] = \WenPai\ICP\Options\SettingsStore::defaults();
$diag_unconf = apply_filters( 'wenpai_site_diagnostics', array() );
wpicp_assert(
	isset( $diag_unconf['wpicp'] )
	&& 'wpicp' === $diag_unconf['wpicp']['slug']
	&& '文派备案' === $diag_unconf['wpicp']['name']
	&& '文派备案' === $diag_unconf['wpicp']['label']
	&& 'WPICP' === $diag_unconf['wpicp']['plugin_name']
	&& WPICP_VERSION === $diag_unconf['wpicp']['version']
	&& 'warn' === $diag_unconf['wpicp']['status']
	&& '' !== $diag_unconf['wpicp']['summary']
	&& is_array( $diag_unconf['wpicp']['items'] )
	&& 5 === count( $diag_unconf['wpicp']['items'] ),
	'wenpai_site_diagnostics returns complete normalized wpicp entry on defaults'
);

$diag_alias = apply_filters( 'wenpai_admin_ui_site_diagnostics', array() );
wpicp_assert(
	isset( $diag_alias['wpicp'] ) && $diag_alias['wpicp'] === $diag_unconf['wpicp'],
	'wenpai_admin_ui_site_diagnostics matches wenpai_site_diagnostics output'
);

// 13b. Kit Wenpai_Admin_UI::site_diagnostics_collect() consumes WPICP entry cleanly.
$collected = Wenpai_Admin_UI::site_diagnostics_collect();
$found_wpicp = null;
foreach ( $collected as $row ) {
	if ( isset( $row['slug'] ) && 'wpicp' === $row['slug'] ) {
		$found_wpicp = $row;
		break;
	}
}
wpicp_assert(
	is_array( $found_wpicp )
	&& '文派备案' === $found_wpicp['label']
	&& 'WPICP' === $found_wpicp['plugin_name']
	&& WPICP_VERSION === $found_wpicp['version']
	&& '' !== $found_wpicp['summary'],
	'Wenpai_Admin_UI::site_diagnostics_collect() collects normalized wpicp entry'
);

// 13c. Configured state + WPMind linked + zero sensitive/secret/contact leakage.
$canary_email  = 'secret-ops-token@example.com';
$canary_phone  = '13900009999';
$canary_alert  = 'alert-private-mailbox@example.com';
$canary_url    = 'https://secret-keepalive.internal/tok_xyz123';
$canary_ip     = '10.99.88.77';

\WenPai\ICP\Options\SettingsStore::save_site(
	array(
		'icp_number'            => '粤ICP备2023091240号-1',
		'province_abbr'         => '粤',
		'public_security_code'  => '44010602000000',
		'company_legal_name'    => '文派示例科技有限公司',
		'auto_footer'           => true,
		'footer_style'          => 'badges',
		'module_badges'         => true,
		'module_adlaw'          => true,
		'ad_law_enabled'        => true,
		'ad_law_remote_sync'    => true,
		'ai_engine'             => 'wpmind',
		'report_email'          => $canary_email,
		'report_phone'          => $canary_phone,
		'alert_email'           => $canary_alert,
		'keepalive_url'         => $canary_url,
		'expected_provider_ips' => $canary_ip,
	)
);

add_filter(
	'wpmind_is_available',
	static function () {
		return true;
	}
);

$diag_conf = apply_filters( 'wenpai_site_diagnostics', array() );
$entry     = $diag_conf['wpicp'];
$card      = \WenPai\ICP\Plugin::diagnostics_card();
$blob      = wp_json_encode( array( 'diag' => $entry, 'card' => $card ) );

wpicp_assert(
	'ok' === $entry['status']
	&& false !== strpos( $entry['items'][0]['value'], 'ICP + 公安备案' )
	&& false !== strpos( $entry['items'][1]['value'], '页脚自动注入' )
	&& false !== strpos( $entry['items'][1]['value'], '证照徽章已开启' )
	&& false !== strpos( $entry['items'][2]['value'], '已开启' )
	&& '已联动文派心思' === $entry['items'][3]['value']
	&& false !== strpos( $entry['items'][4]['value'], 'WP 6.8.1 / PHP ' . PHP_VERSION )
	&& false !== strpos( $entry['summary'], '已联动文派心思' ),
	'wenpai_site_diagnostics accurately reports configured filing, display/badge mode, ad-law, WPMind AI linkage, and WP/PHP version'
);

wpicp_assert(
	false === strpos( (string) $blob, $canary_email )
	&& false === strpos( (string) $blob, $canary_phone )
	&& false === strpos( (string) $blob, $canary_alert )
	&& false === strpos( (string) $blob, $canary_url )
	&& false === strpos( (string) $blob, $canary_ip ),
	'wenpai_site_diagnostics and diagnostics_card emit zero secrets, tokens, emails, phone numbers, or internal IPs'
);

remove_all_filters( 'wpmind_is_available' );

// 13d. Invalid filing format reports status=bad.
\WenPai\ICP\Options\SettingsStore::save_site( array( 'icp_number' => 'INVALID-123' ) );
$diag_bad = apply_filters( 'wenpai_site_diagnostics', array() );
wpicp_assert(
	'bad' === $diag_bad['wpicp']['status'] && '格式待核对' === $diag_bad['wpicp']['items'][0]['value'],
	'wenpai_site_diagnostics reports status=bad when ICP format is invalid'
);

// Restore valid filing for subsequent checks.
\WenPai\ICP\Options\SettingsStore::save_site( array( 'icp_number' => '粤ICP备2023091240号-1' ) );

// -----------------------------------------------------------------------------
// 14. L0 Contract: `wpcy_service_status` canonical key `'wpicp'` & `'compliance'`
// -----------------------------------------------------------------------------
$svc = apply_filters( 'wpcy_service_status', array(), array() );
wpicp_assert(
	isset( $svc['wpicp'], $svc['compliance'] )
	&& $svc['wpicp'] === $svc['compliance']
	&& 'ok' === $svc['wpicp']['state']
	&& '已公示' === $svc['wpicp']['pill']
	&& false !== strpos( $svc['wpicp']['summary'], '粤ICP备2023091240号-1' )
	&& '' !== $svc['wpicp']['action_url'],
	'wpcy_service_status populates canonical wpicp key alongside compliance alias'
);

// -----------------------------------------------------------------------------
// 15. L0 White-Label `wenpai_plugin_display` & Help Tab `affiliated_plugins`
// -----------------------------------------------------------------------------
$default_meta = \WenPai\ICP\Admin\AdminPage::display_meta();
wpicp_assert(
	'文派备案' === $default_meta['brand']
	&& false === $default_meta['whitelabel']
	&& false === $default_meta['hide_links']
	&& 'https://wpcy.com/document' === $default_meta['docs_url'],
	'Default display_meta keeps standard WenPai branding and links'
);

// Render Help tab in normal mode: verify affiliated_plugins limited strictly to wp-china-yes, wpmind, bisheng.
$settings = \WenPai\ICP\Admin\AdminPage::get_settings_instance( false );
$display  = \WenPai\ICP\Admin\AdminPage::display_meta();
$shell    = \WenPai\ICP\Admin\AdminPage::shell_args( 'help' );
ob_start();
require $plugin_root . '/templates/admin/help.php';
$help_normal_html = (string) ob_get_clean();

wpicp_assert(
	array() === $shell['links']
	&& '使用文档' === $shell['doc_label']
	&& false !== strpos( $help_normal_html, 'wenpai-help-page' )
	&& false !== strpos( $help_normal_html, 'wenpai-quick-bar' )
	&& false === strpos( $help_normal_html, 'is-numbered' )
	&& false === strpos( $help_normal_html, '在线文档中心' )
	&& false === strpos( $help_normal_html, '产品主页' )
	&& false !== strpos( $help_normal_html, '文派联属插件' )
	&& false !== strpos( $help_normal_html, '文派叶子' )
	&& false !== strpos( $help_normal_html, '文派心思' )
	&& false !== strpos( $help_normal_html, '笔笙编辑器' )
	&& false === strpos( $help_normal_html, '浏览更多文派联属插件' )
	&& false === strpos( $help_normal_html, '生态伙伴插件' )
	&& false === strpos( $help_normal_html, '文派别名' )
	&& false !== strpos( $help_normal_html, '文派字库' )
	&& false === strpos( $help_normal_html, '文派日历' )
	&& false !== strpos( $help_normal_html, '环境与支持信息' )
	&& false !== strpos( $help_normal_html, 'wpcy.com' ),
	'Help tab uses unified Wenpai_Admin_UI::help_page() (quick_bar, dotless FAQs, D-54 diagnostics, zero duplicate links), D-53 clean footer, and affiliated_plugins limited to Tier 1 wp-china-yes, wpmind, bisheng, wpfonts'
);

// Apply white-label override with whitelabel=true (no custom URL overrides).
add_filter(
	'wenpai_plugin_display',
	static function ( $meta, $slug ) {
		if ( 'wpicp' !== $slug ) {
			return $meta;
		}
		$meta['brand']      = '企业合规中心';
		$meta['whitelabel'] = true;
		return $meta;
	},
	10,
	2
);

$wl_display = \WenPai\ICP\Admin\AdminPage::display_meta();
$wl_shell   = \WenPai\ICP\Admin\AdminPage::shell_args( 'help' );
$wl_diag    = apply_filters( 'wenpai_site_diagnostics', array() );
$wl_cap     = \WenPai\ICP\Compliance\WpmindReviewer::capability_args();

wpicp_assert(
	'企业合规中心' === $wl_display['brand']
	&& true === $wl_display['whitelabel']
	&& true === $wl_display['hide_links']
	&& '' === $wl_display['docs_url']
	&& '' === $wl_display['help_url']
	&& '' === $wl_display['feedback_url']
	&& '企业合规中心' === \WenPai\ICP\Admin\AdminPage::footer_plugin_name( $wl_display )
	&& true === $wl_shell['whitelabel']
	&& '' === $wl_shell['doc_url']
	&& '' === $wl_shell['feedback_url']
	&& array() === $wl_shell['links']
	&& '企业合规中心' === $wl_diag['wpicp']['name']
	&& '企业合规中心' === $wl_diag['wpicp']['label']
	&& '企业合规中心' === $wl_diag['wpicp']['plugin_name']
	&& '' === $wl_cap['learn_url'],
	'White-label wenpai_plugin_display propagates to display_meta, shell_args, diagnostics, and hides official wpcy.com links'
);

$display = $wl_display;
$shell   = $wl_shell;
ob_start();
require $plugin_root . '/templates/admin/help.php';
$help_wl_html = (string) ob_get_clean();

wpicp_assert(
	false === strpos( $help_wl_html, 'https://wpcy.com/' )
	&& false === strpos( $help_wl_html, '文派联属插件' ),
	'Help tab hides official wpcy.com links and uninstalled affiliated plugins under white-label mode'
);

// White-label custom docs_url override is preserved.
add_filter(
	'wenpai_plugin_display',
	static function ( $meta, $slug ) {
		if ( 'wpicp' === $slug ) {
			$meta['docs_url'] = 'https://partner.example.com/docs';
		}
		return $meta;
	},
	20,
	2
);
$wl_custom_meta = \WenPai\ICP\Admin\AdminPage::display_meta();
wpicp_assert(
	'https://partner.example.com/docs' === $wl_custom_meta['docs_url'],
	'White-label preserves explicitly overridden custom docs_url'
);

remove_all_filters( 'wenpai_plugin_display' );

// -----------------------------------------------------------------------------
// 16. Asset Enqueue Scoping Under WPCY Unified Parent Menu
// -----------------------------------------------------------------------------
Wenpai_Admin_Menu::reset_for_tests();
add_filter(
	'wenpai_admin_ui_suite_parent_slug',
	static function () {
		return 'wpcy';
	}
);
Wenpai_Admin_Menu::register(
	array(
		'slug'      => 'wpcy',
		'label'     => '文派',
		'top_level' => true,
		'render'    => '__return_null',
	)
);
\WenPai\ICP\Admin\AdminPage::register_site_menu();

wpicp_assert(
	Wenpai_Admin_Menu::is_top_level( 'wpicp' )
	&& false !== strpos( Wenpai_Admin_Menu::url( 'wpicp' ), 'admin.php?page=wpicp' ),
	'WPICP registers cleanly under WPCY suite parent menu and resolves admin.php?page=wpicp'
);

// Sibling WPCY page must NOT load WPICP CSS/JS.
$GLOBALS['_test_enqueued_styles']  = array();
$GLOBALS['_test_enqueued_scripts'] = array();
$_GET['page']                      = 'wpcy';
\WenPai\ICP\Admin\AdminPage::enqueue_assets( 'toplevel_page_wpcy' );
wpicp_assert(
	! in_array( 'wpicp-admin', $GLOBALS['_test_enqueued_styles'], true )
	&& ! in_array( 'wpicp-admin', $GLOBALS['_test_enqueued_scripts'], true ),
	'enqueue_assets does not leak WPICP CSS/JS onto sibling WPCY admin screen'
);

// WPICP page under WPCY parent menu MUST load WPICP CSS/JS.
$GLOBALS['_test_enqueued_styles']  = array();
$GLOBALS['_test_enqueued_scripts'] = array();
$_GET['page']                      = 'wpicp';
\WenPai\ICP\Admin\AdminPage::enqueue_assets( 'wpcy_page_wpicp' );
wpicp_assert(
	in_array( 'wpicp-frontend', $GLOBALS['_test_enqueued_styles'], true )
	&& in_array( 'wpicp-admin', $GLOBALS['_test_enqueued_styles'], true )
	&& in_array( 'wpicp-admin', $GLOBALS['_test_enqueued_scripts'], true ),
	'enqueue_assets loads WPICP styles and scripts when grouped under WPCY parent menu'
);

// Hook-suffix fallback works even when $_GET['page'] is absent.
$GLOBALS['_test_enqueued_styles']  = array();
$GLOBALS['_test_enqueued_scripts'] = array();
unset( $_GET['page'] );
\WenPai\ICP\Admin\AdminPage::enqueue_assets( 'wpcy_page_wpicp' );
wpicp_assert(
	in_array( 'wpicp-admin', $GLOBALS['_test_enqueued_styles'], true )
	&& in_array( 'wpicp-admin', $GLOBALS['_test_enqueued_scripts'], true ),
	'enqueue_assets recognizes WPCY parent hook suffix fallback'
);

remove_all_filters( 'wenpai_admin_ui_suite_parent_slug' );
Wenpai_Admin_Menu::reset_for_tests();
