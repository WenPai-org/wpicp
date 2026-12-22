<?php
/**
 * Admin Badges Partial: Official Preset Trust Badges (`section=presets`).
 *
 * @package WenPai\ICP
 */

use WenPai\ICP\Options\BadgeCatalog;

defined( 'ABSPATH' ) || exit;
?>
	<div<?php echo Wenpai_Admin_UI::group_attrs( 'presets', $wpicp_section ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- safe kit attribute helper. ?>>
		<?php
		/* translators: %d: total preset badge count */
		$wpicp_preset_groups = array( 'all' => sprintf( __( '全部 (%d)', 'wpicp' ), count( $wpicp_all_presets ) ) );
		foreach ( $wpicp_all_presets as $wpicp_pitem ) {
			$wpicp_pg = (string) $wpicp_pitem['group'];
			if ( ! isset( $wpicp_preset_groups[ $wpicp_pg ] ) ) {
				$wpicp_preset_groups[ $wpicp_pg ] = $wpicp_pg;
			}
		}

		Wenpai_Admin_UI::card_open(
			array(
				'title'             => __( '官方监管与权威信任徽章', 'wpicp' ),
				'sub'               => __( '直接点选需要展示的权威徽标卡片，外链均自动采用 HTTPS。', 'wpicp' ),
				'tile'              => false,
				'head_control_html' => '<span class="meta" data-wpicp-badge-count>' . esc_html(
					sprintf(
						/* translators: 1: selected count, 2: total count */
						__( '已选 %1$d / %2$d', 'wpicp' ),
						count( $wpicp_sel_presets ),
						count( $wpicp_all_presets )
					)
				) . '</span>',
			)
		);
		?>
		<div class="wpicp-badges__bar">
			<div class="wpicp-badges__filters" role="group" aria-label="<?php esc_attr_e( '按机构分类筛选', 'wpicp' ); ?>">
				<?php foreach ( $wpicp_preset_groups as $wpicp_gk => $wpicp_gl ) : ?>
					<?php
					$wpicp_grp_btn = Wenpai_Admin_UI::button_html(
						array(
							'label'   => $wpicp_gl,
							'type'    => 'button',
							'variant' => 'all' === $wpicp_gk ? 'secondary' : 'ghost',
							'size'    => 'sm',
							'attrs'   => array(
								'data-wpicp-badge-group' => $wpicp_gk,
								'aria-pressed'           => 'all' === $wpicp_gk ? 'true' : 'false',
							),
						)
					);
					echo $wpicp_grp_btn; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by kit.
					?>
				<?php endforeach; ?>
			</div>
			<div class="wpicp-badges__right">
				<input type="search" class="wpicp-badges__search" placeholder="<?php esc_attr_e( '搜索徽标名称…', 'wpicp' ); ?>" aria-label="<?php esc_attr_e( '搜索徽标名称', 'wpicp' ); ?>" data-wpicp-badge-search>
				<button type="button" class="btn btn-ghost btn-sm" data-wpicp-badge-all><?php esc_html_e( '全选', 'wpicp' ); ?></button>
				<button type="button" class="btn btn-ghost btn-sm" data-wpicp-badge-clear><?php esc_html_e( '清空', 'wpicp' ); ?></button>
			</div>
		</div>
		<div class="wpicp-badges__grid" data-wpicp-badge-grid>
			<?php foreach ( $wpicp_all_presets as $wpicp_pkey => $wpicp_preset ) : ?>
				<?php
				$wpicp_pkey_str = (string) $wpicp_pkey;
				$wpicp_is_sel   = in_array( $wpicp_pkey_str, $wpicp_sel_presets, true );
				$wpicp_img_url  = BadgeCatalog::image_url( $wpicp_preset['file'] );
				?>
				<label class="wpicp-badges__card<?php echo $wpicp_is_sel ? ' is-selected' : ''; ?>" data-group="<?php echo esc_attr( $wpicp_preset['group'] ); ?>">
					<input type="checkbox" class="wpicp-badges__input" name="<?php echo esc_attr( $wpicp_option_name ); ?>[selected_presets][]" value="<?php echo esc_attr( $wpicp_pkey_str ); ?>"<?php checked( $wpicp_is_sel ); ?>>
					<span class="wpicp-badges__logo"><img src="<?php echo esc_url( $wpicp_img_url ); ?>" alt="<?php echo esc_attr( $wpicp_preset['title'] ); ?>"></span>
					<span class="wpicp-badges__body">
						<span class="wpicp-badges__title"><?php echo esc_html( $wpicp_preset['title'] ); ?></span>
						<span class="wpicp-badges__meta"><?php echo esc_html( $wpicp_preset['group'] ); ?></span>
					</span>
					<span class="wpicp-badges__check" aria-hidden="true"><?php echo $wpicp_check_svg; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG icon. ?></span>
				</label>
			<?php endforeach; ?>
		</div>
		<?php
		Wenpai_Admin_UI::card_foot(
			array(
				'start'   => true,
				'meta'    => __( '勾选后即可在页脚「含信任徽章」版式或「信任徽章」区块中输出。', 'wpicp' ),
				'actions' => array(
					array(
						'label'   => __( '保存预设徽章', 'wpicp' ),
						'type'    => 'submit',
						'variant' => 'primary',
					),
				),
			)
		);
		Wenpai_Admin_UI::card_close();
		?>
	</div>
