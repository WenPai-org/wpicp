<?php
/**
 * Trust badges list and compliance footer bar rendering for Renderer.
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
 * Trust badges and compliance bar rendering helpers for Renderer.
 */
trait RendererBarTrait {

	/**
	 * Legacy `[wpicp_badges]` shortcode (fixes inverted `preset` boolean bug while keeping 100% compatibility).
	 *
	 * @param array<string, mixed>|string $atts Shortcode attributes.
	 * @return string
	 */
	public static function shortcode_badges( $atts = array() ) {
		$atts = shortcode_atts(
			array(
				'id'     => '',
				'ids'    => '',
				'preset' => 'all',
				'align'  => '',
				'size'   => '',
			),
			is_array( $atts ) ? $atts : array(),
			'wpicp_badges'
		);

		return self::render_badges_list(
			array(
				'id'              => (string) $atts['id'],
				'ids'             => (string) $atts['ids'],
				'include_presets' => ! in_array( strtolower( (string) $atts['preset'] ), array( 'false', '0', 'no' ), true ),
				'align'           => (string) $atts['align'],
				'size'            => (string) $atts['size'],
			)
		);
	}

	/**
	 * Render trust badges list from custom uploaded badges + selected official HTTPS presets.
	 *
	 * @param array<string, mixed>      $args     Render options.
	 * @param array<string, mixed>|null $settings Optional settings override.
	 * @return string
	 */
	public static function render_badges_list( array $args = array(), ?array $settings = null ) {
		$cfg = is_array( $settings ) ? SettingsStore::normalize( $settings ) : SettingsStore::effective();
		if ( empty( $args['demo_fallback'] ) && ! SettingsStore::module_enabled( 'module_badges', $cfg ) ) {
			return '';
		}
		$include_presets = ! array_key_exists( 'include_presets', $args ) || ! empty( $args['include_presets'] );
		$size            = ! empty( $args['size'] ) && in_array( (string) $args['size'], array( 'thumbnail', 'full' ), true )
			? (string) $args['size']
			: (string) $cfg['default_image_size'];

		$all_badges = array();

		foreach ( (array) $cfg['badges'] as $badge ) {
			if ( ! is_array( $badge ) ) {
				continue;
			}
			$all_badges[] = array(
				'image_id'     => isset( $badge['image_id'] ) ? absint( $badge['image_id'] ) : 0,
				'preset_image' => '',
				'title'        => isset( $badge['title'] ) ? (string) $badge['title'] : '',
				'url'          => isset( $badge['url'] ) ? BadgeCatalog::enforce_https( (string) $badge['url'] ) : '',
			);
		}

		if ( $include_presets ) {
			$presets = BadgeCatalog::presets( true );
			foreach ( (array) $cfg['selected_presets'] as $key ) {
				if ( isset( $presets[ $key ] ) ) {
					$all_badges[] = array(
						'image_id'     => 0,
						'preset_image' => BadgeCatalog::image_url( $presets[ $key ]['file'] ),
						'title'        => $presets[ $key ]['title'],
						'url'          => $presets[ $key ]['url'],
					);
				}
			}
		}

		if ( empty( $all_badges ) ) {
			return '';
		}

		$id_filter  = isset( $args['id'] ) ? (string) $args['id'] : '';
		$ids_filter = isset( $args['ids'] ) ? (string) $args['ids'] : '';
		$all_badges = self::filter_indexed_items( $all_badges, $id_filter, $ids_filter );
		if ( empty( $all_badges ) ) {
			return '';
		}

		self::enqueue_assets();

		$classes = array( 'wpicp-badges' );
		if ( isset( $args['align'] ) && 'left' === (string) $args['align'] ) {
			$classes[] = 'wpicp-badges--left';
		}
		if ( '' !== $cfg['custom_css_class'] ) {
			$classes[] = $cfg['custom_css_class'];
		}

		$rendered_items = array();
		foreach ( $all_badges as $item ) {
			$title = (string) $item['title'];
			if ( '' !== $item['preset_image'] ) {
				list( $bw, $bh ) = BadgeCatalog::image_dimensions( $item['preset_image'], 132, 40 );
				$img             = '<img class="wpicp-badges__img" src="' . esc_url( $item['preset_image'] ) . '" alt="' . esc_attr( $title ) . '" width="' . (int) $bw . '" height="' . (int) $bh . '" loading="lazy" decoding="async">';
			} elseif ( $item['image_id'] > 0 && function_exists( 'wp_get_attachment_image' ) ) {
				$img = (string) wp_get_attachment_image(
					$item['image_id'],
					$size,
					false,
					array(
						'class'    => 'wpicp-badges__img',
						'alt'      => $title,
						'loading'  => 'lazy',
						'decoding' => 'async',
					)
				);
				if ( '' !== $img ) {
					list( $cw, $ch ) = self::resolve_cert_dimensions( (int) $item['image_id'], $size, '', 132, 40 );
					$extra           = '';
					if ( ! preg_match( '/\bwidth\s*=/i', $img ) ) {
						$extra .= ' width="' . (int) $cw . '"';
					}
					if ( ! preg_match( '/\bheight\s*=/i', $img ) ) {
						$extra .= ' height="' . (int) $ch . '"';
					}
					if ( ! preg_match( '/\bdecoding\s*=/i', $img ) ) {
						$extra .= ' decoding="async"';
					}
					if ( '' !== $extra ) {
						$img = (string) preg_replace( '/<img\b/i', '<img' . $extra, $img, 1 );
					}
				}
			} else {
				$img = '';
			}

			if ( '' === $img ) {
				continue;
			}

			if ( '' !== $item['url'] ) {
				$rendered_items[] = '<a class="wpicp-badges__item" href="' . esc_url( $item['url'] ) . '" target="_blank" rel="nofollow noopener noreferrer" title="' . esc_attr( $title ) . '">' . $img . '</a>';
			} else {
				$rendered_items[] = '<span class="wpicp-badges__item" title="' . esc_attr( $title ) . '">' . $img . '</span>';
			}
		}

		if ( empty( $rendered_items ) ) {
			return '';
		}

		return '<div class="' . esc_attr( implode( ' ', $classes ) ) . '">' . implode( '', $rendered_items ) . '</div>';
	}

	/**
	 * Render the modern compliance bar used by `auto_footer`, `[wpicp]`, `wpicp/compliance-bar`, and admin preview.
	 *
	 * @param array<string, mixed>      $args     Bar display options (`preset`, `align`, `separator`, `theme`, `items`, `demo_fallback`).
	 * @param array<string, mixed>|null $settings Optional settings snapshot.
	 * @return string
	 */
	public static function render_compliance_bar( array $args = array(), ?array $settings = null ) {
		$cfg = is_array( $settings ) ? SettingsStore::normalize( $settings ) : SettingsStore::effective();

		$preset    = ! empty( $args['preset'] ) && in_array( (string) $args['preset'], array( 'minimal', 'standard', 'badges' ), true )
			? (string) $args['preset']
			: (string) $cfg['footer_style'];
		$align     = ! empty( $args['align'] ) && in_array( (string) $args['align'], array( 'center', 'left', 'between' ), true )
			? (string) $args['align']
			: (string) $cfg['footer_align'];
		$separator = ! empty( $args['separator'] ) && in_array( (string) $args['separator'], array( '|', '·', 'space' ), true )
			? (string) $args['separator']
			: (string) $cfg['footer_separator'];
		$theme     = ! empty( $args['theme'] ) && in_array( (string) $args['theme'], array( 'auto', 'light', 'dark' ), true )
			? (string) $args['theme']
			: 'auto';

		$enabled_items = isset( $args['items'] ) && is_array( $args['items'] )
			? $args['items']
			: (array) $cfg['footer_items'];

		if ( ! empty( $args['demo_fallback'] ) && '' === $cfg['icp_number'] && '' === $cfg['public_security_code'] && '' === $cfg['company_legal_name'] ) {
			$cfg['company_legal_name']   = __( '示例科技有限公司', 'wpicp' );
			$cfg['icp_number']           = '粤ICP备2023091240号-1';
			$cfg['province_abbr']        = '粤';
			$cfg['public_security_code'] = '44010602000000';
			if ( empty( $cfg['selected_presets'] ) ) {
				$cfg['selected_presets'] = array( 'miit', 'psb', '12377' );
			}
		}

		$primary_line   = array();
		$secondary_line = array();

		if ( in_array( 'company', $enabled_items, true ) && '' !== $cfg['company_legal_name'] ) {
			$year           = function_exists( 'wp_date' ) ? wp_date( 'Y' ) : gmdate( 'Y' );
			$primary_line[] = '<span class="wpicp-bar__item">© ' . esc_html( $year . ' ' . $cfg['company_legal_name'] ) . '</span>';
		}

		if ( in_array( 'icp', $enabled_items, true ) && '' !== $cfg['icp_number'] ) {
			$primary_line[] = '<span class="wpicp-bar__item"><a class="wpicp-bar__link" href="https://beian.miit.gov.cn/" target="_blank" rel="nofollow noopener noreferrer">' . esc_html( (string) $cfg['icp_number'] ) . '</a></span>';
		}

		if ( in_array( 'mps', $enabled_items, true ) && '' !== $cfg['public_security_code'] ) {
			$mps_info = BadgeCatalog::parse_mps( (string) $cfg['public_security_code'], (string) $cfg['province_abbr'] );
			if ( '' !== $mps_info['code'] ) {
				$emblem         = 'minimal' === $preset
					? ''
					: '<img class="wpicp-bar__emblem" src="' . esc_url( BadgeCatalog::image_url( 'gongan.png' ) ) . '" alt="" width="16" height="16" loading="lazy" decoding="async">';
				$primary_line[] = '<span class="wpicp-bar__item"><a class="wpicp-bar__link wpicp-bar__mps" href="' . esc_url( $mps_info['url'] ) . '" target="_blank" rel="nofollow noopener noreferrer">' . $emblem . '<span>' . esc_html( $mps_info['formatted'] ) . '</span></a></span>';
			}
		}

		if ( in_array( 'policy', $enabled_items, true ) && function_exists( 'get_privacy_policy_url' ) ) {
			$policy_url = trim( (string) get_privacy_policy_url() );
			if ( '' !== $policy_url ) {
				$policy_title   = __( '合规声明', 'wpicp' );
				$policy_page_id = (int) get_option( 'wp_page_for_privacy_policy', 0 );
				if ( $policy_page_id > 0 && function_exists( 'get_the_title' ) ) {
					$fetched = trim( (string) get_the_title( $policy_page_id ) );
					if ( '' !== $fetched ) {
						$policy_title = $fetched;
					}
				}
				$primary_line[] = '<span class="wpicp-bar__item"><a class="wpicp-bar__link" href="' . esc_url( $policy_url ) . '">' . esc_html( $policy_title ) . '</a></span>';
			}
		}

		if ( in_array( 'certificates', $enabled_items, true ) ) {
			$cert_link = self::render_certificates_link( $cfg );
			if ( '' !== $cert_link ) {
				$primary_line[] = '<span class="wpicp-bar__item">' . $cert_link . '</span>';
			}
		}

		if ( 'minimal' !== $preset ) {
			if ( in_array( 'edi', $enabled_items, true ) && '' !== $cfg['edi_number'] ) {
				$secondary_line[] = '<span class="wpicp-bar__item">' . esc_html__( '增值电信业务经营许可证：', 'wpicp' ) . esc_html( (string) $cfg['edi_number'] ) . '</span>';
			}
			if ( in_array( 'aigc', $enabled_items, true ) && '' !== $cfg['aigc_number'] ) {
				$secondary_line[] = '<span class="wpicp-bar__item">' . esc_html__( '生成式人工智能服务备案：', 'wpicp' ) . esc_html( (string) $cfg['aigc_number'] ) . '</span>';
			}
			if ( in_array( 'algorithm', $enabled_items, true ) && '' !== $cfg['algorithm_number'] ) {
				$secondary_line[] = '<span class="wpicp-bar__item"><a class="wpicp-bar__link" href="https://beian.cac.gov.cn/" target="_blank" rel="nofollow noopener noreferrer">' . esc_html__( '互联网算法备案：', 'wpicp' ) . esc_html( (string) $cfg['algorithm_number'] ) . '</a></span>';
			}
			if ( in_array( 'app', $enabled_items, true ) && '' !== $cfg['app_number'] ) {
				$secondary_line[] = '<span class="wpicp-bar__item">' . esc_html__( 'APP备案：', 'wpicp' ) . esc_html( (string) $cfg['app_number'] ) . '</span>';
			}
			if ( in_array( 'miniapp', $enabled_items, true ) && '' !== $cfg['miniapp_number'] ) {
				$secondary_line[] = '<span class="wpicp-bar__item">' . esc_html__( '小程序备案：', 'wpicp' ) . esc_html( (string) $cfg['miniapp_number'] ) . '</span>';
			}
			if ( in_array( 'custom_licenses', $enabled_items, true ) && ! empty( $cfg['custom_licenses'] ) ) {
				foreach ( (array) $cfg['custom_licenses'] as $lic ) {
					if ( ! is_array( $lic ) ) {
						continue;
					}
					$l_name = isset( $lic['label'] ) ? trim( (string) $lic['label'] ) : '';
					$l_num  = isset( $lic['number'] ) ? trim( (string) $lic['number'] ) : '';
					$l_url  = isset( $lic['url'] ) ? trim( (string) $lic['url'] ) : '';
					$text   = ( '' !== $l_name && '' !== $l_num ) ? ( $l_name . '：' . $l_num ) : ( $l_name . $l_num );
					if ( '' === $text ) {
						continue;
					}
					$inner            = '' !== $l_url
						? '<a class="wpicp-bar__link" href="' . esc_url( $l_url ) . '" target="_blank" rel="nofollow noopener noreferrer">' . esc_html( $text ) . '</a>'
						: esc_html( $text );
					$secondary_line[] = '<span class="wpicp-bar__item">' . $inner . '</span>';
				}
			}
			if ( in_array( 'report', $enabled_items, true ) ) {
				$report_str = self::format_report_inline( $cfg );
				if ( '' !== $report_str ) {
					$secondary_line[] = '<span class="wpicp-bar__item">' . $report_str . '</span>';
				}
			}
		}

		$badges_html = '';
		if ( 'badges' === $preset ) {
			$badges_html = self::render_badges_list(
				array(
					'align' => 'left' === $align ? 'left' : 'center',
				),
				$cfg
			);
		}

		if ( empty( $primary_line ) && empty( $secondary_line ) && '' === $badges_html ) {
			return '';
		}

		if ( empty( $args['skip_enqueue'] ) ) {
			self::enqueue_assets();
		}

		$classes = array(
			'wpicp-bar',
			'wpicp-bar--' . $preset,
			'wpicp-bar--align-' . $align,
		);
		if ( 'space' === $separator ) {
			$classes[] = 'wpicp-bar--sep-space';
		} elseif ( '·' === $separator ) {
			$classes[] = 'wpicp-bar--sep-dot';
		} else {
			$classes[] = 'wpicp-bar--sep-pipe';
		}
		if ( 'dark' === $theme || 'light' === $theme ) {
			$classes[] = 'wpicp-bar--theme-' . $theme;
		}
		if ( '' !== $cfg['custom_css_class'] ) {
			$classes[] = $cfg['custom_css_class'];
		}

		$sep_html = 'space' === $separator
			? ''
			: '<span class="wpicp-bar__sep" aria-hidden="true">' . esc_html( $separator ) . '</span>';

		$out = '<div class="' . esc_attr( implode( ' ', $classes ) ) . '" role="contentinfo" aria-label="' . esc_attr__( '网站备案与合规公示信息', 'wpicp' ) . '">';
		if ( ! empty( $primary_line ) ) {
			$out .= '<div class="wpicp-bar__line">' . implode( $sep_html, $primary_line ) . '</div>';
		}
		if ( ! empty( $secondary_line ) ) {
			$out .= '<div class="wpicp-bar__line wpicp-bar__line--sub">' . implode( $sep_html, $secondary_line ) . '</div>';
		}
		if ( '' !== $badges_html ) {
			$out .= '<div class="wpicp-bar__badges">' . $badges_html . '</div>';
		}
		$out .= '</div>';

		return $out;
	}

	/**
	 * Format report email and phone into escaped inline HTML.
	 *
	 * @param array<string, mixed> $cfg Normalized settings.
	 * @return string
	 */
	private static function format_report_inline( array $cfg ) {
		$parts = array();
		if ( '' !== $cfg['report_email'] ) {
			$parts[] = esc_html__( '举报邮箱：', 'wpicp' ) . '<a class="wpicp-bar__link" href="mailto:' . esc_attr( (string) $cfg['report_email'] ) . '">' . esc_html( (string) $cfg['report_email'] ) . '</a>';
		}
		if ( '' !== $cfg['report_phone'] ) {
			$parts[] = esc_html__( '举报电话：', 'wpicp' ) . esc_html( (string) $cfg['report_phone'] );
		}
		return implode( ' ', $parts );
	}

	/**
	 * Filter an indexed array by optional `id` or comma-separated `ids` shortcode attributes.
	 *
	 * @param array<int, mixed> $items Indexed items.
	 * @param string            $id    Single index string.
	 * @param string            $ids   Comma-separated indices string.
	 * @return array<int, mixed>
	 */
	private static function filter_indexed_items( array $items, $id, $ids ) {
		if ( '' !== $id ) {
			$idx = (int) $id;
			return isset( $items[ $idx ] ) ? array( $items[ $idx ] ) : array();
		}
		if ( '' !== $ids ) {
			$wanted = array_map( 'intval', explode( ',', $ids ) );
			$out    = array();
			foreach ( $items as $idx => $item ) {
				if ( in_array( (int) $idx, $wanted, true ) ) {
					$out[] = $item;
				}
			}
			return $out;
		}
		return $items;
	}
}
