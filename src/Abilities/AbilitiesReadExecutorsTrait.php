<?php
/**
 * Read-only execution callbacks for `wpicp/*` Abilities and WPBee external tools.
 *
 * @package WenPai\ICP\Abilities
 */

namespace WenPai\ICP\Abilities;

use WenPai\ICP\Compliance\AdLawScanner;
use WenPai\ICP\Compliance\SiteHealthCheck;
use WenPai\ICP\Options\SettingsStore;
use WenPai\ICP\Rest\AuditController;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handlers for `wpicp/compliance-status`, `wpicp/ad-law-scan`, and `wpicp/filing-get`.
 */
trait AbilitiesReadExecutorsTrait {

	/**
	 * Execute `wpicp/compliance-status` (read-only, `manage_options`).
	 *
	 * @param mixed $input Optional input arguments.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function execute_compliance_status( $input = array() ) {
		if ( ! self::permission_manage_options( $input ) ) {
			return new WP_Error( 'wpicp_forbidden', __( '当前用户缺少 manage_options 权限。', 'wpicp' ), array( 'status' => 403 ) );
		}

		$cfg       = SettingsStore::effective();
		$audit     = SiteHealthCheck::audit( $cfg );
		$source    = self::resolve_filing_source();
		$is_ms     = function_exists( 'is_multisite' ) && is_multisite();
		$override  = SettingsStore::allows_subsite_override();
		$scan_meta = function_exists( 'get_option' ) ? get_option( AuditController::SUMMARY_OPTION, array() ) : array();
		if ( ! is_array( $scan_meta ) ) {
			$scan_meta = array();
		}

		$last_scan_at  = isset( $scan_meta['last_scan_at'] ) ? (int) $scan_meta['last_scan_at'] : 0;
		$scanned_posts = isset( $scan_meta['scanned_posts'] ) ? (int) $scan_meta['scanned_posts'] : 0;
		$total_hits    = isset( $scan_meta['total_hits'] ) ? (int) $scan_meta['total_hits'] : 0;

		return array(
			'plugin_version'         => defined( 'WPICP_VERSION' ) ? (string) WPICP_VERSION : '4.0.0',
			'source'                 => $source,
			'is_multisite'           => (bool) $is_ms,
			'blog_id'                => function_exists( 'get_current_blog_id' ) ? (int) get_current_blog_id() : 1,
			'allow_subsite_override' => (bool) $override,
			'icp_number'             => (string) $cfg['icp_number'],
			'police_number'          => (string) $cfg['public_security_number'],
			'public_security_number' => (string) $cfg['public_security_number'],
			'public_security_code'   => (string) $cfg['public_security_code'],
			'province_abbr'          => (string) $cfg['province_abbr'],
			'company_name'           => (string) $cfg['company_legal_name'],
			'company_legal_name'     => (string) $cfg['company_legal_name'],
			'show_footer'            => (bool) $cfg['auto_footer'],
			'auto_footer'            => (bool) $cfg['auto_footer'],
			'display'                => array(
				'show_footer'      => (bool) $cfg['auto_footer'],
				'footer_style'     => (string) $cfg['footer_style'],
				'footer_align'     => (string) $cfg['footer_align'],
				'footer_separator' => (string) $cfg['footer_separator'],
				'footer_items'     => array_values( (array) $cfg['footer_items'] ),
				'module_badges'    => SettingsStore::module_enabled( 'module_badges', $cfg ),
			),
			'health'                 => array(
				'overall_state' => (string) $audit['overall_state'],
				'is_empty'      => (bool) $audit['is_empty'],
				'filled_count'  => (int) $audit['filled_count'],
				'badge_count'   => (int) $audit['badge_count'],
				'summary'       => (string) $audit['summary'],
			),
			'ad_law_audit'           => array(
				'module_enabled'  => AdLawScanner::is_enabled(),
				'has_scanned'     => $last_scan_at > 0,
				'last_scan_at'    => $last_scan_at,
				'scanned_posts'   => $scanned_posts,
				'total_hits'      => $total_hits,
				'allowlist_count' => count( AdLawScanner::get_site_allowlist() ),
			),
		);
	}

	/**
	 * Execute `wpicp/ad-law-scan` (read-only, `edit_posts`, offline & zero DB writes).
	 *
	 * @param mixed $input Input arguments (`post_id` and/or `content`, optional `allowlist`).
	 * @return array<string, mixed>|WP_Error
	 */
	public static function execute_ad_law_scan( $input = array() ) {
		if ( ! self::permission_edit_posts( $input ) ) {
			return new WP_Error( 'wpicp_forbidden', __( '当前用户缺少 edit_posts 权限。', 'wpicp' ), array( 'status' => 403 ) );
		}

		$args        = is_array( $input ) ? $input : array();
		$has_post_id = array_key_exists( 'post_id', $args ) && null !== $args['post_id'] && '' !== $args['post_id'];
		$has_content = array_key_exists( 'content', $args ) && null !== $args['content'];

		if ( ! $has_post_id && ! $has_content ) {
			return new WP_Error( 'wpicp_missing_scan_target', __( '请提供 post_id 或待扫描的 content 文本。', 'wpicp' ), array( 'status' => 400 ) );
		}

		$post_id     = 0;
		$target_type = 'content';
		$fragments   = array();

		if ( $has_post_id ) {
			if ( ! is_int( $args['post_id'] ) && ! ( is_string( $args['post_id'] ) && ctype_digit( $args['post_id'] ) ) ) {
				return new WP_Error( 'wpicp_invalid_post_id', __( 'post_id 必须是大于 0 的整数。', 'wpicp' ), array( 'status' => 400 ) );
			}
			$post_id = (int) $args['post_id'];
			if ( $post_id < 1 ) {
				return new WP_Error( 'wpicp_invalid_post_id', __( 'post_id 必须是大于 0 的整数。', 'wpicp' ), array( 'status' => 400 ) );
			}

			$post = function_exists( 'get_post' ) ? get_post( $post_id ) : null;
			if ( ! is_object( $post ) || empty( $post->ID ) ) {
				return new WP_Error( 'wpicp_post_not_found', __( '未找到指定 ID 的文章或页面。', 'wpicp' ), array( 'status' => 404 ) );
			}

			$post_status = isset( $post->post_status ) ? (string) $post->post_status : 'publish';
			$has_pwd     = ! empty( $post->post_password );
			if ( ( 'private' === $post_status || $has_pwd ) && ! self::can_read_restricted_post( $post_id ) ) {
				return new WP_Error( 'wpicp_forbidden', __( '当前用户无权扫描该受限文章。', 'wpicp' ), array( 'status' => 403 ) );
			}

			$target_type = 'post';
			$post_title  = isset( $post->post_title ) ? trim( (string) $post->post_title ) : '';
			$post_ex     = isset( $post->post_excerpt ) ? trim( (string) $post->post_excerpt ) : '';
			$post_body   = isset( $post->post_content ) ? (string) $post->post_content : '';

			if ( '' !== $post_title ) {
				$fragments[] = '<h1 id="post-title">' . esc_html( $post_title ) . '</h1>';
			}
			if ( '' !== $post_ex ) {
				$fragments[] = '<div id="post-excerpt">' . esc_html( $post_ex ) . '</div>';
			}
			if ( ! $has_content && '' !== trim( $post_body ) ) {
				$fragments[] = '<div id="post-content">' . self::prepare_scan_fragment( $post_body ) . '</div>';
			}
		}

		if ( $has_content ) {
			if ( ! is_string( $args['content'] ) ) {
				return new WP_Error( 'wpicp_invalid_content', __( 'content 必须是字符串。', 'wpicp' ), array( 'status' => 400 ) );
			}
			$raw_content = (string) $args['content'];
			if ( ! $has_post_id && '' === trim( $raw_content ) ) {
				return new WP_Error( 'wpicp_empty_content', __( '待扫描的 content 不能为空。', 'wpicp' ), array( 'status' => 400 ) );
			}
			if ( '' !== trim( $raw_content ) ) {
				$fragments[] = self::prepare_scan_fragment( $raw_content );
			}
		}

		$extra_allow = array();
		if ( isset( $args['allowlist'] ) ) {
			if ( ! is_array( $args['allowlist'] ) ) {
				return new WP_Error( 'wpicp_invalid_allowlist', __( 'allowlist 必须是字符串数组。', 'wpicp' ), array( 'status' => 400 ) );
			}
			foreach ( $args['allowlist'] as $term ) {
				if ( is_scalar( $term ) ) {
					$clean_term = sanitize_text_field( trim( (string) $term ) );
					if ( '' !== $clean_term ) {
						$extra_allow[] = $clean_term;
					}
				}
			}
		}

		$merged_allow = array_values( array_unique( array_merge( AdLawScanner::get_site_allowlist(), $extra_allow ) ) );
		$raw_hits     = empty( $fragments ) ? array() : AdLawScanner::scan_html( implode( "\n", $fragments ), $merged_allow );

		$findings     = array();
		$highest_risk = 'none';
		foreach ( $raw_hits as $hit ) {
			$category   = isset( $hit['category'] ) ? (string) $hit['category'] : 'absolute';
			$risk_level = self::map_risk_level( $category );
			if ( 'high' === $risk_level ) {
				$highest_risk = 'high';
			} elseif ( 'none' === $highest_risk ) {
				$highest_risk = $risk_level;
			}

			$findings[] = array(
				'term'           => isset( $hit['term'] ) ? (string) $hit['term'] : '',
				'risk_level'     => $risk_level,
				'category'       => $category,
				'category_label' => AdLawScanner::category_label( $category ),
				'selector'       => isset( $hit['selector'] ) ? (string) $hit['selector'] : 'root',
				'excerpt'        => isset( $hit['excerpt'] ) ? (string) $hit['excerpt'] : '',
				'suggestions'    => isset( $hit['suggestions'] ) && is_array( $hit['suggestions'] ) ? array_values( $hit['suggestions'] ) : array(),
			);
		}

		return array(
			'mode'               => 'offline',
			'target'             => $target_type,
			'post_id'            => $post_id > 0 ? $post_id : null,
			'clean'              => empty( $findings ),
			'count'              => count( $findings ),
			'highest_risk_level' => $highest_risk,
			'findings'           => $findings,
		);
	}

	/**
	 * Execute `wpicp/filing-get` (read-only, `manage_options`).
	 *
	 * @param mixed $input Optional input arguments.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function execute_filing_get( $input = array() ) {
		if ( ! self::permission_manage_options( $input ) ) {
			return new WP_Error( 'wpicp_forbidden', __( '当前用户缺少 manage_options 权限。', 'wpicp' ), array( 'status' => 403 ) );
		}

		$cfg      = SettingsStore::effective();
		$is_ms    = function_exists( 'is_multisite' ) && is_multisite();
		$override = SettingsStore::allows_subsite_override();
		$source   = self::resolve_filing_source();

		return array(
			'source'                 => $source,
			'is_multisite'           => (bool) $is_ms,
			'blog_id'                => function_exists( 'get_current_blog_id' ) ? (int) get_current_blog_id() : 1,
			'allow_subsite_override' => (bool) $override,
			'network_locked'         => (bool) ( $is_ms && ! $override ),
			'icp_number'             => (string) $cfg['icp_number'],
			'police_number'          => (string) $cfg['public_security_number'],
			'company_name'           => (string) $cfg['company_legal_name'],
			'show_footer'            => (bool) $cfg['auto_footer'],
			'filing'                 => array(
				'icp_number'             => (string) $cfg['icp_number'],
				'icp_site_name'          => (string) $cfg['icp_site_name'],
				'province_abbr'          => (string) $cfg['province_abbr'],
				'public_security_code'   => (string) $cfg['public_security_code'],
				'public_security_number' => (string) $cfg['public_security_number'],
				'company_legal_name'     => (string) $cfg['company_legal_name'],
				'edi_number'             => (string) $cfg['edi_number'],
				'aigc_number'            => (string) $cfg['aigc_number'],
				'algorithm_number'       => (string) $cfg['algorithm_number'],
				'app_number'             => (string) $cfg['app_number'],
				'miniapp_number'         => (string) $cfg['miniapp_number'],
				'auto_footer'            => (bool) $cfg['auto_footer'],
				'footer_style'           => (string) $cfg['footer_style'],
				'footer_align'           => (string) $cfg['footer_align'],
				'footer_items'           => array_values( (array) $cfg['footer_items'] ),
			),
		);
	}

	/**
	 * Prepare plain text or HTML input for `AdLawScanner::scan_html()`.
	 *
	 * @param string $content Plain text or HTML fragment.
	 * @return string
	 */
	private static function prepare_scan_fragment( $content ) {
		if ( 1 === preg_match( '/<[a-zA-Z!\/][^>]*>/', $content ) ) {
			return $content;
		}
		return '<p>' . esc_html( $content ) . '</p>';
	}

	/**
	 * Map Ad-Law dictionary category slug to structured risk level (`high` | `medium`).
	 *
	 * @param string $category Dictionary category slug.
	 * @return string
	 */
	private static function map_risk_level( $category ) {
		if ( 'unverified-promise' === (string) $category ) {
			return 'medium';
		}
		return 'high';
	}

	/**
	 * Check whether the current user can inspect a private or password-protected post.
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	private static function can_read_restricted_post( $post_id ) {
		if ( ! function_exists( 'current_user_can' ) ) {
			return false;
		}
		return true === (bool) current_user_can( 'manage_options' )
			|| true === (bool) current_user_can( 'read_private_posts' )
			|| true === (bool) current_user_can( 'edit_post', $post_id );
	}
}
