<?php
/**
 * Bidirectional core/legacy option sync and multisite bridge for SettingsStore.
 *
 * @package WenPai\ICP
 */

namespace WenPai\ICP\Options;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Option hook handlers and core/legacy mirror sync helpers for SettingsStore.
 */
trait SettingsSyncTrait {

	/**
	 * Callback when `wpicp_settings` is added.
	 *
	 * @param string $option Option name.
	 * @param mixed  $value  Stored value.
	 * @return void
	 */
	public static function on_site_option_added( $option, $value ) {
		unset( $option );
		self::handle_site_saved( $value );
	}

	/**
	 * Callback when `wpicp_settings` is updated.
	 *
	 * @param mixed $old_value Old value.
	 * @param mixed $value     New value.
	 * @return void
	 */
	public static function on_site_option_updated( $old_value, $value ) {
		unset( $old_value );
		self::handle_site_saved( $value );
	}

	/**
	 * Normalize computed fields in `wpicp_settings` and mirror to core/legacy keys.
	 *
	 * @param mixed $value Newly saved option array.
	 * @return void
	 */
	private static function handle_site_saved( $value ) {
		if ( self::$syncing || ! is_array( $value ) ) {
			return;
		}
		self::$syncing = true;
		try {
			$schema_ver = isset( $value['_schema'] ) ? $value['_schema'] : null;
			$clean      = self::normalize( $value );
			if ( null !== $schema_ver ) {
				$clean['_schema'] = (int) $schema_ver;
			}
			if ( $clean !== $value ) {
				update_option( self::OPTION_SITE, $clean );
			}
			self::mirror_to_core_and_legacy( $clean, false );
		} finally {
			self::$syncing = false;
		}
	}

	/**
	 * Callback when `wpicp_network_settings` is added.
	 *
	 * @param string $option Option name.
	 * @param mixed  $value  Value.
	 * @return void
	 */
	public static function on_network_option_saved( $option, $value ) {
		unset( $option );
		if ( self::$syncing || ! is_array( $value ) ) {
			return;
		}
		self::$syncing = true;
		try {
			$clean = self::normalize( $value );
			if ( $clean !== $value && function_exists( 'update_site_option' ) ) {
				update_site_option( self::OPTION_NETWORK, $clean );
			}
			self::mirror_to_core_and_legacy( $clean, true );
		} finally {
			self::$syncing = false;
		}
	}

	/**
	 * Callback when `wpicp_network_settings` is updated.
	 *
	 * @param string $option    Option name.
	 * @param mixed  $value     New value.
	 * @param mixed  $old_value Old value.
	 * @return void
	 */
	public static function on_network_option_updated( $option, $value, $old_value ) {
		unset( $old_value );
		self::on_network_option_saved( $option, $value );
	}

	/**
	 * Callback when `zh_cn_l10n_icp_num` or `cn_icp` is added.
	 *
	 * @param string $option Option name.
	 * @param mixed  $value  Option value.
	 * @return void
	 */
	public static function on_core_icp_added( $option, $value ) {
		unset( $option );
		self::sync_from_core_icp( $value );
	}

	/**
	 * Callback when `zh_cn_l10n_icp_num` or `cn_icp` is updated.
	 *
	 * @param mixed $old_value Old value.
	 * @param mixed $value     New value.
	 * @return void
	 */
	public static function on_core_icp_updated( $old_value, $value ) {
		unset( $old_value );
		self::sync_from_core_icp( $value );
	}

	/**
	 * Sync an external change in `zh_cn_l10n_icp_num` / `cn_icp` into `wpicp_settings`.
	 *
	 * @param mixed $value New ICP string.
	 * @return void
	 */
	private static function sync_from_core_icp( $value ) {
		if ( self::$syncing || ! is_scalar( $value ) ) {
			return;
		}
		self::$syncing = true;
		try {
			$parsed             = BadgeCatalog::parse_icp( (string) $value );
			$icp                = $parsed['normalized'];
			$current            = get_option( self::OPTION_SITE, null );
			$base               = is_array( $current ) ? $current : self::fallback_from_legacy( false );
			$base['icp_number'] = $icp;
			if ( empty( $base['province_abbr'] ) && '' !== $parsed['province'] ) {
				$base['province_abbr'] = $parsed['province'];
			}
			$clean = self::normalize( $base );
			update_option( self::OPTION_SITE, $clean );
			update_option( 'zh_cn_l10n_icp_num', $icp );
			update_option( 'cn_icp', $icp );
			update_option( 'wpicp_license', $icp );
		} finally {
			self::$syncing = false;
		}
	}

	/**
	 * Callback when `cn_ga` is added.
	 *
	 * @param string $option Option name.
	 * @param mixed  $value  Value.
	 * @return void
	 */
	public static function on_core_mps_added( $option, $value ) {
		unset( $option );
		self::sync_from_core_mps( $value );
	}

	/**
	 * Callback when `cn_ga` is updated.
	 *
	 * @param mixed $old_value Old value.
	 * @param mixed $value     New value.
	 * @return void
	 */
	public static function on_core_mps_updated( $old_value, $value ) {
		unset( $old_value );
		self::sync_from_core_mps( $value );
	}

	/**
	 * Sync an external change in `cn_ga` into `wpicp_settings`.
	 *
	 * @param mixed $value New MPS string or code.
	 * @return void
	 */
	private static function sync_from_core_mps( $value ) {
		if ( self::$syncing || ! is_scalar( $value ) ) {
			return;
		}
		self::$syncing = true;
		try {
			$current  = get_option( self::OPTION_SITE, null );
			$base     = is_array( $current ) ? $current : self::fallback_from_legacy( false );
			$province = isset( $base['province_abbr'] ) ? (string) $base['province_abbr'] : '';
			$parsed   = BadgeCatalog::parse_mps( (string) $value, $province );

			$base['public_security_code'] = $parsed['code'];
			if ( '' !== $parsed['province'] ) {
				$base['province_abbr'] = $parsed['province'];
			}
			$clean = self::normalize( $base );
			update_option( self::OPTION_SITE, $clean );
			update_option( 'cn_ga', $clean['public_security_number'] );
			update_option( 'wpicp_wangan', $clean['public_security_code'] );
			if ( '' !== $clean['province_abbr'] ) {
				update_option( 'wpicp_province', $clean['province_abbr'] );
			}
		} finally {
			self::$syncing = false;
		}
	}

	/**
	 * Mirror normalized settings to WordPress Core (`zh_cn_l10n_icp_num`, `cn_icp`, `cn_ga`)
	 * and legacy `wpicp_*` keys so legacy themes and suite plugins stay consistent.
	 *
	 * @param array<string, mixed> $clean   Normalized settings.
	 * @param bool                 $network Whether writing network-level mirrors.
	 * @return void
	 */
	public static function mirror_to_core_and_legacy( array $clean, $network = false ) {
		$was_syncing   = self::$syncing;
		self::$syncing = true;
		try {
			if ( $network && function_exists( 'update_site_option' ) ) {
				update_site_option( 'wpicp_license', (string) $clean['icp_number'] );
				update_site_option( 'wpicp_wangan', (string) $clean['public_security_code'] );
				update_site_option( 'wpicp_province', (string) $clean['province_abbr'] );
				update_site_option( 'wpicp_company', (string) $clean['company_legal_name'] );
				update_site_option( 'wpicp_email', (string) $clean['report_email'] );
				update_site_option( 'wpicp_phone', (string) $clean['report_phone'] );
				update_site_option( 'wpicp_edi', (string) $clean['edi_number'] );
				update_site_option( 'wpicp_app', (string) $clean['app_number'] );
				update_site_option( 'wpicp_miniapp', (string) $clean['miniapp_number'] );
				update_site_option( 'wpicp_allow_subsite_override', ! empty( $clean['allow_subsite_override'] ) ? '1' : '0' );
				update_site_option( 'wpicp_default_image_size', (string) $clean['default_image_size'] );
				update_site_option( 'wpicp_custom_css_class', (string) $clean['custom_css_class'] );
				update_site_option( 'wpicp_selected_presets', (array) $clean['selected_presets'] );
				return;
			}

			update_option( 'zh_cn_l10n_icp_num', (string) $clean['icp_number'] );
			update_option( 'cn_icp', (string) $clean['icp_number'] );
			update_option( 'cn_ga', (string) $clean['public_security_number'] );

			update_option( 'wpicp_license', (string) $clean['icp_number'] );
			update_option( 'wpicp_wangan', (string) $clean['public_security_code'] );
			update_option( 'wpicp_province', (string) $clean['province_abbr'] );
			update_option( 'wpicp_company', (string) $clean['company_legal_name'] );
			update_option( 'wpicp_email', (string) $clean['report_email'] );
			update_option( 'wpicp_phone', (string) $clean['report_phone'] );
			update_option( 'wpicp_edi', (string) $clean['edi_number'] );
			update_option( 'wpicp_app', (string) $clean['app_number'] );
			update_option( 'wpicp_miniapp', (string) $clean['miniapp_number'] );
			update_option( 'wpicp_default_image_size', (string) $clean['default_image_size'] );
			update_option( 'wpicp_custom_css_class', (string) $clean['custom_css_class'] );
			update_option( 'wpicp_selected_presets', (array) $clean['selected_presets'] );
			update_option( 'wpicp_certificates', (array) $clean['certificates'] );
			update_option( 'wpicp_certificates_page', absint( $clean['certificates_page'] ) );
			update_option( 'wpicp_badges', (array) $clean['badges'] );
		} finally {
			self::$syncing = $was_syncing;
		}
	}

	/**
	 * Bridge `get_option( 'wpicp_network_settings' )` to `get_site_option()` on Multisite
	 * so `Wenpai_Admin_Settings` and `Wenpai_Admin_Tools` operate on network storage.
	 *
	 * @return mixed
	 */
	public static function bridge_get_network_option() {
		$val = get_site_option( self::OPTION_NETWORK, array() );
		return is_array( $val ) ? $val : array();
	}

	/**
	 * Bridge `update_option( 'wpicp_network_settings', $value )` to `update_site_option()`.
	 *
	 * @param mixed $value     New value.
	 * @param mixed $old_value Previous value.
	 * @return mixed Returns `$old_value` so blog-1 `wp_options` is not written.
	 */
	public static function bridge_update_network_option( $value, $old_value ) {
		if ( is_array( $value ) ) {
			update_site_option( self::OPTION_NETWORK, $value );
		}
		return $old_value;
	}
}
