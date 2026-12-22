<?php
/**
 * WenPai Bridge (`updates.wenpai.net`) plugin update checker for WPICP.
 *
 * Delegates update checks, plugin details modal formatting, SHA-256 / Ed25519
 * integrity verification, and negative caching to
 * `\WenPai\PluginCore\Updater\UpdaterClient`, while cooperatively yielding via
 * `wpicp_updater_override` / `wenpai_updater_override`.
 *
 * @package WenPai\ICP
 */

namespace WenPai\ICP;

use stdClass;
use WenPai\ICP\Admin\AdminPage;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles `Update URI: https://updates.wenpai.net` update checks and plugin details modal.
 */
class Updater {

	const API_URL         = 'https://updates.wenpai.net/api/v1';
	const PLUGIN_HOME_URL = 'https://wpcy.com/icp';

	/**
	 * Plugin basename (`wpicp/wpicp.php`).
	 *
	 * @var string
	 */
	private $plugin_file;

	/**
	 * Plugin directory slug (`wpicp`).
	 *
	 * @var string
	 */
	private $slug;

	/**
	 * Installed version.
	 *
	 * @var string
	 */
	private $version;

	/**
	 * Underlying Plugin Core updater client.
	 *
	 * @var \WenPai\PluginCore\Updater\UpdaterClient|null
	 */
	private $client = null;

	/**
	 * Whether WordPress update hooks were registered.
	 *
	 * @var bool
	 */
	private $registered = false;

	/**
	 * Initialize updater hooks unless overridden by WPCY centralized bridge.
	 *
	 * @param string               $plugin_file Plugin basename.
	 * @param string               $version     Installed version.
	 * @param array<string, mixed> $options     Optional overrides (e.g. `transport`) for offline tests.
	 */
	public function __construct( $plugin_file, $version, array $options = array() ) {
		$this->plugin_file = (string) $plugin_file;
		$dir               = dirname( $this->plugin_file );
		$this->slug        = ( '' !== $dir && '.' !== $dir ) ? $dir : 'wpicp';
		$this->version     = (string) $version;

		self::ensure_core_loaded();

		if ( class_exists( '\WenPai\PluginCore\Updater\UpdaterClient' ) ) {
			$client_opts = array_merge(
				array(
					'slug'            => $this->slug,
					'home_url'        => self::PLUGIN_HOME_URL,
					'api_url'         => self::API_URL,
					'override_filter' => 'wpicp_updater_override',
					'brand_callback'  => array( __CLASS__, 'resolve_whitelabel_brand' ),
				),
				$options
			);

			$this->client     = new \WenPai\PluginCore\Updater\UpdaterClient( $this->plugin_file, $this->version, $client_opts );
			$this->registered = $this->client->register();
			return;
		}

		if ( ! function_exists( 'apply_filters' ) || ! function_exists( 'add_filter' ) ) {
			return;
		}

		$is_overridden = (bool) apply_filters( 'wpicp_updater_override', false, $this->slug );
		if ( ! $is_overridden ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Shared WenPai suite hook.
			$is_overridden = (bool) apply_filters( 'wenpai_updater_override', false, $this->slug );
		}

		if ( ! $is_overridden ) {
			add_filter( 'update_plugins_updates.wenpai.net', array( $this, 'check_update' ), 10, 4 );
			add_filter( 'plugins_api', array( $this, 'plugin_info' ), 20, 3 );
			$this->registered = true;
		}
	}

	/**
	 * Defensively ensure bundled WenPai Plugin Core is registered and booted.
	 *
	 * @return void
	 */
	public static function ensure_core_loaded() {
		if ( class_exists( '\WenPai\PluginCore\Updater\UpdaterClient' ) ) {
			return;
		}
		$core_loader = dirname( __DIR__ ) . '/lib/wenpai-admin-ui/core/load.php';
		if ( is_readable( $core_loader ) ) {
			require_once $core_loader;
		}
		if ( ! class_exists( '\WenPai\PluginCore\Updater\UpdaterClient' ) && function_exists( 'wenpai_plugin_core_boot' ) ) {
			wenpai_plugin_core_boot();
		}
	}

	/**
	 * Resolve active whitelabel brand name from AdminPage::display_meta().
	 *
	 * @return string
	 */
	public static function resolve_whitelabel_brand() {
		if ( ! class_exists( AdminPage::class ) ) {
			return '';
		}
		$display = AdminPage::display_meta();
		return isset( $display['brand'] ) && is_string( $display['brand'] ) ? trim( $display['brand'] ) : '';
	}

	/**
	 * Return underlying Plugin Core UpdaterClient instance.
	 *
	 * @return \WenPai\PluginCore\Updater\UpdaterClient|null
	 */
	public function client() {
		return $this->client;
	}

	/**
	 * Return whether hooks were registered (false when overridden).
	 *
	 * @return bool
	 */
	public function is_registered() {
		return $this->registered;
	}

	/**
	 * Check WenPai Bridge for plugin updates.
	 *
	 * @param array<string, mixed>|false $update      Existing update payload.
	 * @param array<string, mixed>       $plugin_data Plugin header data.
	 * @param string                     $plugin_file Plugin basename.
	 * @param string[]                   $locales     Installed locales.
	 * @return object|false
	 */
	public function check_update( $update, $plugin_data, $plugin_file, $locales ) {
		if ( $plugin_file !== $this->plugin_file ) {
			return $update;
		}

		if ( $this->client instanceof \WenPai\PluginCore\Updater\UpdaterClient ) {
			$data_arg = is_array( $plugin_data ) ? $plugin_data : array();
			if ( ! isset( $data_arg['Version'] ) ) {
				$data_arg['Version'] = $this->version;
			}
			return $this->client->check_update( $update, $data_arg, (string) $plugin_file, is_array( $locales ) ? $locales : array() );
		}

		return $update;
	}

	/**
	 * Provide plugin details modal data (`plugins_api`).
	 *
	 * @param false|object|array<string, mixed> $result Current result.
	 * @param string                            $action API action.
	 * @param object                            $args   Request args.
	 * @return false|object|array<string, mixed>
	 */
	public function plugin_info( $result, $action, $args ) {
		if ( 'plugin_information' !== $action || ! is_object( $args ) || ! isset( $args->slug ) || $args->slug !== $this->slug ) {
			return $result;
		}

		if ( $this->client instanceof \WenPai\PluginCore\Updater\UpdaterClient ) {
			$info = $this->client->plugin_info( $result, (string) $action, $args );
			if ( is_object( $info ) ) {
				if ( class_exists( AdminPage::class ) ) {
					$display = AdminPage::display_meta();
					if ( ! empty( $display['brand'] ) ) {
						$info->name = (string) $display['brand'];
					}
					if ( ! empty( $display['help_url'] ) ) {
						$info->homepage = (string) $display['help_url'];
					}
				}
				return $info;
			}
		}

		$display            = class_exists( AdminPage::class )
			? AdminPage::display_meta()
			: array(
				'brand'    => '文派备案',
				'help_url' => self::PLUGIN_HOME_URL,
			);
		$info               = new stdClass();
		$info->name         = (string) $display['brand'];
		$info->slug         = $this->slug;
		$info->version      = $this->version;
		$info->author       = 'WenPai';
		$info->homepage     = (string) $display['help_url'];
		$info->requires     = '6.2';
		$info->requires_php = '7.4';
		$info->sections     = array(
			'description' => __( '中国站点一站式备案资质公示、电子证照信任徽章与离线《广告法》内容合规巡检中枢。', 'wpicp' ),
		);
		$info->external     = true;
		return $info;
	}

	/**
	 * Send TLS-verified JSON request to WenPai Bridge API (retained for TLS unit contract).
	 *
	 * @param string                    $endpoint Relative endpoint.
	 * @param array<string, mixed>|null $body     Optional POST payload.
	 * @return array<string, mixed>|WP_Error
	 */
	private function api_request( $endpoint, ?array $body = null ) {
		$url  = self::API_URL . '/' . ltrim( (string) $endpoint, '/' );
		$args = array(
			'timeout'     => 5,
			'redirection' => 2,
			'sslverify'   => true,
			'headers'     => array(
				'Accept' => 'application/json',
			),
		);

		if ( null !== $body ) {
			$args['headers']['Content-Type'] = 'application/json';
			$args['body']                    = wp_json_encode( $body );
			$response                        = wp_safe_remote_post( $url, $args );
		} else {
			$response = wp_safe_remote_get( $url, $args );
		}

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 200 !== $code ) {
			return new WP_Error( 'wenpai_bridge_http_error', 'HTTP ' . $code );
		}

		$decoded = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		return is_array( $decoded ) ? $decoded : new WP_Error( 'wenpai_bridge_json_error', 'Invalid JSON' );
	}
}
