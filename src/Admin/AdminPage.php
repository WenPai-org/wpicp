<?php
/**
 * Tier-A WenPai 4.0 Admin Page controller (`overview` / `settings` / `audit` + `help`).
 *
 * @package WenPai\ICP
 */

namespace WenPai\ICP\Admin;

use WenPai\ICP\Options\SettingsStore;
use Wenpai_Admin_Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/AdminPageActionsTrait.php';
require_once __DIR__ . '/AdminPageShellTrait.php';

/**
 * Registers WPICP admin menus, actions, assets, and renders 4.0 shell templates.
 */
class AdminPage {

	use AdminPageActionsTrait;
	use AdminPageShellTrait;

	/**
	 * Site settings framework instance.
	 *
	 * @var Wenpai_Admin_Settings|null
	 */
	private static $site_settings = null;

	/**
	 * Network settings framework instance.
	 *
	 * @var Wenpai_Admin_Settings|null
	 */
	private static $network_settings = null;

	/**
	 * Register settings framework, admin actions, menus, and asset hooks.
	 *
	 * @return void
	 */
	public static function register_hooks() {
		if ( function_exists( 'is_admin' ) && ! is_admin()
			&& ( ! function_exists( 'wp_doing_ajax' ) || ! wp_doing_ajax() )
			&& ( ! defined( 'REST_REQUEST' ) || ! REST_REQUEST )
			&& ( ! defined( 'WP_CLI' ) || ! WP_CLI )
		) {
			return;
		}

		self::$site_settings = SettingsStore::register_framework( SettingsStore::OPTION_SITE );
		if ( function_exists( 'is_multisite' ) && is_multisite() ) {
			self::$network_settings = SettingsStore::register_framework( SettingsStore::OPTION_NETWORK );
		}

		self::register_actions();

		if ( ! function_exists( 'add_action' ) ) {
			return;
		}

		add_action( 'admin_menu', array( __CLASS__, 'register_site_menu' ) );
		add_action( 'admin_post_wpicp_export_keepalive_html', array( __CLASS__, 'handle_export_keepalive_html' ) );
		if ( function_exists( 'is_multisite' ) && is_multisite() ) {
			add_action( 'network_admin_menu', array( __CLASS__, 'register_network_menu' ) );
			add_action( 'network_admin_edit_wpicp_save_network', array( __CLASS__, 'handle_network_save' ) );
		}

		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );

		add_action( 'admin_init', array( __CLASS__, 'register_plugin_links' ), 5 );

		if ( defined( 'WPICP_PLUGIN_BASENAME' ) ) {
			add_filter( 'network_admin_plugin_action_links_' . WPICP_PLUGIN_BASENAME, array( __CLASS__, 'filter_network_action_links' ) );
		}
	}

	/**
	 * Return settings framework instance for site or network context.
	 *
	 * @param bool $network Whether requesting network settings instance.
	 * @return Wenpai_Admin_Settings
	 */
	public static function get_settings_instance( $network = false ) {
		if ( $network ) {
			if ( ! self::$network_settings instanceof Wenpai_Admin_Settings ) {
				self::$network_settings = SettingsStore::register_framework( SettingsStore::OPTION_NETWORK );
			}
			return self::$network_settings;
		}
		if ( ! self::$site_settings instanceof Wenpai_Admin_Settings ) {
			self::$site_settings = SettingsStore::register_framework( SettingsStore::OPTION_SITE );
		}
		return self::$site_settings;
	}

	/**
	 * Render the requested WPICP admin tab.
	 *
	 * @return void
	 */
	public static function render_page() {
		$is_network = function_exists( 'is_network_admin' ) && is_network_admin();
		$cap        = $is_network ? 'manage_network_options' : 'manage_options';
		if ( function_exists( 'current_user_can' ) && ! current_user_can( $cap ) ) {
			wp_die( esc_html__( '您没有权限访问此页面。', 'wpicp' ), 403 );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only tab routing.
		$tab = isset( $_GET['tab'] ) ? self::normalize_tab( wp_unslash( (string) $_GET['tab'] ) ) : 'overview';

		$settings   = self::get_settings_instance( $is_network );
		$shell      = self::shell_args( $tab );
		$display    = self::display_meta();
		$plugin_dir = defined( 'WPICP_PLUGIN_DIR' ) ? WPICP_PLUGIN_DIR : dirname( __DIR__, 2 ) . '/';

		require $plugin_dir . 'templates/admin/' . $tab . '.php';
	}
}
