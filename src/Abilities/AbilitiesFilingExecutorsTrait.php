<?php
/**
 * Controlled filing update callback and validation helpers for `wpicp/filing-update`.
 *
 * @package WenPai\ICP\Abilities
 */

namespace WenPai\ICP\Abilities;

use WenPai\ICP\Options\BadgeCatalog;
use WenPai\ICP\Options\SettingsStore;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handler and validators for `wpicp/filing-update` and multisite source resolution.
 */
trait AbilitiesFilingExecutorsTrait {

	/**
	 * Execute `wpicp/filing-update` (high-risk write, `manage_options`, `requires_confirm: true`).
	 *
	 * Defaults to `dry_run: true` and refuses subsite overrides with HTTP 403 when
	 * Multisite `allow_subsite_override` is `false`.
	 *
	 * @param mixed $input Whitelisted filing update fields and optional `dry_run`.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function execute_filing_update( $input = array() ) {
		if ( ! self::permission_manage_options( $input ) ) {
			return new WP_Error( 'wpicp_forbidden', __( '当前用户缺少 manage_options 权限。', 'wpicp' ), array( 'status' => 403 ) );
		}

		if ( ! is_array( $input ) ) {
			return new WP_Error( 'wpicp_invalid_input', __( '备案更新参数必须是对象。', 'wpicp' ), array( 'status' => 400 ) );
		}

		$allowed_keys = array_merge( self::FILING_WHITELIST, array( 'dry_run' ) );
		foreach ( array_keys( $input ) as $key ) {
			if ( ! in_array( (string) $key, $allowed_keys, true ) ) {
				return new WP_Error(
					'wpicp_field_forbidden',
					sprintf(
						/* translators: %s: disallowed field name */
						__( '不允许通过此工具修改字段：%s。仅允许 icp_number、police_number、company_name、show_footer。', 'wpicp' ),
						sanitize_key( (string) $key )
					),
					array( 'status' => 400 )
				);
			}
		}

		$provided_fields = array_values( array_intersect( self::FILING_WHITELIST, array_keys( $input ) ) );
		if ( empty( $provided_fields ) ) {
			return new WP_Error(
				'wpicp_no_filing_fields',
				__( '请至少提供一个白名单备案字段（icp_number、police_number、company_name、show_footer）。', 'wpicp' ),
				array( 'status' => 400 )
			);
		}

		if ( array_key_exists( 'dry_run', $input ) && ! is_bool( $input['dry_run'] ) ) {
			return new WP_Error( 'wpicp_invalid_dry_run', __( '预演模式参数必须是布尔值。', 'wpicp' ), array( 'status' => 400 ) );
		}
		$dry_run = ! array_key_exists( 'dry_run', $input ) || false !== $input['dry_run'];

		if ( function_exists( 'is_multisite' ) && is_multisite() && ! SettingsStore::allows_subsite_override() ) {
			return new WP_Error(
				'wpicp_network_locked',
				__( '当前多站点网络已锁定统一备案配置，拒绝子站覆写。', 'wpicp' ),
				array( 'status' => 403 )
			);
		}

		$effective_before = SettingsStore::effective();
		$validated        = self::validate_and_map_filing_updates( $input, $effective_before );
		if ( is_wp_error( $validated ) ) {
			return $validated;
		}

		$merged_payload = array_merge( $effective_before, $validated );
		$candidate      = SettingsStore::normalize( $merged_payload );
		$before_view    = self::filing_snapshot( $effective_before );
		$after_view     = self::filing_snapshot( $candidate );

		$diff = array();
		foreach ( $before_view as $field => $old_val ) {
			if ( $after_view[ $field ] !== $old_val ) {
				$diff[ $field ] = array(
					'from' => $old_val,
					'to'   => $after_view[ $field ],
				);
			}
		}

		if ( $dry_run ) {
			return array(
				'dry_run'        => true,
				'applied'        => false,
				'saved'          => false,
				'source'         => self::resolve_filing_source(),
				'changed_count'  => count( $diff ),
				'changed_fields' => array_keys( $diff ),
				'before'         => $before_view,
				'after'          => $after_view,
				'diff'           => $diff,
			);
		}

		SettingsStore::save_site( $merged_payload );
		if ( class_exists( 'WPBEE_Connect_Cache' ) && method_exists( 'WPBEE_Connect_Cache', 'clear' ) ) {
			\WPBEE_Connect_Cache::clear();
		}

		$saved_view = self::filing_snapshot( SettingsStore::effective() );

		return array(
			'dry_run'        => false,
			'applied'        => true,
			'saved'          => true,
			'source'         => self::resolve_filing_source(),
			'changed_count'  => count( $diff ),
			'changed_fields' => array_keys( $diff ),
			'before'         => $before_view,
			'after'          => $saved_view,
			'diff'           => $diff,
		);
	}

	/**
	 * Determine active filing configuration source (`single` | `network_inherited` | `subsite_override`).
	 *
	 * @return string
	 */
	private static function resolve_filing_source() {
		if ( ! function_exists( 'is_multisite' ) || ! is_multisite() ) {
			return 'single';
		}
		if ( ! SettingsStore::allows_subsite_override() ) {
			return 'network_inherited';
		}
		$site_raw = function_exists( 'get_option' ) ? get_option( SettingsStore::OPTION_SITE, null ) : null;
		if ( is_array( $site_raw ) && ! empty( $site_raw ) ) {
			return 'subsite_override';
		}
		return 'network_inherited';
	}

	/**
	 * Validate whitelisted filing fields and map them to `SettingsStore` keys.
	 *
	 * @param array<string, mixed> $input            Caller input.
	 * @param array<string, mixed> $effective_before Current effective settings.
	 * @return array<string, mixed>|WP_Error
	 */
	private static function validate_and_map_filing_updates( array $input, array $effective_before ) {
		$updates       = array();
		$province_hint = isset( $effective_before['province_abbr'] ) ? trim( (string) $effective_before['province_abbr'] ) : '';

		if ( array_key_exists( 'icp_number', $input ) ) {
			if ( ! is_string( $input['icp_number'] ) ) {
				return new WP_Error( 'wpicp_invalid_icp_number', __( 'icp_number 必须是字符串。', 'wpicp' ), array( 'status' => 400 ) );
			}
			$raw_icp = trim( $input['icp_number'] );
			if ( '' === $raw_icp ) {
				$updates['icp_number'] = '';
			} else {
				$icp_info = BadgeCatalog::parse_icp( $raw_icp );
				if ( ! $icp_info['valid'] || '' === $icp_info['province'] ) {
					return new WP_Error(
						'wpicp_invalid_icp_number',
						__( 'ICP 备案号格式不规范，标准格式示例：粤ICP备2023091240号-1。', 'wpicp' ),
						array( 'status' => 400 )
					);
				}
				$updates['icp_number'] = $icp_info['normalized'];
				$province_hint         = $icp_info['province'];
			}
		}

		if ( array_key_exists( 'police_number', $input ) ) {
			if ( ! is_string( $input['police_number'] ) ) {
				return new WP_Error( 'wpicp_invalid_police_number', __( 'police_number 必须是字符串。', 'wpicp' ), array( 'status' => 400 ) );
			}
			$raw_police = trim( $input['police_number'] );
			if ( '' === $raw_police ) {
				$updates['public_security_code']   = '';
				$updates['public_security_number'] = '';
			} else {
				$mps_info = BadgeCatalog::parse_mps( $raw_police, $province_hint );
				if ( ! $mps_info['valid'] ) {
					return new WP_Error(
						'wpicp_invalid_police_number',
						__( '公安联网备案号格式不规范，须包含省份简称与 14 位数字编码（示例：粤公网安备44010602000000号）。', 'wpicp' ),
						array( 'status' => 400 )
					);
				}
				$updates['province_abbr']          = $mps_info['province'];
				$updates['public_security_code']   = $mps_info['code'];
				$updates['public_security_number'] = $mps_info['formatted'];
			}
		}

		if ( array_key_exists( 'company_name', $input ) ) {
			if ( ! is_string( $input['company_name'] ) ) {
				return new WP_Error( 'wpicp_invalid_company_name', __( 'company_name 必须是字符串。', 'wpicp' ), array( 'status' => 400 ) );
			}
			$raw_company   = trim( $input['company_name'] );
			$clean_company = sanitize_text_field( $raw_company );
			$char_len      = function_exists( 'mb_strlen' ) ? (int) mb_strlen( $clean_company, 'UTF-8' ) : strlen( $clean_company );
			if ( ( '' !== $raw_company && '' === $clean_company ) || $char_len > 120 ) {
				return new WP_Error(
					'wpicp_invalid_company_name',
					__( '主办单位名称格式不规范或超过 120 字长度上限。', 'wpicp' ),
					array( 'status' => 400 )
				);
			}
			$updates['company_legal_name'] = $clean_company;
		}

		if ( array_key_exists( 'show_footer', $input ) ) {
			if ( ! is_bool( $input['show_footer'] ) ) {
				return new WP_Error( 'wpicp_invalid_show_footer', __( 'show_footer 必须是布尔值。', 'wpicp' ), array( 'status' => 400 ) );
			}
			$updates['auto_footer'] = (bool) $input['show_footer'];
		}

		return $updates;
	}

	/**
	 * Build normalized 4-field whitelist snapshot from an effective settings array.
	 *
	 * @param array<string, mixed> $cfg Normalized effective settings.
	 * @return array{icp_number:string, police_number:string, company_name:string, show_footer:bool}
	 */
	private static function filing_snapshot( array $cfg ) {
		return array(
			'icp_number'    => isset( $cfg['icp_number'] ) ? (string) $cfg['icp_number'] : '',
			'police_number' => isset( $cfg['public_security_number'] ) ? (string) $cfg['public_security_number'] : '',
			'company_name'  => isset( $cfg['company_legal_name'] ) ? (string) $cfg['company_legal_name'] : '',
			'show_footer'   => ! empty( $cfg['auto_footer'] ),
		);
	}
}
