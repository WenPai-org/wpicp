<?php
/**
 * Admin Compliance Audit Tab (`tab=audit`, sections: `access` | `adlaw`).
 *
 * @var Wenpai_Admin_Settings $settings
 * @var array<string, mixed>  $shell
 * @var array<string, string> $display
 * @package WenPai\ICP
 */

use WenPai\ICP\Admin\AdminPage;
use WenPai\ICP\Compliance\AccessMonitor;
use WenPai\ICP\Compliance\AdLawScanner;
use WenPai\ICP\Compliance\WordYeahClient;
use WenPai\ICP\Options\SettingsStore;
use WenPai\ICP\Rest\AuditController;

defined( 'ABSPATH' ) || exit;

$wpicp_is_network     = function_exists( 'is_network_admin' ) && is_network_admin();
$wpicp_is_ms          = function_exists( 'is_multisite' ) && is_multisite();
$wpicp_subsite_locked = $wpicp_is_ms && ! $wpicp_is_network && ! SettingsStore::allows_subsite_override();
$wpicp_effective      = SettingsStore::effective();
$wpicp_base_url       = AdminPage::shell_tab_url( $shell, 'audit', '#audit' );
$wpicp_overview_url   = AdminPage::shell_tab_url( $shell, 'overview', '#overview' );
$wpicp_is_proto       = false !== strpos( $wpicp_base_url, '.html' );
$wpicp_mod_access     = SettingsStore::module_enabled( 'module_access', $wpicp_effective );
$wpicp_mod_adlaw      = SettingsStore::module_enabled( 'module_adlaw', $wpicp_effective );

$wpicp_sections = array();
if ( $wpicp_mod_access ) {
	$wpicp_sections['access'] = __( '备案与接入保活', 'wpicp' );
}
if ( $wpicp_mod_adlaw ) {
	$wpicp_sections['adlaw'] = __( '《广告法》极限词巡检', 'wpicp' );
}
$wpicp_default_sec = $wpicp_mod_access ? 'access' : 'adlaw';
$wpicp_section     = ! empty( $wpicp_sections ) ? Wenpai_Admin_UI::section( $wpicp_sections, $wpicp_default_sec ) : '';

$wpicp_scan_meta  = get_option( AuditController::SUMMARY_OPTION, array() );
$wpicp_has_scan   = is_array( $wpicp_scan_meta ) && ! empty( $wpicp_scan_meta['last_scan_at'] );
$wpicp_last_hits  = is_array( $wpicp_scan_meta ) && isset( $wpicp_scan_meta['total_hits'] ) ? (int) $wpicp_scan_meta['total_hits'] : 0;
$wpicp_scan_posts = is_array( $wpicp_scan_meta ) && isset( $wpicp_scan_meta['scanned_posts'] ) ? (int) $wpicp_scan_meta['scanned_posts'] : 0;
$wpicp_scan_at    = is_array( $wpicp_scan_meta ) && ! empty( $wpicp_scan_meta['last_scan_at'] )
	? ( function_exists( 'wp_date' ) ? wp_date( 'Y-m-d H:i', (int) $wpicp_scan_meta['last_scan_at'] ) : gmdate( 'Y-m-d H:i', (int) $wpicp_scan_meta['last_scan_at'] ) )
	: '';

$wpicp_form_action = $wpicp_is_network && function_exists( 'network_admin_url' )
	? network_admin_url( 'edit.php?action=wpicp_save_network' )
	: 'options.php';

$wpicp_head_action = '';
if ( ! $wpicp_is_network && '' !== $wpicp_section ) {
	if ( 'access' === $wpicp_section ) {
		$wpicp_head_action = Wenpai_Admin_UI::button_html(
			array(
				'label'   => __( '立即执行全部检测', 'wpicp' ),
				'type'    => 'button',
				'variant' => 'primary',
				'attrs'   => array( 'data-wpicp-run-access-check' => '1' ),
			)
		);
	} else {
		$wpicp_head_action = Wenpai_Admin_UI::button_html(
			array(
				'label'   => $wpicp_has_scan ? __( '重新扫描全站', 'wpicp' ) : __( '开始全站巡检', 'wpicp' ),
				'type'    => 'button',
				'variant' => 'primary',
				'attrs'   => array( 'data-wpicp-scan-start' => '1' ),
			)
		);
	}
}

Wenpai_Admin_Shell::open( $shell );
Wenpai_Admin_Shell::page_head(
	__( '合规巡检', 'wpicp' ),
	__( '由无言（WordYeah）提供合规规则与核查能力，经 api.wpcy.com 获取远程词库。', 'wpicp' ),
	$wpicp_head_action
);

echo $settings->notices_html( false ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by kit.

// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only network save confirmation flag.
if ( $wpicp_is_network && isset( $_GET['updated'] ) && 'true' === $_GET['updated'] ) {
	Wenpai_Admin_UI::notice(
		array(
			'level' => 'ok',
			'text'  => __( '多站点网络合规巡检配置已保存。', 'wpicp' ),
		)
	);
}

if ( empty( $wpicp_sections ) ) {
	$wpicp_gate_actions = array();
	if ( ! $wpicp_subsite_locked ) {
		$wpicp_gate_actions[] = array(
			'label'   => __( '开启备案与接入保活', 'wpicp' ),
			'type'    => 'button',
			'variant' => 'primary',
			'attrs'   => array( 'data-wpicp-module-enable' => 'module_access' ),
		);
		$wpicp_gate_actions[] = array(
			'label'   => __( '开启广告法极限词巡检', 'wpicp' ),
			'type'    => 'button',
			'variant' => 'secondary',
			'attrs'   => array( 'data-wpicp-module-enable' => 'module_adlaw' ),
		);
	}
	$wpicp_gate_actions[] = array(
		'label'   => __( '返回概览', 'wpicp' ),
		'href'    => $wpicp_overview_url,
		'variant' => 'ghost',
	);
	Wenpai_Admin_UI::next(
		array(
			'icon'    => 'search',
			'title'   => __( '合规巡检模块尚未开启', 'wpicp' ),
			'desc'    => __( '可按需单独开启「备案与接入保活」或「《广告法》极限词巡检」，未开启时不加载编辑器检测脚本且不运行后台定时探测。', 'wpicp' ),
			'actions' => $wpicp_gate_actions,
		)
	);
	Wenpai_Admin_Shell::close( $shell );
	return;
}

$wpicp_subnav_items = array();
foreach ( $wpicp_sections as $wpicp_sid => $wpicp_slabel ) {
	$wpicp_subnav_items[] = array(
		'id'      => $wpicp_sid,
		'label'   => $wpicp_slabel,
		'url'     => $wpicp_is_proto
			? ( 'access' === $wpicp_sid ? 'audit.html' : 'audit-adlaw.html?section=adlaw' )
			: add_query_arg( 'section', $wpicp_sid, remove_query_arg( 'section', $wpicp_base_url ) ),
		'current' => $wpicp_sid === $wpicp_section,
	);
}
?>
<div class="wenpai-stack"<?php echo 'adlaw' === $wpicp_section ? ' data-wpicp-scanner="1"' : ''; ?>>
<?php
if ( count( $wpicp_subnav_items ) > 1 ) {
	Wenpai_Admin_UI::subnav(
		array(
			'label' => __( '合规巡检模块', 'wpicp' ),
			'items' => $wpicp_subnav_items,
		)
	);
}

if ( 'access' === $wpicp_section ) :
	require __DIR__ . '/parts/audit-access.php';
else :
	require __DIR__ . '/parts/audit-adlaw.php';
endif;
?>
</div>
<?php
Wenpai_Admin_Shell::close( $shell );
