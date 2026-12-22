<?php
/**
 * Deterministic zero-PII fixture catalog for WPICP (DEMO-STD-2026-21).
 *
 * @package WenPai\ICP\Demo
 */

namespace WenPai\ICP\Demo;

use WenPai\ICP\Admin\Telemetry;
use WenPai\ICP\Options\MultisiteStore;
use WenPai\ICP\Options\SettingsStore;

if ( ! defined( 'ABSPATH' ) && ! defined( 'WENPAI_CORE_UNIT_TEST' ) ) {
	exit;
}

final class DemoCatalog {

	/**
	 * Site options tracked in backup snapshot.
	 *
	 * @return string[]
	 */
	public static function tracked_site_options(): array {
		return array(
			SettingsStore::OPTION_SITE,
			'wpicp_audit_summary',
			'zh_cn_l10n_icp_num',
			'cn_icp',
			'cn_ga',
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
			MultisiteStore::STORE_OPTION,
			Telemetry::OPT_IN_OPTION,
		);
	}

	/**
	 * Network site options tracked in backup snapshot.
	 *
	 * @return string[]
	 */
	public static function tracked_network_options(): array {
		return array(
			SettingsStore::OPTION_NETWORK,
			'wpicp_license',
			'wpicp_wangan',
			'wpicp_province',
			'wpicp_company',
			'wpicp_email',
			'wpicp_phone',
			'wpicp_edi',
			'wpicp_app',
			'wpicp_miniapp',
			'wpicp_allow_subsite_override',
			'wpicp_default_image_size',
			'wpicp_custom_css_class',
			'wpicp_selected_presets',
			MultisiteStore::STORE_OPTION,
			'wenpai_core_hide_subsite_menu_wpicp',
		);
	}

	/**
	 * Return deterministic zero-PII fixture definition for a target state.
	 *
	 * @param string $state One of: empty, demo, error, multisite.
	 * @return array<string, mixed>
	 */
	public static function fixture_for_state( string $state ): array {
		$base = SettingsStore::defaults();
		if ( 'empty' === $state ) {
			return array(
				'settings' => $base,
				'stats'    => array(
					'active' => true,
					'state'  => 'empty',
				),
			);
		}

		if ( 'error' === $state ) {
			return array(
				'settings' => array_merge(
					$base,
					array(
						'icp_number'           => 'INVALID-DEMO-000',
						'icp_site_name'        => '示例待核验站点',
						'company_legal_name'   => '文派示例网络科技有限公司',
						'auto_footer'          => true,
						'module_access'        => true,
						'module_adlaw'         => true,
					)
				),
				'stats'    => array(
					'active'       => true,
					'state'        => 'error',
					'notice_level' => 'warn',
					'notice_text'  => __( '演示故障态：备案编号格式不符合工信部规范，且接入商子域名保活待核验（无外部请求模拟）。', 'wpicp' ),
				),
			);
		}

		if ( 'multisite' === $state ) {
			$net = array_merge(
				$base,
				array(
					'icp_number'             => '粤ICP备2026000100号-1',
					'icp_site_name'          => '文派多站点主站',
					'province_abbr'          => '粤',
					'public_security_code'   => '44010602000100',
					'company_legal_name'     => '文派示例网络科技有限公司',
					'auto_footer'            => true,
					'footer_style'           => 'standard',
					'allow_subsite_override' => true,
				)
			);
			return array(
				'settings'        => $net,
				'network'         => $net,
				'locked'          => array(
					'company_legal_name',
					'province_abbr',
					'public_security_code',
				),
				'blog_2_override' => array(
					'icp_site_name' => '文派文档子站',
					'footer_style'  => 'minimal',
				),
				'stats'           => array(
					'active' => true,
					'state'  => 'multisite',
				),
			);
		}

		return array(
			'settings' => array_merge(
				$base,
				array(
					'icp_number'           => '粤ICP备2026000100号-1',
					'icp_site_name'        => '文派开源示例站',
					'province_abbr'        => '粤',
					'public_security_code' => '44010602000100',
					'company_legal_name'   => '文派示例网络科技有限公司',
					'edi_number'           => '粤B2-20260100',
					'report_email'         => 'compliance@example-site.invalid',
					'auto_footer'          => true,
					'footer_style'         => 'standard',
					'module_badges'        => true,
					'module_adlaw'         => true,
				)
			),
			'stats'    => array(
				'active' => true,
				'state'  => 'demo',
			),
		);
	}
}
