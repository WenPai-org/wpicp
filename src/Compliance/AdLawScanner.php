<?php
/**
 * Offline Chinese Advertising Law superlative and prohibited expression scanner for WPICP.
 *
 * Migrated from `bisheng-html` into `WPICP` (`wpicp`) as the single compliance
 * source of truth across the WenPai WordPress suite.
 *
 * @package WenPai\ICP
 */

namespace WenPai\ICP\Compliance;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Millisecond offline CN Advertising Law scanner and `wenpai_ad_law_scan` filter provider.
 */

require_once __DIR__ . '/AdLawScannerDictionaryTrait.php';
require_once __DIR__ . '/AdLawScannerEngineTrait.php';

class AdLawScanner {

	use AdLawScannerDictionaryTrait;
	use AdLawScannerEngineTrait;

	/**
	 * Mask character used to neutralize safe compounds and allowlisted phrases
	 * while preserving exact UTF-8 character offsets.
	 */
	const MASK_CHAR = '□';

	/**
	 * User-facing element attributes inspected in addition to visible text nodes.
	 *
	 * @var string[]
	 */
	const USER_FACING_ATTRS = array( 'alt', 'placeholder', 'title' );

	/**
	 * Register suite-wide filter hook so companion plugins (`bisheng-html`, themes, etc.)
	 * can invoke `apply_filters( 'wenpai_ad_law_scan', array(), $html, $allowlist )`.
	 *
	 * @return void
	 */
	public static function register() {
		add_filter( 'wenpai_ad_law_scan', array( __CLASS__, 'filter_scan' ), 10, 3 );
	}

	/**
	 * Filter callback for `wenpai_ad_law_scan`.
	 *
	 * @param array<int, array<string, mixed>> $findings  Initial findings array.
	 * @param string                           $html      HTML fragment to scan.
	 * @param string[]                         $allowlist Optional caller allowlist.
	 * @return array<int, array{term:string, category:string, selector:string, excerpt:string, suggestions:string[]}>
	 */
	public static function filter_scan( $findings, $html = '', $allowlist = array() ) {
		if ( ! self::is_enabled() ) {
			return is_array( $findings ) ? $findings : array();
		}
		$site_allowlist = self::get_site_allowlist();
		$extra          = is_array( $allowlist ) ? $allowlist : array();
		$merged_allow   = array_merge( $site_allowlist, $extra );

		return self::scan_with_review( (string) $html, $merged_allow );
	}

	/**
	 * Scan an HTML fragment offline and optionally apply WPMind semantic false-positive review.
	 *
	 * Falls back cleanly to offline dictionary results when WPMind is disabled,
	 * unavailable, or returns an error.
	 *
	 * @param string               $html      HTML fragment to scan.
	 * @param string[]             $allowlist Optional site-specific allowlisted phrases.
	 * @param array<string, mixed> $options   Optional reviewer flags passed to `WpmindReviewer::review_findings()`.
	 * @return array<int, array<string, mixed>>
	 */
	public static function scan_with_review( $html, array $allowlist = array(), array $options = array() ) {
		$findings = self::scan_html( $html, $allowlist );
		if ( empty( $findings ) ) {
			return array();
		}

		return WpmindReviewer::review_findings( $findings, $options );
	}

	/**
	 * Check whether offline Ad-Law scanning is enabled on the current site/network.
	 *
	 * @return bool
	 */
	public static function is_enabled() {
		if ( class_exists( '\WenPai\ICP\Options\SettingsStore', false ) ) {
			$cfg = \WenPai\ICP\Options\SettingsStore::effective();
			return \WenPai\ICP\Options\SettingsStore::module_enabled( 'module_adlaw', $cfg )
				&& ! empty( $cfg['ad_law_enabled'] );
		}

		$settings = is_multisite() && '1' !== (string) get_site_option( 'wpicp_allow_subsite_override', '1' )
			? get_site_option( 'wpicp_network_settings', null )
			: get_option( 'wpicp_settings', function_exists( 'get_site_option' ) ? get_site_option( 'wpicp_network_settings', null ) : null );
		if ( is_array( $settings ) ) {
			if ( array_key_exists( 'module_adlaw', $settings ) && ( empty( $settings['module_adlaw'] ) || '0' === (string) $settings['module_adlaw'] ) ) {
				return false;
			}
			if ( array_key_exists( 'ad_law_enabled', $settings ) ) {
				return ! empty( $settings['ad_law_enabled'] ) && '0' !== (string) $settings['ad_law_enabled'];
			}
		}

		return false;
	}

	/**
	 * Retrieve configured site/network custom allowlist terms.
	 *
	 * @return string[]
	 */
	public static function get_site_allowlist() {
		$settings = is_multisite() && '1' !== (string) get_site_option( 'wpicp_allow_subsite_override', '1' )
			? get_site_option( 'wpicp_network_settings', null )
			: get_option( 'wpicp_settings', function_exists( 'get_site_option' ) ? get_site_option( 'wpicp_network_settings', null ) : null );
		if ( is_array( $settings ) && isset( $settings['ad_law_allowlist'] ) ) {
			$raw = $settings['ad_law_allowlist'];
		} else {
			$raw = is_multisite() && '1' !== (string) get_site_option( 'wpicp_allow_subsite_override', '1' )
				? get_site_option( 'wpicp_ad_law_allowlist', array() )
				: get_option( 'wpicp_ad_law_allowlist', function_exists( 'get_site_option' ) ? get_site_option( 'wpicp_ad_law_allowlist', array() ) : array() );
		}

		if ( is_string( $raw ) ) {
			$raw = preg_split( '/[\r\n,，]+/u', $raw );
		}
		if ( ! is_array( $raw ) ) {
			return array();
		}

		$out = array();
		foreach ( $raw as $item ) {
			if ( is_scalar( $item ) ) {
				$clean = sanitize_text_field( trim( (string) $item ) );
				if ( '' !== $clean ) {
					$out[] = $clean;
				}
			}
		}
		return array_values( array_unique( $out ) );
	}
}
