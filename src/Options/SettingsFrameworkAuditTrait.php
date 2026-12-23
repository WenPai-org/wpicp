<?php
/**
 * Declarative settings schema fields for Display, Tools, Audit, and Modules tabs.
 *
 * @package WenPai\ICP
 */

namespace WenPai\ICP\Options;

use WenPai\ICP\Compliance\AccessMonitor;
use WenPai\ICP\Compliance\WpmindReviewer;
use Wenpai_Admin_UI;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Display, Tools, Compliance Audit, and Modules tab field definitions for SettingsStore::register_framework().
 */
trait SettingsFrameworkAuditTrait {

	/**
	 * Build Display, Tools, Audit, and Modules tab field schemas.
	 *
	 * @param array<string, mixed> $defaults      Default settings array.
	 * @param callable             $post_types_cb Public post types callback.
	 * @return array<string, array<string, mixed>>
	 */
	private static function framework_display_and_audit_fields( array $defaults, callable $post_types_cb ) {
		return array(
			'auto_footer'            => array(
				'type'    => 'toggle',
				'tab'     => 'display',
				'default' => $defaults['auto_footer'],
				'label'   => __( '自动注入站点页脚', 'wpicp' ),
				'desc'    => __( '免改主题模板，自动在页脚输出合规公示栏。', 'wpicp' ),
			),
			'footer_style'           => array(
				'type'         => 'radio',
				'presentation' => 'seg',
				'tab'          => 'display',
				'default'      => $defaults['footer_style'],
				'label'        => __( '页脚合规栏版式', 'wpicp' ),
				'desc'         => __( '跟随宿主主题文字颜色，自动适配浅色与深色页脚。', 'wpicp' ),
				'choices'      => array(
					'minimal'  => __( '极简单行', 'wpicp' ),
					'standard' => __( '标准双行', 'wpicp' ),
					'badges'   => __( '含信任徽章', 'wpicp' ),
				),
				'depends_on'   => array(
					'field' => 'auto_footer',
					'value' => true,
				),
			),
			'footer_align'           => array(
				'type'         => 'radio',
				'presentation' => 'seg',
				'tab'          => 'display',
				'default'      => $defaults['footer_align'],
				'label'        => __( '合规栏对齐方式', 'wpicp' ),
				'choices'      => array(
					'center'  => __( '居中对齐', 'wpicp' ),
					'left'    => __( '靠左对齐', 'wpicp' ),
					'between' => __( '两端分散', 'wpicp' ),
				),
				'depends_on'   => array(
					'field' => 'auto_footer',
					'value' => true,
				),
			),
			'footer_separator'       => array(
				'type'         => 'radio',
				'presentation' => 'seg',
				'tab'          => 'display',
				'default'      => $defaults['footer_separator'],
				'label'        => __( '条目分隔符', 'wpicp' ),
				'choices'      => array(
					'|'     => __( '竖线 |', 'wpicp' ),
					'·'     => __( '圆点 ·', 'wpicp' ),
					'space' => __( '纯留白', 'wpicp' ),
				),
			),
			'footer_items'           => array(
				'type'         => 'multicheck',
				'presentation' => 'checkgroup',
				'tab'          => 'display',
				'default'      => $defaults['footer_items'],
				'label'        => __( '合规栏默认显示项', 'wpicp' ),
				'desc'         => __( '仅实际填写了内容的项目会在前台输出。', 'wpicp' ),
				'choices'      => array(
					'company'         => __( '主办单位名称', 'wpicp' ),
					'icp'             => __( '工信部 ICP 备案号', 'wpicp' ),
					'mps'             => __( '公安机关联网备案号', 'wpicp' ),
					'edi'             => __( '增值电信业务经营许可证', 'wpicp' ),
					'aigc'            => __( '生成式 AI 服务备案号', 'wpicp' ),
					'algorithm'       => __( '境内互联网算法备案号', 'wpicp' ),
					'app'             => __( '移动应用 APP 备案号', 'wpicp' ),
					'miniapp'         => __( '小程序备案号', 'wpicp' ),
					'custom_licenses' => __( '扩展行业行政许可证', 'wpicp' ),
					'report'          => __( '举报邮箱与投诉电话', 'wpicp' ),
					'policy'          => __( '站点合规政策声明链接', 'wpicp' ),
					'certificates'    => __( '电子证照公示合集页入口', 'wpicp' ),
				),
			),
			'default_image_size'     => array(
				'type'         => 'radio',
				'presentation' => 'seg',
				'tab'          => 'badges',
				'default'      => $defaults['default_image_size'],
				'label'        => __( '证照与徽章默认图幅', 'wpicp' ),
				'choices'      => array(
					'thumbnail' => __( '缩略图', 'wpicp' ),
					'full'      => __( '原始尺寸', 'wpicp' ),
				),
			),
			'custom_css_class'       => array(
				'type'        => 'text',
				'tab'         => 'display',
				'default'     => $defaults['custom_css_class'],
				'label'       => __( '附加 CSS 类名', 'wpicp' ),
				'placeholder' => 'site-footer-compliance',
				'desc'        => __( '附加到前台短代码与区块外层容器的自定义类名。', 'wpicp' ),
			),
			'allow_subsite_override' => array(
				'type'    => 'toggle',
				'tab'     => 'display',
				'default' => $defaults['allow_subsite_override'],
				'label'   => __( '允许子站点覆盖网络配置', 'wpicp' ),
				'desc'    => __( '关闭后全网子站点强制继承网络管理端的备案配置。', 'wpicp' ),
			),
			'clean_on_uninstall'     => array(
				'type'    => 'toggle',
				'tab'     => 'tools',
				'default' => $defaults['clean_on_uninstall'],
				'label'   => __( '卸载时清理插件配置', 'wpicp' ),
				'desc'    => __( '仅在开启此项并删除插件时移除本插件保存的设置。', 'wpicp' ),
			),
			'access_provider'        => array(
				'type'    => 'select',
				'tab'     => 'audit_access',
				'default' => $defaults['access_provider'],
				'label'   => __( '备案接入服务商', 'wpicp' ),
				'desc'    => __( '标记当前域名 ICP 备案所在的中国内地云服务商。', 'wpicp' ),
				'choices' => AccessMonitor::provider_choices(),
			),
			'home_check_enabled'     => array(
				'type'    => 'toggle',
				'tab'     => 'audit_access',
				'default' => $defaults['home_check_enabled'],
				'label'   => __( '启用首页备案定时自检', 'wpicp' ),
				'desc'    => __( '每日检查首页可达性、底部 ICP 备案号、beian.miit.gov.cn 链接及标题一致性。', 'wpicp' ),
			),
			'keepalive_enabled'      => array(
				'type'    => 'toggle',
				'tab'     => 'audit_access',
				'default' => $defaults['keepalive_enabled'],
				'label'   => __( '启用接入商子域名保活访问', 'wpicp' ),
				'desc'    => __( '按天或按周低频请求解析至原接入商中国内地服务器 IP 的子域名，核对 DNS 并产生合规访问记录。', 'wpicp' ),
			),
			'keepalive_url'          => array(
				'type'        => 'url',
				'tab'         => 'audit_access',
				'default'     => $defaults['keepalive_url'],
				'label'       => __( '保活子域名地址', 'wpicp' ),
				'placeholder' => 'https://beian.example.com/',
				'desc'        => __( '将该子域名解析到原接入商中国内地服务器并放置含备案号的合规落地页。', 'wpicp' ),
				'depends_on'  => array(
					'field' => 'keepalive_enabled',
					'value' => true,
				),
			),
			'expected_provider_ips'  => array(
				'type'        => 'text',
				'tab'         => 'audit_access',
				'default'     => $defaults['expected_provider_ips'],
				'label'       => __( '预期接入商服务器 IP / CIDR', 'wpicp' ),
				'placeholder' => '47.115.120.18, 47.115.120.0/24',
				'desc'        => __( '定期校验 A / AAAA / CNAME 最终解析 IP，脱离该集合即标记接入不符风险。', 'wpicp' ),
				'depends_on'  => array(
					'field' => 'keepalive_enabled',
					'value' => true,
				),
			),
			'keepalive_interval'     => array(
				'type'         => 'radio',
				'presentation' => 'seg',
				'tab'          => 'audit_access',
				'default'      => $defaults['keepalive_interval'],
				'label'        => __( '定时访问与探测频率', 'wpicp' ),
				'desc'         => __( '按天或按周低频访问即可维持接入活跃与日志，避免触发 WAF 防护。', 'wpicp' ),
				'choices'      => array(
					'1d'  => __( '每天 1 次', 'wpicp' ),
					'3d'  => __( '每 3 天 1 次', 'wpicp' ),
					'7d'  => __( '每周 1 次', 'wpicp' ),
					'14d' => __( '每 2 周 1 次', 'wpicp' ),
				),
				'depends_on'   => array(
					'field' => 'keepalive_enabled',
					'value' => true,
				),
			),
			'keepalive_keyword'      => array(
				'type'        => 'text',
				'tab'         => 'audit_access',
				'default'     => $defaults['keepalive_keyword'],
				'label'       => __( '响应体校验关键词', 'wpicp' ),
				'placeholder' => __( '留空自动使用 ICP 备案号', 'wpicp' ),
				'desc'        => __( '状态码 200 且正文含该关键词、不含阻断/取消接入提示词才判通过。', 'wpicp' ),
				'depends_on'  => array(
					'field' => 'keepalive_enabled',
					'value' => true,
				),
			),
			'alert_email'            => array(
				'type'        => 'email',
				'tab'         => 'audit_access',
				'default'     => $defaults['alert_email'],
				'label'       => __( '异常告警接收邮箱', 'wpicp' ),
				'placeholder' => 'ops@example.com',
				'desc'        => __( '连续 2 次检测异常时发送提醒，预留 5 个工作日整改缓冲期。', 'wpicp' ),
			),
			'ad_law_enabled'         => array(
				'type'    => 'toggle',
				'tab'     => 'audit_adlaw',
				'default' => $defaults['ad_law_enabled'],
				'label'   => __( '启用《广告法》极限词巡检', 'wpicp' ),
				'desc'    => __( '本地毫秒级检测违禁词，内容不上传外部接口，向生态插件开放巡检钩子。', 'wpicp' ),
			),
			'ad_law_remote_sync'     => array(
				'type'       => 'toggle',
				'tab'        => 'audit_adlaw',
				'default'    => $defaults['ad_law_remote_sync'],
				'label'      => __( '启用无言（WordYeah）远程词库', 'wpicp' ),
				'desc'       => __( '从 api.wpcy.com 单向拉取无言（WordYeah）维护的最新极限词与安全复合词清单至本地缓存。', 'wpicp' ),
				'depends_on' => array(
					'field' => 'ad_law_enabled',
					'value' => true,
				),
			),
			'ai_engine'              => array(
				'type'       => 'choice',
				'tab'        => 'audit_adlaw',
				'layout'     => 'stack',
				'default'    => $defaults['ai_engine'],
				'label'      => __( '极限词复核方式', 'wpicp' ),
				'desc'       => __( '默认仅用本地词库扫描；启用文派心思后可在离线命中时结合语境甄别客观陈述与误报。', 'wpicp' ),
				'choices'    => static function () {
					$choices = array(
						'offline' => array(
							'label' => __( '纯离线词库', 'wpicp' ),
							'desc'  => __( '本地毫秒级匹配无言词库，文章内容不上传外部接口。', 'wpicp' ),
							'icon'  => 'shield-check',
						),
					);
					$gate    = WpmindReviewer::choice_gate();
					if ( empty( $gate['hidden'] ) ) {
						$choices['wpmind'] = array(
							'label'    => __( '文派心思语义复核', 'wpicp' ),
							'desc'     => __( '离线命中后由文派心思判断语境剔除误报，不可用时自动退回离线结果。', 'wpicp' ),
							'icon'     => 'sparkle',
							'hint'     => (string) ( $gate['hint'] ?? '' ),
							'disabled' => ! empty( $gate['disabled'] ),
						);
					}
					return $choices;
				},
				'depends_on' => array(
					'field' => 'ad_law_enabled',
					'value' => true,
				),
			),
			'ai_engine_status'       => array(
				'type'       => 'status',
				'tab'        => 'audit_adlaw',
				'label'      => __( '文派心思通道', 'wpicp' ),
				'status'     => static function () {
					return WpmindReviewer::status_payload();
				},
				'depends_on' => array(
					'field' => 'ad_law_enabled',
					'value' => true,
				),
			),
			'wpcy_suite_compliance_sync' => array(
				'type'                 => 'toggle',
				'tab'                  => 'audit_adlaw',
				'default'              => $defaults['wpcy_suite_compliance_sync'],
				'label'                => __( '全套白标与无言词库国内优选同步', 'wpicp' ),
				'desc'                 => __( '启用文派叶子后自动继承全套白标隐藏官方链，并按国内优选线路同步无言词库；ICP/公安备案公示与本地离线扫描保持免费。', 'wpicp' ),
				'requires_plugin'      => 'wp-china-yes',
				'requires_plugin_args' => array(
					'feature_desc' => __( '启用文派叶子后解锁全套白标隐藏官方链与无言词库国内优选同步；本地备案公示与离线广告法扫描保持免费。', 'wpicp' ),
					'cta_label'    => __( '了解文派叶子', 'wpicp' ),
					'manage_label' => __( '前往管理', 'wpicp' ),
				),
			),
			'adlaw_wpmind_review'        => array(
				'type'                 => 'toggle',
				'tab'                  => 'audit_adlaw',
				'default'              => $defaults['adlaw_wpmind_review'],
				'label'                => __( '《广告法》极限词 AI 语境误报复核', 'wpicp' ),
				'desc'                 => __( '启用文派心思后对离线命中的疑似极限词执行语境误报复核；未启用时纯离线词库扫描始终免费可用。', 'wpicp' ),
				'requires_plugin'      => 'wpmind',
				'requires_plugin_args' => array(
					'feature_desc' => __( '启用文派心思（WPMind）后解锁《广告法》极限词 AI 语境误报复核；本地离线词库扫描始终免费。', 'wpicp' ),
					'cta_label'    => __( '了解文派心思（WPMind）', 'wpicp' ),
					'manage_label' => __( '前往管理', 'wpicp' ),
				),
				'depends_on'           => array(
					'field' => 'ad_law_enabled',
					'value' => true,
				),
			),
			'ad_law_sync_interval'   => array(
				'type'         => 'radio',
				'presentation' => 'seg',
				'tab'          => 'audit_adlaw',
				'default'      => $defaults['ad_law_sync_interval'],
				'label'        => __( '远程词库更新频率', 'wpicp' ),
				'desc'         => __( '离线或网络受限时自动回退至插件内置基础词库，不影响本地扫描。', 'wpicp' ),
				'choices'      => array(
					'daily'  => __( '每天同步', 'wpicp' ),
					'weekly' => __( '每周同步', 'wpicp' ),
					'manual' => __( '仅手动同步', 'wpicp' ),
				),
				'depends_on'   => array(
					'field' => 'ad_law_remote_sync',
					'value' => true,
				),
			),
			'ad_law_rule_groups'     => array(
				'type'       => 'multicheck',
				'tab'        => 'audit_adlaw',
				'default'    => $defaults['ad_law_rule_groups'],
				'label'      => __( '无言词库启用分组', 'wpicp' ),
				'desc'       => __( '按站点所属行业勾选需要巡检的规则分类，减少跨行业误报。', 'wpicp' ),
				'choices'    => array(
					'absolute'  => __( '绝对化用语（最/第一/顶级）', 'wpicp' ),
					'promise'   => __( '无法证实承诺（永久/100%/包治）', 'wpicp' ),
					'authority' => __( '违规权威背书（国家级/特供/驰名）', 'wpicp' ),
					'regulated' => __( '医疗与金融行业敏感词', 'wpicp' ),
				),
				'depends_on' => array(
					'field' => 'ad_law_enabled',
					'value' => true,
				),
			),
			'ad_law_editor_panel'    => array(
				'type'       => 'toggle',
				'tab'        => 'audit_adlaw',
				'default'    => $defaults['ad_law_editor_panel'],
				'label'      => __( '编辑器实时巡检与发布前提示', 'wpicp' ),
				'desc'       => __( '写作时标出极限词风险与替换建议，不强制阻断发布。', 'wpicp' ),
				'depends_on' => array(
					'field' => 'ad_law_enabled',
					'value' => true,
				),
			),
			'ad_law_scan_post_types' => array(
				'type'       => 'multiselect',
				'tab'        => 'audit_adlaw',
				'default'    => $defaults['ad_law_scan_post_types'],
				'label'      => __( '全站巡检内容类型', 'wpicp' ),
				'desc'       => __( '选择全站批量巡检扫描的公开内容类型。', 'wpicp' ),
				'choices'    => $post_types_cb,
				'depends_on' => array(
					'field' => 'ad_law_enabled',
					'value' => true,
				),
			),
			'ad_law_allowlist'       => array(
				'type'       => 'tags',
				'tab'        => 'audit_adlaw',
				'default'    => $defaults['ad_law_allowlist'],
				'label'      => __( '站点自定义豁免词白名单', 'wpicp' ),
				'desc'       => __( '内置 30 条安全复合词，可在此补充品牌专有豁免短语。', 'wpicp' ),
				'depends_on' => array(
					'field' => 'ad_law_enabled',
					'value' => true,
				),
			),
			'module_badges'          => array(
				'type'    => 'toggle',
				'tab'     => 'modules',
				'default' => $defaults['module_badges'],
				'label'   => __( '证照与徽章', 'wpicp' ),
				'desc'    => __( '开启后显示「证照」标签页，支持官方预设徽标、电子证照防盗水印亮照与前台合集页。', 'wpicp' ),
			),
			'module_access'          => array(
				'type'    => 'toggle',
				'tab'     => 'modules',
				'default' => $defaults['module_access'],
				'label'   => __( '备案与接入保活', 'wpicp' ),
				'desc'    => __( '开启后显示「巡检」入口，提供首页备案合规定时自检与接入商子域名低频保活探测。', 'wpicp' ),
			),
			'module_adlaw'           => array(
				'type'    => 'toggle',
				'tab'     => 'modules',
				'default' => $defaults['module_adlaw'],
				'label'   => __( '广告法极限词巡检', 'wpicp' ),
				'desc'    => __( '开启后显示「巡检」入口，提供编辑器发布前风险提示、全站扫描与无言远程词库同步。', 'wpicp' ),
			),
		);
	}
}
