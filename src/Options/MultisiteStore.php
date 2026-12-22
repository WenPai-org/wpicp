<?php
/**
 * Multisite M1 option governance adapter for WPICP (MULTISITE-STD-2026-20).
 *
 * Bridges WenPai\PluginCore\Storage\MultisiteOptionStore (MODE_NETWORK_DEFAULT_SITE_OVERRIDE)
 * with SettingsStore (`wpicp_settings` / `wpicp_network_settings`).
 *
 * @package WenPai\ICP
 */

namespace WenPai\ICP\Options;

if ( ! defined( 'ABSPATH' ) && ! defined( 'WENPAI_CORE_UNIT_TEST' ) ) {
	exit;
}

final class MultisiteStore {

	public const STORE_OPTION = 'wpicp_ms_store';

	public const SECTION_KEY_GROUPS = array(
		'filing'  => array(
			'icp_number',
			'icp_site_name',
			'province_abbr',
			'public_security_code',
			'company_legal_name',
			'report_email',
			'report_phone',
			'edi_number',
			'aigc_number',
			'algorithm_number',
			'app_number',
			'miniapp_number',
		),
		'display' => array(
			'auto_footer',
			'footer_style',
			'footer_align',
			'footer_separator',
			'footer_items',
			'custom_css_class',
		),
		'modules' => array(
			'module_badges',
			'module_access',
			'module_adlaw',
		),
	);

	/**
	 * Cached MultisiteOptionStore instance.
	 *
	 * @var \WenPai\PluginCore\Storage\MultisiteOptionStore|null
	 */
	private static $store = null;

	/**
	 * Whether wp_delete_site cleanup hook is registered.
	 *
	 * @var bool
	 */
	private static $cleanup_registered = false;

	/**
	 * Optional wp-config.php constant overrides for core filing fields.
	 *
	 * @return array<string, string>
	 */
	public static function constant_map(): array {
		return array(
			'icp_number'         => 'WPICP_ICP_NUMBER',
			'company_legal_name' => 'WPICP_COMPANY_LEGAL_NAME',
		);
	}

	/**
	 * Return all lockable setting keys across filing, display, and modules.
	 *
	 * @return string[]
	 */
	public static function lockable_keys(): array {
		return array_merge(
			self::SECTION_KEY_GROUPS['filing'],
			self::SECTION_KEY_GROUPS['display'],
			self::SECTION_KEY_GROUPS['modules']
		);
	}

	/**
	 * Return shared M1 MultisiteOptionStore instance.
	 *
	 * @param bool $fresh Force a fresh store instance for unit tests.
	 * @return \WenPai\PluginCore\Storage\MultisiteOptionStore|null
	 */
	public static function store( bool $fresh = false ): ?\WenPai\PluginCore\Storage\MultisiteOptionStore {
		if ( ! class_exists( '\WenPai\PluginCore\Storage\MultisiteOptionStore' ) ) {
			$loader = dirname( __DIR__, 2 ) . '/lib/wenpai-admin-ui/core/load.php';
			if ( is_readable( $loader ) ) {
				require_once $loader;
			}
			if ( ! class_exists( '\WenPai\PluginCore\Storage\MultisiteOptionStore' ) && function_exists( 'wenpai_plugin_core_boot' ) ) {
				wenpai_plugin_core_boot();
			}
		}
		if ( ! class_exists( '\WenPai\PluginCore\Storage\MultisiteOptionStore' ) ) {
			return null;
		}
		if ( $fresh || null === self::$store ) {
			self::$store = new \WenPai\PluginCore\Storage\MultisiteOptionStore(
				'wpicp',
				self::STORE_OPTION,
				\WenPai\PluginCore\Storage\MultisiteOptionStore::MODE_NETWORK_DEFAULT_SITE_OVERRIDE,
				array(
					'defaults'      => SettingsStore::defaults(),
					'constant_map'  => self::constant_map(),
					'autoload'      => false,
					'lock_meta_key' => '_network_locked',
				)
			);
		}
		return self::$store;
	}

	/**
	 * Reset cached store state for unit tests.
	 *
	 * @return void
	 */
	public static function reset_for_tests(): void {
		self::$store              = null;
		self::$cleanup_registered = false;
	}

	/**
	 * Register wp_delete_site cleanup hook via MultisiteOptionStore.
	 *
	 * @return void
	 */
	public static function register_cleanup_hook(): void {
		if ( self::$cleanup_registered ) {
			return;
		}
		$store = self::store();
		if ( null !== $store ) {
			$store->register_site_delete_cleanup( array( __CLASS__, 'cleanup_deleted_site_extras' ) );
			self::$cleanup_registered = true;
		}
	}

	/**
	 * Clean per-site WPICP options when a subsite is deleted.
	 *
	 * @param int $blog_id Deleted subsite blog ID.
	 * @return void
	 */
	public static function cleanup_deleted_site_extras( int $blog_id ): void {
		if ( $blog_id <= 0 ) {
			return;
		}
		$keys = array(
			SettingsStore::OPTION_SITE,
			'wpicp_audit_summary',
			'wpicp_migrated_at',
			'wpicp_legacy_takeover_notice',
			'wpicp_license',
			'wpicp_wangan',
			'wpicp_province',
			'wpicp_company',
			'wpicp_email',
			'wpicp_phone',
			'wpicp_edi',
			'wpicp_app',
			'wpicp_miniapp',
			'wpicp_default_image_size',
			'wpicp_custom_css_class',
			'wpicp_selected_presets',
			'wpicp_certificates',
			'wpicp_certificates_page',
			'wpicp_badges',
			'wpicp_telemetry_opt_in',
			'_wpicp_demo_backup',
			'_wpicp_demo_state',
			'_wpicp_demo_stats',
		);
		if ( class_exists( '\WenPai\PluginCore\Storage\OptionMergeHelper' ) ) {
			\WenPai\PluginCore\Storage\OptionMergeHelper::delete_site_options_for_blog( $blog_id, $keys );
		} elseif ( function_exists( 'delete_blog_option' ) ) {
			foreach ( $keys as $k ) {
				delete_blog_option( $blog_id, $k );
			}
		}
	}

	/**
	 * Whether network policy hides the subsite menu from subsite admins.
	 *
	 * @return bool
	 */
	public static function is_subsite_menu_hidden(): bool {
		$store = self::store();
		if ( null !== $store && $store->is_subsite_menu_hidden() ) {
			return true;
		}
		if ( ! ( function_exists( 'is_multisite' ) && is_multisite() ) || ! function_exists( 'get_site_option' ) ) {
			return false;
		}
		return (bool) get_site_option( 'wenpai_core_hide_subsite_menu_wpicp', false );
	}

	/**
	 * Whether the subsite menu should be hidden for the current user (Super Admins stay visible).
	 *
	 * @return bool
	 */
	public static function should_hide_subsite_menu(): bool {
		if ( ! ( function_exists( 'is_multisite' ) && is_multisite() ) ) {
			return false;
		}
		$store = self::store();
		return null !== $store && $store->should_hide_subsite_menu();
	}

	/**
	 * Persist subsite menu visibility policy via MultisiteOptionStore.
	 *
	 * @param bool $hidden True to hide menu from subsite admins.
	 * @return bool|\WP_Error
	 */
	public static function set_subsite_menu_hidden( bool $hidden ) {
		$store = self::store();
		if ( null !== $store ) {
			return $store->set_subsite_menu_hidden( $hidden );
		}
		if ( ! function_exists( 'current_user_can' ) || ! current_user_can( 'manage_network_options' ) ) {
			return false;
		}
		return function_exists( 'update_site_option' ) && (bool) update_site_option( 'wenpai_core_hide_subsite_menu_wpicp', $hidden );
	}

	/**
	 * Return normalized list of currently locked field keys.
	 *
	 * @return string[]
	 */
	public static function get_locked_keys(): array {
		if ( ! ( function_exists( 'is_multisite' ) && is_multisite() ) ) {
			return array();
		}
		$all = self::lockable_keys();
		if ( ! SettingsStore::allows_subsite_override() ) {
			return $all;
		}
		$store   = self::store();
		$net_raw = null !== $store ? $store->read_raw( true ) : array();
		if ( array_key_exists( '_network_locked', $net_raw ) && is_array( $net_raw['_network_locked'] ) ) {
			if ( in_array( '*', $net_raw['_network_locked'], true ) ) {
				return $all;
			}
			return array_values( array_intersect( $all, $net_raw['_network_locked'] ) );
		}
		return array();
	}

	/**
	 * Persist fine-grained locked keys in MultisiteOptionStore.
	 *
	 * @param array<int, string> $keys Field keys to lock.
	 * @return bool|\WP_Error
	 */
	public static function set_locked_keys( array $keys ) {
		$clean = array_values( array_unique( array_intersect( self::lockable_keys(), array_map( 'strval', $keys ) ) ) );
		$store = self::store();
		if ( null !== $store ) {
			return $store->set_network_locked_keys( $clean );
		}
		return false;
	}

	/**
	 * Check whether a field key is locked by constant or network policy.
	 *
	 * @param string $key Field key.
	 * @return bool
	 */
	public static function is_key_locked( string $key ): bool {
		$consts = self::constant_map();
		if ( isset( $consts[ $key ] ) && defined( $consts[ $key ] ) ) {
			return true;
		}
		if ( ! ( function_exists( 'is_multisite' ) && is_multisite() ) ) {
			return false;
		}
		return in_array( $key, self::get_locked_keys(), true );
	}

	/**
	 * Mirror normalized network values into MultisiteOptionStore.
	 *
	 * @param array<string, mixed> $values Normalized network settings.
	 * @return bool|\WP_Error
	 */
	public static function save_network_values( array $values ) {
		$store = self::store();
		if ( null !== $store ) {
			return $store->save( $values, true );
		}
		return true;
	}

	/**
	 * Strip/revert network-locked keys from subsite save candidates (server-side tamper protection).
	 *
	 * @param array<string, mixed> $submitted     Candidate values submitted on subsite.
	 * @param array<string, mixed> $existing_site Existing stored subsite settings.
	 * @return array<string, mixed>
	 */
	public static function filter_subsite_save( array $submitted, array $existing_site ): array {
		if ( ! ( function_exists( 'is_multisite' ) && is_multisite() ) ) {
			return $submitted;
		}
		if ( function_exists( 'is_network_admin' ) && is_network_admin() ) {
			return $submitted;
		}
		$locked = self::get_locked_keys();
		$consts = self::constant_map();
		foreach ( $consts as $ck => $cname ) {
			if ( defined( $cname ) && ! in_array( $ck, $locked, true ) ) {
				$locked[] = $ck;
			}
		}
		if ( array() === $locked ) {
			return $submitted;
		}
		foreach ( $locked as $lk ) {
			if ( array_key_exists( $lk, $submitted ) ) {
				if ( array_key_exists( $lk, $existing_site ) ) {
					$submitted[ $lk ] = $existing_site[ $lk ];
				} else {
					unset( $submitted[ $lk ] );
				}
			}
		}
		return $submitted;
	}

	/**
	 * Filter pre_update_option_wpicp_settings on subsites to block locked key tampering.
	 *
	 * @param mixed $new_value Candidate option payload.
	 * @param mixed $old_value Existing option payload.
	 * @return mixed
	 */
	public static function filter_pre_update_site_option( $new_value, $old_value ) {
		if ( ! is_array( $new_value ) || ! ( function_exists( 'is_multisite' ) && is_multisite() ) ) {
			return $new_value;
		}
		if ( function_exists( 'is_network_admin' ) && is_network_admin() ) {
			return $new_value;
		}
		$prev = is_array( $old_value ) ? $old_value : array();
		return self::filter_subsite_save( $new_value, $prev );
	}

	/**
	 * Apply locked network values and wp-config.php constants over merged subsite settings.
	 *
	 * @param array<string, mixed> $merged   Merged settings array.
	 * @param array<string, mixed> $net_norm Normalized network settings array.
	 * @return array<string, mixed>
	 */
	public static function apply_locks_to_effective( array $merged, array $net_norm ): array {
		foreach ( self::get_locked_keys() as $lk ) {
			if ( array_key_exists( $lk, $net_norm ) ) {
				$merged[ $lk ] = $net_norm[ $lk ];
			}
		}
		foreach ( self::constant_map() as $ck => $cname ) {
			if ( defined( $cname ) ) {
				$merged[ $ck ] = (string) constant( $cname );
			}
		}
		return $merged;
	}
}
