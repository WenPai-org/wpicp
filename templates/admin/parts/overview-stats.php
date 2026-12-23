<?php
/**
 * Admin Overview Tab partial: takeover notice, next-step card, and adaptive stat hub.
 *
 * @package WenPai\ICP
 */

use WenPai\ICP\Compliance\AccessMonitor;
use WenPai\ICP\Migration\LegacyMigrator;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( LegacyMigrator::consume_takeover_notice() ) {
	Wenpai_Admin_UI::notice(
		array(
			'level' => 'ok',
			'text'  => __( '已自动从旧版 WPICP License 无损迁移全部备案与证照配置并停用旧插件。', 'wpicp' ),
		)
	);
}

if ( $wpicp_audit['is_empty'] ) {
	Wenpai_Admin_UI::next(
		array(
			'icon'    => 'shield-check',
			'title'   => __( '尚未登记站点备案与主体资质', 'wpicp' ),
			'desc'    => __( '一处填写 ICP 备案号、公安联网备案号与主体全称，自动同步全站页脚与文派生态；证照、保活与巡检功能可在「设置 → 功能」按需开启。', 'wpicp' ),
			'actions' => array(
				array(
					'label'   => __( '填写备案信息', 'wpicp' ),
					'href'    => $wpicp_filing_url,
					'variant' => 'primary',
				),
				array(
					'label'   => __( '按需开启扩展功能', 'wpicp' ),
					'href'    => $wpicp_modules_url,
					'variant' => 'ghost',
				),
			),
		)
	);
} elseif ( $wpicp_probe_bad ) {
	Wenpai_Admin_UI::next(
		array(
			'state'   => 'bad',
			'icon'    => 'info',
			'title'   => __( '接入商保活子域名检测异常，存在取消接入风险', 'wpicp' ),
			'desc'    => isset( $wpicp_probe_snap['summary'] ) ? (string) $wpicp_probe_snap['summary'] : __( '请核查保活子域名 DNS 解析与页面可达性。', 'wpicp' ),
			'actions' => array(
				array(
					'label'   => __( '查看接入核查详情', 'wpicp' ),
					'href'    => $wpicp_access_url,
					'variant' => 'secondary',
				),
			),
		)
	);
} elseif ( 'bad' === $wpicp_audit['overall_state'] ) {
	Wenpai_Admin_UI::next(
		array(
			'state'   => 'bad',
			'icon'    => 'info',
			'title'   => __( '备案编号格式存在异常', 'wpicp' ),
			'desc'    => $wpicp_audit['summary'],
			'actions' => array(
				array(
					'label'   => __( '立即核对修正', 'wpicp' ),
					'href'    => $wpicp_filing_url,
					'variant' => 'secondary',
				),
			),
		)
	);
} elseif ( $wpicp_mod_adlaw && $wpicp_scan_hits > 0 ) {
	Wenpai_Admin_UI::next(
		array(
			'state'   => 'warn',
			'icon'    => 'search',
			'title'   => sprintf(
				/* translators: %d: hit count */
				__( '全站巡检发现 %d 处《广告法》风险表达', 'wpicp' ),
				$wpicp_scan_hits
			),
			'desc'    => __( '建议前往合规巡检页复核修订，或将专有名词加入豁免白名单。', 'wpicp' ),
			'actions' => array(
				array(
					'label'   => __( '查看巡检详情', 'wpicp' ),
					'href'    => $wpicp_adlaw_url,
					'variant' => 'secondary',
				),
			),
		)
	);
}

// Adaptive 4-slot stat_hub: only core & active-module metrics (never clutter with "未开启" placeholders).
$wpicp_active_style = in_array( (string) $wpicp_effective['footer_style'], array( 'minimal', 'standard', 'badges' ), true )
	? (string) $wpicp_effective['footer_style']
	: 'standard';

$wpicp_style_labels = array(
	'minimal'  => __( '极简单行', 'wpicp' ),
	'standard' => __( '标准双行', 'wpicp' ),
	'badges'   => __( '含信任徽章', 'wpicp' ),
);

$wpicp_stats = array(
	array(
		'label' => __( '已登记资质', 'wpicp' ),
		'value' => (string) $wpicp_audit['filled_count'],
		'unit'  => __( '项', 'wpicp' ),
	),
);

if ( $wpicp_mod_access ) {
	if ( ! empty( $wpicp_home_snap ) && isset( $wpicp_home_snap['passed'], $wpicp_home_snap['total'] ) ) {
		$wpicp_stats[] = array(
			'label' => __( '首页备案自检', 'wpicp' ),
			'value' => ! empty( $wpicp_home_snap['ok'] ) ? __( '通过', 'wpicp' ) : __( '待修', 'wpicp' ),
			'unit'  => (int) $wpicp_home_snap['passed'] . '/' . (int) $wpicp_home_snap['total'],
		);
	} else {
		$wpicp_stats[] = array(
			'label'      => __( '首页备案自检', 'wpicp' ),
			'empty'      => true,
			'empty_text' => __( '未检', 'wpicp' ),
		);
	}

	if ( ! $wpicp_keepalive_on ) {
		$wpicp_stats[] = array(
			'label'      => __( '接入商保活', 'wpicp' ),
			'empty'      => true,
			'empty_text' => __( '未开启', 'wpicp' ),
		);
	} elseif ( empty( $wpicp_probe_snap ) ) {
		$wpicp_stats[] = array(
			'label'      => __( '接入商保活', 'wpicp' ),
			'empty'      => true,
			'empty_text' => __( '待探测', 'wpicp' ),
		);
	} else {
		$wpicp_stats[] = array(
			'label' => __( '接入商保活', 'wpicp' ),
			'value' => ! empty( $wpicp_probe_snap['ok'] ) ? __( '正常', 'wpicp' ) : __( '异常', 'wpicp' ),
			'unit'  => ! empty( $wpicp_probe_snap['ok'] )
				? '200 OK'
				: ( isset( $wpicp_probe_snap['result_label'] ) ? (string) $wpicp_probe_snap['result_label'] : '' ),
		);
	}
} else {
	if ( $wpicp_audit['is_empty'] ) {
		$wpicp_stats[] = array(
			'label'      => __( '备案格式校验', 'wpicp' ),
			'empty'      => true,
			'empty_text' => __( '待填写', 'wpicp' ),
		);
	} else {
		$wpicp_stats[] = array(
			'label' => __( '备案格式校验', 'wpicp' ),
			'value' => 'bad' === $wpicp_audit['overall_state'] ? __( '有异常', 'wpicp' ) : __( '正常', 'wpicp' ),
			'unit'  => '' !== (string) $wpicp_effective['public_security_code'] ? __( 'ICP + 公安', 'wpicp' ) : __( '已登记 ICP', 'wpicp' ),
		);
	}
	$wpicp_stats[] = array(
		'label' => __( '前台输出通道', 'wpicp' ),
		'value' => ! empty( $wpicp_effective['auto_footer'] ) ? __( '自动注入', 'wpicp' ) : __( '手动调用', 'wpicp' ),
		'unit'  => $wpicp_style_labels[ $wpicp_active_style ],
	);
}

if ( $wpicp_mod_adlaw ) {
	$wpicp_stats[] = $wpicp_has_scan
		? array(
			'label' => __( '广告法风险', 'wpicp' ),
			'value' => (string) $wpicp_scan_hits,
			'unit'  => __( '处', 'wpicp' ),
		)
		: array(
			'label'      => __( '广告法风险', 'wpicp' ),
			'empty'      => true,
			'empty_text' => __( '未执行', 'wpicp' ),
		);
} elseif ( $wpicp_mod_badges ) {
	$wpicp_cert_count = is_array( $wpicp_effective['certificates'] ) ? count( $wpicp_effective['certificates'] ) : 0;
	$wpicp_stats[]    = array(
		'label' => __( '证照与徽章', 'wpicp' ),
		'value' => (string) ( $wpicp_audit['badge_count'] + $wpicp_cert_count ),
		'unit'  => __( '项', 'wpicp' ),
	);
} else {
	$wpicp_stats[] = $wpicp_core_synced
		? array(
			'label' => __( '核心双向同步', 'wpicp' ),
			'value' => __( '已同步', 'wpicp' ),
			'unit'  => 'WordPress',
		)
		: array(
			'label'      => __( '核心双向同步', 'wpicp' ),
			'empty'      => true,
			'empty_text' => __( '待同步', 'wpicp' ),
		);
}

Wenpai_Admin_UI::stat_hub(
	array(
		'drawer_id' => 'wpicp-suite-drawer',
		'stats'     => $wpicp_stats,
		'alert'     => array(
			'visible'      => ! $wpicp_audit['is_empty'] && ! $wpicp_core_synced,
			'text'         => __( 'WordPress 核心常规备案项尚未与本站配置同步', 'wpicp' ),
			'action_label' => __( '展开查看', 'wpicp' ),
		),
		'channels'  => $wpicp_channels,
	)
);
?>
