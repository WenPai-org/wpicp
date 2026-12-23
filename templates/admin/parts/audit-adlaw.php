<?php
/**
 * Admin Compliance Audit Tab partial: AdLaw scanner & WordYeah sync section.
 *
 * @package WenPai\ICP
 */

use WenPai\ICP\Compliance\AdLawScanner;
use WenPai\ICP\Compliance\WordYeahClient;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

	$wpicp_builtin_count = count( AdLawScanner::dictionary() );
	$wpicp_safe_count    = count( AdLawScanner::safe_compounds() );
	$wpicp_wy_cache      = WordYeahClient::cached();
	$wpicp_wy_remote_cnt = count( $wpicp_wy_cache['terms'] );
	$wpicp_total_terms   = $wpicp_builtin_count + $wpicp_wy_remote_cnt;
	$wpicp_wy_ver        = '' !== $wpicp_wy_cache['version'] ? $wpicp_wy_cache['version'] : __( '内置版', 'wpicp' );
	$wpicp_wy_unit       = '' !== $wpicp_wy_cache['version'] ? __( '已缓存', 'wpicp' ) : __( '待同步', 'wpicp' );

	Wenpai_Admin_UI::stat_hub(
		array(
			'drawer_id' => 'wpicp-adlaw-drawer',
			'stats'     => array(
				array(
					'label' => __( '生效违禁词库', 'wpicp' ),
					'value' => (string) $wpicp_total_terms,
					'unit'  => $wpicp_wy_remote_cnt > 0 ? __( '条（含远程）', 'wpicp' ) : __( '条（内置）', 'wpicp' ),
				),
				array(
					'label' => __( '安全复合词豁免', 'wpicp' ),
					'value' => (string) $wpicp_safe_count,
					'unit'  => __( '条', 'wpicp' ),
				),
				array(
					'label' => __( '词库版本（无言）', 'wpicp' ),
					'value' => $wpicp_wy_ver,
					'unit'  => $wpicp_wy_unit,
				),
				$wpicp_has_scan
					? array(
						'label' => __( '上次巡检结果', 'wpicp' ),
						'value' => (string) $wpicp_last_hits,
						'unit'  => __( '处风险', 'wpicp' ),
					)
					: array(
						'label'      => __( '上次巡检结果', 'wpicp' ),
						'empty'      => true,
						'empty_text' => __( '未执行', 'wpicp' ),
					),
			),
		)
	);

	if ( ! $wpicp_is_network ) :
		$wpicp_scan_sub = $wpicp_has_scan
			? sprintf(
				/* translators: 1: scan timestamp, 2: post count */
				__( '上次扫描时间：%1$s · 共扫描 %2$d 篇公开文章与页面', 'wpicp' ),
				$wpicp_scan_at,
				$wpicp_scan_posts
			)
			: __( '使用无言（WordYeah）本地缓存词库离线扫描，站点内容不上传外部服务器。', 'wpicp' );

		Wenpai_Admin_UI::card_open(
			array(
				'title' => __( '全站《广告法》极限词巡检结果', 'wpicp' ),
				'sub'   => $wpicp_scan_sub,
				'tile'  => false,
			)
		);
		?>
		<div class="wpicp-audit__progress" data-wpicp-scan-progress hidden>
			<?php
			Wenpai_Admin_UI::progressbar(
				array(
					'value' => 0,
					'label' => __( '全站巡检进度', 'wpicp' ),
				)
			);
			?>
		</div>
		<div class="wpicp-audit__results" data-wpicp-scan-results>
			<?php if ( ! $wpicp_has_scan ) : ?>
				<div class="wpicp-editor__empty">
					<div class="wpicp-editor__empty-main">
						<?php echo Wenpai_Admin_UI::tile_html( array( 'icon' => 'shield-check' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- safe kit HTML. ?>
						<div>
							<div class="wpicp-editor__empty-title"><?php esc_html_e( '尚未执行全站极限词巡检', 'wpicp' ); ?></div>
							<div class="wpicp-editor__empty-desc"><?php esc_html_e( '点击右上角「开始全站巡检」，将自动剥离脚本样式并检测文章、页面及站点副标题中的绝对化用语。', 'wpicp' ); ?></div>
						</div>
					</div>
					<span class="meta"><?php esc_html_e( '本地毫秒级离线扫描', 'wpicp' ); ?></span>
				</div>
			<?php elseif ( 0 === $wpicp_last_hits ) : ?>
				<?php
				Wenpai_Admin_UI::notice(
					array(
						'level' => 'ok',
						'text'  => sprintf(
							/* translators: %d: scanned post count */
							__( '已扫描 %d 篇公开内容，未发现《广告法》极限词风险表达。', 'wpicp' ),
							$wpicp_scan_posts
						),
					)
				);
				?>
			<?php else : ?>
				<?php
				Wenpai_Admin_UI::notice(
					array(
						'level' => 'warn',
						'text'  => sprintf(
							/* translators: %d: hit count */
							__( '上次扫描共发现 %d 处风险表达；点击右上角「重新扫描全站」即可展开逐条高亮摘录、直达编辑与一键加入白名单。', 'wpicp' ),
							$wpicp_last_hits
						),
					)
				);
				?>
			<?php endif; ?>
		</div>
		<?php
		Wenpai_Admin_UI::card_close();
	endif;

	$wpicp_wy_desc = sprintf(
		/* translators: 1: endpoint url, 2: sync status, 3: remote count, 4: builtin count */
		__( '数据源：%1$s · %2$s（远程 %3$d 条 + 内置 %4$d 条）', 'wpicp' ),
		WordYeahClient::endpoint_url(),
		'' !== $wpicp_wy_cache['synced_at']
			? sprintf(
				/* translators: %s: timestamp */
				__( '上次同步：%s', 'wpicp' ),
				$wpicp_wy_cache['synced_at']
			)
			: __( '尚未同步远程词库，当前使用内置词库', 'wpicp' ),
		$wpicp_wy_remote_cnt,
		$wpicp_builtin_count
	);

	if ( ! empty( $wpicp_effective['ad_law_enabled'] ) && ! empty( $wpicp_effective['ad_law_remote_sync'] ) ) {
		Wenpai_Admin_UI::card_open(
			array(
				'title' => __( '无言（WordYeah）合规词库服务', 'wpicp' ),
				'sub'   => __( '词库由合规品牌无言（WordYeah）持续维护，仅单向拉取规则 JSON 至本地缓存，不回传任何站点文章内容。', 'wpicp' ),
				'tile'  => false,
			)
		);
		Wenpai_Admin_UI::row(
			array(
				'icon'         => 'cloud',
				'state'        => '' !== $wpicp_wy_cache['version'] ? 'ok' : '',
				'title'        => sprintf(
					/* translators: %s: ruleset version */
					__( '无言《广告法》极限词与安全复合词库（%s）', 'wpicp' ),
					$wpicp_wy_ver
				),
				'desc'         => $wpicp_wy_desc,
				'control_html' => Wenpai_Admin_UI::button_html(
					array(
						'label'   => __( '立即同步远程词库', 'wpicp' ),
						'type'    => 'button',
						'variant' => 'secondary',
						'attrs'   => array( 'data-wpicp-sync-wordyeah' => '1' ),
					)
				),
			)
		);
		Wenpai_Admin_UI::card_close();
	}
	?>
	<form method="post" action="<?php echo esc_url( $wpicp_form_action ); ?>">
		<?php
		if ( function_exists( 'settings_fields' ) ) {
			settings_fields( $settings->group() );
		}
		echo $settings->tab_input_html( 'audit_adlaw' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by kit.
		?>
		<input type="hidden" name="_wpicp_section" value="adlaw">
		<?php
		Wenpai_Admin_UI::card_open(
			array(
				'title' => __( '巡检规则与豁免白名单', 'wpicp' ),
				'tile'  => false,
			)
		);
		$settings->render_field( 'ad_law_enabled' );
		$settings->render_field( 'ad_law_remote_sync' );
		$settings->render_field( 'wpcy_suite_compliance_sync' );
		$settings->render_field( 'ai_engine' );
		$settings->render_field( 'adlaw_wpmind_review' );
		$settings->render_field( 'ai_engine_status' );
		$settings->render_field( 'ad_law_editor_panel' );
		$settings->render_field( 'ad_law_allowlist' );

		$wpicp_sync_labels = array(
			'daily'  => __( '每天同步', 'wpicp' ),
			'weekly' => __( '每周同步', 'wpicp' ),
			'manual' => __( '仅手动', 'wpicp' ),
		);
		$wpicp_grp_cnt     = is_array( $wpicp_effective['ad_law_rule_groups'] ) ? count( $wpicp_effective['ad_law_rule_groups'] ) : 0;
		$wpicp_adlaw_pill  = sprintf(
			/* translators: 1: rule group count, 2: sync interval label */
			__( '%1$d 个分组 · %2$s', 'wpicp' ),
			$wpicp_grp_cnt,
			$wpicp_sync_labels[ (string) $wpicp_effective['ad_law_sync_interval'] ] ?? $wpicp_sync_labels['weekly']
		);

		ob_start();
		$settings->render_field( 'ad_law_sync_interval' );
		$settings->render_field( 'ad_law_rule_groups' );
		$settings->render_field( 'ad_law_scan_post_types' );
		$wpicp_adlaw_more_html = (string) ob_get_clean();

		Wenpai_Admin_UI::fold_list(
			array(
				'items' => array(
					array(
						'title'     => __( '词库分组、同步周期与扫描范围', 'wpicp' ),
						'desc'      => __( '按行业勾选无言规则分组（含医疗/金融敏感词），调整同步频率与扫描文章类型。', 'wpicp' ),
						'pill'      => array(
							'label' => $wpicp_adlaw_pill,
							'tone'  => '',
						),
						'body_html' => $wpicp_adlaw_more_html,
					),
				),
			)
		);

		Wenpai_Admin_UI::card_foot(
			array(
				'start'   => true,
				'meta'    => __( '远程词库拉取失败时自动回退至内置基础词库；默认豁免「第一时间」「唯一标识」等安全复合词。', 'wpicp' ),
				'actions' => array(
					array(
						'label'   => __( '保存巡检配置', 'wpicp' ),
						'type'    => 'submit',
						'variant' => 'secondary',
					),
				),
			)
		);
		Wenpai_Admin_UI::card_close();
		?>
	</form>
