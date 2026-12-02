<?php
/**
 * Ad-Law scanner category labels, safe compounds, and built-in dictionary.
 *
 * @package WenPai\ICP\Compliance
 */

namespace WenPai\ICP\Compliance;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait AdLawScannerDictionaryTrait {

	/**
	 * Human-readable Chinese label for a finding category.
	 *
	 * @param string $category Category slug (`absolute` | `unverified-promise` | `authority`).
	 * @return string
	 */
	public static function category_label( $category ) {
		switch ( (string) $category ) {
			case 'unverified-promise':
				return __( '无法证实承诺', 'wpicp' );
			case 'authority':
				return __( '违规权威背书', 'wpicp' );
			case 'regulated':
				return __( '医疗/金融敏感词', 'wpicp' );
			case 'absolute':
			default:
				return __( '绝对化极限词', 'wpicp' );
		}
	}

	/**
	 * Safe operational compounds that contain substrings like `第一` or `唯一`
	 * without constituting prohibited superlative claims.
	 *
	 * @return string[]
	 */
	public static function safe_compounds() {
		$defaults = array(
			'第一时间',
			'第一步',
			'第一阶段',
			'第一页',
			'第一课',
			'第一行',
			'第一列',
			'第一季度',
			'第一年',
			'第一天',
			'第一周',
			'第一月',
			'第一章',
			'第一节',
			'第一版',
			'第一轮',
			'第一批',
			'第一项',
			'第一条',
			'第一方',
			'第一人称',
			'第一部分',
			'唯一标识',
			'唯一标识符',
			'唯一ID',
			'唯一id',
			'唯一Id',
			'唯一码',
			'唯一键',
			'唯一索引',
		);

		if ( class_exists( __NAMESPACE__ . '\\WordYeahClient' ) ) {
			$cached = WordYeahClient::cached();
			if ( ! empty( $cached['safe_compounds'] ) ) {
				$defaults = array_values( array_unique( array_merge( $defaults, $cached['safe_compounds'] ) ) );
			}
		}

		$filtered = apply_filters( 'wenpai_ad_law_safe_compounds', $defaults );
		return is_array( $filtered ) ? $filtered : $defaults;
	}

	/**
	 * Built-in CN Advertising Law trigger dictionary (45 expressions across
	 * `absolute`, `unverified-promise`, and `authority` categories).
	 *
	 * @return array<string, array{category:string, suggestions:string[]}>
	 */
	public static function dictionary() {
		$defaults = array(
			// 1. Absolute / superlative claims (`absolute`).
			'国家级'    => array(
				'category'    => 'absolute',
				'suggestions' => array( '行业高标准', '专业级', '成熟规范' ),
			),
			'世界级'    => array(
				'category'    => 'absolute',
				'suggestions' => array( '国际水准', '高品质', '高规格' ),
			),
			'最高级'    => array(
				'category'    => 'absolute',
				'suggestions' => array( '高阶版', '旗舰规格', '专业水准' ),
			),
			'全网最低'   => array(
				'category'    => 'absolute',
				'suggestions' => array( '高性价比', '诚意定价', '限时特惠' ),
			),
			'史上最低'   => array(
				'category'    => 'absolute',
				'suggestions' => array( '年度特惠', '限时优享', '诚意回馈' ),
			),
			'全网第一'   => array(
				'category'    => 'absolute',
				'suggestions' => array( '广受好评', '口碑之选', '人气推荐' ),
			),
			'行业第一'   => array(
				'category'    => 'absolute',
				'suggestions' => array( '行业前列', '深耕行业', '成熟品牌' ),
			),
			'世界第一'   => array(
				'category'    => 'absolute',
				'suggestions' => array( '国际知名', '服务全球', '成熟品质' ),
			),
			'销量第一'   => array(
				'category'    => 'absolute',
				'suggestions' => array( '热销单品', '人气畅销', '备受青睐' ),
			),
			'史无前例'   => array(
				'category'    => 'absolute',
				'suggestions' => array( '焕新升级', '重磅推出', '诚意力度' ),
			),
			'绝无仅有'   => array(
				'category'    => 'absolute',
				'suggestions' => array( '别具一格', '独具特色', '匠心设计' ),
			),
			'独一无二'   => array(
				'category'    => 'absolute',
				'suggestions' => array( '特色鲜明', '专属定制', '独具匠心' ),
			),
			'天下第一'   => array(
				'category'    => 'absolute',
				'suggestions' => array( '口碑出众', '经典代表', '品质优选' ),
			),
			'永久免费'   => array(
				'category'    => 'absolute',
				'suggestions' => array( '提供免费版', '基础功能免费', '零门槛体验' ),
			),
			'最佳'     => array(
				'category'    => 'absolute',
				'suggestions' => array( '优选', '理想选择', '推荐方案' ),
			),
			'最优'     => array(
				'category'    => 'absolute',
				'suggestions' => array( '更优', '精心调优', '高匹配度' ),
			),
			'最强'     => array(
				'category'    => 'absolute',
				'suggestions' => array( '强劲', '旗舰性能', '高能表现' ),
			),
			'第一'     => array(
				'category'    => 'absolute',
				'suggestions' => array( '领先', '前列', '代表性' ),
			),
			'唯一'     => array(
				'category'    => 'absolute',
				'suggestions' => array( '专属', '少有', '特色' ),
			),
			'首个'     => array(
				'category'    => 'absolute',
				'suggestions' => array( '创新推出', '早期推出', '新一代' ),
			),
			'首选'     => array(
				'category'    => 'absolute',
				'suggestions' => array( '优选', '热门之选', '推荐选择' ),
			),
			'顶级'     => array(
				'category'    => 'absolute',
				'suggestions' => array( '旗舰级', '高水准', '专业级' ),
			),
			'极致'     => array(
				'category'    => 'absolute',
				'suggestions' => array( '细腻', '出色', '精心打磨' ),
			),
			'极品'     => array(
				'category'    => 'absolute',
				'suggestions' => array( '精品', '甄选好物', '品质之选' ),
			),
			'冠军'     => array(
				'category'    => 'absolute',
				'suggestions' => array( '表现突出', '人气之选', '实力款' ),
			),
			'销冠'     => array(
				'category'    => 'absolute',
				'suggestions' => array( '热销款', '畅销型号', '高人气单品' ),
			),
			'万能'     => array(
				'category'    => 'absolute',
				'suggestions' => array( '多场景适用', '多功能', '广泛兼容' ),
			),
			'巅峰'     => array(
				'category'    => 'absolute',
				'suggestions' => array( '旗舰水准', '代表之作', '高阶体验' ),
			),

			// 2. Unverified / guaranteed-outcome promises (`unverified-promise`).
			'100%有效' => array(
				'category'    => 'unverified-promise',
				'suggestions' => array( '经过实测验证', '助力提升效果', '表现稳定' ),
			),
			'100%成功' => array(
				'category'    => 'unverified-promise',
				'suggestions' => array( '高稳定度', '成熟流程保障', '全程护航' ),
			),
			'百分之百'   => array(
				'category'    => 'unverified-promise',
				'suggestions' => array( '全力保障', '高标准执行', '全面覆盖' ),
			),
			'立竿见影'   => array(
				'category'    => 'unverified-promise',
				'suggestions' => array( '快速上手', '高效响应', '短周期见效' ),
			),
			'包治百病'   => array(
				'category'    => 'unverified-promise',
				'suggestions' => array( '多维度呵护', '综合调理', '日常养护' ),
			),
			'永不反弹'   => array(
				'category'    => 'unverified-promise',
				'suggestions' => array( '长效维持', '持续巩固', '稳定保持' ),
			),
			'无效退款'   => array(
				'category'    => 'unverified-promise',
				'suggestions' => array( '支持按约退换', '透明售后保障', '支持试用评估' ),
			),
			'零风险'    => array(
				'category'    => 'unverified-promise',
				'suggestions' => array( '风险可控', '提供售后保障', '流程透明' ),
			),
			'稳赚'     => array(
				'category'    => 'unverified-promise',
				'suggestions' => array( '具备增长潜力', '商业模式成熟', '长期价值导向' ),
			),
			'包过'     => array(
				'category'    => 'unverified-promise',
				'suggestions' => array( '系统化备考辅导', '针对性训练', '助力提升通过率' ),
			),
			'根治'     => array(
				'category'    => 'unverified-promise',
				'suggestions' => array( '针对性改善', '科学缓解', '系统调理' ),
			),

			// 3. Prohibited authority / state endorsements (`authority`).
			'国家机关推荐' => array(
				'category'    => 'authority',
				'suggestions' => array( '符合行业规范', '政企客户采用', '标准合规认证' ),
			),
			'国家免检'   => array(
				'category'    => 'authority',
				'suggestions' => array( '通过质量检测', '符合国家标准', '附第三方检测报告' ),
			),
			'驰名商标'   => array(
				'category'    => 'authority',
				'suggestions' => array( '知名品牌', '注册商标', '多年品牌积淀' ),
			),
			'央视推荐'   => array(
				'category'    => 'authority',
				'suggestions' => array( '媒体报道', '行业关注', '口碑推荐' ),
			),
			'特供'     => array(
				'category'    => 'authority',
				'suggestions' => array( '定制款', '专属批次', '精选礼盒' ),
			),
			'专供'     => array(
				'category'    => 'authority',
				'suggestions' => array( '渠道定制', '企业专属版', '定向配置' ),
			),
		);

		$filtered = apply_filters( 'wenpai_ad_law_dictionary', $defaults );
		return is_array( $filtered ) ? $filtered : $defaults;
	}
}
