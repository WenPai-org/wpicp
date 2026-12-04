<?php
/**
 * Admin Settings Tab partial: optional feature module switches (`section=modules`).
 *
 * @package WenPai\ICP
 */

use WenPai\ICP\Admin\AdminPage;
use WenPai\ICP\Compliance\AccessMonitor;
use WenPai\ICP\Compliance\SiteHealthCheck;
use WenPai\ICP\Options\SettingsStore;
use WenPai\ICP\Rest\AuditController;

defined( 'ABSPATH' ) || exit;

	// Section: `modules` (Optional feature switches).
	$wpicp_mod_badges   = SettingsStore::module_enabled( 'module_badges', $wpicp_effective );
	$wpicp_mod_access   = SettingsStore::module_enabled( 'module_access', $wpicp_effective );
	$wpicp_mod_adlaw    = SettingsStore::module_enabled( 'module_adlaw', $wpicp_effective );
	$wpicp_audit_info   = SiteHealthCheck::audit( $wpicp_effective );
	$wpicp_access_snap  = AccessMonitor::last_status();
	$wpicp_probe_snap   = isset( $wpicp_access_snap['keepalive'] ) && is_array( $wpicp_access_snap['keepalive'] ) ? $wpicp_access_snap['keepalive'] : array();
	$wpicp_keepalive_on = $wpicp_mod_access && ! empty( $wpicp_effective['keepalive_enabled'] ) && '' !== trim( (string) $wpicp_effective['keepalive_url'] );
	$wpicp_probe_bad    = $wpicp_keepalive_on && ! empty( $wpicp_probe_snap ) && empty( $wpicp_probe_snap['ok'] );
	$wpicp_scan_meta    = get_option( AuditController::SUMMARY_OPTION, array() );
	$wpicp_scan_hits    = is_array( $wpicp_scan_meta ) && isset( $wpicp_scan_meta['total_hits'] ) ? (int) $wpicp_scan_meta['total_hits'] : 0;
	$wpicp_has_scan     = is_array( $wpicp_scan_meta ) && ! empty( $wpicp_scan_meta['last_scan_at'] );
	$wpicp_cert_count   = is_array( $wpicp_effective['certificates'] ) ? count( $wpicp_effective['certificates'] ) : 0;

	$wpicp_badges_url = AdminPage::shell_tab_url( $shell, 'badges', '#badges' );
	$wpicp_audit_url  = AdminPage::shell_tab_url( $shell, 'audit', '#audit' );
	$wpicp_is_proto   = false !== strpos( $wpicp_audit_url, '.html' );
	$wpicp_access_url = $wpicp_is_proto ? 'audit.html' : add_query_arg( 'section', 'access', $wpicp_audit_url );
	$wpicp_adlaw_url  = $wpicp_is_proto ? 'audit-adlaw.html' : add_query_arg( 'section', 'adlaw', $wpicp_audit_url );

	$wpicp_mod_switch = static function ( $mod_key, $checked, $title_label ) {
		$sw = Wenpai_Admin_Settings::switch_html(
			array(
				'id'      => 'wpicp-switch-' . str_replace( '_', '-', $mod_key ),
				'checked' => (bool) $checked,
			)
		);
		return '<span data-wpicp-module-toggle="' . esc_attr( $mod_key ) . '" data-wpicp-module-label="' . esc_attr( $title_label ) . '">' . $sw . '</span>';
	};

	Wenpai_Admin_UI::notice(
		array(
			'level' => 'info',
			'text'  => __( '按需开启扩展功能：关闭时隐藏对应顶栏入口，并停用后台定时探测与编辑器脚本；已填写的证照与规则数据不会丢失。', 'wpicp' ),
		)
	);

	Wenpai_Admin_UI::module_grid(
		array(
			'cols'  => 3,
			'items' => array(
				array(
					'title'          => __( '证照与徽章', 'wpicp' ),
					'desc'           => __( '官方预设信任徽标、自定义徽章、电子证照水印亮照与前台合集页。', 'wpicp' ),
					'icon'           => 'image',
					'tone'           => $wpicp_mod_badges ? 'accent' : 'mute',
					'control_html'   => $wpicp_mod_switch( 'module_badges', $wpicp_mod_badges, __( '证照与徽章', 'wpicp' ) ),
					'status'         => $wpicp_mod_badges
						? sprintf(
							/* translators: 1: badge count, 2: certificate count */
							__( '已开启 · %1$d 枚徽章 / %2$d 份证照', 'wpicp' ),
							$wpicp_audit_info['badge_count'],
							$wpicp_cert_count
						)
						: __( '未开启 · 顶栏隐藏「证照」', 'wpicp' ),
					'status_tone'    => $wpicp_mod_badges ? 'ok' : 'mute',
					'action_label'   => $wpicp_mod_badges ? __( '进入配置', 'wpicp' ) : '',
					'action_url'     => $wpicp_mod_badges ? $wpicp_badges_url : '',
					'action_variant' => 'ghost',
				),
				array(
					'title'          => __( '备案与接入保活', 'wpicp' ),
					'desc'           => __( '首页备案定时自检、接入商 DNS/IP 核查与子域名低频保活访问。', 'wpicp' ),
					'icon'           => 'shield-check',
					'tone'           => $wpicp_mod_access ? ( $wpicp_probe_bad ? 'bad' : 'accent' ) : 'mute',
					'control_html'   => $wpicp_mod_switch( 'module_access', $wpicp_mod_access, __( '备案与接入保活', 'wpicp' ) ),
					'status'         => $wpicp_mod_access
						? ( $wpicp_probe_bad ? __( '已开启 · 保活异常', 'wpicp' ) : ( $wpicp_keepalive_on ? __( '已开启 · 首页自检与保活', 'wpicp' ) : __( '已开启 · 首页定时自检', 'wpicp' ) ) )
						: __( '未开启 · 零后台定时探测', 'wpicp' ),
					'status_tone'    => $wpicp_mod_access ? ( $wpicp_probe_bad ? 'bad' : 'ok' ) : 'mute',
					'action_label'   => $wpicp_mod_access ? __( '进入配置', 'wpicp' ) : '',
					'action_url'     => $wpicp_mod_access ? $wpicp_access_url : '',
					'action_variant' => 'ghost',
				),
				array(
					'title'          => __( '广告法极限词巡检', 'wpicp' ),
					'desc'           => __( '离线极限词检查、编辑器发布前提示、全站扫描与无言远程词库同步。', 'wpicp' ),
					'icon'           => 'search',
					'tone'           => $wpicp_mod_adlaw ? ( $wpicp_scan_hits > 0 ? 'warn' : 'accent' ) : 'mute',
					'control_html'   => $wpicp_mod_switch( 'module_adlaw', $wpicp_mod_adlaw, __( '广告法极限词巡检', 'wpicp' ) ),
					'status'         => $wpicp_mod_adlaw
						? ( $wpicp_has_scan
							? sprintf(
								/* translators: %d: hit count */
								__( '已开启 · 发现 %d 处待复核', 'wpicp' ),
								$wpicp_scan_hits
							)
							: __( '已开启 · 编辑器与全站巡检', 'wpicp' ) )
						: __( '未开启 · 零编辑器负载', 'wpicp' ),
					'status_tone'    => $wpicp_mod_adlaw ? ( $wpicp_scan_hits > 0 ? 'warn' : 'ok' ) : 'mute',
					'action_label'   => $wpicp_mod_adlaw ? __( '进入配置', 'wpicp' ) : '',
					'action_url'     => $wpicp_mod_adlaw ? $wpicp_adlaw_url : '',
					'action_variant' => 'ghost',
				),
			),
		)
	);
