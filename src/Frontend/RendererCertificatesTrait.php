<?php
/**
 * Certificate gallery, directory, and link rendering helpers for Renderer.
 *
 * @package WenPai\ICP
 */

namespace WenPai\ICP\Frontend;

use WenPai\ICP\Media\CertificateWatermark;
use WenPai\ICP\Options\BadgeCatalog;
use WenPai\ICP\Options\SettingsStore;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Electronic certificate gallery and directory rendering for Renderer.
 */
trait RendererCertificatesTrait {

	/**
	 * Resolve explicit `[width, height]` for a certificate or badge image without visual shift.
	 *
	 * @param int    $img_id     Attachment post ID (0 for bundled/demo image).
	 * @param string $size       Requested WordPress image size.
	 * @param string $url        Resolved image URL.
	 * @param int    $fallback_w Fallback width when metadata is unavailable.
	 * @param int    $fallback_h Fallback height when metadata is unavailable.
	 * @return array{0:int, 1:int}
	 */
	private static function resolve_cert_dimensions( $img_id, $size, $url, $fallback_w, $fallback_h ) {
		$id = absint( $img_id );
		if ( $id > 0 && function_exists( 'wp_get_attachment_image_src' ) ) {
			$src = wp_get_attachment_image_src( $id, $size );
			if ( is_array( $src ) && ! empty( $src[1] ) && ! empty( $src[2] ) ) {
				return array( (int) $src[1], (int) $src[2] );
			}
		}
		if ( $id > 0 && function_exists( 'wp_get_attachment_metadata' ) ) {
			$meta = wp_get_attachment_metadata( $id );
			if ( is_array( $meta ) ) {
				if ( 'full' !== $size && ! empty( $meta['sizes'][ $size ]['width'] ) && ! empty( $meta['sizes'][ $size ]['height'] ) ) {
					return array( (int) $meta['sizes'][ $size ]['width'], (int) $meta['sizes'][ $size ]['height'] );
				}
				if ( ! empty( $meta['width'] ) && ! empty( $meta['height'] ) ) {
					return array( (int) $meta['width'], (int) $meta['height'] );
				}
			}
		}
		if ( '' !== $url && false !== strpos( $url, 'assets/images/' ) ) {
			return BadgeCatalog::image_dimensions( $url, $fallback_w, $fallback_h );
		}
		return array( (int) $fallback_w, (int) $fallback_h );
	}

	/**
	 * Legacy `[wpicp_certificates]` shortcode (zero inline styles, supports lightbox & gallery page).
	 *
	 * @param array<string, mixed>|string $atts Shortcode attributes.
	 * @return string
	 */
	public static function shortcode_certificates( $atts = array() ) {
		$atts = shortcode_atts(
			array(
				'full'         => 'false',
				'id'           => '',
				'ids'          => '',
				'align'        => '',
				'layout'       => '',
				'columns'      => '3',
				'category'     => '',
				'show_header'  => 'true',
				'show_filters' => 'true',
				'show_badges'  => 'true',
			),
			is_array( $atts ) ? $atts : array(),
			'wpicp_certificates'
		);

		$cfg = SettingsStore::effective();
		if ( ! SettingsStore::module_enabled( 'module_badges', $cfg ) ) {
			return '';
		}
		$page_id = absint( $cfg['certificates_page'] );
		$layout  = sanitize_key( (string) $atts['layout'] );
		if ( '' === $layout && '' === (string) $atts['id'] && '' === (string) $atts['ids'] && $page_id > 0 && function_exists( 'is_page' ) && is_page( $page_id ) ) {
			$layout = 'directory';
		}
		if ( 'directory' === $layout ) {
			return self::render_certificates_directory(
				array(
					'columns'      => absint( $atts['columns'] ),
					'category'     => (string) $atts['category'],
					'show_header'  => ! in_array( strtolower( (string) $atts['show_header'] ), array( 'false', '0', 'no' ), true ),
					'show_filters' => ! in_array( strtolower( (string) $atts['show_filters'] ), array( 'false', '0', 'no' ), true ),
					'show_badges'  => ! in_array( strtolower( (string) $atts['show_badges'] ), array( 'false', '0', 'no' ), true ),
				),
				$cfg
			);
		}

		$certs = is_array( $cfg['certificates'] ) ? array_values( $cfg['certificates'] ) : array();
		if ( empty( $certs ) ) {
			return '';
		}

		$certs = self::filter_indexed_items( $certs, (string) $atts['id'], (string) $atts['ids'] );
		if ( empty( $certs ) ) {
			return '';
		}

		$is_full    = 'true' === (string) $atts['full'] || '1' === (string) $atts['full'];
		$size       = $is_full ? 'full' : (string) $cfg['default_image_size'];
		$click_mode = (string) $cfg['certificate_click_mode'];
		$page_id    = absint( $cfg['certificates_page'] );
		$page_url   = ( $page_id > 0 && function_exists( 'get_permalink' ) ) ? (string) get_permalink( $page_id ) : '';
		$use_dialog = ! $is_full && ( 'lightbox' === $click_mode || '' === $page_url );

		$wm_on       = ! empty( $cfg['cert_watermark_enabled'] );
		$wm_css_only = $wm_on && 'css' === (string) $cfg['cert_watermark_engine'];
		$anti_save   = ! empty( $cfg['cert_anti_save'] );
		$wm_text     = $wm_on ? CertificateWatermark::resolve_text( '', $cfg ) : '';
		$wm_cls      = array( 'wpicp-certificates__wm' );
		if ( 'center' === (string) $cfg['cert_watermark_layout'] ) {
			$wm_cls[] = 'is-center';
		} elseif ( 'corner' === (string) $cfg['cert_watermark_layout'] ) {
			$wm_cls[] = 'is-corner';
		}
		if ( in_array( (string) $cfg['cert_watermark_tone'], array( 'light', 'strong', 'red' ), true ) ) {
			$wm_cls[] = 'is-' . (string) $cfg['cert_watermark_tone'];
		}

		self::enqueue_assets( $use_dialog || $anti_save );

		$classes = array( 'wpicp-certificates' );
		if ( 'left' === (string) $atts['align'] ) {
			$classes[] = 'wpicp-certificates--left';
		}
		if ( '' !== $cfg['custom_css_class'] ) {
			$classes[] = $cfg['custom_css_class'];
		}

		$anti_attr = $anti_save ? ' data-wpicp-anti-save="1"' : '';
		$out       = '<div class="' . esc_attr( implode( ' ', $classes ) ) . '"' . $anti_attr . '>';
		foreach ( $certs as $idx => $cert ) {
			if ( array_key_exists( 'visible', $cert ) && ! $cert['visible'] ) {
				continue;
			}
			$img_id             = isset( $cert['image_id'] ) ? absint( $cert['image_id'] ) : 0;
			$title              = isset( $cert['title'] ) ? (string) $cert['title'] : '';
			$thumb_url          = $img_id > 0 ? CertificateWatermark::image_url( $img_id, $size, $cfg ) : '';
			$full_url           = $img_id > 0 ? CertificateWatermark::image_url( $img_id, 'full', $cfg ) : '';
			list( $tw, $th )    = self::resolve_cert_dimensions( $img_id, $size, $thumb_url, 192, 136 );
			list( $fw, $fh )    = self::resolve_cert_dimensions( $img_id, 'full', $full_url, 800, 566 );
			$img_html           = '' !== $thumb_url
				? '<span class="wpicp-certificates__frame"><img class="wpicp-certificates__img" src="' . esc_url( $thumb_url ) . '" alt="' . esc_attr( $title ) . '" width="' . (int) $tw . '" height="' . (int) $th . '" loading="lazy" decoding="async">'
					. ( $wm_css_only ? '<span class="' . esc_attr( implode( ' ', $wm_cls ) ) . '" aria-hidden="true">' . esc_html( $wm_text ) . '</span>' : '' )
					. '</span>'
				: '';

			if ( '' === $img_html && '' === $title ) {
				continue;
			}

			$caption = '' !== $title ? '<span class="wpicp-certificates__title">' . esc_html( $title ) . '</span>' : '';
			$inner   = $img_html . $caption;

			if ( $is_full ) {
				$out .= '<figure class="wpicp-certificates__item">' . $inner . '</figure>';
			} elseif ( $use_dialog && '' !== $full_url ) {
				$dialog_id = 'wpicp-cert-dialog-' . (int) $idx . '-' . $img_id;
				$out      .= '<div class="wpicp-certificates__item">';
				$out      .= '<button type="button" class="wpicp-certificates__trigger" data-wpicp-lightbox="' . esc_attr( $dialog_id ) . '">' . $inner . '</button>';
				$out      .= '<dialog class="wpicp-certificates__dialog" id="' . esc_attr( $dialog_id ) . '" aria-label="' . esc_attr( '' !== $title ? $title : __( '电子证照查看', 'wpicp' ) ) . '"' . $anti_attr . '>';
				$out      .= '<div class="wpicp-certificates__modal">';
				$out      .= '<span class="wpicp-certificates__frame"><img class="wpicp-certificates__full" src="' . esc_url( $full_url ) . '" alt="' . esc_attr( $title ) . '" width="' . (int) $fw . '" height="' . (int) $fh . '" decoding="async">'
					. ( $wm_css_only ? '<span class="' . esc_attr( implode( ' ', $wm_cls ) ) . '" aria-hidden="true">' . esc_html( $wm_text ) . '</span>' : '' )
					. '</span>';
				if ( '' !== $title ) {
					$out .= '<p class="wpicp-certificates__caption">' . esc_html( $title ) . '</p>';
				}
				$out .= '<button type="button" class="wpicp-certificates__close" data-wpicp-lightbox-close>' . esc_html__( '关闭', 'wpicp' ) . '</button>';
				$out .= '</div></dialog></div>';
			} elseif ( '' !== $page_url ) {
				$out .= '<div class="wpicp-certificates__item"><a class="wpicp-certificates__link" href="' . esc_url( $page_url ) . '" target="_blank" rel="noopener noreferrer">' . $inner . '</a></div>';
			} else {
				$out .= '<div class="wpicp-certificates__item">' . $inner . '</div>';
			}
		}
		$out .= '</div>';

		return $out;
	}

	/**
	 * Render the public frontend Certificates & Qualifications Directory page/block.
	 *
	 * Features entity filing header, dynamic category filter pills, responsive watermarked
	 * card grid, prev/next native `<dialog>` lightbox, and optional trust badges footer.
	 *
	 * @param array<string, mixed>      $args     Directory display options.
	 * @param array<string, mixed>|null $settings Optional settings snapshot.
	 * @return string
	 */
	public static function render_certificates_directory( array $args = array(), ?array $settings = null ) {
		$cfg = is_array( $settings ) ? SettingsStore::normalize( $settings ) : SettingsStore::effective();
		if ( empty( $args['demo_fallback'] ) && ! SettingsStore::module_enabled( 'module_badges', $cfg ) ) {
			return '';
		}
		$show_header  = ! array_key_exists( 'show_header', $args ) || ! empty( $args['show_header'] );
		$show_filters = ! array_key_exists( 'show_filters', $args ) || ! empty( $args['show_filters'] );
		$show_meta    = ! array_key_exists( 'show_meta', $args ) || ! empty( $args['show_meta'] );
		$show_badges  = ! array_key_exists( 'show_badges', $args ) || ! empty( $args['show_badges'] );
		$cols         = isset( $args['columns'] ) ? (int) $args['columns'] : 3;
		if ( ! in_array( $cols, array( 2, 3, 4 ), true ) ) {
			$cols = 3;
		}
		$only_cat = isset( $args['category'] ) ? trim( (string) $args['category'] ) : '';

		$raw_certs = is_array( $cfg['certificates'] ) ? array_values( $cfg['certificates'] ) : array();
		$visible   = array();
		foreach ( $raw_certs as $cert ) {
			if ( ! is_array( $cert ) ) {
				continue;
			}
			if ( array_key_exists( 'visible', $cert ) && ! $cert['visible'] ) {
				continue;
			}
			$ctype = ! empty( $cert['type'] ) ? trim( (string) $cert['type'] ) : __( '营业执照', 'wpicp' );
			if ( '' !== $only_cat && $ctype !== $only_cat ) {
				continue;
			}
			$cert['type'] = $ctype;
			$visible[]    = $cert;
		}

		$is_demo = false;
		if ( empty( $visible ) && ! empty( $args['demo_fallback'] ) ) {
			$is_demo = true;
			$visible = array(
				array(
					'image_id'   => 0,
					'demo_src'   => BadgeCatalog::image_url( 'dzyyzz.jpg' ),
					'title'      => __( '企业营业执照副本（示例）', 'wpicp' ),
					'type'       => __( '营业执照', 'wpicp' ),
					'number'     => '91440106MA9W00001X',
					'expires_at' => '',
				),
				array(
					'image_id'   => 0,
					'demo_src'   => BadgeCatalog::image_url( 'miit.svg' ),
					'title'      => __( '增值电信业务经营许可证（示例）', 'wpicp' ),
					'type'       => __( '增值电信许可', 'wpicp' ),
					'number'     => '粤B2-20250168',
					'expires_at' => '2029-06-30',
				),
				array(
					'image_id'   => 0,
					'demo_src'   => BadgeCatalog::image_url( 'iso-27001.png' ),
					'title'      => __( 'ISO/IEC 27001 信息安全体系认证（示例）', 'wpicp' ),
					'type'       => __( 'ISO 体系认证', 'wpicp' ),
					'number'     => 'ISO-27001-2025',
					'expires_at' => '2028-12-31',
				),
			);
		}

		$wm_on       = ! empty( $cfg['cert_watermark_enabled'] );
		$wm_css_only = $wm_on && 'css' === (string) $cfg['cert_watermark_engine'];
		$anti_save   = ! empty( $cfg['cert_anti_save'] );
		$wm_text     = $wm_on ? CertificateWatermark::resolve_text( '', $cfg ) : '';
		$wm_cls      = array( 'wpicp-certificates__wm' );
		if ( 'center' === (string) $cfg['cert_watermark_layout'] ) {
			$wm_cls[] = 'is-center';
		} elseif ( 'corner' === (string) $cfg['cert_watermark_layout'] ) {
			$wm_cls[] = 'is-corner';
		}
		if ( in_array( (string) $cfg['cert_watermark_tone'], array( 'light', 'strong', 'red' ), true ) ) {
			$wm_cls[] = 'is-' . (string) $cfg['cert_watermark_tone'];
		}
		$wm_class_str = implode( ' ', $wm_cls );

		if ( empty( $args['skip_enqueue'] ) ) {
			self::enqueue_assets( true );
		}

		$cat_counts = array();
		foreach ( $visible as $item ) {
			$ct                = (string) $item['type'];
			$cat_counts[ $ct ] = isset( $cat_counts[ $ct ] ) ? ( $cat_counts[ $ct ] + 1 ) : 1;
		}

		$wrap_cls = array( 'wpicp-certificates__dir' );
		if ( '' !== $cfg['custom_css_class'] ) {
			$wrap_cls[] = $cfg['custom_css_class'];
		}
		$anti_attr = $anti_save ? ' data-wpicp-anti-save="1"' : '';

		$out = '<section class="' . esc_attr( implode( ' ', $wrap_cls ) ) . '" data-wpicp-cert-dir="1"' . $anti_attr . ' aria-label="' . esc_attr__( '企业资质与电子证照公示', 'wpicp' ) . '">';

		if ( $show_header ) {
			$company  = '' !== trim( (string) $cfg['company_legal_name'] )
				? (string) $cfg['company_legal_name']
				: ( function_exists( 'get_bloginfo' ) ? (string) get_bloginfo( 'name' ) : __( '站点主体资质公示', 'wpicp' ) );
			$icp      = trim( (string) $cfg['icp_number'] );
			$mps_info = BadgeCatalog::parse_mps( (string) $cfg['public_security_code'], (string) $cfg['province_abbr'] );

			$out .= '<header class="wpicp-certificates__hero">';
			$out .= '<div class="wpicp-certificates__hero-main">';
			$out .= '<h2 class="wpicp-certificates__hero-title">' . esc_html( $company ) . '</h2>';
			$meta = array();
			if ( '' !== $icp ) {
				$meta[] = '<a class="wpicp-bar__link" href="https://beian.miit.gov.cn/" target="_blank" rel="nofollow noopener noreferrer">' . esc_html( $icp ) . '</a>';
			}
			if ( '' !== $mps_info['code'] ) {
				$meta[] = '<a class="wpicp-bar__link" href="' . esc_url( $mps_info['url'] ) . '" target="_blank" rel="nofollow noopener noreferrer">' . esc_html( $mps_info['formatted'] ) . '</a>';
			}
			if ( ! empty( $meta ) ) {
				$out .= '<p class="wpicp-certificates__hero-sub">' . implode( ' · ', $meta ) . '</p>';
			}
			$out .= '</div>';
			$out .= '<div class="wpicp-certificates__hero-count">' . esc_html(
				sprintf(
					/* translators: %d: published certificate count */
					__( '已公示 %d 项证照', 'wpicp' ),
					count( $visible )
				)
			) . '</div>';
			$out .= '</header>';
		}

		if ( empty( $visible ) ) {
			$out .= '<p class="wpicp-certificates__empty">' . esc_html__( '暂未上传公开展示的电子证照复印件，请前往后台「设置 → 备案 → 证照徽章」上传。', 'wpicp' ) . '</p>';
		} else {
			if ( $show_filters && '' === $only_cat && count( $cat_counts ) > 1 ) {
				$out .= '<div class="wpicp-certificates__filters" role="group" aria-label="' . esc_attr__( '按证照分类筛选', 'wpicp' ) . '">';
				$out .= '<button type="button" class="wpicp-certificates__tab is-active" data-wpicp-dir-filter="all" aria-pressed="true">' . esc_html(
					sprintf(
						/* translators: %d: total count */
						__( '全部 (%d)', 'wpicp' ),
						count( $visible )
					)
				) . '</button>';
				foreach ( $cat_counts as $cat_label => $cat_num ) {
					$out .= '<button type="button" class="wpicp-certificates__tab" data-wpicp-dir-filter="' . esc_attr( $cat_label ) . '" aria-pressed="false">' . esc_html( $cat_label . ' (' . $cat_num . ')' ) . '</button>';
				}
				$out .= '</div>';
			}

			$out          .= '<div class="wpicp-certificates__cards wpicp-certificates__cards--cols-' . (int) $cols . '">';
			$init_modal_w = 800;
			$init_modal_h = 566;
			foreach ( $visible as $idx => $cert ) {
				$img_id    = isset( $cert['image_id'] ) ? absint( $cert['image_id'] ) : 0;
				$title     = isset( $cert['title'] ) && '' !== trim( (string) $cert['title'] ) ? (string) $cert['title'] : (string) $cert['type'];
				$type      = (string) $cert['type'];
				$number    = isset( $cert['number'] ) ? trim( (string) $cert['number'] ) : '';
				$expires   = isset( $cert['expires_at'] ) ? trim( (string) $cert['expires_at'] ) : '';
				$thumb_url = isset( $cert['demo_src'] )
					? (string) $cert['demo_src']
					: ( $img_id > 0 ? CertificateWatermark::image_url( $img_id, 'medium', $cfg ) : BadgeCatalog::image_url( 'dzyyzz.jpg' ) );
				$full_url  = isset( $cert['demo_src'] )
					? (string) $cert['demo_src']
					: ( $img_id > 0 ? CertificateWatermark::image_url( $img_id, 'full', $cfg ) : $thumb_url );
				list( $cw, $ch ) = self::resolve_cert_dimensions( $img_id, 'medium', $thumb_url, 240, 170 );
				list( $mw, $mh ) = self::resolve_cert_dimensions( $img_id, 'full', $full_url, 800, 566 );
				if ( 0 === (int) $idx ) {
					$init_modal_w = (int) $mw;
					$init_modal_h = (int) $mh;
				}

				$out .= '<article class="wpicp-certificates__card" data-wpicp-dir-card="' . (int) $idx . '" data-category="' . esc_attr( $type ) . '" data-full-url="' . esc_url( $full_url ) . '" data-full-width="' . (int) $mw . '" data-full-height="' . (int) $mh . '" data-title="' . esc_attr( $title ) . '" data-type="' . esc_attr( $type ) . '" data-number="' . esc_attr( $number ) . '" data-expires="' . esc_attr( '' !== $expires ? $expires : __( '长期有效', 'wpicp' ) ) . '">';
				$out .= '<button type="button" class="wpicp-certificates__card-btn" data-wpicp-dir-open="' . (int) $idx . '">';
				$out .= '<span class="wpicp-certificates__card-stage"><span class="wpicp-certificates__frame">';
				$out .= '<img class="wpicp-certificates__card-img" src="' . esc_url( $thumb_url ) . '" alt="' . esc_attr( $title ) . '" width="' . (int) $cw . '" height="' . (int) $ch . '" loading="lazy" decoding="async">';
				if ( $wm_css_only || ( $is_demo && $wm_on ) ) {
					$out .= '<span class="' . esc_attr( $wm_class_str ) . '" aria-hidden="true">' . esc_html( $wm_text ) . '</span>';
				}
				$out .= '</span></span>';
				$out .= '<span class="wpicp-certificates__card-body">';
				$out .= '<span class="wpicp-certificates__card-type">' . esc_html( $type ) . '</span>';
				$out .= '<span class="wpicp-certificates__card-title">' . esc_html( $title ) . '</span>';
				if ( $show_meta && ( '' !== $number || '' !== $expires ) ) {
					$meta_parts = array();
					if ( '' !== $number ) {
						$meta_parts[] = $number;
					}
					if ( '' !== $expires ) {
						$meta_parts[] = __( '有效期至 ', 'wpicp' ) . $expires;
					}
					$out .= '<span class="wpicp-certificates__card-meta">' . esc_html( implode( ' · ', $meta_parts ) ) . '</span>';
				}
				$out .= '</span>';
				$out .= '</button>';
				$out .= '</article>';
			}
			$out .= '</div>';

			// Shared prev/next lightbox dialog for all cards in this directory.
			$out .= '<dialog class="wpicp-certificates__dialog" data-wpicp-dir-dialog aria-label="' . esc_attr__( '电子证照高清查看', 'wpicp' ) . '"' . $anti_attr . '>';
			$out .= '<div class="wpicp-certificates__modal">';
			$out .= '<span class="wpicp-certificates__frame"><img class="wpicp-certificates__full" data-wpicp-dir-img alt="" width="' . (int) $init_modal_w . '" height="' . (int) $init_modal_h . '" decoding="async">';
			if ( $wm_css_only || ( $is_demo && $wm_on ) ) {
				$out .= '<span class="' . esc_attr( $wm_class_str ) . '" aria-hidden="true">' . esc_html( $wm_text ) . '</span>';
			}
			$out .= '</span>';
			$out .= '<div class="wpicp-certificates__modal-info">';
			$out .= '<p class="wpicp-certificates__caption" data-wpicp-dir-title></p>';
			$out .= '<p class="wpicp-certificates__modal-meta" data-wpicp-dir-meta></p>';
			$out .= '</div>';
			$out .= '<div class="wpicp-certificates__nav">';
			$out .= '<button type="button" class="wpicp-certificates__close" data-wpicp-dir-prev>' . esc_html__( '上一张', 'wpicp' ) . '</button>';
			$out .= '<span class="wpicp-certificates__counter" data-wpicp-dir-counter></span>';
			$out .= '<button type="button" class="wpicp-certificates__close" data-wpicp-dir-next>' . esc_html__( '下一张', 'wpicp' ) . '</button>';
			$out .= '<button type="button" class="wpicp-certificates__close" data-wpicp-lightbox-close>' . esc_html__( '关闭', 'wpicp' ) . '</button>';
			$out .= '</div></div></dialog>';
		}

		if ( $show_badges ) {
			$badges = self::render_badges_list( array( 'align' => 'center' ), $cfg );
			if ( '' !== $badges ) {
				$out .= '<footer class="wpicp-certificates__badges">' . $badges . '</footer>';
			}
		}

		$out .= '</section>';
		return $out;
	}

	/**
	 * Render a clean link to the bound public Certificates Directory page.
	 *
	 * @param array<string, mixed>|null $settings Optional settings snapshot.
	 * @return string
	 */
	public static function render_certificates_link( ?array $settings = null ) {
		$cfg = is_array( $settings ) ? SettingsStore::normalize( $settings ) : SettingsStore::effective();
		if ( ! SettingsStore::module_enabled( 'module_badges', $cfg ) ) {
			return '';
		}
		$page_id = absint( $cfg['certificates_page'] );
		if ( $page_id <= 0 || ! function_exists( 'get_permalink' ) ) {
			return '';
		}
		if ( function_exists( 'get_post_status' ) && 'publish' !== get_post_status( $page_id ) ) {
			return '';
		}
		$url = (string) get_permalink( $page_id );
		if ( '' === $url ) {
			return '';
		}
		$label = __( '证照公示', 'wpicp' );
		if ( function_exists( 'get_the_title' ) ) {
			$title = trim( (string) get_the_title( $page_id ) );
			if ( '' !== $title ) {
				$label = $title;
			}
		}
		return '<a class="wpicp-bar__link" href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a>';
	}
}
