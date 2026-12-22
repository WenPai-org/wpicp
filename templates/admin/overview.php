<?php
/**
 * Admin Overview Tab (`tab=overview`).
 *
 * Pure status, compliance feed, quick navigation, and live footer preview,
 * optional feature switches live cleanly under `设置 → 功能`.
 *
 * @var Wenpai_Admin_Settings $settings
 * @var array<string, mixed>  $shell
 * @var array<string, string> $display
 * @package WenPai\ICP
 */

use WenPai\ICP\Admin\AdminPage;
use WenPai\ICP\Compliance\AccessMonitor;
use WenPai\ICP\Compliance\SiteHealthCheck;
use WenPai\ICP\Frontend\Renderer;
use WenPai\ICP\Migration\LegacyMigrator;
use WenPai\ICP\Options\SettingsStore;
use WenPai\ICP\Rest\AuditController;

defined( 'ABSPATH' ) || exit;

$wpicp_effective    = SettingsStore::effective();
$wpicp_mod_badges   = SettingsStore::module_enabled( 'module_badges', $wpicp_effective );
$wpicp_mod_access   = SettingsStore::module_enabled( 'module_access', $wpicp_effective );
$wpicp_mod_adlaw    = SettingsStore::module_enabled( 'module_adlaw', $wpicp_effective );
$wpicp_audit        = SiteHealthCheck::audit( $wpicp_effective );
$wpicp_access_snap  = AccessMonitor::last_status();
$wpicp_home_snap    = isset( $wpicp_access_snap['home'] ) && is_array( $wpicp_access_snap['home'] ) ? $wpicp_access_snap['home'] : array();
$wpicp_probe_snap   = isset( $wpicp_access_snap['keepalive'] ) && is_array( $wpicp_access_snap['keepalive'] ) ? $wpicp_access_snap['keepalive'] : array();
$wpicp_keepalive_on = $wpicp_mod_access && ! empty( $wpicp_effective['keepalive_enabled'] ) && '' !== trim( (string) $wpicp_effective['keepalive_url'] );
$wpicp_scan_meta    = get_option( AuditController::SUMMARY_OPTION, array() );
$wpicp_scan_hits    = is_array( $wpicp_scan_meta ) && isset( $wpicp_scan_meta['total_hits'] ) ? (int) $wpicp_scan_meta['total_hits'] : 0;
$wpicp_has_scan     = is_array( $wpicp_scan_meta ) && ! empty( $wpicp_scan_meta['last_scan_at'] );

$wpicp_filing_url  = AdminPage::settings_section_url( $shell, 'filing' );
$wpicp_display_url = AdminPage::settings_section_url( $shell, 'display' );
$wpicp_modules_url = AdminPage::settings_section_url( $shell, 'modules' );
$wpicp_badges_url  = AdminPage::shell_tab_url( $shell, 'badges', '#badges' );
$wpicp_audit_url   = AdminPage::shell_tab_url( $shell, 'audit', '#audit' );
$wpicp_tools_url   = AdminPage::shell_tab_url( $shell, 'tools', '#tools' );
$wpicp_help_url    = AdminPage::shell_tab_url( $shell, 'help', '#help' );
$wpicp_is_proto    = false !== strpos( $wpicp_filing_url, '.html' );
$wpicp_access_url  = $wpicp_is_proto ? 'audit.html' : add_query_arg( 'section', 'access', $wpicp_audit_url );
$wpicp_adlaw_url   = $wpicp_is_proto ? 'audit-adlaw.html' : add_query_arg( 'section', 'adlaw', $wpicp_audit_url );

$wpicp_channels = array();
foreach ( $wpicp_audit['suite'] as $wpicp_item ) {
	$wpicp_channels[] = array(
		'label' => $wpicp_item['label'],
		'value' => $wpicp_item['value'],
		'tone'  => 'ok' === $wpicp_item['state'] ? '' : 'warn',
	);
}

$wpicp_core_synced = isset( $wpicp_audit['suite'][0]['state'] ) && 'ok' === $wpicp_audit['suite'][0]['state'];
$wpicp_probe_bad   = $wpicp_keepalive_on && ! empty( $wpicp_probe_snap ) && empty( $wpicp_probe_snap['ok'] );

if ( $wpicp_audit['is_empty'] ) {
	$wpicp_lede = __( '尚未登记站点备案号，填写后将自动同步全站页脚并可在设置中按需开启扩展功能。', 'wpicp' );
} elseif ( $wpicp_probe_bad ) {
	$wpicp_lede = __( '检测到接入商保活子域名异常，请及时核查 DNS 与服务可达性避免触发取消接入。', 'wpicp' );
} elseif ( 'bad' === $wpicp_audit['overall_state'] ) {
	$wpicp_lede = __( '检测到备案号格式异常，请核对后重新保存。', 'wpicp' );
} elseif ( $wpicp_mod_adlaw && $wpicp_scan_hits > 0 ) {
	$wpicp_lede = sprintf(
		/* translators: %d: hit count */
		__( '备案公示正常，最近一次《广告法》巡检发现 %d 处待复核表达。', 'wpicp' ),
		$wpicp_scan_hits
	);
} else {
	$wpicp_lede = __( '备案公示已启用，单点数据已同步至 WordPress 核心与文派生态。', 'wpicp' );
}

$wpicp_head_actions  = '<div class="wenpai-head-actions">';
$wpicp_head_actions .= Wenpai_Admin_UI::button_html(
	array(
		'label'   => __( '编辑备案', 'wpicp' ),
		'href'    => $wpicp_filing_url,
		'variant' => $wpicp_audit['is_empty'] ? 'primary' : 'secondary',
	)
);
if ( $wpicp_mod_access ) {
	$wpicp_head_actions .= Wenpai_Admin_UI::button_html(
		array(
			'label'   => __( '接入体检', 'wpicp' ),
			'href'    => $wpicp_access_url,
			'variant' => $wpicp_audit['is_empty'] ? 'secondary' : 'primary',
		)
	);
} elseif ( $wpicp_mod_adlaw ) {
	$wpicp_head_actions .= Wenpai_Admin_UI::button_html(
		array(
			'label'   => __( '广告法巡检', 'wpicp' ),
			'href'    => $wpicp_adlaw_url,
			'variant' => $wpicp_audit['is_empty'] ? 'secondary' : 'primary',
		)
	);
} else {
	$wpicp_head_actions .= Wenpai_Admin_UI::button_html(
		array(
			'label'   => __( '调整展示', 'wpicp' ),
			'href'    => $wpicp_display_url,
			'variant' => $wpicp_audit['is_empty'] ? 'secondary' : 'primary',
		)
	);
}
$wpicp_head_actions .= '</div>';

Wenpai_Admin_Shell::open( $shell );
Wenpai_Admin_Shell::page_head(
	__( '概览', 'wpicp' ),
	$wpicp_lede,
	$wpicp_head_actions,
	Wenpai_Admin_UI::drawer_toggle_html(
		array(
			'target'     => 'wpicp-suite-drawer',
			'label'      => __( '生态协同', 'wpicp' ),
			'open_label' => __( '收起协同', 'wpicp' ),
		)
	)
);
?>
<div class="wenpai-stack">
<?php
require __DIR__ . '/parts/overview-stats.php';
require __DIR__ . '/parts/overview-cards.php';
require __DIR__ . '/parts/overview-preview.php';
?>
</div>
<?php
Wenpai_Admin_Shell::close( $shell );
