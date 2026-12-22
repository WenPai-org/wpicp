<?php
/**
 * Admin Badges Partial: Electronic Certificates & Watermark Settings (`section=certificates`).
 *
 * @package WenPai\ICP
 */

use WenPai\ICP\Options\BadgeCatalog;

defined( 'ABSPATH' ) || exit;
?>
	<div class="wenpai-stack"<?php echo Wenpai_Admin_UI::group_attrs( 'certificates', $wpicp_section ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- safe kit attribute helper. ?>>
		<?php
		$wpicp_cert_page_id    = absint( $wpicp_effective['certificates_page'] );
		$wpicp_cert_page_ready = $wpicp_cert_page_id > 0
			&& ( ! function_exists( 'get_post_status' ) || 'publish' === get_post_status( $wpicp_cert_page_id ) );
		$wpicp_cert_page_url   = $wpicp_cert_page_ready && function_exists( 'get_permalink' )
			? (string) get_permalink( $wpicp_cert_page_id )
			: '';
		$wpicp_cert_page_edit  = $wpicp_cert_page_ready && function_exists( 'get_edit_post_link' )
			? (string) get_edit_post_link( $wpicp_cert_page_id, 'raw' )
			: '';
		$wpicp_cert_page_title = $wpicp_cert_page_ready && function_exists( 'get_the_title' )
			? (string) get_the_title( $wpicp_cert_page_id )
			: __( '资质与证照公示', 'wpicp' );

		$wpicp_cert_cats = array(
			/* translators: %d: total uploaded certificate count */
			'all' => sprintf( __( '全部 (%d)', 'wpicp' ), count( $wpicp_certs ) ),
		);
		foreach ( $wpicp_certs as $wpicp_ci ) {
			$wpicp_ct = is_array( $wpicp_ci ) && ! empty( $wpicp_ci['type'] ) ? trim( (string) $wpicp_ci['type'] ) : __( '营业执照', 'wpicp' );
			if ( ! isset( $wpicp_cert_cats[ $wpicp_ct ] ) ) {
				$wpicp_cert_cats[ $wpicp_ct ] = $wpicp_ct;
			}
		}

		$wpicp_cert_head_actions = '<div class="wenpai-head-actions">';
		if ( ! $wpicp_is_network ) {
			if ( $wpicp_cert_page_ready && '' !== $wpicp_cert_page_url ) {
				$wpicp_cert_head_actions .= Wenpai_Admin_UI::button_html(
					array(
						'label'   => __( '预览前台合集页', 'wpicp' ),
						'href'    => $wpicp_cert_page_url,
						'variant' => 'ghost',
						'size'    => 'sm',
						'attrs'   => array(
							'target' => '_blank',
							'rel'    => 'noopener noreferrer',
						),
					)
				);
			} else {
				$wpicp_cert_head_actions .= Wenpai_Admin_UI::button_html(
					array(
						'label'   => __( '一键生成公示合集页', 'wpicp' ),
						'type'    => 'submit',
						'variant' => 'ghost',
						'size'    => 'sm',
						'attrs'   => array( 'form' => 'wpicp-create-cert-page-form' ),
					)
				);
			}
		}
		$wpicp_cert_head_actions .= Wenpai_Admin_UI::button_html(
			array(
				'label'   => __( '批量上传证照', 'wpicp' ),
				'type'    => 'button',
				'variant' => 'secondary',
				'size'    => 'sm',
				'attrs'   => array( 'data-wpicp-add-cert' => '1' ),
			)
		);
		$wpicp_cert_head_actions .= '</div>';

		Wenpai_Admin_UI::card_open(
			array(
				'title'             => __( '电子证照与营业执照复印件管理', 'wpicp' ),
				'sub'               => __( '支持批量上传营业执照、行业许可、软著商标与体系认证（最多 100 项），可自定义分类并实时预览输出水印。', 'wpicp' ),
				'tile'              => false,
				'head_control_html' => $wpicp_cert_head_actions,
			)
		);
		?>
		<div class="wpicp-badges__bar" data-wpicp-cert-toolbar<?php echo empty( $wpicp_certs ) ? ' hidden' : ''; ?>>
			<div class="wpicp-badges__filters" role="group" aria-label="<?php esc_attr_e( '按证照分类筛选', 'wpicp' ); ?>" data-wpicp-cert-filters>
				<?php foreach ( $wpicp_cert_cats as $wpicp_ck => $wpicp_cl ) : ?>
					<?php
					$wpicp_cbtn = Wenpai_Admin_UI::button_html(
						array(
							'label'   => $wpicp_cl,
							'type'    => 'button',
							'variant' => 'all' === $wpicp_ck ? 'secondary' : 'ghost',
							'size'    => 'sm',
							'attrs'   => array(
								'data-wpicp-cert-group' => $wpicp_ck,
								'aria-pressed'          => 'all' === $wpicp_ck ? 'true' : 'false',
							),
						)
					);
					echo $wpicp_cbtn; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by kit.
					?>
				<?php endforeach; ?>
			</div>
			<div class="wpicp-badges__right">
				<input type="search" class="wpicp-badges__search" placeholder="<?php esc_attr_e( '搜索证照标题或编号…', 'wpicp' ); ?>" aria-label="<?php esc_attr_e( '搜索证照', 'wpicp' ); ?>" data-wpicp-cert-search>
			</div>
		</div>
		<input type="hidden" name="<?php echo esc_attr( $wpicp_option_name ); ?>[certificates][__sentinel]" value="">
		<div class="wpicp-certificates__grid" data-wpicp-cert-grid data-option="<?php echo esc_attr( $wpicp_option_name ); ?>">
			<?php foreach ( array_values( $wpicp_certs ) as $wpicp_cidx => $wpicp_cert ) : ?>
				<?php
				$wpicp_c_id   = is_array( $wpicp_cert ) && isset( $wpicp_cert['image_id'] ) ? absint( $wpicp_cert['image_id'] ) : 0;
				$wpicp_c_tit  = is_array( $wpicp_cert ) && isset( $wpicp_cert['title'] ) ? (string) $wpicp_cert['title'] : '';
				$wpicp_c_type = is_array( $wpicp_cert ) && ! empty( $wpicp_cert['type'] ) ? (string) $wpicp_cert['type'] : __( '营业执照', 'wpicp' );
				$wpicp_c_num  = is_array( $wpicp_cert ) && isset( $wpicp_cert['number'] ) ? (string) $wpicp_cert['number'] : '';
				$wpicp_c_exp  = is_array( $wpicp_cert ) && isset( $wpicp_cert['expires_at'] ) ? (string) $wpicp_cert['expires_at'] : '';
				$wpicp_c_vis  = ! is_array( $wpicp_cert ) || ! array_key_exists( 'visible', $wpicp_cert ) || ! empty( $wpicp_cert['visible'] );
				$wpicp_c_src  = $wpicp_c_id > 0 && function_exists( 'wp_get_attachment_image_url' )
					? (string) wp_get_attachment_image_url( $wpicp_c_id, 'medium' )
					: '';
				if ( '' === $wpicp_c_src ) {
					$wpicp_c_src = BadgeCatalog::image_url( 'dzyyzz.jpg' );
				}
				?>
				<div class="wpicp-certificates__card" data-wpicp-cert-card="1" data-cert-cat="<?php echo esc_attr( $wpicp_c_type ); ?>" data-index="<?php echo esc_attr( (string) $wpicp_cidx ); ?>">
					<input type="hidden" data-subkey="image_id" name="<?php echo esc_attr( $wpicp_option_name . '[certificates][' . $wpicp_cidx . '][image_id]' ); ?>" value="<?php echo esc_attr( (string) $wpicp_c_id ); ?>">
					<input type="hidden" data-subkey="type" name="<?php echo esc_attr( $wpicp_option_name . '[certificates][' . $wpicp_cidx . '][type]' ); ?>" value="<?php echo esc_attr( $wpicp_c_type ); ?>">
					<input type="hidden" data-subkey="number" name="<?php echo esc_attr( $wpicp_option_name . '[certificates][' . $wpicp_cidx . '][number]' ); ?>" value="<?php echo esc_attr( $wpicp_c_num ); ?>">
					<input type="hidden" data-subkey="expires_at" name="<?php echo esc_attr( $wpicp_option_name . '[certificates][' . $wpicp_cidx . '][expires_at]' ); ?>" value="<?php echo esc_attr( $wpicp_c_exp ); ?>">
					<input type="hidden" data-subkey="visible" name="<?php echo esc_attr( $wpicp_option_name . '[certificates][' . $wpicp_cidx . '][visible]' ); ?>" value="<?php echo $wpicp_c_vis ? '1' : '0'; ?>">
					<div class="wpicp-certificates__stage">
						<img src="<?php echo esc_url( $wpicp_c_src ); ?>" alt="<?php echo esc_attr( $wpicp_c_tit ); ?>">
						<div class="<?php echo esc_attr( $wpicp_wm_cls ); ?>" data-wpicp-wm-layer aria-hidden="true"<?php echo $wpicp_wm_on ? '' : ' hidden'; ?>>
							<span><?php echo esc_html( $wpicp_wm_text ); ?></span>
							<?php if ( 'tile' === $wpicp_wm_layout ) : ?>
								<span><?php echo esc_html( $wpicp_wm_text ); ?></span>
							<?php endif; ?>
						</div>
					</div>
					<div class="wpicp-certificates__meta">
						<span data-cert-type-out><?php echo esc_html( $wpicp_c_type ); ?></span>
						<span data-cert-exp-out><?php echo esc_html( '' !== $wpicp_c_exp ? $wpicp_c_exp : __( '长期有效', 'wpicp' ) ); ?></span>
					</div>
					<input type="text" data-subkey="title" name="<?php echo esc_attr( $wpicp_option_name . '[certificates][' . $wpicp_cidx . '][title]' ); ?>" value="<?php echo esc_attr( $wpicp_c_tit ); ?>" aria-label="<?php esc_attr_e( '证照标题', 'wpicp' ); ?>">
					<div class="wpicp-certificates__foot">
						<button type="button" class="btn btn-ghost btn-sm" data-wpicp-cert-edit><?php esc_html_e( '编辑信息', 'wpicp' ); ?></button>
						<button type="button" class="btn btn-ghost btn-sm" data-wpicp-del-cert><?php esc_html_e( '移除', 'wpicp' ); ?></button>
					</div>
				</div>
			<?php endforeach; ?>
			<button type="button" class="wpicp-certificates__card wpicp-certificates__add" data-wpicp-add-cert>
				<?php echo class_exists( 'Wenpai_Admin_Icons', false ) ? Wenpai_Admin_Icons::svg( 'image' ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG icon. ?>
				<span><?php esc_html_e( '上传证照复印件（可多选）', 'wpicp' ); ?></span>
			</button>
		</div>

		<dialog class="wenpai-native wenpai-dialog" id="wpicp-cert-dialog" aria-labelledby="wpicp-cert-dialog-title">
			<div class="wenpai-dialog__head">
				<h3 class="card-title" id="wpicp-cert-dialog-title"><?php esc_html_e( '编辑证照台账信息', 'wpicp' ); ?></h3>
			</div>
			<div class="wenpai-dialog__body wenpai-stack">
				<div class="wenpai-field">
					<label class="wenpai-field__label" for="wpicp-dlg-title"><?php esc_html_e( '证照标题', 'wpicp' ); ?></label>
					<div class="wenpai-field__control"><input id="wpicp-dlg-title" type="text" value=""></div>
				</div>
				<div class="wenpai-field">
					<label class="wenpai-field__label" for="wpicp-dlg-type"><?php esc_html_e( '证照分类（可自定义输入）', 'wpicp' ); ?></label>
					<div class="wenpai-field__control">
						<input id="wpicp-dlg-type" type="text" list="wpicp-cert-type-presets" placeholder="<?php esc_attr_e( '点选常用分类或直接输入任意分类名', 'wpicp' ); ?>">
						<datalist id="wpicp-cert-type-presets">
							<option value="<?php esc_attr_e( '营业执照', 'wpicp' ); ?>">
							<option value="<?php esc_attr_e( '增值电信许可', 'wpicp' ); ?>">
							<option value="<?php esc_attr_e( '网络文化许可', 'wpicp' ); ?>">
							<option value="<?php esc_attr_e( '食品经营许可', 'wpicp' ); ?>">
							<option value="<?php esc_attr_e( '出版物经营许可', 'wpicp' ); ?>">
							<option value="<?php esc_attr_e( '医药/医疗器械资质', 'wpicp' ); ?>">
							<option value="<?php esc_attr_e( '主体亮照', 'wpicp' ); ?>">
							<option value="<?php esc_attr_e( '软件著作权', 'wpicp' ); ?>">
							<option value="<?php esc_attr_e( '商标注册证', 'wpicp' ); ?>">
							<option value="<?php esc_attr_e( 'ISO 体系认证', 'wpicp' ); ?>">
							<option value="<?php esc_attr_e( '高新技术/荣誉认证', 'wpicp' ); ?>">
							<option value="<?php esc_attr_e( '行业授权书', 'wpicp' ); ?>">
							<option value="<?php esc_attr_e( '其他资质', 'wpicp' ); ?>">
						</datalist>
					</div>
				</div>
				<div class="wenpai-field">
					<label class="wenpai-field__label" for="wpicp-dlg-number"><?php esc_html_e( '证照编号', 'wpicp' ); ?></label>
					<div class="wenpai-field__control"><input id="wpicp-dlg-number" type="text" placeholder="<?php esc_attr_e( '统一社会信用代码、许可证号或证书编号', 'wpicp' ); ?>"></div>
				</div>
				<div class="wenpai-field">
					<label class="wenpai-field__label" for="wpicp-dlg-exp"><?php esc_html_e( '有效期（到期前 30 天提醒）', 'wpicp' ); ?></label>
					<div class="wenpai-field__control"><input id="wpicp-dlg-exp" type="text" placeholder="<?php esc_attr_e( '留空为长期有效，或填 YYYY-MM-DD', 'wpicp' ); ?>"></div>
				</div>
				<div class="wenpai-field">
					<label class="wenpai-field__label" for="wpicp-dlg-visible"><?php esc_html_e( '前台画廊展示', 'wpicp' ); ?></label>
					<div class="wenpai-field__control">
						<label><input id="wpicp-dlg-visible" type="checkbox" checked> <?php esc_html_e( '在亮照画廊、公示合集页与区块中公开展示此证照', 'wpicp' ); ?></label>
					</div>
				</div>
			</div>
			<div class="wenpai-dialog__foot">
				<button type="button" class="btn btn-ghost" data-wpicp-dlg-close><?php esc_html_e( '取消', 'wpicp' ); ?></button>
				<button type="button" class="btn btn-secondary" data-wpicp-dlg-pick><?php esc_html_e( '更换扫描件', 'wpicp' ); ?></button>
				<button type="button" class="btn btn-primary" data-wpicp-dlg-save><?php esc_html_e( '确定更新', 'wpicp' ); ?></button>
			</div>
		</dialog>
		<?php
		if ( ! $wpicp_is_network ) {
			$wpicp_cert_foot_actions = array();
			if ( $wpicp_cert_page_ready && '' !== $wpicp_cert_page_edit ) {
				$wpicp_cert_foot_actions[] = array(
					'label'   => __( '编辑合集页区块', 'wpicp' ),
					'href'    => $wpicp_cert_page_edit,
					'variant' => 'ghost',
					'size'    => 'sm',
				);
			}
			Wenpai_Admin_UI::card_foot(
				array(
					'start'   => true,
					'meta'    => $wpicp_cert_page_ready && '' !== $wpicp_cert_page_url
						? sprintf(
							/* translators: 1: page title, 2: page url */
							__( '前台合集页已绑定：%1$s（%2$s）', 'wpicp' ),
							$wpicp_cert_page_title,
							$wpicp_cert_page_url
						)
						: __( '点击右上角「一键生成公示合集页」可自动建页并在页脚显示「证照公示」入口。', 'wpicp' ),
					'actions' => $wpicp_cert_foot_actions,
				)
			);
		}
		Wenpai_Admin_UI::card_close();

		Wenpai_Admin_UI::card_open(
			array(
				'title' => __( '亮照输出水印与防盗保护', 'wpicp' ),
				'sub'   => __( '修改下方水印开关或文案，上方证照卡片会即时更新水印预览；高级样式与图幅按需展开。', 'wpicp' ),
				'tile'  => false,
			)
		);
		$settings->render_field( 'cert_watermark_enabled' );
		$settings->render_field( 'cert_watermark_text' );
		$settings->render_field( 'cert_anti_save' );

		$wpicp_wm_layout_labels = array(
			'tile'   => __( '斜向平铺', 'wpicp' ),
			'center' => __( '居中大字', 'wpicp' ),
			'corner' => __( '右下压印', 'wpicp' ),
		);
		$wpicp_wm_engine_label  = 'css' === (string) $wpicp_effective['cert_watermark_engine']
			? __( '前端叠层', 'wpicp' )
			: __( '服务端合成', 'wpicp' );
		$wpicp_wm_summary       = ( $wpicp_wm_layout_labels[ $wpicp_wm_layout ] ?? $wpicp_wm_layout_labels['tile'] ) . ' · ' . $wpicp_wm_engine_label;

		ob_start();
		$settings->render_field( 'cert_watermark_layout' );
		$settings->render_field( 'cert_watermark_tone' );
		$settings->render_field( 'cert_watermark_engine' );
		$wpicp_wm_advanced_html = (string) ob_get_clean();

		$wpicp_gallery_summary = 'page' === (string) $wpicp_effective['certificate_click_mode']
			? __( '跳转合集页', 'wpicp' )
			: __( '灯箱放大', 'wpicp' );

		ob_start();
		$settings->render_field( 'certificate_click_mode' );
		$settings->render_field( 'certificates_page' );
		$settings->render_field( 'default_image_size' );
		$wpicp_gallery_advanced_html = (string) ob_get_clean();

		Wenpai_Admin_UI::fold_list(
			array(
				'items' => array(
					array(
						'title'     => __( '水印排布、浓度与合成引擎', 'wpicp' ),
						'desc'      => __( '调整平铺/居中/右下样式、浓度配色及服务端 GD 真图合成或前端叠层模式。', 'wpicp' ),
						'pill'      => array(
							'label' => $wpicp_wm_summary,
							'tone'  => '',
						),
						'body_html' => $wpicp_wm_advanced_html,
					),
					array(
						'title'     => __( '画廊点击行为、合集页绑定与图幅', 'wpicp' ),
						'desc'      => __( '自定义缩略图点击方式、更换绑定的证照公示合集页及默认输出图幅。', 'wpicp' ),
						'pill'      => array(
							'label' => $wpicp_gallery_summary,
							'tone'  => '',
						),
						'body_html' => $wpicp_gallery_advanced_html,
					),
				),
			)
		);

		Wenpai_Admin_UI::card_foot(
			array(
				'start'   => true,
				'meta'    => __( '服务端合成模式会按需输出带水印缓存副本并防止直接保存无水印原图，支持区块与 [wpicp_certificates] 展示。', 'wpicp' ),
				'actions' => array(
					array(
						'label'   => __( '保存证照与水印设置', 'wpicp' ),
						'type'    => 'submit',
						'variant' => 'primary',
					),
				),
			)
		);
		Wenpai_Admin_UI::card_close();
		?>
	</div>
