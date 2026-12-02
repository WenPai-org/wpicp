<?php
/**
 * AccessMonitor DNS/CIDR matching, keepalive HTML generator, logging, and alert threshold.
 *
 * @package WenPai\ICP\Compliance
 */

namespace WenPai\ICP\Compliance;

use WenPai\ICP\Options\BadgeCatalog;
use WenPai\ICP\Options\SettingsStore;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait AccessMonitorNetworkTrait {

	/**
	 * Resolve A / AAAA / CNAME records for a hostname to final IP strings.
	 *
	 * @param string $host Hostname.
	 * @return string[]
	 */
	public static function resolve_host_ips( $host ) {
		$host = trim( strtolower( (string) $host ) );
		if ( '' === $host ) {
			return array();
		}

		$ips = array();
		if ( function_exists( 'dns_get_record' ) ) {
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- DNS lookups can emit warnings on offline hosts.
			$records = @dns_get_record( $host, DNS_A | DNS_AAAA | DNS_CNAME );
			if ( is_array( $records ) ) {
				foreach ( $records as $rec ) {
					if ( isset( $rec['ip'] ) && filter_var( $rec['ip'], FILTER_VALIDATE_IP ) ) {
						$ips[] = $rec['ip'];
					} elseif ( isset( $rec['ipv6'] ) && filter_var( $rec['ipv6'], FILTER_VALIDATE_IP ) ) {
						$ips[] = $rec['ipv6'];
					} elseif ( isset( $rec['target'] ) && '' !== (string) $rec['target'] && $rec['target'] !== $host ) {
						// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
						$sub = @dns_get_record( (string) $rec['target'], DNS_A | DNS_AAAA );
						if ( is_array( $sub ) ) {
							foreach ( $sub as $srec ) {
								if ( isset( $srec['ip'] ) && filter_var( $srec['ip'], FILTER_VALIDATE_IP ) ) {
									$ips[] = $srec['ip'];
								} elseif ( isset( $srec['ipv6'] ) && filter_var( $srec['ipv6'], FILTER_VALIDATE_IP ) ) {
									$ips[] = $srec['ipv6'];
								}
							}
						}
					}
				}
			}
		}

		if ( empty( $ips ) && function_exists( 'gethostbynamel' ) ) {
			$fallback = gethostbynamel( $host );
			if ( is_array( $fallback ) ) {
				$ips = $fallback;
			}
		}

		return array_values( array_unique( $ips ) );
	}

	/**
	 * Parse comma/newline-separated expected IP / CIDR list.
	 *
	 * @param string $raw Raw input string.
	 * @return string[]
	 */
	public static function parse_expected_ips( $raw ) {
		$parts = preg_split( '/[\s,，;；]+/', trim( (string) $raw ) );
		if ( ! is_array( $parts ) ) {
			return array();
		}
		$out = array();
		foreach ( $parts as $item ) {
			$item = trim( (string) $item );
			if ( '' !== $item ) {
				$out[] = $item;
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Test whether any resolved IP matches at least one expected IP or CIDR range.
	 *
	 * @param string[] $resolved Resolved IPs.
	 * @param string[] $expected Expected IPs or CIDRs.
	 * @return bool
	 */
	public static function any_ip_matches( array $resolved, array $expected ) {
		foreach ( $resolved as $ip ) {
			foreach ( $expected as $rule ) {
				if ( self::ip_in_rule( $ip, $rule ) ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * Match a single IPv4/IPv6 address against an exact IP or CIDR notation.
	 *
	 * @param string $ip   IP address.
	 * @param string $rule Exact IP or CIDR (e.g. `47.115.120.0/24`).
	 * @return bool
	 */
	public static function ip_in_rule( $ip, $rule ) {
		$ip   = trim( (string) $ip );
		$rule = trim( (string) $rule );
		if ( '' === $ip || '' === $rule ) {
			return false;
		}
		if ( false === strpos( $rule, '/' ) ) {
			return strtolower( $ip ) === strtolower( $rule );
		}

		list( $subnet, $prefix ) = array_pad( explode( '/', $rule, 2 ), 2, '' );
		if ( '' === $prefix || ! is_numeric( $prefix ) ) {
			return false;
		}
		$prefix_len = (int) $prefix;

		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		$ip_bin = @inet_pton( $ip );
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		$sub_bin = @inet_pton( $subnet );
		if ( false === $ip_bin || false === $sub_bin || strlen( $ip_bin ) !== strlen( $sub_bin ) ) {
			return false;
		}

		$max_bits = strlen( $ip_bin ) * 8;
		if ( $prefix_len < 0 || $prefix_len > $max_bits ) {
			return false;
		}

		$full_bytes = intdiv( $prefix_len, 8 );
		$rem_bits   = $prefix_len % 8;

		if ( $full_bytes > 0 && substr( $ip_bin, 0, $full_bytes ) !== substr( $sub_bin, 0, $full_bytes ) ) {
			return false;
		}
		if ( $rem_bits > 0 ) {
			$mask = ( 0xFF << ( 8 - $rem_bits ) ) & 0xFF;
			if ( ( ord( $ip_bin[ $full_bytes ] ) & $mask ) !== ( ord( $sub_bin[ $full_bytes ] ) & $mask ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Detect cloud provider blocking / cancellation splash screen phrases.
	 *
	 * @param string $html Response HTML.
	 * @return bool
	 */
	public static function contains_block_phrase( $html ) {
		foreach ( self::BLOCK_PHRASES as $phrase ) {
			if ( false !== mb_stripos( (string) $html, $phrase ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Generate a standalone, zero-dependency static HTML landing page (`index.html`)
	 * ready to deploy on the filing provider's mainland server for keepalive verification.
	 *
	 * @param array<string, mixed>|null $settings Optional settings snapshot.
	 * @return string
	 */
	public static function generate_keepalive_html( ?array $settings = null ) {
		$cfg       = is_array( $settings ) ? SettingsStore::normalize( $settings ) : SettingsStore::effective();
		$site_name = '' !== trim( (string) $cfg['icp_site_name'] )
			? trim( (string) $cfg['icp_site_name'] )
			: ( function_exists( 'get_bloginfo' ) ? (string) get_bloginfo( 'name' ) : '网站合规公示' );
		$company   = trim( (string) $cfg['company_legal_name'] );
		$icp       = trim( (string) $cfg['icp_number'] );
		$mps_info  = BadgeCatalog::parse_mps( (string) $cfg['public_security_code'], (string) $cfg['province_abbr'] );
		$mps_text  = $mps_info['formatted'];
		$mps_url   = $mps_info['url'];
		$home_url  = function_exists( 'home_url' ) ? home_url( '/' ) : '/';
		$email     = trim( (string) $cfg['report_email'] );
		$phone     = trim( (string) $cfg['report_phone'] );
		$year      = function_exists( 'wp_date' ) ? wp_date( 'Y' ) : gmdate( 'Y' );

		$lines   = array();
		$lines[] = '<!DOCTYPE html>';
		$lines[] = '<html lang="zh-CN">';
		$lines[] = '<head>';
		$lines[] = '<meta charset="utf-8">';
		$lines[] = '<meta name="viewport" content="width=device-width, initial-scale=1">';
		$lines[] = '<title>' . esc_html( $site_name ) . '</title>';
		$lines[] = '<style>body{margin:0;min-height:100vh;display:flex;flex-direction:column;justify-content:space-between;font-family:-apple-system,BlinkMacSystemFont,"PingFang SC","Microsoft YaHei",sans-serif;background:#f7f8fa;color:#1f2329}main{max-width:680px;margin:12vh auto 0;padding:32px;background:#fff;border:1px solid #e5e7eb;border-radius:12px}h1{margin:0 0 12px;font-size:22px;font-weight:500}p{margin:0 0 12px;line-height:1.7;color:#4b5563;font-size:14px}a.btn{display:inline-block;margin-top:8px;padding:8px 18px;border-radius:6px;background:#2563eb;color:#fff;text-decoration:none;font-size:14px}footer{padding:24px 16px;text-align:center;font-size:13px;color:#6b7280;line-height:1.8}footer a{color:#4b5563;text-decoration:none}footer a:hover{text-decoration:underline}</style>';
		$lines[] = '</head>';
		$lines[] = '<body>';
		$lines[] = '<main>';
		$lines[] = '<h1>' . esc_html( $site_name ) . '</h1>';
		if ( '' !== $company ) {
			$lines[] = '<p>主办单位：' . esc_html( $company ) . '</p>';
		}
		$lines[] = '<p>本页面为站点备案与合规主体公示入口，如需浏览完整内容请前往主站。</p>';
		if ( '' !== $email || '' !== $phone ) {
			$contact = array();
			if ( '' !== $email ) {
				$contact[] = '举报邮箱：' . esc_html( $email );
			}
			if ( '' !== $phone ) {
				$contact[] = '联系电话：' . esc_html( $phone );
			}
			$lines[] = '<p>' . implode( ' · ', $contact ) . '</p>';
		}
		$lines[] = '<a class="btn" href="' . esc_url( $home_url ) . '">访问主站</a>';
		$lines[] = '</main>';
		$lines[] = '<footer>';
		$foot    = array();
		if ( '' !== $company ) {
			$foot[] = '&copy; ' . esc_html( $year ) . ' ' . esc_html( $company );
		}
		if ( '' !== $icp ) {
			$foot[] = '<a href="https://beian.miit.gov.cn/" target="_blank" rel="noopener noreferrer">' . esc_html( $icp ) . '</a>';
		}
		if ( '' !== $mps_text ) {
			$foot[] = '<a href="' . esc_url( $mps_url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $mps_text ) . '</a>';
		}
		$lines[] = implode( ' | ', $foot );
		$lines[] = '</footer>';
		$lines[] = '</body>';
		$lines[] = '</html>';

		return implode( "\n", $lines ) . "\n";
	}

	/**
	 * Append a keepalive probe result to the rolling 10-entry log option.
	 *
	 * @param array<string, mixed> $probe Probe result.
	 * @return void
	 */
	private static function append_log( array $probe ) {
		if ( ! function_exists( 'update_option' ) ) {
			return;
		}
		$logs = self::recent_logs();
		array_unshift(
			$logs,
			array(
				'time'         => (string) $probe['time'],
				'url'          => (string) $probe['url'],
				'primary_ip'   => (string) $probe['primary_ip'],
				'ip_matched'   => ! empty( $probe['ip_matched'] ),
				'http_code'    => (int) $probe['http_code'],
				'latency_ms'   => (int) $probe['latency_ms'],
				'ok'           => ! empty( $probe['ok'] ),
				'result_label' => (string) $probe['result_label'],
			)
		);
		update_option( self::LOGS_OPTION, array_slice( $logs, 0, 10 ), false );
	}

	/**
	 * Track consecutive failures and notify admin email after 2 failures (cooldown 24h).
	 *
	 * @param string[]             $issues Detected issue descriptions.
	 * @param array<string, mixed> $cfg    Normalized settings.
	 * @return void
	 */
	private static function handle_alert_threshold( array $issues, array $cfg ) {
		if ( empty( $issues ) ) {
			update_option( self::FAIL_COUNT_OPTION, 0, false );
			return;
		}

		$count = (int) get_option( self::FAIL_COUNT_OPTION, 0 ) + 1;
		update_option( self::FAIL_COUNT_OPTION, $count, false );

		if ( $count < 2 || ! function_exists( 'wp_mail' ) ) {
			return;
		}

		$to = trim( (string) $cfg['alert_email'] );
		if ( '' === $to ) {
			$to = (string) get_option( 'admin_email', '' );
		}
		if ( '' === $to ) {
			return;
		}

		$cooldown_key = 'wpicp_access_alert_sent';
		if ( function_exists( 'get_transient' ) && get_transient( $cooldown_key ) ) {
			return;
		}

		$site    = function_exists( 'get_bloginfo' ) ? (string) get_bloginfo( 'name' ) : 'WordPress';
		$subject = sprintf(
			/* translators: %s: site name */
			__( '[%s] 备案首页自检或接入商保活异常提醒', 'wpicp' ),
			$site
		);
		$message = __( '文派备案（WPICP）连续检测到以下合规或接入异常，请在接入商常规整改期内（通常 5 个工作日）及时核对：', 'wpicp' )
			. "\n\n- " . implode( "\n- ", $issues ) . "\n";

		wp_mail( $to, $subject, $message );
		if ( function_exists( 'set_transient' ) ) {
			set_transient( $cooldown_key, 1, DAY_IN_SECONDS );
		}
	}
}
