<?php
/**
 * Settings normalization and legacy option fallback for SettingsStore.
 *
 * @package WenPai\ICP
 */

namespace WenPai\ICP\Options;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Normalization and legacy 1.x fallback helpers for SettingsStore.
 */
trait SettingsNormalizeTrait {

	/**
	 * Normalize raw settings array, computing `public_security_number` and cleaning fields.
	 *
	 * @param array<string, mixed> $raw Raw settings.
	 * @return array<string, mixed>
	 */
	public static function normalize( array $raw ) {
		$merged = wp_parse_args( $raw, self::defaults() );

		$icp_info             = BadgeCatalog::parse_icp( (string) $merged['icp_number'] );
		$merged['icp_number'] = $icp_info['normalized'];
		$province_hint        = trim( (string) $merged['province_abbr'] );
		$mps_source           = '' !== trim( (string) $merged['public_security_code'] )
			? (string) $merged['public_security_code']
			: (string) $merged['public_security_number'];
		$mps_info             = BadgeCatalog::parse_mps( $mps_source, $province_hint );
		$resolved_province    = '' !== $mps_info['province']
			? $mps_info['province']
			: ( '' !== $province_hint ? $province_hint : $icp_info['province'] );

		if ( '' !== $resolved_province && ! array_key_exists( $resolved_province, BadgeCatalog::provinces() ) ) {
			$resolved_province = '';
		}

		$merged['province_abbr']          = $resolved_province;
		$merged['public_security_code']   = $mps_info['code'];
		$merged['public_security_number'] = '' !== $mps_info['code']
			? ( '' !== $resolved_province ? $resolved_province : '' ) . '公网安备' . $mps_info['code'] . '号'
			: '';

		$merged['icp_site_name']      = sanitize_text_field( (string) $merged['icp_site_name'] );
		$merged['company_legal_name'] = sanitize_text_field( (string) $merged['company_legal_name'] );
		$merged['edi_number']         = sanitize_text_field( (string) $merged['edi_number'] );
		$merged['aigc_number']        = sanitize_text_field( (string) $merged['aigc_number'] );
		$merged['algorithm_number']   = sanitize_text_field( (string) $merged['algorithm_number'] );
		$merged['app_number']         = sanitize_text_field( (string) $merged['app_number'] );
		$merged['miniapp_number']     = sanitize_text_field( (string) $merged['miniapp_number'] );
		$merged['report_email']       = function_exists( 'sanitize_email' )
			? sanitize_email( (string) $merged['report_email'] )
			: sanitize_text_field( (string) $merged['report_email'] );
		$merged['report_phone']       = sanitize_text_field( (string) $merged['report_phone'] );

		$custom_licenses = array();
		if ( is_array( $merged['custom_licenses'] ) ) {
			foreach ( $merged['custom_licenses'] as $item ) {
				if ( ! is_array( $item ) ) {
					continue;
				}
				$label  = isset( $item['label'] ) ? sanitize_text_field( (string) $item['label'] ) : '';
				$number = isset( $item['number'] ) ? sanitize_text_field( (string) $item['number'] ) : '';
				$url    = isset( $item['url'] ) && '' !== trim( (string) $item['url'] )
					? esc_url_raw( BadgeCatalog::enforce_https( (string) $item['url'] ) )
					: '';
				if ( '' === $label && '' === $number ) {
					continue;
				}
				$custom_licenses[] = array(
					'label'  => $label,
					'number' => $number,
					'url'    => $url,
				);
			}
		}
		$merged['custom_licenses'] = $custom_licenses;

		$known_presets    = BadgeCatalog::presets( true );
		$selected_presets = array();
		if ( is_array( $merged['selected_presets'] ) ) {
			foreach ( $merged['selected_presets'] as $preset_key ) {
				if ( ! is_scalar( $preset_key ) ) {
					continue;
				}
				$clean_key = sanitize_key( (string) $preset_key );
				if ( isset( $known_presets[ $clean_key ] ) && ! in_array( $clean_key, $selected_presets, true ) ) {
					$selected_presets[] = $clean_key;
				}
			}
		}
		$merged['selected_presets'] = $selected_presets;

		$certificates = array();
		if ( is_array( $merged['certificates'] ) ) {
			foreach ( $merged['certificates'] as $cert ) {
				if ( ! is_array( $cert ) ) {
					continue;
				}
				$img_id  = isset( $cert['image_id'] ) ? absint( $cert['image_id'] ) : 0;
				$title   = isset( $cert['title'] ) ? sanitize_text_field( (string) $cert['title'] ) : '';
				$type    = isset( $cert['type'] ) ? sanitize_text_field( (string) $cert['type'] ) : '';
				$number  = isset( $cert['number'] ) ? sanitize_text_field( (string) $cert['number'] ) : '';
				$expires = isset( $cert['expires_at'] ) ? sanitize_text_field( (string) $cert['expires_at'] ) : '';
				$visible = ! array_key_exists( 'visible', $cert ) || ( ! empty( $cert['visible'] ) && '0' !== (string) $cert['visible'] );
				if ( 0 === $img_id && '' === $title ) {
					continue;
				}
				$certificates[] = array(
					'image_id'   => $img_id,
					'title'      => $title,
					'type'       => '' !== $type ? $type : __( '营业执照', 'wpicp' ),
					'number'     => $number,
					'expires_at' => $expires,
					'visible'    => $visible,
				);
			}
		}
		$merged['certificates'] = $certificates;

		$merged['certificate_click_mode'] = in_array( (string) $merged['certificate_click_mode'], array( 'lightbox', 'page' ), true )
			? (string) $merged['certificate_click_mode']
			: 'lightbox';
		$page_id                          = absint( $merged['certificates_page'] );
		$merged['certificates_page']      = $page_id > 0 ? $page_id : '';
		$merged['cert_watermark_enabled'] = ! empty( $merged['cert_watermark_enabled'] ) && '0' !== (string) $merged['cert_watermark_enabled'];
		$merged['cert_watermark_text']    = sanitize_text_field( (string) $merged['cert_watermark_text'] );
		$merged['cert_watermark_layout']  = in_array( (string) $merged['cert_watermark_layout'], array( 'tile', 'center', 'corner' ), true )
			? (string) $merged['cert_watermark_layout']
			: 'tile';
		$merged['cert_watermark_tone']    = in_array( (string) $merged['cert_watermark_tone'], array( 'light', 'standard', 'strong', 'red' ), true )
			? (string) $merged['cert_watermark_tone']
			: 'standard';
		$merged['cert_watermark_engine']  = in_array( (string) $merged['cert_watermark_engine'], array( 'server', 'css' ), true )
			? (string) $merged['cert_watermark_engine']
			: 'server';
		$merged['cert_anti_save']         = ! empty( $merged['cert_anti_save'] ) && '0' !== (string) $merged['cert_anti_save'];

		$badges = array();
		if ( is_array( $merged['badges'] ) ) {
			foreach ( $merged['badges'] as $badge ) {
				if ( ! is_array( $badge ) ) {
					continue;
				}
				$img_id = isset( $badge['image_id'] ) ? absint( $badge['image_id'] ) : 0;
				$title  = isset( $badge['title'] ) ? sanitize_text_field( (string) $badge['title'] ) : '';
				$url    = isset( $badge['url'] ) && '' !== trim( (string) $badge['url'] )
					? esc_url_raw( BadgeCatalog::enforce_https( (string) $badge['url'] ) )
					: '';
				if ( 0 === $img_id && '' === $url && '' === $title ) {
					continue;
				}
				$badges[] = array(
					'image_id' => $img_id,
					'title'    => $title,
					'url'      => $url,
				);
			}
		}
		$merged['badges'] = $badges;

		$merged['auto_footer']        = ! empty( $merged['auto_footer'] ) && '0' !== (string) $merged['auto_footer'];
		$merged['footer_style']       = in_array( (string) $merged['footer_style'], array( 'minimal', 'standard', 'badges' ), true )
			? (string) $merged['footer_style']
			: 'standard';
		$merged['footer_align']       = in_array( (string) $merged['footer_align'], array( 'center', 'left', 'between' ), true )
			? (string) $merged['footer_align']
			: 'center';
		$merged['footer_separator']   = in_array( (string) $merged['footer_separator'], array( '|', '·', 'space' ), true )
			? (string) $merged['footer_separator']
			: '|';
		$merged['default_image_size'] = 'full' === (string) $merged['default_image_size'] ? 'full' : 'thumbnail';

		$classes = array();
		foreach ( preg_split( '/\s+/', trim( (string) $merged['custom_css_class'] ) ) as $cls ) {
			$clean_cls = sanitize_html_class( (string) $cls );
			if ( '' !== $clean_cls ) {
				$classes[] = $clean_cls;
			}
		}
		$merged['custom_css_class'] = implode( ' ', $classes );

		$allowed_footer_items = array(
			'company',
			'icp',
			'mps',
			'edi',
			'aigc',
			'algorithm',
			'app',
			'miniapp',
			'custom_licenses',
			'report',
			'policy',
			'certificates',
		);
		$footer_items         = array();
		if ( is_array( $merged['footer_items'] ) ) {
			foreach ( $merged['footer_items'] as $item_key ) {
				$clean_item = sanitize_key( (string) $item_key );
				if ( in_array( $clean_item, $allowed_footer_items, true ) && ! in_array( $clean_item, $footer_items, true ) ) {
					$footer_items[] = $clean_item;
				}
			}
		}
		$merged['footer_items'] = $footer_items;

		$merged['allow_subsite_override'] = ! empty( $merged['allow_subsite_override'] ) && '0' !== (string) $merged['allow_subsite_override'];
		$merged['clean_on_uninstall']     = ! empty( $merged['clean_on_uninstall'] ) && '0' !== (string) $merged['clean_on_uninstall'];
		$merged['access_provider']        = in_array( (string) $merged['access_provider'], array( 'aliyun', 'tencent', 'huawei', 'baidu', 'volc', 'other' ), true )
			? (string) $merged['access_provider']
			: 'aliyun';
		$merged['home_check_enabled']     = ! empty( $merged['home_check_enabled'] ) && '0' !== (string) $merged['home_check_enabled'];
		$merged['keepalive_enabled']      = ! empty( $merged['keepalive_enabled'] ) && '0' !== (string) $merged['keepalive_enabled'];
		$merged['keepalive_url']          = '' !== trim( (string) $merged['keepalive_url'] )
			? esc_url_raw( BadgeCatalog::enforce_https( (string) $merged['keepalive_url'] ) )
			: '';
		$merged['expected_provider_ips']  = sanitize_text_field( (string) $merged['expected_provider_ips'] );
		$merged['keepalive_interval']     = in_array( (string) $merged['keepalive_interval'], array( '1d', '3d', '7d', '14d' ), true )
			? (string) $merged['keepalive_interval']
			: '3d';
		$merged['keepalive_keyword']      = sanitize_text_field( (string) $merged['keepalive_keyword'] );
		$merged['alert_email']            = function_exists( 'sanitize_email' )
			? sanitize_email( (string) $merged['alert_email'] )
			: sanitize_text_field( (string) $merged['alert_email'] );
		$merged['ad_law_enabled']         = ! empty( $merged['ad_law_enabled'] ) && '0' !== (string) $merged['ad_law_enabled'];
		$merged['ad_law_remote_sync']     = ! empty( $merged['ad_law_remote_sync'] ) && '0' !== (string) $merged['ad_law_remote_sync'];
		$merged['ad_law_sync_interval']   = in_array( (string) $merged['ad_law_sync_interval'], array( 'daily', 'weekly', 'manual' ), true )
			? (string) $merged['ad_law_sync_interval']
			: 'weekly';
		$allowed_groups                   = array( 'absolute', 'promise', 'authority', 'regulated' );
		$rule_groups                      = array();
		if ( is_array( $merged['ad_law_rule_groups'] ) ) {
			foreach ( $merged['ad_law_rule_groups'] as $grp ) {
				$clean_grp = sanitize_key( (string) $grp );
				if ( in_array( $clean_grp, $allowed_groups, true ) && ! in_array( $clean_grp, $rule_groups, true ) ) {
					$rule_groups[] = $clean_grp;
				}
			}
		}
		$merged['ad_law_rule_groups']  = $rule_groups;
		$merged['ad_law_editor_panel'] = ! empty( $merged['ad_law_editor_panel'] ) && '0' !== (string) $merged['ad_law_editor_panel'];

		$post_types = array();
		if ( is_array( $merged['ad_law_scan_post_types'] ) ) {
			foreach ( $merged['ad_law_scan_post_types'] as $pt ) {
				$clean_pt = sanitize_key( (string) $pt );
				if ( '' !== $clean_pt && ! in_array( $clean_pt, $post_types, true ) ) {
					$post_types[] = $clean_pt;
				}
			}
		}
		$merged['ad_law_scan_post_types'] = $post_types;

		$allowlist     = array();
		$raw_allowlist = $merged['ad_law_allowlist'];
		if ( is_string( $raw_allowlist ) ) {
			$raw_allowlist = preg_split( '/[\r\n,，]+/u', $raw_allowlist );
		}
		if ( is_array( $raw_allowlist ) ) {
			foreach ( $raw_allowlist as $term ) {
				if ( is_scalar( $term ) ) {
					$clean_term = sanitize_text_field( trim( (string) $term ) );
					if ( '' !== $clean_term && ! in_array( $clean_term, $allowlist, true ) ) {
						$allowlist[] = $clean_term;
					}
				}
			}
		}
		$merged['ad_law_allowlist'] = $allowlist;

		if ( array_key_exists( 'ai_engine', $raw ) ) {
			$ai_engine = 'wpmind' === (string) $raw['ai_engine'] ? 'wpmind' : 'offline';
		} elseif ( array_key_exists( 'ai_review_enabled', $raw ) ) {
			$ai_engine = ( ! empty( $raw['ai_review_enabled'] ) && '0' !== (string) $raw['ai_review_enabled'] ) ? 'wpmind' : 'offline';
		} else {
			$ai_engine = 'wpmind' === (string) $merged['ai_engine'] ? 'wpmind' : 'offline';
		}
		$merged['ai_engine']         = $ai_engine;
		$merged['ai_review_enabled'] = 'wpmind' === $ai_engine;
		$merged['wpcy_suite_compliance_sync'] = ! empty( $merged['wpcy_suite_compliance_sync'] ) && '0' !== (string) $merged['wpcy_suite_compliance_sync'];
		$merged['adlaw_wpmind_review']        = ! empty( $merged['adlaw_wpmind_review'] ) && '0' !== (string) $merged['adlaw_wpmind_review'];

		if ( array_key_exists( 'module_badges', $raw ) ) {
			$merged['module_badges'] = ! empty( $raw['module_badges'] ) && '0' !== (string) $raw['module_badges'];
		} else {
			$merged['module_badges'] = ! empty( $merged['selected_presets'] )
				|| ! empty( $merged['badges'] )
				|| ! empty( $merged['certificates'] );
		}

		if ( array_key_exists( 'module_access', $raw ) ) {
			$merged['module_access'] = ! empty( $raw['module_access'] ) && '0' !== (string) $raw['module_access'];
		} else {
			$merged['module_access'] = ! empty( $merged['keepalive_enabled'] )
				|| '' !== trim( (string) $merged['keepalive_url'] );
		}

		if ( array_key_exists( 'module_adlaw', $raw ) ) {
			$merged['module_adlaw'] = ! empty( $raw['module_adlaw'] ) && '0' !== (string) $raw['module_adlaw'];
		} else {
			$merged['module_adlaw'] = ! empty( $merged['ad_law_allowlist'] );
		}

		return $merged;
	}

	/**
	 * Read fallback values from WordPress Core (`zh_cn_l10n_icp_num`, `cn_icp`, `cn_ga`)
	 * and legacy `wpicp_*` keys when `wpicp_settings` has not been saved yet.
	 *
	 * @param bool $network Whether reading network-level options.
	 * @return array<string, mixed>
	 */
	public static function fallback_from_legacy( $network = false ) {
		$getter = static function ( $key, $fallback = '' ) use ( $network ) {
			if ( $network && function_exists( 'get_site_option' ) ) {
				return get_site_option( $key, $fallback );
			}
			return get_option( $key, $fallback );
		};

		$icp = trim( (string) $getter( 'wpicp_license', '' ) );
		if ( '' === $icp && ! $network ) {
			$icp = trim( (string) get_option( 'zh_cn_l10n_icp_num', '' ) );
		}
		if ( '' === $icp && ! $network ) {
			$icp = trim( (string) get_option( 'cn_icp', '' ) );
		}

		$wangan = trim( (string) $getter( 'wpicp_wangan', '' ) );
		if ( '' === $wangan && ! $network ) {
			$wangan = trim( (string) get_option( 'cn_ga', '' ) );
		}

		return self::normalize(
			array(
				'icp_number'             => $icp,
				'province_abbr'          => (string) $getter( 'wpicp_province', '' ),
				'public_security_code'   => $wangan,
				'company_legal_name'     => (string) $getter( 'wpicp_company', '' ),
				'report_email'           => (string) $getter( 'wpicp_email', '' ),
				'report_phone'           => (string) $getter( 'wpicp_phone', '' ),
				'edi_number'             => (string) $getter( 'wpicp_edi', '' ),
				'app_number'             => (string) $getter( 'wpicp_app', '' ),
				'miniapp_number'         => (string) $getter( 'wpicp_miniapp', '' ),
				'certificates'           => $getter( 'wpicp_certificates', array() ),
				'certificates_page'      => $getter( 'wpicp_certificates_page', 0 ),
				'badges'                 => $getter( 'wpicp_badges', array() ),
				'selected_presets'       => $getter( 'wpicp_selected_presets', array() ),
				'allow_subsite_override' => '0' !== (string) ( function_exists( 'get_site_option' ) ? get_site_option( 'wpicp_allow_subsite_override', '1' ) : '1' ),
				'default_image_size'     => (string) $getter( 'wpicp_default_image_size', 'thumbnail' ),
				'custom_css_class'       => (string) $getter( 'wpicp_custom_css_class', '' ),
			)
		);
	}
}
