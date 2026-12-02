<?php
/**
 * Frontend compliance bar, 12+1 shortcodes, trust badges, and certificate gallery renderer.
 *
 * Zero inline `style` attributes; all presentation uses clean semantic classes
 * consuming `currentColor`, `--wenpai-*`, or `--bs-*` tokens.
 *
 * @package WenPai\ICP
 */

namespace WenPai\ICP\Frontend;

use WenPai\ICP\Options\SettingsStore;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders frontend shortcodes, auto-injected footer bar, and certificate lightbox.
 */
class Renderer {

	use RendererShortcodesTrait;
	use RendererCertificatesTrait;
	use RendererBarTrait;

	/**
	 * Whether frontend stylesheet/script has been enqueued this request.
	 *
	 * @var bool
	 */
	private static $assets_enqueued = false;

	/**
	 * Register shortcodes, frontend assets, and `wp_footer` auto-injection hook.
	 *
	 * @return void
	 */
	public static function register_hooks() {
		if ( function_exists( 'add_action' ) ) {
			add_action( 'init', array( __CLASS__, 'register_shortcodes' ), 20 );
			add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ) );
			add_action( 'wp_footer', array( __CLASS__, 'maybe_render_auto_footer' ), 20 );
		}
	}

	/**
	 * Register `[wpicp]` plus all 12 legacy `wpicp_*` shortcode aliases.
	 *
	 * @return void
	 */
	public static function register_shortcodes() {
		if ( ! function_exists( 'add_shortcode' ) ) {
			return;
		}

		add_shortcode( 'wpicp', array( __CLASS__, 'shortcode_wpicp' ) );

		// 12 legacy shortcode aliases from `wpicp-license` 1.x.
		add_shortcode( 'wpicp_license', array( __CLASS__, 'shortcode_license' ) );
		add_shortcode( 'wpicp_wangan', array( __CLASS__, 'shortcode_wangan' ) );
		add_shortcode( 'wpicp_province', array( __CLASS__, 'shortcode_province' ) );
		add_shortcode( 'wpicp_p', array( __CLASS__, 'shortcode_province_abbr' ) );
		add_shortcode( 'wpicp_company', array( __CLASS__, 'shortcode_company' ) );
		add_shortcode( 'wpicp_email', array( __CLASS__, 'shortcode_email' ) );
		add_shortcode( 'wpicp_phone', array( __CLASS__, 'shortcode_phone' ) );
		add_shortcode( 'wpicp_edi', array( __CLASS__, 'shortcode_edi' ) );
		add_shortcode( 'wpicp_app', array( __CLASS__, 'shortcode_app' ) );
		add_shortcode( 'wpicp_miniapp', array( __CLASS__, 'shortcode_miniapp' ) );
		add_shortcode( 'wpicp_certificates', array( __CLASS__, 'shortcode_certificates' ) );
		add_shortcode( 'wpicp_badges', array( __CLASS__, 'shortcode_badges' ) );
	}

	/**
	 * Register frontend CSS and lightweight certificate lightbox JS.
	 *
	 * @return void
	 */
	public static function register_assets() {
		if ( ! function_exists( 'wp_register_style' ) || ! defined( 'WPICP_PLUGIN_URL' ) ) {
			return;
		}
		$ver = defined( 'WPICP_VERSION' ) ? WPICP_VERSION : '4.0.0';
		wp_register_style(
			'wpicp-frontend',
			WPICP_PLUGIN_URL . 'assets/css/frontend.css',
			array(),
			$ver
		);
		wp_register_script(
			'wpicp-frontend',
			WPICP_PLUGIN_URL . 'assets/js/frontend.js',
			array(),
			$ver,
			true
		);

		$cfg = SettingsStore::effective();
		if ( ! empty( $cfg['auto_footer'] ) ) {
			self::enqueue_assets();
		}
	}

	/**
	 * Enqueue frontend stylesheet on demand when any shortcode, block, or footer renders.
	 *
	 * @param bool $with_lightbox Whether to enqueue certificate lightbox JS.
	 * @return void
	 */
	public static function enqueue_assets( $with_lightbox = false ) {
		if ( ! self::$assets_enqueued && function_exists( 'wp_enqueue_style' ) ) {
			wp_enqueue_style( 'wpicp-frontend' );
			self::$assets_enqueued = true;
		}
		if ( $with_lightbox && function_exists( 'wp_enqueue_script' ) ) {
			wp_enqueue_script( 'wpicp-frontend' );
		}
	}

	/**
	 * Output compliance bar in `wp_footer` when `auto_footer` is enabled.
	 *
	 * @return void
	 */
	public static function maybe_render_auto_footer() {
		$cfg = SettingsStore::effective();
		if ( empty( $cfg['auto_footer'] ) ) {
			return;
		}
		$html = self::render_compliance_bar(
			array(
				'preset'    => $cfg['footer_style'],
				'align'     => $cfg['footer_align'],
				'separator' => $cfg['footer_separator'],
				'items'     => $cfg['footer_items'],
			),
			$cfg
		);
		if ( '' !== $html ) {
			echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside render_compliance_bar().
		}
	}
}
