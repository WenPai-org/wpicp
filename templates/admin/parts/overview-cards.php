<?php
/**
 * Admin Overview Tab partial: equal-height compliance feed and quick-shortcuts split cards.
 *
 * @package WenPai\ICP
 */

use WenPai\ICP\Compliance\AccessMonitor;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wenpai-split wenpai-split--equal">
<?php
// Left equal-height card: Homepage filing & provider compliance feed.
Wenpai_Admin_UI::card_open(
	array(
		'title' => __( '站点备案与合规体检', 'wpicp' ),
		'tile'  => false,
		'class' => 'wenpai-card--equal',
	)
);
echo '<div class="wenpai-card__body">';

$wpicp_feed_items = array();
$wpicp_check_urls = array(
	'icp'         => $wpicp_filing_url,
	'mps'         => $wpicp_filing_url,
	'company'     => $wpicp_filing_url,
	'policy'      => $wpicp_filing_url,
	'output'      => $wpicp_display_url,
	'cert_expiry' => $wpicp_is_proto ? 'badges-certificates.html' : add_query_arg( 'section', 'certificates', $wpicp_badges_url ),
);

foreach ( $wpicp_audit['checks'] as $wpicp_check ) {
	$wpicp_state = (string) $wpicp_check['state'];
	$wpicp_cid   = (string) $wpicp_check['id'];
	$wpicp_entry = array(
		'tag'   => 'ok' === $wpicp_state
			? __( '正常', 'wpicp' )
			: ( 'bad' === $wpicp_state ? __( '异常', 'wpicp' ) : __( '待补', 'wpicp' ) ),
		'tone'  => 'ok' === $wpicp_state ? 'ok' : ( 'bad' === $wpicp_state ? 'bad' : 'warn' ),
		'title' => $wpicp_check['label'],
	);
	if ( 'ok' === $wpicp_state ) {
		$wpicp_entry['when'] = $wpicp_check['value'];
	} else {
		$wpicp_entry['note']         = $wpicp_check['detail'];
		$wpicp_entry['action_label'] = 'bad' === $wpicp_state ? __( '修正', 'wpicp' ) : __( '完善', 'wpicp' );
		$wpicp_entry['action_url']   = isset( $wpicp_check_urls[ $wpicp_cid ] ) ? $wpicp_check_urls[ $wpicp_cid ] : $wpicp_filing_url;
	}
	$wpicp_feed_items[] = $wpicp_entry;
}

if ( $wpicp_keepalive_on ) {
	if ( ! empty( $wpicp_probe_snap ) ) {
		$wpicp_ok           = ! empty( $wpicp_probe_snap['ok'] );
		$wpicp_feed_items[] = array(
			'tag'          => $wpicp_ok ? __( '正常', 'wpicp' ) : __( '异常', 'wpicp' ),
			'tone'         => $wpicp_ok ? 'ok' : 'bad',
			'title'        => sprintf(
				/* translators: %s: cloud provider label */
				__( '接入商保活（%s）', 'wpicp' ),
				AccessMonitor::provider_label( (string) $wpicp_effective['access_provider'] )
			),
			'when'         => $wpicp_ok ? (string) $wpicp_probe_snap['primary_ip'] : '',
			'note'         => $wpicp_ok ? '' : (string) $wpicp_probe_snap['summary'],
			'action_label' => $wpicp_ok ? '' : __( '处理', 'wpicp' ),
			'action_url'   => $wpicp_ok ? '' : $wpicp_access_url,
		);
	} else {
		$wpicp_feed_items[] = array(
			'tag'          => __( '待检', 'wpicp' ),
			'tone'         => 'warn',
			'title'        => __( '接入商子域名保活探测', 'wpicp' ),
			'note'         => __( '已配置保活地址，尚未执行首次探测。', 'wpicp' ),
			'action_label' => __( '检测', 'wpicp' ),
			'action_url'   => $wpicp_access_url,
		);
	}
}

Wenpai_Admin_UI::tag_feed( array( 'items' => array_slice( $wpicp_feed_items, 0, 6 ) ) );

echo '</div>';
Wenpai_Admin_UI::card_foot(
	array(
		'start'   => true,
		'meta'    => ( $wpicp_mod_access && ! empty( $wpicp_access_snap['checked_at'] ) )
			? sprintf(
				/* translators: %s: timestamp */
				__( '上次首页/接入检测：%s', 'wpicp' ),
				(string) $wpicp_access_snap['checked_at']
			)
			: $wpicp_audit['summary'],
		'actions' => array(
			array(
				'label'   => $wpicp_mod_access ? __( '进入接入保活', 'wpicp' ) : __( '管理扩展功能', 'wpicp' ),
				'href'    => $wpicp_mod_access ? $wpicp_access_url : $wpicp_modules_url,
				'variant' => 'ghost',
				'size'    => 'sm',
			),
		),
	)
);
Wenpai_Admin_UI::card_close();

// Right equal-height card: Quick navigation grid & copyable shortcodes switcher.
$wpicp_right_tabs = Wenpai_Admin_UI::view_tabs_html(
	array(
		'group'      => 'wpicp-quick-box',
		'aria_label' => __( '切换快捷入口与短代码', 'wpicp' ),
		'items'      => array(
			array(
				'id'         => 'shortcuts',
				'label'      => __( '快捷入口', 'wpicp' ),
				'active'     => true,
				'card_title' => __( '快捷入口', 'wpicp' ),
			),
			array(
				'id'         => 'shortcodes',
				'label'      => __( '调用代码', 'wpicp' ),
				'card_title' => __( '短代码调用', 'wpicp' ),
			),
		),
	)
);

Wenpai_Admin_UI::card_open(
	array(
		'title'             => __( '快捷入口', 'wpicp' ),
		'tile'              => false,
		'class'             => 'wenpai-card--equal',
		'head_control_html' => $wpicp_right_tabs,
	)
);
echo '<div class="wenpai-card__body">';

$wpicp_shortcut_items = array(
	array(
		'icon'  => 'shield-check',
		'label' => __( '备案资质', 'wpicp' ),
		'href'  => $wpicp_filing_url,
		'state' => ( 'bad' === $wpicp_audit['overall_state'] || $wpicp_audit['is_empty'] ) ? 'warn' : 'ok',
	),
	array(
		'icon'  => 'equalizer',
		'label' => __( '前台展示', 'wpicp' ),
		'href'  => $wpicp_display_url,
	),
);
if ( $wpicp_mod_badges ) {
	$wpicp_shortcut_items[] = array(
		'icon'  => 'image',
		'label' => __( '证照徽章', 'wpicp' ),
		'href'  => $wpicp_badges_url,
		'badge' => $wpicp_audit['badge_count'] > 0 ? (string) $wpicp_audit['badge_count'] : '',
	);
}
if ( $wpicp_mod_access || $wpicp_mod_adlaw ) {
	$wpicp_shortcut_items[] = array(
		'icon'  => 'search',
		'label' => __( '合规巡检', 'wpicp' ),
		'href'  => $wpicp_mod_access ? $wpicp_access_url : $wpicp_adlaw_url,
		'state' => ( ( $wpicp_mod_adlaw && $wpicp_scan_hits > 0 ) || $wpicp_probe_bad ) ? 'warn' : ( $wpicp_mod_adlaw && $wpicp_has_scan ? 'ok' : '' ),
	);
}
if ( count( $wpicp_shortcut_items ) < 4 ) {
	$wpicp_shortcut_items[] = array(
		'icon'  => 'plug',
		'label' => __( '功能开关', 'wpicp' ),
		'href'  => $wpicp_modules_url,
	);
}
if ( count( $wpicp_shortcut_items ) < 4 ) {
	$wpicp_shortcut_items[] = array(
		'icon'  => 'tools',
		'label' => __( '工具维护', 'wpicp' ),
		'href'  => $wpicp_tools_url,
	);
}

$wpicp_shortcuts_html = Wenpai_Admin_UI::icon_grid_html(
	array(
		'columns' => 2,
		'items'   => $wpicp_shortcut_items,
	)
);

$wpicp_third_code_label = $wpicp_mod_badges ? __( '信任徽章与电子证照画廊', 'wpicp' ) : __( '仅输出公安联网备案号', 'wpicp' );
$wpicp_third_code_val   = $wpicp_mod_badges ? '[wpicp_certificates]' : '[wpicp field="mps"]';
$wpicp_shortcodes_html  = '<div class="wpicp-preview__code">'
	. '<div class="wpicp-preview__code-item"><span class="meta">' . esc_html__( '完整页脚合规栏', 'wpicp' ) . '</span>'
	. Wenpai_Admin_UI::code_inline_html(
		array(
			'code'   => '[wpicp]',
			'copy'   => true,
			'button' => array( 'label' => __( '复制', 'wpicp' ) ),
		)
	)
	. '</div>'
	. '<div class="wpicp-preview__code-item"><span class="meta">' . esc_html__( '仅输出 ICP 备案号', 'wpicp' ) . '</span>'
	. Wenpai_Admin_UI::code_inline_html(
		array(
			'code'   => '[wpicp field="icp"]',
			'copy'   => true,
			'button' => array( 'label' => __( '复制', 'wpicp' ) ),
		)
	)
	. '</div>'
	. '<div class="wpicp-preview__code-item"><span class="meta">' . esc_html( $wpicp_third_code_label ) . '</span>'
	. Wenpai_Admin_UI::code_inline_html(
		array(
			'code'   => $wpicp_third_code_val,
			'copy'   => true,
			'button' => array( 'label' => __( '复制', 'wpicp' ) ),
		)
	)
	. '</div>'
	. '</div>';

Wenpai_Admin_UI::view_panes(
	array(
		'group' => 'wpicp-quick-box',
		'panes' => array(
			array(
				'id'     => 'shortcuts',
				'active' => true,
				'html'   => $wpicp_shortcuts_html,
			),
			array(
				'id'   => 'shortcodes',
				'html' => $wpicp_shortcodes_html,
			),
		),
	)
);

echo '</div>';
Wenpai_Admin_UI::card_foot(
	array(
		'start'   => true,
		'meta'    => __( '支持区块编辑器与经典短代码调用', 'wpicp' ),
		'actions' => array(
			array(
				'label'   => __( '帮助文档', 'wpicp' ),
				'href'    => $wpicp_help_url,
				'variant' => 'ghost',
				'size'    => 'sm',
			),
		),
	)
);
Wenpai_Admin_UI::card_close();
?>
</div>
