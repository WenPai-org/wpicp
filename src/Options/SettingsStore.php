<?php
/**
 * Structured settings store, multisite inheritance, and bidirectional core sync.
 *
 * @package WenPai\ICP
 */

namespace WenPai\ICP\Options;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Single source of truth for `wpicp_settings` and `wpicp_network_settings`.
 */
class SettingsStore {

	use SettingsNormalizeTrait;
	use SettingsSyncTrait;
	use SettingsFrameworkFilingTrait;
	use SettingsFrameworkAuditTrait;

	const OPTION_SITE    = 'wpicp_settings';
	const OPTION_NETWORK = 'wpicp_network_settings';
	const SCHEMA_VERSION = 1;

	/**
	 * Re-entrancy lock preventing infinite recursion across bidirectional option hooks.
	 *
	 * @var bool
	 */
	private static $syncing = false;

	/**
	 * Whether bidirectional hooks have been attached.
	 *
	 * @var bool
	 */
	private static $hooked = false;

	/**
	 * Register option synchronization and multisite option bridge hooks.
	 *
	 * @return void
	 */
	public static function register_hooks() {
		if ( self::$hooked || ! function_exists( 'add_action' ) ) {
			return;
		}
		self::$hooked = true;

		if ( function_exists( 'add_filter' ) ) {
			add_filter( 'pre_update_option_' . self::OPTION_SITE, array( MultisiteStore::class, 'filter_pre_update_site_option' ), 10, 2 );
		}
		add_action( 'add_option_' . self::OPTION_SITE, array( __CLASS__, 'on_site_option_added' ), 10, 2 );
		add_action( 'update_option_' . self::OPTION_SITE, array( __CLASS__, 'on_site_option_updated' ), 10, 2 );

		add_action( 'add_site_option_' . self::OPTION_NETWORK, array( __CLASS__, 'on_network_option_saved' ), 10, 2 );
		add_action( 'update_site_option_' . self::OPTION_NETWORK, array( __CLASS__, 'on_network_option_updated' ), 10, 3 );

		add_action( 'add_option_zh_cn_l10n_icp_num', array( __CLASS__, 'on_core_icp_added' ), 10, 2 );
		add_action( 'update_option_zh_cn_l10n_icp_num', array( __CLASS__, 'on_core_icp_updated' ), 10, 2 );

		add_action( 'add_option_cn_icp', array( __CLASS__, 'on_core_icp_added' ), 10, 2 );
		add_action( 'update_option_cn_icp', array( __CLASS__, 'on_core_icp_updated' ), 10, 2 );

		add_action( 'add_option_cn_ga', array( __CLASS__, 'on_core_mps_added' ), 10, 2 );
		add_action( 'update_option_cn_ga', array( __CLASS__, 'on_core_mps_updated' ), 10, 2 );

		if ( function_exists( 'is_multisite' ) && is_multisite() ) {
			add_filter( 'pre_option_' . self::OPTION_NETWORK, array( __CLASS__, 'bridge_get_network_option' ) );
			add_filter( 'pre_update_option_' . self::OPTION_NETWORK, array( __CLASS__, 'bridge_update_network_option' ), 10, 2 );
		}
	}

	/**
	 * Default structured settings array.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults() {
		return array(
			'icp_number'             => '',
			'icp_site_name'          => '',
			'province_abbr'          => '',
			'public_security_code'   => '',
			'public_security_number' => '',
			'company_legal_name'     => '',
			'edi_number'             => '',
			'aigc_number'            => '',
			'algorithm_number'       => '',
			'app_number'             => '',
			'miniapp_number'         => '',
			'report_email'           => '',
			'report_phone'           => '',
			'custom_licenses'        => array(),
			'selected_presets'       => array(),
			'certificates'           => array(),
			'certificate_click_mode' => 'lightbox',
			'certificates_page'      => '',
			'cert_watermark_enabled' => true,
			'cert_watermark_text'    => '仅供 {site_name} 官网亮照公示使用，他用无效',
			'cert_watermark_layout'  => 'tile',
			'cert_watermark_tone'    => 'standard',
			'cert_watermark_engine'  => 'server',
			'cert_anti_save'         => true,
			'badges'                 => array(),
			'auto_footer'            => false,
			'footer_style'           => 'standard',
			'footer_align'           => 'center',
			'footer_separator'       => '|',
			'footer_items'           => array(
				'company',
				'icp',
				'mps',
				'edi',
				'aigc',
				'algorithm',
				'report',
				'policy',
				'certificates',
			),
			'default_image_size'     => 'thumbnail',
			'custom_css_class'       => '',
			'allow_subsite_override' => true,
			'clean_on_uninstall'     => false,
			'access_provider'        => 'aliyun',
			'home_check_enabled'     => true,
			'keepalive_enabled'      => false,
			'keepalive_url'          => '',
			'expected_provider_ips'  => '',
			'keepalive_interval'     => '3d',
			'keepalive_keyword'      => '',
			'alert_email'            => '',
			'ad_law_enabled'         => true,
			'ad_law_remote_sync'     => true,
			'ad_law_sync_interval'   => 'weekly',
			'ad_law_rule_groups'     => array( 'absolute', 'promise', 'authority' ),
			'ad_law_editor_panel'    => true,
			'ad_law_scan_post_types' => array( 'post', 'page' ),
			'ad_law_allowlist'       => array(),
			'ai_engine'              => 'offline',
			'ai_review_enabled'      => false,
			'wpcy_suite_compliance_sync' => false,
			'adlaw_wpmind_review'        => false,
			'module_badges'          => false,
			'module_access'          => false,
			'module_adlaw'           => false,
		);
	}

	/**
	 * List of optional feature module setting keys.
	 *
	 * @return string[]
	 */
	public static function optional_modules() {
		return array( 'module_badges', 'module_access', 'module_adlaw' );
	}

	/**
	 * Whether a given optional feature module is currently enabled.
	 *
	 * @param string                    $module Module key (`module_badges`, `module_access`, `module_adlaw`).
	 * @param array<string, mixed>|null $cfg    Optional settings snapshot.
	 * @return bool
	 */
	public static function module_enabled( $module, ?array $cfg = null ) {
		if ( ! in_array( (string) $module, self::optional_modules(), true ) ) {
			return false;
		}
		$settings = is_array( $cfg ) ? $cfg : self::effective();
		return ! empty( $settings[ $module ] ) && '0' !== (string) $settings[ $module ];
	}

	/**
	 * Whether subsites are permitted to override network defaults on Multisite.
	 *
	 * @return bool
	 */
	public static function allows_subsite_override() {
		if ( ! function_exists( 'is_multisite' ) || ! is_multisite() ) {
			return true;
		}
		$net = function_exists( 'get_site_option' ) ? get_site_option( self::OPTION_NETWORK, null ) : null;
		if ( is_array( $net ) && array_key_exists( 'allow_subsite_override', $net ) ) {
			return ! empty( $net['allow_subsite_override'] ) && '0' !== (string) $net['allow_subsite_override'];
		}
		$legacy = function_exists( 'get_site_option' ) ? get_site_option( 'wpicp_allow_subsite_override', '1' ) : '1';
		return '0' !== (string) $legacy;
	}

	/**
	 * Return effective settings for the current blog/site context.
	 *
	 * @return array<string, mixed>
	 */
	public static function effective() {
		$is_ms = function_exists( 'is_multisite' ) && is_multisite();
		if ( $is_ms ) {
			$net_raw  = function_exists( 'get_site_option' ) ? get_site_option( self::OPTION_NETWORK, null ) : null;
			$net_norm = is_array( $net_raw ) ? self::normalize( $net_raw ) : self::fallback_from_legacy( true );
			if ( ! self::allows_subsite_override() ) {
				return self::normalize( MultisiteStore::apply_locks_to_effective( $net_norm, $net_norm ) );
			}
			$site_raw = get_option( self::OPTION_SITE, null );
			$merged   = is_array( $site_raw ) ? array_merge( $net_norm, $site_raw ) : $net_norm;
			return self::normalize( MultisiteStore::apply_locks_to_effective( $merged, $net_norm ) );
		}

		$site_raw = get_option( self::OPTION_SITE, null );
		$base     = is_array( $site_raw ) ? self::normalize( $site_raw ) : self::fallback_from_legacy( false );
		return self::normalize( MultisiteStore::apply_locks_to_effective( $base, array() ) );
	}

	/**
	 * Persist site-level settings and mirror to WordPress Core & legacy option keys.
	 *
	 * @param array<string, mixed> $values Partial or complete settings map.
	 * @return array<string, mixed> Normalized stored settings.
	 */
	public static function save_site( array $values ) {
		if ( array_key_exists( 'ai_review_enabled', $values ) && ! array_key_exists( 'ai_engine', $values ) ) {
			$values['ai_engine'] = ( ! empty( $values['ai_review_enabled'] ) && '0' !== (string) $values['ai_review_enabled'] ) ? 'wpmind' : 'offline';
		} elseif ( array_key_exists( 'ai_engine', $values ) && ! array_key_exists( 'ai_review_enabled', $values ) ) {
			$values['ai_review_enabled'] = 'wpmind' === (string) $values['ai_engine'];
		}
		$current = get_option( self::OPTION_SITE, array() );
		$cur_arr = is_array( $current ) ? $current : array();
		$values  = MultisiteStore::filter_subsite_save( $values, $cur_arr );
		$merged  = array_merge( $cur_arr, $values );
		$clean   = self::normalize( $merged );
		update_option( self::OPTION_SITE, $clean );
		self::mirror_to_core_and_legacy( $clean, false );
		return $clean;
	}

	/**
	 * Persist network-level settings and mirror to legacy network option keys.
	 *
	 * @param array<string, mixed> $values Partial or complete settings map.
	 * @return array<string, mixed> Normalized stored settings.
	 */
	public static function save_network( array $values ) {
		if ( array_key_exists( 'ai_review_enabled', $values ) && ! array_key_exists( 'ai_engine', $values ) ) {
			$values['ai_engine'] = ( ! empty( $values['ai_review_enabled'] ) && '0' !== (string) $values['ai_review_enabled'] ) ? 'wpmind' : 'offline';
		} elseif ( array_key_exists( 'ai_engine', $values ) && ! array_key_exists( 'ai_review_enabled', $values ) ) {
			$values['ai_review_enabled'] = 'wpmind' === (string) $values['ai_engine'];
		}
		$current = function_exists( 'get_site_option' ) ? get_site_option( self::OPTION_NETWORK, array() ) : array();
		$merged  = is_array( $current ) ? array_merge( $current, $values ) : $values;
		$clean   = self::normalize( $merged );
		if ( function_exists( 'update_site_option' ) ) {
			update_site_option( self::OPTION_NETWORK, $clean );
		}
		MultisiteStore::save_network_values( $clean );
		self::mirror_to_core_and_legacy( $clean, true );
		return $clean;
	}
}
