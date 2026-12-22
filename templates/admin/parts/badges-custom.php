<?php
/**
 * Admin Badges Partial: Custom Partner & Security Badges (`section=custom`).
 *
 * @package WenPai\ICP
 */

defined( 'ABSPATH' ) || exit;
?>
	<div<?php echo Wenpai_Admin_UI::group_attrs( 'custom', $wpicp_section ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- safe kit attribute helper. ?>>
		<?php
		Wenpai_Admin_UI::card_open(
			array(
				'title'             => __( '自定义合作与安全认证徽章', 'wpicp' ),
				'sub'               => __( '点击左侧图标区从媒体库上传或替换图片，外链自动强制升级为 HTTPS。', 'wpicp' ),
				'tile'              => false,
				'head_control_html' => Wenpai_Admin_UI::button_html(
					array(
						'label'   => __( '添加自定义徽章', 'wpicp' ),
						'type'    => 'button',
						'variant' => 'secondary',
						'size'    => 'sm',
						'attrs'   => array( 'data-wpicp-add-badge' => '1' ),
					)
				),
			)
		);
		?>
		<input type="hidden" name="<?php echo esc_attr( $wpicp_option_name ); ?>[badges][__sentinel]" value="">
		<div class="wpicp-editor" data-wpicp-custom-badges data-option="<?php echo esc_attr( $wpicp_option_name ); ?>">
			<div class="wpicp-editor__media-head"<?php echo empty( $wpicp_custom_badges ) ? ' hidden' : ''; ?>>
				<span><?php esc_html_e( '徽章图标', 'wpicp' ); ?></span>
				<span><?php esc_html_e( '徽章名称', 'wpicp' ); ?></span>
				<span><?php esc_html_e( '核验跳转链接（自动 HTTPS）', 'wpicp' ); ?></span>
				<span><?php esc_html_e( '操作', 'wpicp' ); ?></span>
			</div>
			<?php foreach ( array_values( $wpicp_custom_badges ) as $wpicp_bidx => $wpicp_bitem ) : ?>
				<?php
				$wpicp_b_id    = is_array( $wpicp_bitem ) && isset( $wpicp_bitem['image_id'] ) ? absint( $wpicp_bitem['image_id'] ) : 0;
				$wpicp_b_title = is_array( $wpicp_bitem ) && isset( $wpicp_bitem['title'] ) ? (string) $wpicp_bitem['title'] : '';
				$wpicp_b_url   = is_array( $wpicp_bitem ) && isset( $wpicp_bitem['url'] ) ? (string) $wpicp_bitem['url'] : '';
				$wpicp_b_src   = $wpicp_b_id > 0 && function_exists( 'wp_get_attachment_image_url' )
					? (string) wp_get_attachment_image_url( $wpicp_b_id, 'medium' )
					: '';
				?>
				<div class="wpicp-editor__media-row" data-index="<?php echo esc_attr( (string) $wpicp_bidx ); ?>">
					<input type="hidden" data-subkey="image_id" name="<?php echo esc_attr( $wpicp_option_name . '[badges][' . $wpicp_bidx . '][image_id]' ); ?>" value="<?php echo esc_attr( (string) $wpicp_b_id ); ?>">
					<button type="button" class="wpicp-editor__thumb<?php echo '' !== $wpicp_b_src ? ' has-img' : ''; ?>" data-wpicp-pick-badge-img aria-label="<?php esc_attr_e( '选择徽章图片', 'wpicp' ); ?>">
						<?php if ( '' !== $wpicp_b_src ) : ?>
							<img src="<?php echo esc_url( $wpicp_b_src ); ?>" alt="">
						<?php else : ?>
							<?php esc_html_e( '选择图片', 'wpicp' ); ?>
						<?php endif; ?>
					</button>
					<input type="text" data-subkey="title" name="<?php echo esc_attr( $wpicp_option_name . '[badges][' . $wpicp_bidx . '][title]' ); ?>" value="<?php echo esc_attr( $wpicp_b_title ); ?>" placeholder="<?php esc_attr_e( '如：ISO 27001 信息安全认证', 'wpicp' ); ?>" aria-label="<?php esc_attr_e( '徽章名称', 'wpicp' ); ?>">
					<input type="url" data-subkey="url" name="<?php echo esc_attr( $wpicp_option_name . '[badges][' . $wpicp_bidx . '][url]' ); ?>" value="<?php echo esc_attr( $wpicp_b_url ); ?>" placeholder="https://" aria-label="<?php esc_attr_e( '核验跳转链接', 'wpicp' ); ?>">
					<div class="wpicp-editor__acts">
						<button type="button" class="btn btn-ghost btn-sm" data-wpicp-pick-badge-img><?php esc_html_e( '更换', 'wpicp' ); ?></button>
						<button type="button" class="btn btn-ghost btn-sm" data-wpicp-del-badge><?php esc_html_e( '移除', 'wpicp' ); ?></button>
					</div>
				</div>
			<?php endforeach; ?>
		</div>
		<div class="wpicp-editor__empty" data-wpicp-badges-empty<?php echo empty( $wpicp_custom_badges ) ? '' : ' hidden'; ?>>
			<div class="wpicp-editor__empty-main">
				<?php echo Wenpai_Admin_UI::tile_html( array( 'icon' => 'image' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- safe kit HTML. ?>
				<div>
					<div class="wpicp-editor__empty-title"><?php esc_html_e( '暂未添加自定义合作徽章', 'wpicp' ); ?></div>
					<div class="wpicp-editor__empty-desc"><?php esc_html_e( '可上传行业协会、云安全或合作伙伴认证图标，并配置对应的官方核验链接。', 'wpicp' ); ?></div>
				</div>
			</div>
			<?php
			$wpicp_add_first_badge = Wenpai_Admin_UI::button_html(
				array(
					'label'   => __( '添加第一枚徽章', 'wpicp' ),
					'type'    => 'button',
					'variant' => 'secondary',
					'size'    => 'sm',
					'attrs'   => array( 'data-wpicp-add-badge' => '1' ),
				)
			);
			echo $wpicp_add_first_badge; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by kit.
			?>
		</div>
		<?php
		Wenpai_Admin_UI::card_foot(
			array(
				'start'   => true,
				'meta'    => __( '自定义徽章将紧随官方预设徽章在页脚与「信任徽章」区块中输出。', 'wpicp' ),
				'actions' => array(
					array(
						'label'   => __( '保存自定义徽章', 'wpicp' ),
						'type'    => 'submit',
						'variant' => 'primary',
					),
				),
			)
		);
		Wenpai_Admin_UI::card_close();
		?>
	</div>
