<?php
/**
 * Normalized schema and metadata definitions for `wpicp/*` Abilities and WPBee tools.
 *
 * @package WenPai\ICP\Abilities
 */

namespace WenPai\ICP\Abilities;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Provides the 4 `wpicp/*` tool definitions shared by Core Abilities and WPBee Connect.
 */
trait AbilitiesDefinitionsTrait {

	/**
	 * Build normalized definitions keyed by tool name (`wpicp/<slug>`).
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function get_tool_definitions() {
		$readonly_annotations = array(
			'readonly'         => true,
			'destructive'      => false,
			'idempotent'       => true,
			'requires_confirm' => false,
		);

		$confirm_write_annotations = array(
			'readonly'         => false,
			'destructive'      => false,
			'idempotent'       => true,
			'requires_confirm' => true,
		);

		$output_schema = array(
			'type'                 => 'object',
			'additionalProperties' => true,
		);

		return array(
			'wpicp/compliance-status' => array(
				'label'               => __( '查看站点备案与合规公示状态', 'wpicp' ),
				'description'         => __( '只读返回当前站点（或多站点子站覆盖态）的 ICP 备案号、公安联网备案号、主办单位名称、页脚公示位置开关、合规健康摘要及最近一次《广告法》巡检统计。', 'wpicp' ),
				'category'            => self::CATEGORY_SLUG,
				'annotations'         => $readonly_annotations,
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(),
					'additionalProperties' => false,
					'default'              => array(),
				),
				'output_schema'       => $output_schema,
				'permission_callback' => array( __CLASS__, 'permission_manage_options' ),
				'execute_callback'    => array( __CLASS__, 'execute_compliance_status' ),
				'clear_cache'         => false,
			),
			'wpicp/ad-law-scan'       => array(
				'label'               => __( '离线扫描《广告法》极限词', 'wpicp' ),
				'description'         => __( '按 post_id 或纯文本与 HTML 片段 content 运行离线《广告法》极限词巡检，返回命中词条、风险等级、分类标签、位置片段与合规替换建议，全程无外部网络请求且不写数据库。', 'wpicp' ),
				'category'            => self::CATEGORY_SLUG,
				'annotations'         => $readonly_annotations,
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'post_id'   => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'description' => __( '待扫描的文章或页面 ID（与 content 至少提供一项）。', 'wpicp' ),
						),
						'content'   => array(
							'type'        => 'string',
							'description' => __( '待扫描的纯文本或 HTML 片段（与 post_id 至少提供一项）。', 'wpicp' ),
						),
						'allowlist' => array(
							'type'        => 'array',
							'description' => __( '本次扫描附加忽略的合规词条白名单。', 'wpicp' ),
							'items'       => array(
								'type' => 'string',
							),
						),
					),
					'additionalProperties' => false,
				),
				'output_schema'       => $output_schema,
				'permission_callback' => array( __CLASS__, 'permission_edit_posts' ),
				'execute_callback'    => array( __CLASS__, 'execute_ad_law_scan' ),
				'clear_cache'         => false,
			),
			'wpicp/filing-get'        => array(
				'label'               => __( '读取当前生效备案配置', 'wpicp' ),
				'description'         => __( '只读读取当前站点生效的备案与公示配置，并标明配置来源（network_inherited、subsite_override 或 single）及多站点覆盖锁状态。', 'wpicp' ),
				'category'            => self::CATEGORY_SLUG,
				'annotations'         => $readonly_annotations,
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(),
					'additionalProperties' => false,
					'default'              => array(),
				),
				'output_schema'       => $output_schema,
				'permission_callback' => array( __CLASS__, 'permission_manage_options' ),
				'execute_callback'    => array( __CLASS__, 'execute_filing_get' ),
				'clear_cache'         => false,
			),
			'wpicp/filing-update'     => array(
				'label'               => __( '更新站点备案公示配置', 'wpicp' ),
				'description'         => __( '受控修改白名单备案字段（ICP 备案号、公安联网备案号、主办单位名称、页脚公示开关）并校验备案号格式。默认开启预演模式仅返回变更前后差异；多站点网络锁定子站覆盖时拒绝写入并返回 403；显式关闭预演模式才写入配置。', 'wpicp' ),
				'category'            => self::CATEGORY_SLUG,
				'annotations'         => $confirm_write_annotations,
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'icp_number'    => array(
							'type'        => 'string',
							'description' => __( '工信部 ICP 备案号（示例：粤ICP备2023091240号-1，传空字符串可清空）。', 'wpicp' ),
						),
						'police_number' => array(
							'type'        => 'string',
							'description' => __( '公安机关联网备案号（示例：粤公网安备44010602000000号，传空字符串可清空）。', 'wpicp' ),
						),
						'company_name'  => array(
							'type'        => 'string',
							'description' => __( '主办单位法定名称。', 'wpicp' ),
						),
						'show_footer'   => array(
							'type'        => 'boolean',
							'description' => __( '是否在站点页脚自动输出备案合规栏。', 'wpicp' ),
						),
						'dry_run'       => array(
							'type'        => 'boolean',
							'default'     => true,
							'description' => __( '默认开启预演模式，仅校验格式并返回变更前后差异；设为 false 才正式写入配置。', 'wpicp' ),
						),
					),
					'additionalProperties' => false,
				),
				'output_schema'       => $output_schema,
				'permission_callback' => array( __CLASS__, 'permission_manage_options' ),
				'execute_callback'    => array( __CLASS__, 'execute_filing_update' ),
				'clear_cache'         => false,
			),
		);
	}
}
