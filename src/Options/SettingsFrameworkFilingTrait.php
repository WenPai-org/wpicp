<?php
/**
 * Declarative settings schema fields for Filing & Badges tabs.
 *
 * @package WenPai\ICP
 */

namespace WenPai\ICP\Options;

use Wenpai_Admin_Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Filing and Badges tab field definitions for SettingsStore::register_framework().
 */
trait SettingsFrameworkFilingTrait {

	/**
	 * Build and register the declarative `Wenpai_Admin_Settings` schema instance.
	 *
	 * @param string $option_name Option key (`wpicp_settings` or `wpicp_network_settings`).
	 * @return Wenpai_Admin_Settings
	 */
	public static function register_framework( $option_name = self::OPTION_SITE ) {
		$existing = Wenpai_Admin_Settings::get_instance( $option_name );
		if ( $existing instanceof Wenpai_Admin_Settings ) {
			return $existing;
		}

		$is_network_opt = self::OPTION_NETWORK === $option_name;
		$defaults       = self::defaults();

		$preset_choices = array();
		foreach ( BadgeCatalog::presets( true ) as $key => $preset ) {
			$img_url                = BadgeCatalog::image_url( $preset['file'] );
			$preset_choices[ $key ] = array(
				'label'      => $preset['title'],
				'meta'       => $preset['group'],
				'media_html' => '<img src="' . esc_url( $img_url ) . '" alt="' . esc_attr( $preset['title'] ) . '" width="88" height="32">',
			);
		}

		$post_types_cb = static function () {
			if ( function_exists( 'get_post_types' ) ) {
				$objs = get_post_types( array( 'public' => true ), 'objects' );
				$out  = array();
				foreach ( (array) $objs as $slug => $obj ) {
					if ( 'attachment' === $slug ) {
						continue;
					}
					$label        = is_object( $obj ) && isset( $obj->labels->singular_name )
						? (string) $obj->labels->singular_name
						: (string) $slug;
					$out[ $slug ] = $label;
				}
				if ( array() !== $out ) {
					return $out;
				}
			}
			return array(
				'post' => __( '文章', 'wpicp' ),
				'page' => __( '页面', 'wpicp' ),
			);
		};

		$fields = array_merge(
			self::framework_filing_and_badges_fields( $defaults, $preset_choices ),
			self::framework_display_and_audit_fields( $defaults, $post_types_cb )
		);

		return Wenpai_Admin_Settings::register(
			$option_name,
			$fields,
			array(
				'layout'  => 'row',
				'version' => self::SCHEMA_VERSION,
				'tools'   => array(
					'plugin'         => 'wpicp',
					'plugin_version' => defined( 'WPICP_VERSION' ) ? WPICP_VERSION : '4.0.0',
					'capability'     => $is_network_opt ? 'manage_network_options' : 'manage_options',
				),
			)
		);
	}

	/**
	 * Build Filing and Badges tab field schemas.
	 *
	 * @param array<string, mixed> $defaults       Default settings array.
	 * @param array<string, array> $preset_choices Preset badge picker choices.
	 * @return array<string, array<string, mixed>>
	 */
	private static function framework_filing_and_badges_fields( array $defaults, array $preset_choices ) {
		return array(
			'icp_number'             => array(
				'type'        => 'text',
				'tab'         => 'filing',
				'default'     => $defaults['icp_number'],
				'label'       => __( '工信部 ICP 备案号', 'wpicp' ),
				'placeholder' => '粤ICP备2023091240号-1',
				'desc'        => __( '自动识别主体号与网站序号，跳转工信部公示页。', 'wpicp' ),
				'sanitize'    => static function ( $v ) {
					$parsed = BadgeCatalog::parse_icp( is_scalar( $v ) ? (string) $v : '' );
					return $parsed['normalized'];
				},
			),
			'icp_site_name'          => array(
				'type'        => 'text',
				'tab'         => 'filing',
				'default'     => $defaults['icp_site_name'],
				'label'       => __( '工信部登记网站名称', 'wpicp' ),
				'placeholder' => __( '文派示例站', 'wpicp' ),
				'desc'        => __( '用于首页合规自检核对网页标题是否与备案名称一致。', 'wpicp' ),
			),
			'province_abbr'          => array(
				'type'    => 'select',
				'tab'     => 'filing',
				'default' => $defaults['province_abbr'],
				'label'   => __( '公安联网备案省份', 'wpicp' ),
				'desc'    => __( '选择备案属地简称，留空时按备案号自动识别。', 'wpicp' ),
				'choices' => BadgeCatalog::province_choices(),
			),
			'public_security_code'   => array(
				'type'        => 'text',
				'tab'         => 'filing',
				'default'     => $defaults['public_security_code'],
				'label'       => __( '公安机关联网备案号', 'wpicp' ),
				'placeholder' => '44010602000000',
				'desc'        => __( '支持填纯数字或完整网安备号，自动提取编码。', 'wpicp' ),
				'sanitize'    => static function ( $v ) {
					$parsed = BadgeCatalog::parse_mps( is_scalar( $v ) ? (string) $v : '' );
					return $parsed['code'];
				},
			),
			'company_legal_name'     => array(
				'type'        => 'text',
				'tab'         => 'filing',
				'default'     => $defaults['company_legal_name'],
				'label'       => __( '主办单位法定全称', 'wpicp' ),
				'placeholder' => __( '示例科技有限公司', 'wpicp' ),
				'desc'        => __( '与营业执照及工信部备案主体名称保持一致。', 'wpicp' ),
			),
			'edi_number'             => array(
				'type'        => 'text',
				'tab'         => 'filing',
				'default'     => $defaults['edi_number'],
				'label'       => __( '增值电信业务经营许可证', 'wpicp' ),
				'placeholder' => '粤B2-20240001',
				'desc'        => __( '经营性站点填写的 ICP 证或 EDI 许可证编号。', 'wpicp' ),
			),
			'aigc_number'            => array(
				'type'        => 'text',
				'tab'         => 'filing',
				'default'     => $defaults['aigc_number'],
				'label'       => __( '生成式人工智能服务备案号', 'wpicp' ),
				'placeholder' => '广东-生成式AI备20250001号',
				'desc'        => __( '接入大模型或生成式 AI 服务的网信办备案编号。', 'wpicp' ),
			),
			'algorithm_number'       => array(
				'type'        => 'text',
				'tab'         => 'filing',
				'default'     => $defaults['algorithm_number'],
				'label'       => __( '境内互联网算法备案号', 'wpicp' ),
				'placeholder' => '网信算备440106123456701240019号',
				'desc'        => __( '互联网信息服务算法推荐管理系统的公示备案号。', 'wpicp' ),
			),
			'app_number'             => array(
				'type'        => 'text',
				'tab'         => 'filing',
				'default'     => $defaults['app_number'],
				'label'       => __( '移动应用 APP 备案号', 'wpicp' ),
				'placeholder' => '粤ICP备2023091240号-2A',
				'desc'        => __( '配套移动客户端在工信部登记的 APP 备案号。', 'wpicp' ),
			),
			'miniapp_number'         => array(
				'type'        => 'text',
				'tab'         => 'filing',
				'default'     => $defaults['miniapp_number'],
				'label'       => __( '小程序备案号', 'wpicp' ),
				'placeholder' => '粤ICP备2023091240号-3X',
				'desc'        => __( '微信、支付宝或抖音等平台小程序备案编号。', 'wpicp' ),
			),
			'report_email'           => array(
				'type'        => 'email',
				'tab'         => 'filing',
				'default'     => $defaults['report_email'],
				'label'       => __( '不良信息举报邮箱', 'wpicp' ),
				'placeholder' => 'report@example.com',
				'desc'        => __( '用于页脚公示违法和不良信息受理邮箱。', 'wpicp' ),
			),
			'report_phone'           => array(
				'type'        => 'text',
				'tab'         => 'filing',
				'default'     => $defaults['report_phone'],
				'label'       => __( '投诉与举报电话', 'wpicp' ),
				'placeholder' => '400-000-0000',
				'desc'        => __( '用于页脚公示客户投诉或违法信息举报热线。', 'wpicp' ),
			),
			'custom_licenses'        => array(
				'type'     => 'repeater',
				'tab'      => 'filing',
				'layout'   => 'stack',
				'max_rows' => 12,
				'default'  => $defaults['custom_licenses'],
				'label'    => __( '扩展行业行政许可证', 'wpicp' ),
				'desc'     => __( '可添加网络文化、广播电视或出版物等行业许可证。', 'wpicp' ),
				'fields'   => array(
					'label'  => array(
						'type'        => 'text',
						'label'       => __( '证照名称', 'wpicp' ),
						'placeholder' => __( '网络文化经营许可证', 'wpicp' ),
						'default'     => '',
					),
					'number' => array(
						'type'        => 'text',
						'label'       => __( '许可证编号', 'wpicp' ),
						'placeholder' => '粤网文〔2025〕0001-001号',
						'default'     => '',
					),
					'url'    => array(
						'type'        => 'url',
						'label'       => __( '查验链接（选填）', 'wpicp' ),
						'placeholder' => 'https://',
						'default'     => '',
					),
				),
			),
			'selected_presets'       => array(
				'type'         => 'multicheck',
				'tab'          => 'badges',
				'layout'       => 'stack',
				'presentation' => 'catalog',
				'default'      => $defaults['selected_presets'],
				'label'        => __( '官方监管与信任预设徽章', 'wpicp' ),
				'desc'         => __( '勾选需要展示的权威机构徽标，外链均采用 HTTPS。', 'wpicp' ),
				'choices'      => $preset_choices,
			),
			'certificates'           => array(
				'type'     => 'repeater',
				'tab'      => 'badges',
				'layout'   => 'stack',
				'max_rows' => 100,
				'default'  => $defaults['certificates'],
				'label'    => __( '电子证照亮照列表', 'wpicp' ),
				'desc'     => __( '从媒体库选择营业执照或许可证扫描件用于前台亮照。', 'wpicp' ),
				'fields'   => array(
					'image_id'   => array(
						'type'    => 'media',
						'label'   => __( '证照扫描图片', 'wpicp' ),
						'default' => 0,
					),
					'title'      => array(
						'type'        => 'text',
						'label'       => __( '证照标题', 'wpicp' ),
						'placeholder' => __( '营业执照电子亮照', 'wpicp' ),
						'default'     => '',
					),
					'type'       => array(
						'type'    => 'text',
						'label'   => __( '证照分类', 'wpicp' ),
						'default' => __( '营业执照', 'wpicp' ),
					),
					'number'     => array(
						'type'    => 'text',
						'label'   => __( '证照编号', 'wpicp' ),
						'default' => '',
					),
					'expires_at' => array(
						'type'    => 'text',
						'label'   => __( '有效期', 'wpicp' ),
						'default' => '',
					),
					'visible'    => array(
						'type'    => 'toggle',
						'label'   => __( '前台显示', 'wpicp' ),
						'default' => true,
					),
				),
			),
			'cert_watermark_enabled' => array(
				'type'    => 'toggle',
				'tab'     => 'badges',
				'default' => $defaults['cert_watermark_enabled'],
				'label'   => __( '启用亮照输出水印', 'wpicp' ),
				'desc'    => __( '对营业执照与行政许可证复印件自动叠加防盗水印，防止原图被盗用冒充。', 'wpicp' ),
			),
			'cert_watermark_text'    => array(
				'type'        => 'text',
				'tab'         => 'badges',
				'default'     => $defaults['cert_watermark_text'],
				'label'       => __( '水印文字模板', 'wpicp' ),
				'placeholder' => __( '仅供 {site_name} 官网亮照公示使用，他用无效', 'wpicp' ),
				'desc'        => __( '支持变量：{site_name} 站点名、{domain} 域名、{date} 当日日期。', 'wpicp' ),
				'depends_on'  => array(
					'field' => 'cert_watermark_enabled',
					'value' => true,
				),
			),
			'cert_watermark_layout'  => array(
				'type'         => 'radio',
				'presentation' => 'seg',
				'tab'          => 'badges',
				'default'      => $defaults['cert_watermark_layout'],
				'label'        => __( '水印排布样式', 'wpicp' ),
				'choices'      => array(
					'tile'   => __( '斜向平铺', 'wpicp' ),
					'center' => __( '居中大字', 'wpicp' ),
					'corner' => __( '右下压印', 'wpicp' ),
				),
				'depends_on'   => array(
					'field' => 'cert_watermark_enabled',
					'value' => true,
				),
			),
			'cert_watermark_tone'    => array(
				'type'         => 'radio',
				'presentation' => 'seg',
				'tab'          => 'badges',
				'default'      => $defaults['cert_watermark_tone'],
				'label'        => __( '水印浓度与色彩', 'wpicp' ),
				'choices'      => array(
					'light'    => __( '浅灰 16%', 'wpicp' ),
					'standard' => __( '标准 24%', 'wpicp' ),
					'strong'   => __( '深灰 38%', 'wpicp' ),
					'red'      => __( '防盗红章', 'wpicp' ),
				),
				'depends_on'   => array(
					'field' => 'cert_watermark_enabled',
					'value' => true,
				),
			),
			'cert_watermark_engine'  => array(
				'type'         => 'radio',
				'presentation' => 'seg',
				'tab'          => 'badges',
				'default'      => $defaults['cert_watermark_engine'],
				'label'        => __( '水印合成方式', 'wpicp' ),
				'desc'         => __( '服务端合成通过 GD 动态输出带水印副本并缓存，右键另存同样带水印。', 'wpicp' ),
				'choices'      => array(
					'server' => __( '服务端真图合成（防扒原图）', 'wpicp' ),
					'css'    => __( '前端图层叠加（零负载）', 'wpicp' ),
				),
				'depends_on'   => array(
					'field' => 'cert_watermark_enabled',
					'value' => true,
				),
			),
			'cert_anti_save'         => array(
				'type'    => 'toggle',
				'tab'     => 'badges',
				'default' => $defaults['cert_anti_save'],
				'label'   => __( '禁用证照右键另存与拖拽', 'wpicp' ),
				'desc'    => __( '在亮照画廊与灯箱大图模式中禁用图片右键菜单与拖拽下载。', 'wpicp' ),
			),
			'certificate_click_mode' => array(
				'type'         => 'radio',
				'presentation' => 'seg',
				'tab'          => 'badges',
				'default'      => $defaults['certificate_click_mode'],
				'label'        => __( '证照缩略图点击方式', 'wpicp' ),
				'desc'         => __( '选择点击证照后原地灯箱查看或跳转亮照详情页。', 'wpicp' ),
				'choices'      => array(
					'lightbox' => __( '灯箱放大查看', 'wpicp' ),
					'page'     => __( '跳转证照详情页', 'wpicp' ),
				),
			),
			'certificates_page'      => array(
				'type'      => 'entity',
				'post_type' => 'page',
				'tab'       => 'badges',
				'default'   => $defaults['certificates_page'],
				'label'     => __( '电子证照公示合集页', 'wpicp' ),
				'desc'      => __( '绑定含「文派证照公示合集」区块或短代码的公开页面，页脚「证照公示」入口将自动指向该页。', 'wpicp' ),
			),
			'badges'                 => array(
				'type'     => 'repeater',
				'tab'      => 'badges',
				'layout'   => 'stack',
				'max_rows' => 20,
				'default'  => $defaults['badges'],
				'label'    => __( '自定义合作与认证徽章', 'wpicp' ),
				'desc'     => __( '上传行业协会、云安全或合作伙伴认证图标及链接。', 'wpicp' ),
				'fields'   => array(
					'image_id' => array(
						'type'    => 'media',
						'label'   => __( '徽章图标', 'wpicp' ),
						'default' => 0,
					),
					'title'    => array(
						'type'        => 'text',
						'label'       => __( '徽章名称', 'wpicp' ),
						'placeholder' => __( '安全认证标识', 'wpicp' ),
						'default'     => '',
					),
					'url'      => array(
						'type'        => 'url',
						'label'       => __( '跳转链接', 'wpicp' ),
						'placeholder' => 'https://',
						'default'     => '',
					),
				),
			),
		);
	}
}
