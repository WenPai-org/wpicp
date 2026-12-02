<?php
/**
 * AccessMonitor homepage inspection and keepalive HTTP probing.
 *
 * @package WenPai\ICP\Compliance
 */

namespace WenPai\ICP\Compliance;

use WenPai\ICP\Options\SettingsStore;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait AccessMonitorProbeTrait {

	/**
	 * Execute homepage check and/or keepalive probe, persist snapshot & logs, and fire throttled alerts.
	 *
	 * @param array<string, mixed>|null $settings      Optional settings override.
	 * @param bool                      $run_home      Whether to inspect homepage HTML.
	 * @param bool                      $run_keepalive Whether to probe keepalive subdomain.
	 * @return array<string, mixed>
	 */
	public static function run_all_checks( ?array $settings = null, $run_home = true, $run_keepalive = true ) {
		$cfg      = is_array( $settings ) ? SettingsStore::normalize( $settings ) : SettingsStore::effective();
		$prev     = self::last_status();
		$now_str  = function_exists( 'wp_date' ) ? wp_date( 'Y-m-d H:i' ) : gmdate( 'Y-m-d H:i' );
		$snapshot = array_merge(
			array(
				'checked_at' => $now_str,
				'home'       => isset( $prev['home'] ) && is_array( $prev['home'] ) ? $prev['home'] : array(),
				'keepalive'  => isset( $prev['keepalive'] ) && is_array( $prev['keepalive'] ) ? $prev['keepalive'] : array(),
			),
			array( 'checked_at' => $now_str )
		);

		$issues = array();

		if ( $run_home ) {
			$home_url         = function_exists( 'home_url' ) ? home_url( '/' ) : '';
			$snapshot['home'] = self::check_homepage_url( $home_url, $cfg );
			if ( empty( $snapshot['home']['ok'] ) ) {
				$issues[] = isset( $snapshot['home']['summary'] ) ? (string) $snapshot['home']['summary'] : __( '首页备案自检存在异常', 'wpicp' );
			}
		}

		if ( $run_keepalive && ! empty( $cfg['keepalive_enabled'] ) && '' !== trim( (string) $cfg['keepalive_url'] ) ) {
			$probe                 = self::probe_keepalive_url( (string) $cfg['keepalive_url'], $cfg );
			$snapshot['keepalive'] = $probe;
			self::append_log( $probe );
			if ( empty( $probe['ok'] ) ) {
				$issues[] = isset( $probe['summary'] ) ? (string) $probe['summary'] : __( '保活子域名检测未通过', 'wpicp' );
			}
		}

		if ( function_exists( 'update_option' ) ) {
			update_option( self::STATUS_OPTION, $snapshot, false );
			self::handle_alert_threshold( $issues, $cfg );
		}

		return $snapshot;
	}

	/**
	 * Pure-function inspection of homepage HTML against MIIT compliance rules.
	 *
	 * @param string               $html       Raw HTML document.
	 * @param int                  $status     HTTP status code.
	 * @param int                  $latency_ms Elapsed milliseconds.
	 * @param array<string, mixed> $cfg        Normalized settings.
	 * @return array<string, mixed>
	 */
	public static function inspect_homepage_html( $html, $status, $latency_ms, array $cfg ) {
		$body      = (string) $html;
		$icp       = trim( (string) $cfg['icp_number'] );
		$site_name = trim( (string) $cfg['icp_site_name'] );
		$blocked   = self::contains_block_phrase( $body );

		$http_ok = ( 200 === (int) $status ) && ! $blocked && '' !== trim( $body );
		$icp_ok  = '' === $icp || false !== mb_strpos( $body, $icp );

		$has_official_link = (bool) preg_match( '#https?://beian\.miit\.gov\.cn/?#i', $body );
		$has_legacy_link   = (bool) preg_match( '#miitbeian\.gov\.cn#i', $body );
		$link_ok           = '' === $icp || ( $has_official_link && ! $has_legacy_link );

		$page_title = '';
		if ( preg_match( '#<title[^>]*>(.*?)</title>#is', $body, $m ) ) {
			$page_title = trim( html_entity_decode( wp_strip_all_tags( $m[1] ), ENT_QUOTES, 'UTF-8' ) );
		}
		$title_ok = '' === $site_name || ( '' !== $page_title && false !== mb_strpos( $page_title, $site_name ) );

		$checks = array(
			array(
				'id'     => 'http',
				'label'  => __( '首页 HTTP 可达性（无空壳/阻断页）', 'wpicp' ),
				'state'  => $http_ok ? 'ok' : 'bad',
				'value'  => $http_ok
					? sprintf( '200 OK · %dms', (int) $latency_ms )
					: ( $blocked ? __( '检测到疑似阻断页特征词', 'wpicp' ) : sprintf( 'HTTP %d', (int) $status ) ),
				'detail' => $http_ok ? '' : __( '请核查站点是否可公开访问且未出现云厂商阻断页。', 'wpicp' ),
			),
			array(
				'id'     => 'icp_present',
				'label'  => __( '首页底部 ICP 备案号悬挂', 'wpicp' ),
				'state'  => '' === $icp ? 'warn' : ( $icp_ok ? 'ok' : 'bad' ),
				'value'  => '' === $icp ? __( '未登记备案号', 'wpicp' ) : ( $icp_ok ? $icp : __( '首页未检出', 'wpicp' ) ),
				'detail' => $icp_ok ? '' : __( '请在「前台展示」开启自动页脚注入或在主题页脚插入 [wpicp]。', 'wpicp' ),
			),
			array(
				'id'     => 'miit_link',
				'label'  => __( '工信部官方超链接规范（无旧域名死链）', 'wpicp' ),
				'state'  => '' === $icp ? 'warn' : ( $link_ok ? 'ok' : 'bad' ),
				'value'  => $has_legacy_link
					? __( '存在已停用旧域名 miitbeian.gov.cn', 'wpicp' )
					: ( $has_official_link ? 'https://beian.miit.gov.cn/' : __( '缺少官方链接', 'wpicp' ) ),
				'detail' => $link_ok ? '' : __( '备案号须链接至 https://beian.miit.gov.cn/，不可使用旧域名。', 'wpicp' ),
			),
			array(
				'id'     => 'title_match',
				'label'  => __( '首页 <title> 与工信部登记名称一致性', 'wpicp' ),
				'state'  => '' === $site_name ? 'ok' : ( $title_ok ? 'ok' : 'warn' ),
				'value'  => '' === $site_name
					? __( '未指定核对名', 'wpicp' )
					: ( $title_ok
						? sprintf(
							/* translators: %s: registered site name */
							__( '含「%s」', 'wpicp' ),
							$site_name
						)
						: __( '标题未含备案名', 'wpicp' ) ),
				'detail' => $title_ok ? '' : __( '首页标题建议完整包含工信部登记的网站名称。', 'wpicp' ),
			),
		);

		$passed = 0;
		foreach ( $checks as $chk ) {
			if ( 'ok' === $chk['state'] ) {
				++$passed;
			}
		}

		$all_ok = $http_ok && $icp_ok && $link_ok && $title_ok;

		return array(
			'ok'         => $all_ok,
			'passed'     => $passed,
			'total'      => count( $checks ),
			'http_code'  => (int) $status,
			'latency_ms' => (int) $latency_ms,
			'checks'     => $checks,
			'summary'    => $all_ok
				? __( '首页 4 项备案规范检测全部通过。', 'wpicp' )
				: __( '首页备案公示或标题一致性存在待修正项。', 'wpicp' ),
		);
	}

	/**
	 * Fetch live homepage URL and run compliance inspection.
	 *
	 * @param string               $url Homepage URL.
	 * @param array<string, mixed> $cfg Normalized settings.
	 * @return array<string, mixed>
	 */
	public static function check_homepage_url( $url, array $cfg ) {
		if ( '' === trim( $url ) || ! function_exists( 'wp_safe_remote_get' ) ) {
			return self::inspect_homepage_html( '', 0, 0, $cfg );
		}

		$start    = microtime( true );
		$response = wp_safe_remote_get(
			$url,
			array(
				'timeout'     => 10,
				'redirection' => 2,
				'sslverify'   => true,
				'user-agent'  => 'WPICP-ComplianceCheck/' . ( defined( 'WPICP_VERSION' ) ? WPICP_VERSION : '4.0.0' ),
			)
		);
		$elapsed  = (int) round( ( microtime( true ) - $start ) * 1000 );

		if ( is_wp_error( $response ) ) {
			return self::inspect_homepage_html( '', 0, $elapsed, $cfg );
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = (string) wp_remote_retrieve_body( $response );
		return self::inspect_homepage_html( $body, $code, $elapsed, $cfg );
	}

	/**
	 * Probe keepalive subdomain DNS IP match and HTTP 200 + keyword response.
	 *
	 * @param string               $url Keepalive subdomain URL.
	 * @param array<string, mixed> $cfg Normalized settings.
	 * @return array<string, mixed>
	 */
	public static function probe_keepalive_url( $url, array $cfg ) {
		$host       = (string) wp_parse_url( $url, PHP_URL_HOST );
		$resolved   = self::resolve_host_ips( $host );
		$expected   = self::parse_expected_ips( (string) $cfg['expected_provider_ips'] );
		$ip_matched = empty( $expected ) ? ! empty( $resolved ) : self::any_ip_matches( $resolved, $expected );
		$primary_ip = ! empty( $resolved ) ? $resolved[0] : __( '解析失败', 'wpicp' );
		$keyword    = trim( (string) $cfg['keepalive_keyword'] );
		if ( '' === $keyword ) {
			$keyword = trim( (string) $cfg['icp_number'] );
		}

		$http_code  = 0;
		$latency_ms = 0;
		$body       = '';
		if ( function_exists( 'wp_safe_remote_get' ) ) {
			$start      = microtime( true );
			$response   = wp_safe_remote_get(
				$url,
				array(
					'timeout'     => 10,
					'redirection' => 2,
					'sslverify'   => true,
					'user-agent'  => 'WordYeah-ComplianceProbe/' . ( defined( 'WPICP_VERSION' ) ? WPICP_VERSION : '4.0.0' ),
				)
			);
			$latency_ms = (int) round( ( microtime( true ) - $start ) * 1000 );
			if ( ! is_wp_error( $response ) ) {
				$http_code = (int) wp_remote_retrieve_response_code( $response );
				$body      = (string) wp_remote_retrieve_body( $response );
			}
		}

		$blocked    = self::contains_block_phrase( $body );
		$keyword_ok = '' === $keyword || false !== mb_strpos( $body, $keyword );
		$http_ok    = ( 200 === $http_code ) && ! $blocked && $keyword_ok;
		$overall_ok = $ip_matched && $http_ok;

		$result_label = __( '正常 · 含备案号', 'wpicp' );
		if ( ! $ip_matched ) {
			$result_label = __( 'DNS IP 漂移', 'wpicp' );
		} elseif ( $blocked ) {
			$result_label = __( '命中阻断特征词', 'wpicp' );
		} elseif ( 200 !== $http_code ) {
			$result_label = sprintf( 'HTTP %d', $http_code );
		} elseif ( ! $keyword_ok ) {
			$result_label = __( '未检出校验关键词', 'wpicp' );
		}

		$now_str = function_exists( 'wp_date' ) ? wp_date( 'Y-m-d H:i' ) : gmdate( 'Y-m-d H:i' );

		return array(
			'ok'           => $overall_ok,
			'time'         => $now_str,
			'url'          => $url,
			'host'         => $host,
			'resolved_ips' => $resolved,
			'primary_ip'   => $primary_ip,
			'ip_matched'   => $ip_matched,
			'http_code'    => $http_code,
			'latency_ms'   => $latency_ms,
			'keyword_ok'   => $keyword_ok,
			'blocked'      => $blocked,
			'result_label' => $result_label,
			'summary'      => $overall_ok
				? sprintf(
					/* translators: 1: host, 2: IP */
					__( '%1$s 解析至 %2$s 且保活访问 200 OK。', 'wpicp' ),
					$host,
					$primary_ip
				)
				: sprintf(
					/* translators: 1: host, 2: failure reason */
					__( '保活子域名 %1$s 异常：%2$s', 'wpicp' ),
					$host,
					$result_label
				),
		);
	}
}
