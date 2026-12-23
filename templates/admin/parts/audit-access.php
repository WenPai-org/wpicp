<?php
/**
 * Admin Compliance Audit Tab partial: access monitor & keepalive probe section.
 *
 * @package WenPai\ICP
 */

use WenPai\ICP\Compliance\AccessMonitor;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

	$wpicp_snap       = AccessMonitor::last_status();
	$wpicp_home_snap  = isset( $wpicp_snap['home'] ) && is_array( $wpicp_snap['home'] ) ? $wpicp_snap['home'] : array();
	$wpicp_probe_snap = isset( $wpicp_snap['keepalive'] ) && is_array( $wpicp_snap['keepalive'] ) ? $wpicp_snap['keepalive'] : array();
	$wpicp_logs       = AccessMonitor::recent_logs();
	$wpicp_keep_on    = ! empty( $wpicp_effective['keepalive_enabled'] ) && '' !== trim( (string) $wpicp_effective['keepalive_url'] );
	$wpicp_provider   = AccessMonitor::provider_label( (string) $wpicp_effective['access_provider'] );

	$wpicp_ok_logs = 0;
	foreach ( $wpicp_logs as $wpicp_log ) {
		if ( is_array( $wpicp_log ) && ! empty( $wpicp_log['ok'] ) ) {
			++$wpicp_ok_logs;
		}
	}

	Wenpai_Admin_UI::notice(
		array(
			'level' => 'info',
			'text'  => __( '合规边界提示：本模块由无言（WordYeah）提供合规核查能力，用于自查首页备案规范、监测 DNS 漂移与按天/周低频维持原接入商服务器访问日志，不替代新增接入、变更或注销备案法定义务。', 'wpicp' ),
		)
	);

	Wenpai_Admin_UI::stat_hub(
		array(
			'drawer_id' => 'wpicp-access-drawer',
			'stats'     => array(
				! empty( $wpicp_home_snap )
					? array(
						'label' => __( '首页合规检测', 'wpicp' ),
						'value' => (int) ( $wpicp_home_snap['passed'] ?? 0 ) . ' / ' . (int) ( $wpicp_home_snap['total'] ?? 4 ),
						'unit'  => ! empty( $wpicp_home_snap['ok'] ) ? __( '通过', 'wpicp' ) : __( '待修', 'wpicp' ),
					)
					: array(
						'label'      => __( '首页合规检测', 'wpicp' ),
						'empty'      => true,
						'empty_text' => __( '未执行', 'wpicp' ),
					),
				! $wpicp_keep_on
					? array(
						'label'      => __( '保活子域名 DNS', 'wpicp' ),
						'empty'      => true,
						'empty_text' => __( '未开启', 'wpicp' ),
					)
					: ( empty( $wpicp_probe_snap )
						? array(
							'label'      => __( '保活子域名 DNS', 'wpicp' ),
							'empty'      => true,
							'empty_text' => __( '待探测', 'wpicp' ),
						)
						: array(
							'label' => __( '保活子域名 DNS', 'wpicp' ),
							'value' => ! empty( $wpicp_probe_snap['ip_matched'] ) ? __( '命中', 'wpicp' ) : __( '漂移', 'wpicp' ),
							'unit'  => $wpicp_provider,
						) ),
				array(
					'label' => __( '近 10 次保活成功', 'wpicp' ),
					'value' => ! empty( $wpicp_logs ) ? $wpicp_ok_logs . ' / ' . count( $wpicp_logs ) : '0',
					'unit'  => __( '次', 'wpicp' ),
				),
				$wpicp_keep_on
					? array(
						'label' => __( '保活周期', 'wpicp' ),
						'value' => AccessMonitor::interval_label( (string) $wpicp_effective['keepalive_interval'] ),
						'unit'  => '',
					)
					: array(
						'label'      => __( '保活周期', 'wpicp' ),
						'empty'      => true,
						'empty_text' => __( '未启用', 'wpicp' ),
					),
			),
		)
	);

	$wpicp_checked_sub = ! empty( $wpicp_snap['checked_at'] )
		? sprintf(
			/* translators: %s: last check time */
			__( '上次检测时间：%s · 可随时点击右上角「立即执行全部检测」触发实时核查。', 'wpicp' ),
			(string) $wpicp_snap['checked_at']
		)
		: __( '尚未执行首页与接入商实时检测，点击右上角「立即执行全部检测」获取首次结果。', 'wpicp' );

	Wenpai_Admin_UI::card_open(
		array(
			'title' => __( '首页备案与接入商实时体检', 'wpicp' ),
			'sub'   => $wpicp_checked_sub,
			'tile'  => false,
		)
	);
	if ( empty( $wpicp_home_snap['checks'] ) && empty( $wpicp_probe_snap ) ) {
		?>
		<div class="wpicp-editor__empty">
			<div class="wpicp-editor__empty-main">
				<?php echo Wenpai_Admin_UI::tile_html( array( 'icon' => 'shield-check' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- safe kit HTML. ?>
				<div>
					<div class="wpicp-editor__empty-title"><?php esc_html_e( '尚未执行首页备案与接入体检', 'wpicp' ); ?></div>
					<div class="wpicp-editor__empty-desc"><?php esc_html_e( '点击右上角「立即执行全部检测」，立即核查首页 ICP 备案号、工信部官方链接、网页标题及保活子域名 DNS 归属。', 'wpicp' ); ?></div>
				</div>
			</div>
			<span class="meta"><?php esc_html_e( '支持每日自动巡检', 'wpicp' ); ?></span>
		</div>
		<?php
	} else {
		$wpicp_access_feed = array();
		if ( ! empty( $wpicp_home_snap['checks'] ) && is_array( $wpicp_home_snap['checks'] ) ) {
			foreach ( $wpicp_home_snap['checks'] as $wpicp_hc ) {
				$wpicp_st            = (string) ( $wpicp_hc['state'] ?? 'warn' );
				$wpicp_access_feed[] = array(
					'tag'   => 'ok' === $wpicp_st ? __( '通过', 'wpicp' ) : ( 'bad' === $wpicp_st ? __( '异常', 'wpicp' ) : __( '待补', 'wpicp' ) ),
					'tone'  => 'ok' === $wpicp_st ? 'ok' : ( 'bad' === $wpicp_st ? 'bad' : 'warn' ),
					'title' => (string) ( $wpicp_hc['label'] ?? '' ),
					'when'  => 'ok' === $wpicp_st ? (string) ( $wpicp_hc['value'] ?? '' ) : '',
					'note'  => 'ok' === $wpicp_st ? '' : trim( (string) ( $wpicp_hc['value'] ?? '' ) . ' · ' . (string) ( $wpicp_hc['detail'] ?? '' ), ' ·' ),
				);
			}
		}
		if ( $wpicp_keep_on && ! empty( $wpicp_probe_snap ) ) {
			$wpicp_dns_ok        = ! empty( $wpicp_probe_snap['ip_matched'] );
			$wpicp_http_ok       = 200 === (int) ( $wpicp_probe_snap['http_code'] ?? 0 ) && empty( $wpicp_probe_snap['blocked'] ) && ! empty( $wpicp_probe_snap['keyword_ok'] );
			$wpicp_access_feed[] = array(
				'tag'   => $wpicp_dns_ok ? __( '通过', 'wpicp' ) : __( '漂移', 'wpicp' ),
				'tone'  => $wpicp_dns_ok ? 'ok' : 'bad',
				'title' => __( '接入商 DNS 解析 IP 校验（A / AAAA / CNAME）', 'wpicp' ),
				'when'  => $wpicp_dns_ok ? ( (string) ( $wpicp_probe_snap['host'] ?? '' ) . ' → ' . (string) ( $wpicp_probe_snap['primary_ip'] ?? '' ) ) : '',
				'note'  => $wpicp_dns_ok ? '' : ( (string) ( $wpicp_probe_snap['primary_ip'] ?? '' ) . ' ' . __( '未命中预期接入商 IP 段', 'wpicp' ) ),
			);
			$wpicp_access_feed[] = array(
				'tag'   => $wpicp_http_ok ? __( '通过', 'wpicp' ) : __( '异常', 'wpicp' ),
				'tone'  => $wpicp_http_ok ? 'ok' : 'bad',
				'title' => __( '保活子域名定时访问与关键词校验', 'wpicp' ),
				'when'  => $wpicp_http_ok ? sprintf( '200 OK · %dms', (int) ( $wpicp_probe_snap['latency_ms'] ?? 0 ) ) : '',
				'note'  => $wpicp_http_ok ? '' : (string) ( $wpicp_probe_snap['result_label'] ?? __( '访问失败', 'wpicp' ) ),
			);
		}
		Wenpai_Admin_UI::tag_feed( array( 'items' => $wpicp_access_feed ) );
	}
	Wenpai_Admin_UI::card_close();

	$wpicp_export_url = function_exists( 'wp_nonce_url' )
		? wp_nonce_url( admin_url( 'admin-post.php?action=wpicp_export_keepalive_html' ), 'wpicp_export_keepalive_html' )
		: '#export-keepalive';
	?>
	<form class="wenpai-stack" method="post" action="<?php echo esc_url( $wpicp_form_action ); ?>">
		<?php
		if ( function_exists( 'settings_fields' ) ) {
			settings_fields( $settings->group() );
		}
		echo $settings->tab_input_html( 'audit_access' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by kit.
		?>
		<input type="hidden" name="_wpicp_section" value="access">
		<?php
		Wenpai_Admin_UI::card_open(
			array(
				'title'             => __( '接入商合规与子域名定时保活配置', 'wpicp' ),
				'sub'               => __( '主站直连原备案服务器时无需开启保活；采用多云或 CDN 时，可开启子域名保活并按天/周低频探测。', 'wpicp' ),
				'tile'              => false,
				'head_control_html' => ! empty( $wpicp_effective['keepalive_enabled'] )
					? Wenpai_Admin_UI::button_html(
						array(
							'label'   => __( '导出单文件保活页 (index.html)', 'wpicp' ),
							'href'    => $wpicp_export_url,
							'variant' => 'ghost',
							'size'    => 'sm',
						)
					)
					: '',
			)
		);
		$settings->render_field( 'home_check_enabled' );
		$settings->render_field( 'keepalive_enabled' );
		$settings->render_field( 'keepalive_url' );
		$settings->render_field( 'expected_provider_ips' );
		$settings->render_field( 'keepalive_interval' );
		$settings->render_field( 'keepalive_keyword' );

		ob_start();
		$settings->render_field( 'access_provider' );
		$settings->render_field( 'alert_email' );
		if ( empty( $wpicp_effective['keepalive_enabled'] ) ) {
			Wenpai_Admin_UI::row(
				array(
					'icon'         => 'cloud',
					'title'        => __( '单文件合规保活落地页模板', 'wpicp' ),
					'desc'         => __( '如需在原接入商服务器部署静态备案落地页，可直接下载单文件 index.html。', 'wpicp' ),
					'control_html' => Wenpai_Admin_UI::button_html(
						array(
							'label'   => __( '导出单文件保活页 (index.html)', 'wpicp' ),
							'href'    => $wpicp_export_url,
							'variant' => 'ghost',
							'size'    => 'sm',
						)
					),
				)
			);
		}
		$wpicp_access_more_html = (string) ob_get_clean();

		Wenpai_Admin_UI::fold_list(
			array(
				'items' => array(
					array(
						'title'     => __( '接入商归属、告警邮箱与保活页导出', 'wpicp' ),
						'desc'      => __( '指定备案所属云服务商、异常告警接收邮箱，或导出单文件保活落地页。', 'wpicp' ),
						'pill'      => array(
							'label' => $wpicp_provider,
							'tone'  => '',
						),
						'body_html' => $wpicp_access_more_html,
					),
				),
			)
		);

		Wenpai_Admin_UI::card_foot(
			array(
				'start'   => true,
				'meta'    => __( '保活子域名对应页面须展示真实合规的主体与备案号，切勿放空白页或无关内容。', 'wpicp' ),
				'actions' => array(
					array(
						'label'   => __( '保存合规与保活配置', 'wpicp' ),
						'type'    => 'submit',
						'variant' => 'secondary',
					),
				),
			)
		);
		Wenpai_Admin_UI::card_close();
		?>
	</form>

	<?php
	if ( $wpicp_keep_on || ! empty( $wpicp_logs ) ) :
		Wenpai_Admin_UI::card_open(
			array(
				'title' => __( '最近保活访问与 DNS 核查日志', 'wpicp' ),
				'tile'  => false,
			)
		);
		if ( empty( $wpicp_logs ) ) :
			?>
		<p class="meta"><?php esc_html_e( '已开启子域名保活，执行首次探测后将在此保留最近 10 次记录。', 'wpicp' ); ?></p>
		<?php else : ?>
		<div class="wenpai-table-wrap">
			<table class="tbl">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( '时间', 'wpicp' ); ?></th>
						<th scope="col"><?php esc_html_e( '目标地址', 'wpicp' ); ?></th>
						<th scope="col"><?php esc_html_e( 'DNS 解析 IP', 'wpicp' ); ?></th>
						<th scope="col"><?php esc_html_e( 'HTTP / 耗时', 'wpicp' ); ?></th>
						<th scope="col"><?php esc_html_e( '校验结果', 'wpicp' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( array_slice( $wpicp_logs, 0, 10 ) as $wpicp_log ) : ?>
						<?php
						$wpicp_l_ok  = ! empty( $wpicp_log['ok'] );
						$wpicp_l_ip  = (string) ( $wpicp_log['primary_ip'] ?? '' );
						$wpicp_l_m   = ! empty( $wpicp_log['ip_matched'] ) ? __( '匹配', 'wpicp' ) : __( '不符', 'wpicp' );
						$wpicp_l_cod = (int) ( $wpicp_log['http_code'] ?? 0 );
						$wpicp_l_ms  = (int) ( $wpicp_log['latency_ms'] ?? 0 );
						?>
						<tr>
							<td><?php echo esc_html( (string) ( $wpicp_log['time'] ?? '' ) ); ?></td>
							<td><code><?php echo esc_html( (string) ( $wpicp_log['url'] ?? '' ) ); ?></code></td>
							<td><?php echo esc_html( $wpicp_l_ip . '（' . $wpicp_l_m . '）' ); ?></td>
							<td><?php echo esc_html( $wpicp_l_cod > 0 ? sprintf( '%d · %dms', $wpicp_l_cod, $wpicp_l_ms ) : __( '连接失败', 'wpicp' ) ); ?></td>
							<td>
								<?php
								$wpicp_pill_html = Wenpai_Admin_UI::pill_html(
									array(
										'text'  => (string) ( $wpicp_log['result_label'] ?? '' ),
										'state' => $wpicp_l_ok ? 'ok' : 'bad',
									)
								);
								echo $wpicp_pill_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by kit.
								?>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php endif; ?>
		<?php
		Wenpai_Admin_UI::card_close();
	endif;

