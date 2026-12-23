<?php
/**
 * Main `[wpicp]` shortcode and legacy `wpicp_*` field shortcode handlers.
 *
 * @package WenPai\ICP
 */

namespace WenPai\ICP\Frontend;

use WenPai\ICP\Options\BadgeCatalog;
use WenPai\ICP\Options\SettingsStore;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shortcode entry points for Renderer.
 */
trait RendererShortcodesTrait {

	/**
	 * Semantic `[wpicp]` shortcode handler.
	 *
	 * @param array<string, mixed>|string $atts Shortcode attributes.
	 * @return string
	 */
	public static function shortcode_wpicp( $atts = array() ) {
		$atts = shortcode_atts(
			array(
				'field'     => '',
				'preset'    => '',
				'align'     => '',
				'separator' => '',
				'theme'     => 'auto',
			),
			is_array( $atts ) ? $atts : array(),
			'wpicp'
		);

		$field = sanitize_key( (string) $atts['field'] );
		if ( '' === $field ) {
			return self::render_compliance_bar(
				array(
					'preset'    => (string) $atts['preset'],
					'align'     => (string) $atts['align'],
					'separator' => (string) $atts['separator'],
					'theme'     => (string) $atts['theme'],
				)
			);
		}

		$cfg = SettingsStore::effective();
		switch ( $field ) {
			case 'icp':
			case 'license':
				return self::shortcode_license();
			case 'mps':
			case 'wangan':
				return self::shortcode_wangan();
			case 'company':
				return self::shortcode_company();
			case 'edi':
				return self::shortcode_edi();
			case 'aigc':
				return '' !== $cfg['aigc_number'] ? esc_html( (string) $cfg['aigc_number'] ) : '';
			case 'algorithm':
				return '' !== $cfg['algorithm_number']
					? '<a class="wpicp-bar__link" href="https://beian.cac.gov.cn/" target="_blank" rel="nofollow noopener noreferrer">' . esc_html( (string) $cfg['algorithm_number'] ) . '</a>'
					: '';
			case 'app':
				return self::shortcode_app();
			case 'miniapp':
				return self::shortcode_miniapp();
			case 'email':
				return self::shortcode_email();
			case 'phone':
				return self::shortcode_phone();
			case 'report':
				return self::format_report_inline( $cfg );
			case 'province':
				return self::shortcode_province();
			case 'province_abbr':
				return self::shortcode_province_abbr();
			case 'badges':
				return self::shortcode_badges( array() );
			case 'certificates':
				return self::shortcode_certificates( array() );
			case 'certificates_link':
				return self::render_certificates_link( $cfg );
			default:
				return '';
		}
	}

	/**
	 * Legacy `[wpicp_license]` shortcode.
	 *
	 * @return string
	 */
	public static function shortcode_license() {
		$cfg = SettingsStore::effective();
		if ( '' === $cfg['icp_number'] ) {
			return '';
		}
		self::enqueue_assets();
		return '<a class="wpicp-bar__link" href="https://beian.miit.gov.cn/" target="_blank" rel="nofollow noopener noreferrer">' . esc_html( (string) $cfg['icp_number'] ) . '</a>';
	}

	/**
	 * Legacy `[wpicp_wangan]` shortcode (fixes broken `gongan.jpg` -> `gongan.png` and uses MPS HTTPS query URL).
	 *
	 * @return string
	 */
	public static function shortcode_wangan() {
		$cfg      = SettingsStore::effective();
		$mps_info = BadgeCatalog::parse_mps( (string) $cfg['public_security_code'], (string) $cfg['province_abbr'] );
		if ( '' === $mps_info['code'] ) {
			return '';
		}
		self::enqueue_assets();
		$icon_url = BadgeCatalog::image_url( 'gongan.png' );
		$icon     = '<img class="wpicp-bar__emblem" src="' . esc_url( $icon_url ) . '" alt="" width="16" height="16" loading="lazy" decoding="async">';
		return '<a class="wpicp-bar__link wpicp-bar__mps" href="' . esc_url( $mps_info['url'] ) . '" target="_blank" rel="nofollow noopener noreferrer">' . $icon . '<span>' . esc_html( $mps_info['formatted'] ) . '</span></a>';
	}

	/**
	 * Legacy `[wpicp_province]` shortcode.
	 *
	 * @return string
	 */
	public static function shortcode_province() {
		$cfg       = SettingsStore::effective();
		$provinces = BadgeCatalog::provinces();
		$abbr      = (string) $cfg['province_abbr'];
		return isset( $provinces[ $abbr ] ) ? esc_html( $provinces[ $abbr ] ) : '';
	}

	/**
	 * Legacy `[wpicp_p]` shortcode.
	 *
	 * @return string
	 */
	public static function shortcode_province_abbr() {
		$cfg = SettingsStore::effective();
		return '' !== $cfg['province_abbr'] ? esc_html( (string) $cfg['province_abbr'] ) : '';
	}

	/**
	 * Legacy `[wpicp_company]` shortcode.
	 *
	 * @return string
	 */
	public static function shortcode_company() {
		$cfg = SettingsStore::effective();
		return '' !== $cfg['company_legal_name'] ? esc_html( (string) $cfg['company_legal_name'] ) : '';
	}

	/**
	 * Legacy `[wpicp_email]` shortcode.
	 *
	 * @return string
	 */
	public static function shortcode_email() {
		$cfg = SettingsStore::effective();
		return '' !== $cfg['report_email'] ? esc_html( (string) $cfg['report_email'] ) : '';
	}

	/**
	 * Legacy `[wpicp_phone]` shortcode.
	 *
	 * @return string
	 */
	public static function shortcode_phone() {
		$cfg = SettingsStore::effective();
		return '' !== $cfg['report_phone'] ? esc_html( (string) $cfg['report_phone'] ) : '';
	}

	/**
	 * Legacy `[wpicp_edi]` shortcode.
	 *
	 * @return string
	 */
	public static function shortcode_edi() {
		$cfg = SettingsStore::effective();
		return '' !== $cfg['edi_number'] ? esc_html( (string) $cfg['edi_number'] ) : '';
	}

	/**
	 * Legacy `[wpicp_app]` shortcode.
	 *
	 * @return string
	 */
	public static function shortcode_app() {
		$cfg = SettingsStore::effective();
		return '' !== $cfg['app_number'] ? esc_html( (string) $cfg['app_number'] ) : '';
	}

	/**
	 * Legacy `[wpicp_miniapp]` shortcode.
	 *
	 * @return string
	 */
	public static function shortcode_miniapp() {
		$cfg = SettingsStore::effective();
		return '' !== $cfg['miniapp_number'] ? esc_html( (string) $cfg['miniapp_number'] ) : '';
	}
}
