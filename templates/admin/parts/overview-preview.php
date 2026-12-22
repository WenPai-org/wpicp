<?php
/**
 * Admin Overview Tab partial: live frontend compliance bar preview card.
 *
 * @package WenPai\ICP
 */

use WenPai\ICP\Frontend\Renderer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Row 3: Live Frontend Compliance Bar Preview (matches saved footer_style).
$wpicp_view_tabs = Wenpai_Admin_UI::view_tabs_html(
	array(
		'group'      => 'wpicp-bar-preview',
		'aria_label' => __( '切换页脚合规栏预览版式', 'wpicp' ),
		'items'      => array(
			array(
				'id'     => 'minimal',
				'label'  => $wpicp_style_labels['minimal'],
				'active' => 'minimal' === $wpicp_active_style,
			),
			array(
				'id'     => 'standard',
				'label'  => $wpicp_style_labels['standard'],
				'active' => 'standard' === $wpicp_active_style,
			),
			array(
				'id'     => 'badges',
				'label'  => $wpicp_style_labels['badges'],
				'active' => 'badges' === $wpicp_active_style,
			),
		),
	)
);

Wenpai_Admin_UI::card_open(
	array(
		'title'             => __( '前台合规栏实时预览', 'wpicp' ),
		'tile'              => false,
		'head_control_html' => $wpicp_view_tabs,
	)
);

$wpicp_panes = array();
foreach ( array( 'minimal', 'standard', 'badges' ) as $wpicp_preset_key ) {
	$wpicp_bar_markup = Renderer::render_compliance_bar(
		array(
			'preset'        => $wpicp_preset_key,
			'align'         => (string) $wpicp_effective['footer_align'],
			'separator'     => (string) $wpicp_effective['footer_separator'],
			'demo_fallback' => true,
			'skip_enqueue'  => true,
		),
		$wpicp_effective
	);
	$wpicp_note       = $wpicp_audit['is_empty']
		? '<p class="meta">' . esc_html__( '当前展示示例效果，填写备案信息后将自动替换为本站真实数据。', 'wpicp' ) . '</p>'
		: '';
	$wpicp_panes[]    = array(
		'id'     => $wpicp_preset_key,
		'active' => $wpicp_preset_key === $wpicp_active_style,
		'html'   => '<div class="wpicp-preview"><div class="wpicp-preview__stage">' . $wpicp_bar_markup . '</div>' . $wpicp_note . '</div>',
	);
}

Wenpai_Admin_UI::view_panes(
	array(
		'group' => 'wpicp-bar-preview',
		'panes' => $wpicp_panes,
	)
);

$wpicp_preview_meta = sprintf(
	/* translators: 1: style label, 2: auto output status */
	__( '默认版式：%1$s · %2$s', 'wpicp' ),
	$wpicp_style_labels[ $wpicp_active_style ],
	! empty( $wpicp_effective['auto_footer'] ) ? __( '页脚自动输出已开启', 'wpicp' ) : __( '手动区块或短代码输出', 'wpicp' )
);

Wenpai_Admin_UI::card_foot(
	array(
		'start'   => true,
		'meta'    => $wpicp_preview_meta,
		'actions' => array(
			array(
				'label'   => __( '调整展示版式', 'wpicp' ),
				'href'    => $wpicp_display_url,
				'variant' => 'ghost',
				'size'    => 'sm',
			),
		),
	)
);
Wenpai_Admin_UI::card_close();
?>
