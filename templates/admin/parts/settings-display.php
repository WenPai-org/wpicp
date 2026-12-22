<?php
/**
 * Admin Settings Tab partial: frontend display and footer preview (`section=display`).
 *
 * @package WenPai\ICP
 */

use WenPai\ICP\Admin\MultisiteUI;
use WenPai\ICP\Frontend\Renderer;
use WenPai\ICP\Options\MultisiteStore;

defined( 'ABSPATH' ) || exit;
?>
	<?php
	$wpicp_active_style = in_array( (string) $wpicp_effective['footer_style'], array( 'minimal', 'standard', 'badges' ), true )
		? (string) $wpicp_effective['footer_style']
		: 'standard';
	?>
	<form class="wenpai-stack" method="post" action="<?php echo esc_url( $wpicp_form_action ); ?>">
	<?php
	if ( function_exists( 'settings_fields' ) ) {
		settings_fields( $settings->group() );
	}
	echo $settings->tab_input_html( 'display' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by kit.
	?>
	<input type="hidden" name="_wpicp_section" value="display">
	<input type="hidden" name="_wpicp_mode" value="<?php echo esc_attr( $wpicp_mode ); ?>">
	<?php if ( $wpicp_is_network ) : ?>
		<input type="hidden" name="_wenpai_lock_scope" value="display">
	<?php endif; ?>

	<?php
	$wpicp_stage_controls = '<div class="wenpai-head-actions">'
		. Wenpai_Admin_UI::button_html(
			array(
				'label'   => __( '浅色页脚', 'wpicp' ),
				'type'    => 'button',
				'variant' => 'secondary',
				'size'    => 'sm',
				'attrs'   => array(
					'data-wpicp-stage-bg' => 'light',
					'aria-pressed'        => 'true',
				),
			)
		)
		. Wenpai_Admin_UI::button_html(
			array(
				'label'   => __( '深色页脚', 'wpicp' ),
				'type'    => 'button',
				'variant' => 'ghost',
				'size'    => 'sm',
				'attrs'   => array(
					'data-wpicp-stage-bg' => 'dark',
					'aria-pressed'        => 'false',
				),
			)
		)
		. '</div>';

	Wenpai_Admin_UI::card_open(
		array(
			'title'             => __( '页脚合规栏实时预览', 'wpicp' ),
			'sub'               => __( '修改下方版式、对齐或分隔符将实时反馈到预览区；可切换深浅底检验主题对比度。', 'wpicp' ),
			'tile'              => false,
			'head_control_html' => $wpicp_stage_controls,
		)
	);
	?>
	<div class="wpicp-preview">
		<div class="wpicp-preview__stage" data-wpicp-preview-stage>
			<?php foreach ( array( 'minimal', 'standard', 'badges' ) as $wpicp_variant ) : ?>
				<?php
				$wpicp_v_html = Renderer::render_compliance_bar(
					array(
						'preset'        => $wpicp_variant,
						'align'         => (string) $wpicp_effective['footer_align'],
						'separator'     => (string) $wpicp_effective['footer_separator'],
						'demo_fallback' => true,
						'skip_enqueue'  => true,
					),
					$wpicp_effective
				);
				?>
				<div data-wpicp-bar-variant="<?php echo esc_attr( $wpicp_variant ); ?>"<?php echo $wpicp_variant === $wpicp_active_style ? '' : ' hidden'; ?>>
					<?php echo $wpicp_v_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside Renderer::render_compliance_bar. ?>
				</div>
			<?php endforeach; ?>
		</div>
	</div>
	<?php
	Wenpai_Admin_UI::card_close();

	Wenpai_Admin_UI::card_open(
		array(
			'title' => __( '页脚输出与排版设置', 'wpicp' ),
			'tile'  => false,
		)
	);
	MultisiteUI::render_field( $settings, 'auto_footer', $wpicp_is_network );
	MultisiteUI::render_field( $settings, 'footer_style', $wpicp_is_network );
	MultisiteUI::render_field( $settings, 'footer_align', $wpicp_is_network );
	MultisiteUI::render_field( $settings, 'footer_separator', $wpicp_is_network );
	?>
	<div<?php echo Wenpai_Admin_UI::mode_attrs( 'simple' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- safe kit attribute helper. ?>>
		<?php
		Wenpai_Admin_UI::card_foot(
			array(
				'start'   => true,
				'meta'    => __( '如需精细勾选页脚条目或设置自定义类名，请切换右上角「高级」视图。', 'wpicp' ),
				'actions' => array(
					array(
						'label'   => __( '保存展示版式', 'wpicp' ),
						'type'    => 'submit',
						'variant' => 'primary',
					),
				),
			)
		);
		?>
	</div>
	<?php
	Wenpai_Admin_UI::card_close();
	?>

	<div<?php echo Wenpai_Admin_UI::mode_attrs( 'advanced' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- safe kit attribute helper. ?>>
		<?php
		Wenpai_Admin_UI::card_open(
			array(
				'title' => __( '合规栏显示条目与附加类名', 'wpicp' ),
				'tile'  => false,
			)
		);
		MultisiteUI::render_field( $settings, 'footer_items', $wpicp_is_network );
		MultisiteUI::render_field( $settings, 'custom_css_class', $wpicp_is_network );
		if ( $wpicp_is_network ) {
			$settings->render_field( 'allow_subsite_override' );
			echo '<input type="hidden" name="_wenpai_hide_subsite_menu_present" value="1">';
			if ( method_exists( 'Wenpai_Admin_UI', 'network_hide_subsite_menu_row' ) ) {
				Wenpai_Admin_UI::network_hide_subsite_menu_row(
					array(
						'name'    => '_wenpai_hide_subsite_menu',
						'checked' => MultisiteStore::is_subsite_menu_hidden(),
					)
				);
			}
		}
		Wenpai_Admin_UI::card_foot(
			array(
				'start'   => true,
				'meta'    => __( '仅已填写具体编号或内容的条目会在前台合规栏中渲染。', 'wpicp' ),
				'actions' => array(
					array(
						'label'   => __( '保存展示设置', 'wpicp' ),
						'type'    => 'submit',
						'variant' => 'primary',
					),
				),
			)
		);
		Wenpai_Admin_UI::card_close();
		?>
	</div>

	<?php
	Wenpai_Admin_UI::savebar(
		array(
			'message'      => __( '有未保存的前台展示更改', 'wpicp' ),
			'submit_label' => __( '保存设置', 'wpicp' ),
		)
	);
	?>
	</form>
