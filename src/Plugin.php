<?php
/**
 * Main WPICP 4.0 plugin controller and WenPai suite contract provider.
 *
 * @package WenPai\ICP
 */

namespace WenPai\ICP;

use WenPai\ICP\Abilities\AbilitiesRegistrar;
use WenPai\ICP\Admin\AdminPage;
use WenPai\ICP\Admin\EditorAudit;
use WenPai\ICP\Blocks\ComplianceBlocks;
use WenPai\ICP\Compliance\AccessMonitor;
use WenPai\ICP\Compliance\AdLawScanner;
use WenPai\ICP\Compliance\SiteHealthCheck;
use WenPai\ICP\Compliance\WordYeahClient;
use WenPai\ICP\Compliance\WpmindReviewer;
use WenPai\ICP\Frontend\Renderer;
use WenPai\ICP\Media\CertificateWatermark;
use WenPai\ICP\Migration\LegacyMigrator;
use WenPai\ICP\Options\SettingsStore;
use WenPai\ICP\Rest\AuditController;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Bootstraps all WPICP subsystems and registers the 4 WenPai ecosystem filter contracts.
 */
final class Plugin {

	/**
	 * Whether the plugin has already booted.
	 *
	 * @var bool
	 */
	private static $booted = false;

	/**
	 * Boot WPICP subsystems on `plugins_loaded`.
	 *
	 * @return void
	 */
	public static function boot() {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;

		if ( ! class_exists( 'Wenpai_Admin_Settings', false ) && function_exists( 'wenpai_admin_ui_boot' ) ) {
			wenpai_admin_ui_boot();
			if ( function_exists( 'wenpai_admin_ui_complete' ) ) {
				wenpai_admin_ui_complete();
			}
		}

		if ( function_exists( 'add_action' ) ) {
			add_action( 'init', array( __CLASS__, 'load_textdomain' ), 1 );
		}

		SettingsStore::register_hooks();
		LegacyMigrator::register_hooks();
		AdLawScanner::register();
		WordYeahClient::register_hooks();
		AccessMonitor::register_hooks();
		CertificateWatermark::register_hooks();
		SiteHealthCheck::register_hooks();
		Renderer::register_hooks();
		ComplianceBlocks::register_hooks();
		AuditController::register_hooks();
		AbilitiesRegistrar::register_hooks();
		EditorAudit::register_hooks();
		AdminPage::register_hooks();

		self::register_suite_contracts();

		if ( defined( 'WPICP_PLUGIN_BASENAME' ) && defined( 'WPICP_VERSION' ) ) {
			new Updater( WPICP_PLUGIN_BASENAME, WPICP_VERSION );
		}
	}

	/**
	 * Load translations on `init` (avoiding WP 6.7+ early-translation JIT notices).
	 *
	 * @return void
	 */
	public static function load_textdomain() {
		if ( function_exists( 'load_plugin_textdomain' ) && defined( 'WPICP_PLUGIN_BASENAME' ) ) {
			load_plugin_textdomain( 'wpicp', false, dirname( WPICP_PLUGIN_BASENAME ) . '/languages' );
		}
	}

	/**
	 * Register suite-wide filter contracts consumed by WP-China-Yes 4.0 and Bisheng HTML.
	 *
	 * Contracts:
	 *  1. `wenpai_plugin_display`         (consumed in `AdminPage::display_meta()`)
	 *  2. `wpcy_service_status`           (populates `$status['wpicp']` and legacy `$status['compliance']`)
	 *  3. `wenpai_site_diagnostics`       (and `wenpai_admin_ui_site_diagnostics`, secret-free D-54 diagnostics)
	 *  4. `wenpai_site_compliance`        (single source of truth for Bisheng HTML & themes)
	 *  5. `wenpai_ad_law_scan`            (registered in `AdLawScanner::register()`)
	 *  6. `wpmind_ecosystem_integrations` (registers active semantic review integration in WPMind)
	 *
	 * @return void
	 */
	public static function register_suite_contracts() {
		if ( ! function_exists( 'add_filter' ) ) {
			return;
		}

		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Shared WenPai suite contract.
		add_filter( 'wpcy_service_status', array( __CLASS__, 'filter_wpcy_service_status' ), 10, 2 );
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Shared WenPai suite diagnostics contract (D-54).
		add_filter( 'wenpai_site_diagnostics', array( __CLASS__, 'filter_site_diagnostics' ), 10, 1 );
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Shared WenPai suite diagnostics alias (D-54).
		add_filter( 'wenpai_admin_ui_site_diagnostics', array( __CLASS__, 'filter_site_diagnostics' ), 10, 1 );
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Shared WenPai suite contract.
		add_filter( 'wenpai_site_compliance', array( __CLASS__, 'filter_site_compliance' ), 10, 1 );
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Shared WenPai suite contract.
		add_filter( 'wpmind_ecosystem_integrations', array( __CLASS__, 'filter_wpmind_ecosystem_integrations' ), 10, 2 );
	}

	/**
	 * Populate `$status['wpicp']` (and legacy alias `$status['compliance']`) for WP-China-Yes 4.0 Services catalog.
	 *
	 * @param array<string, mixed> $status   Existing service status map.
	 * @param array<string, mixed> $settings WPCY settings snapshot (unused).
	 * @return array<string, mixed>
	 */
	public static function filter_wpcy_service_status( $status, $settings = array() ) {
		unset( $settings );
		if ( ! is_array( $status ) ) {
			$status = array();
		}

		$cfg        = SettingsStore::effective();
		$audit      = SiteHealthCheck::audit( $cfg );
		$display    = AdminPage::display_meta();
		$manage_url = AdminPage::tab_url( 'settings' );

		$parts = array();
		if ( '' !== $cfg['icp_number'] ) {
			$parts[] = (string) $cfg['icp_number'];
		}
		if ( '' !== $cfg['public_security_number'] ) {
			$parts[] = (string) $cfg['public_security_number'];
		}

		if ( ! empty( $parts ) ) {
			$summary = implode( ' · ', $parts );
			$pill    = 'bad' === $audit['overall_state'] ? __( '格式待核', 'wpicp' ) : __( '已公示', 'wpicp' );
			$state   = 'bad' === $audit['overall_state'] ? 'warn' : 'ok';
		} else {
			$summary = sprintf(
				/* translators: %s: plugin brand name */
				__( '已启用%s，待填写 ICP 备案与主体资质', 'wpicp' ),
				$display['brand']
			);
			$pill    = __( '待填写', 'wpicp' );
			$state   = 'warn';
		}

		$entry = array(
			'summary'      => $summary,
			'pill'         => $pill,
			'state'        => $state,
			'action_label' => __( '配置', 'wpicp' ),
			'action_url'   => $manage_url,
		);

		$status['wpicp']      = $entry;
		$status['compliance'] = $entry;

		return $status;
	}

	/**
	 * Build secret-free WPICP diagnostics snapshot shared by `wenpai_site_diagnostics` and Help page.
	 *
	 * Contains zero secrets, tokens, emails, phone numbers, or private endpoints.
	 *
	 * @param array<string, mixed>|null $settings Optional settings snapshot.
	 * @return array{
	 *     slug:string,
	 *     label:string,
	 *     name:string,
	 *     plugin_name:string,
	 *     version:string,
	 *     status:string,
	 *     summary:string,
	 *     items:array<int, array{label:string, value:string, tone?:string}>
	 * }
	 */
	public static function diagnostics_snapshot( ?array $settings = null ) {
		$cfg         = is_array( $settings ) ? SettingsStore::normalize( $settings ) : SettingsStore::effective();
		$audit       = SiteHealthCheck::audit( $cfg );
		$display     = AdminPage::display_meta();
		$plugin_name = AdminPage::footer_plugin_name( $display );
		$version     = defined( 'WPICP_VERSION' ) ? (string) WPICP_VERSION : '4.0.0';
		$status      = (string) $audit['overall_state'];

		$has_icp = '' !== trim( (string) $cfg['icp_number'] );
		$has_mps = '' !== trim( (string) $cfg['public_security_code'] );
		$bad_fmt = false;
		foreach ( $audit['checks'] as $chk ) {
			if ( in_array( (string) $chk['id'], array( 'icp', 'mps' ), true ) && 'bad' === (string) $chk['state'] ) {
				$bad_fmt = true;
				break;
			}
		}

		if ( $bad_fmt ) {
			$filing_value = __( '格式待核对', 'wpicp' );
			$filing_tone  = 'bad';
			$filing_short = __( '备案格式待核对', 'wpicp' );
		} elseif ( $has_icp && $has_mps ) {
			$filing_value = __( '已配置（ICP + 公安备案）', 'wpicp' );
			$filing_tone  = 'ok';
			$filing_short = __( 'ICP 与公安备案已配置', 'wpicp' );
		} elseif ( $has_icp ) {
			$filing_value = __( '已配置 ICP 备案（公安备案未填写）', 'wpicp' );
			$filing_tone  = 'warn';
			$filing_short = __( '已配置 ICP 备案', 'wpicp' );
		} elseif ( $has_mps ) {
			$filing_value = __( '已配置公安备案（ICP 备案未填写）', 'wpicp' );
			$filing_tone  = 'warn';
			$filing_short = __( '已配置公安备案', 'wpicp' );
		} else {
			$filing_value = __( '未填写', 'wpicp' );
			$filing_tone  = 'warn';
			$filing_short = __( '待填写备案号', 'wpicp' );
		}

		$style_map   = array(
			'minimal'  => __( '极简单行', 'wpicp' ),
			'standard' => __( '标准双行', 'wpicp' ),
			'badges'   => __( '含信任徽章', 'wpicp' ),
		);
		$style_label = $style_map[ (string) $cfg['footer_style'] ] ?? $style_map['standard'];
		$bisheng_on  = defined( 'BISHENG_VERSION' ) || class_exists( 'Bisheng_Wenpai_Suite', false )
			|| defined( 'BISHENG_HTML_VERSION' ) || class_exists( 'BishengHtml_Wenpai_Suite', false );
		if ( ! empty( $cfg['auto_footer'] ) ) {
			$output_label = sprintf(
				/* translators: %s: footer style label */
				__( '页脚自动注入（%s）', 'wpicp' ),
				$style_label
			);
		} elseif ( $bisheng_on ) {
			$output_label = __( '笔笙画布接管', 'wpicp' );
		} else {
			$output_label = __( '区块或短代码按需调用', 'wpicp' );
		}
		$badges_mod   = SettingsStore::module_enabled( 'module_badges', $cfg );
		$display_mode = sprintf(
			'%1$s · %2$s',
			$output_label,
			$badges_mod ? __( '证照徽章已开启', 'wpicp' ) : __( '证照徽章未开启', 'wpicp' )
		);

		$adlaw_on = SettingsStore::module_enabled( 'module_adlaw', $cfg ) && ! empty( $cfg['ad_law_enabled'] );
		if ( ! $adlaw_on ) {
			$adlaw_value = __( '未开启', 'wpicp' );
			$adlaw_short = __( '广告法巡检未开启', 'wpicp' );
		} elseif ( ! empty( $cfg['ad_law_remote_sync'] ) ) {
			$adlaw_value = __( '已开启（无言远程词库同步）', 'wpicp' );
			$adlaw_short = __( '广告法巡检已开启', 'wpicp' );
		} else {
			$adlaw_value = __( '已开启（本地内置词库）', 'wpicp' );
			$adlaw_short = __( '广告法巡检已开启（本地）', 'wpicp' );
		}

		$ai_enabled = WpmindReviewer::is_enabled( $cfg );
		$ai_avail   = $ai_enabled && WpmindReviewer::is_wpmind_available();
		if ( ! $ai_enabled ) {
			$wpmind_value = __( '未开启（纯离线）', 'wpicp' );
		} elseif ( $ai_avail ) {
			$wpmind_value = __( '已联动文派心思', 'wpicp' );
		} else {
			$wpmind_value = __( '已开启（文派心思未就绪，已回退离线）', 'wpicp' );
		}

		$wp_ver  = self::wp_version_string();
		$runtime = sprintf( 'WP %s / PHP %s', $wp_ver, PHP_VERSION );

		$items = array(
			array(
				'label' => __( '备案资质状态', 'wpicp' ),
				'value' => $filing_value,
				'tone'  => $filing_tone,
			),
			array(
				'label' => __( '展示与徽章模式', 'wpicp' ),
				'value' => $display_mode,
			),
			array(
				'label' => __( '广告法合规巡检', 'wpicp' ),
				'value' => $adlaw_value,
			),
			array(
				'label' => __( '文派心思 AI 复核', 'wpicp' ),
				'value' => $wpmind_value,
			),
			array(
				'label' => 'WordPress / PHP',
				'value' => $runtime,
			),
		);

		$summary_parts = array( $filing_short, $output_label, $adlaw_short );
		if ( $ai_avail ) {
			$summary_parts[] = __( '已联动文派心思', 'wpicp' );
		}

		return array(
			'slug'        => 'wpicp',
			'label'       => $display['brand'],
			'name'        => $display['brand'],
			'plugin_name' => $plugin_name,
			'version'     => $version,
			'status'      => $status,
			'summary'     => implode( ' · ', $summary_parts ),
			'items'       => $items,
		);
	}

	/**
	 * Filter `wenpai_site_diagnostics` / `wenpai_admin_ui_site_diagnostics` for WPCY Diagnose Hub (D-54).
	 *
	 * @param mixed $entries Existing diagnostic entries.
	 * @return array<int|string, mixed>
	 */
	public static function filter_site_diagnostics( $entries ) {
		$list          = is_array( $entries ) ? $entries : array();
		$list['wpicp'] = self::diagnostics_snapshot();
		return $list;
	}

	/**
	 * Build Help page `Wenpai_Admin_UI::help_page()` diagnostics disclosure card (zero secrets).
	 *
	 * @param array<string, mixed>|null $settings Optional settings snapshot.
	 * @return array<string, mixed>
	 */
	public static function diagnostics_card( ?array $settings = null ) {
		$snap       = self::diagnostics_snapshot( $settings );
		$copy_lines = array(
			'Plugin: ' . $snap['plugin_name'] . ' ' . $snap['version'],
			'Status: ' . $snap['status'],
		);
		foreach ( $snap['items'] as $item ) {
			$copy_lines[] = $item['label'] . ': ' . $item['value'];
		}

		return array(
			'title'     => __( '环境与支持信息', 'wpicp' ),
			'desc'      => __( '提交排查时可一键复制以下摘要', 'wpicp' ),
			'meta'      => sprintf( '%1$s %2$s · PHP %3$s', $snap['plugin_name'], $snap['version'], PHP_VERSION ),
			'icon'      => 'info',
			'items'     => $snap['items'],
			'copy_text' => implode( "\n", $copy_lines ),
			'note'      => __( '仅包含版本、配置状态与运行模式摘要，不含密钥、令牌或联系信息。', 'wpicp' ),
		);
	}

	/**
	 * Return current WordPress version string safely across runtime and unit-test environments.
	 *
	 * @return string
	 */
	private static function wp_version_string() {
		if ( ! empty( $GLOBALS['wp_version'] ) && is_scalar( $GLOBALS['wp_version'] ) ) {
			return trim( (string) $GLOBALS['wp_version'] );
		}
		if ( function_exists( 'get_bloginfo' ) ) {
			$ver = trim( (string) get_bloginfo( 'version' ) );
			if ( '' !== $ver && 0 !== strpos( $ver, 'http' ) ) {
				return $ver;
			}
		}
		return '6.2+';
	}

	/**
	 * Provide authoritative site compliance metadata for `wenpai_site_compliance`.
	 *
	 * Matches `BishengHtml_Wenpai_Suite::site_compliance()` and WPICP 4.0 handoff §4.3.
	 *
	 * @param array<string, mixed> $data Existing compliance array.
	 * @return array<string, mixed>
	 */
	public static function filter_site_compliance( $data = array() ) {
		if ( ! is_array( $data ) ) {
			$data = array();
		}

		$cfg         = SettingsStore::effective();
		$privacy_url = function_exists( 'get_privacy_policy_url' )
			? esc_url_raw( (string) get_privacy_policy_url() )
			: '';

		return array_merge(
			$data,
			array(
				'company_legal_name'     => (string) $cfg['company_legal_name'],
				'icp_number'             => (string) $cfg['icp_number'],
				'public_security_number' => (string) $cfg['public_security_number'],
				'public_security_code'   => (string) $cfg['public_security_code'],
				'province_abbr'          => (string) $cfg['province_abbr'],
				'edi_number'             => (string) $cfg['edi_number'],
				'aigc_number'            => (string) $cfg['aigc_number'],
				'algorithm_number'       => (string) $cfg['algorithm_number'],
				'app_number'             => (string) $cfg['app_number'],
				'miniapp_number'         => (string) $cfg['miniapp_number'],
				'report_email'           => (string) $cfg['report_email'],
				'report_phone'           => (string) $cfg['report_phone'],
				'privacy_url'            => $privacy_url,
				'source'                 => 'wpicp',
				'manage_url'             => AdminPage::tab_url( 'settings' ),
				'wpicp_active'           => true,
			)
		);
	}

	/**
	 * Register WPICP's active semantic review entry in WPMind's ecosystem integrations list.
	 *
	 * @param array<int, array<string, mixed>>        $integrations Existing integration entries.
	 * @param array<string, array<string, int|float>> $by_caller    Optional per-caller stats keyed by slug.
	 * @return array<int, array<string, mixed>>
	 */
	public static function filter_wpmind_ecosystem_integrations( $integrations, $by_caller = array() ) {
		if ( ! is_array( $integrations ) ) {
			$integrations = array();
		}

		if ( ! WpmindReviewer::is_enabled() ) {
			$filtered = array();
			foreach ( $integrations as $item ) {
				if ( is_array( $item ) && isset( $item['slug'] ) && 'wpicp' === (string) $item['slug'] && empty( $item['requests'] ) ) {
					continue;
				}
				$filtered[] = $item;
			}
			return array_values( $filtered );
		}

		$display = AdminPage::display_meta();
		$stats   = is_array( $by_caller ) && isset( $by_caller['wpicp'] ) && is_array( $by_caller['wpicp'] )
			? $by_caller['wpicp']
			: array(
				'requests' => 0,
				'tokens'   => 0,
			);

		$entry = array(
			'slug'         => 'wpicp',
			'name'         => sprintf(
				/* translators: %s: plugin brand name */
				__( '%s（WPICP）', 'wpicp' ),
				$display['brand']
			),
			'desc'         => __( '广告法极限词巡检已开启文派心思语义复核，结合语境剔除明显误报。', 'wpicp' ),
			'feature'      => __( '广告法语义复核', 'wpicp' ),
			'icon'         => 'lock',
			'version'      => defined( 'WPICP_VERSION' ) ? (string) WPICP_VERSION : '4.0.0',
			'settings_url' => AdminPage::tab_url( 'audit', false, array( 'section' => 'adlaw' ) ),
			'requests'     => (int) ( $stats['requests'] ?? 0 ),
			'tokens'       => (int) ( $stats['tokens'] ?? 0 ),
			'active'       => true,
		);

		$replaced = false;
		foreach ( $integrations as $idx => $item ) {
			if ( is_array( $item ) && isset( $item['slug'] ) && 'wpicp' === (string) $item['slug'] ) {
				$integrations[ $idx ] = array_merge( $item, $entry );
				$replaced             = true;
				break;
			}
		}

		if ( ! $replaced ) {
			$integrations[] = $entry;
		}

		return array_values( $integrations );
	}
}
