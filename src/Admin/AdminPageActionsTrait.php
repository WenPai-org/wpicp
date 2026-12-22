<?php
/**
 * AdminPage POST actions, network save handler, keepalive export, and asset enqueue trait.
 *
 * @package WenPai\ICP
 */

namespace WenPai\ICP\Admin;

use WenPai\ICP\Compliance\AccessMonitor;
use WenPai\ICP\Migration\LegacyMigrator;
use WenPai\ICP\Options\MultisiteStore;
use WenPai\ICP\Options\SettingsStore;
use Wenpai_Admin_Action;
use Wenpai_Admin_Loader;
use Wenpai_Admin_Menu;
use Wenpai_Admin_Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Provides action registration, form handlers, and asset enqueuing for AdminPage.
 */
trait AdminPageActionsTrait {

	/**
	 * Register POST actions for manual legacy re-import and gated 2025 table cleanup.
	 *
	 * @return void
	 */
	public static function register_actions() {
		if ( ! class_exists( 'Wenpai_Admin_Action', false ) ) {
			return;
		}

		$cap = ( function_exists( 'is_multisite' ) && is_multisite() && function_exists( 'is_network_admin' ) && is_network_admin() )
			? 'manage_network_options'
			: 'manage_options';

		Wenpai_Admin_Action::register(
			array(
				'action'     => 'wpicp_reimport_legacy',
				'capability' => $cap,
				'callback'   => static function () {
					LegacyMigrator::maybe_migrate( true );
					return array(
						'level'   => 'ok',
						'message' => __( '已重新读取旧版选项与核心备案项并同步至当前设置。', 'wpicp' ),
					);
				},
			)
		);

		Wenpai_Admin_Action::register(
			array(
				'action'     => 'wpicp_create_certificates_page',
				'capability' => 'manage_options',
				'callback'   => static function () {
					$cfg         = SettingsStore::effective();
					$existing_id = absint( $cfg['certificates_page'] );
					if ( $existing_id > 0 && function_exists( 'get_post_status' ) && 'publish' === get_post_status( $existing_id ) ) {
						return array(
							'level'   => 'info',
							'message' => __( '站点已绑定有效的前台「资质与证照公示」页面，可直接点击预览。', 'wpicp' ),
						);
					}
					if ( ! function_exists( 'wp_insert_post' ) ) {
						return array(
							'level'   => 'bad',
							'message' => __( '当前环境不支持自动创建页面。', 'wpicp' ),
						);
					}
					$page_id = wp_insert_post(
						array(
							'post_title'   => __( '资质与证照公示', 'wpicp' ),
							'post_name'    => 'certificates',
							'post_status'  => 'publish',
							'post_type'    => 'page',
							'post_content' => "<!-- wp:wpicp/certificates-directory {\"align\":\"wide\"} /-->\n",
						),
						true
					);
					if ( is_wp_error( $page_id ) || ! $page_id ) {
						return array(
							'level'   => 'bad',
							'message' => __( '创建证照公示合集页失败，请检查站点写入权限。', 'wpicp' ),
						);
					}
					$footer_items = isset( $cfg['footer_items'] ) && is_array( $cfg['footer_items'] ) ? $cfg['footer_items'] : array();
					if ( ! in_array( 'certificates', $footer_items, true ) ) {
						$footer_items[] = 'certificates';
					}
					SettingsStore::save_site(
						array(
							'certificates_page' => (int) $page_id,
							'footer_items'      => $footer_items,
						)
					);
					return array(
						'level'   => 'ok',
						'message' => __( '已创建并绑定前台「资质与证照公示」合集页（内置「文派证照公示合集」区块），现在可点击预览。', 'wpicp' ),
					);
				},
			)
		);

		Wenpai_Admin_Action::register(
			array(
				'action'     => 'wpicp_drop_legacy_tables',
				'capability' => 'manage_options',
				'confirm'    => 'wenpai_confirm',
				'callback'   => static function () {
					$dropped = LegacyMigrator::drop_deprecated_tables();
					return array(
						'level'   => 'ok',
						'message' => sprintf(
							/* translators: %d: number of dropped legacy tables */
							__( '已清理 %d 张 2025 早期版本遗留的废弃数据表。', 'wpicp' ),
							$dropped
						),
					);
				},
			)
		);
	}

	/**
	 * Handle Multisite Network Admin form submission (`edit.php?action=wpicp_save_network`).
	 *
	 * @return void
	 */
	public static function handle_network_save() {
		if ( ! current_user_can( 'manage_network_options' ) ) {
			wp_die( esc_html__( '您没有权限修改网络备案配置。', 'wpicp' ), 403 );
		}

		$fw = self::get_settings_instance( true );
		check_admin_referer( $fw->group() . '-options' );

		$raw = isset( $_POST[ SettingsStore::OPTION_NETWORK ] ) && is_array( $_POST[ SettingsStore::OPTION_NETWORK ] )
			? wp_unslash( $_POST[ SettingsStore::OPTION_NETWORK ] ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized via Wenpai_Admin_Settings::sanitize() below.
			: array();

		$raw_tab = isset( $raw[ Wenpai_Admin_Settings::TAB_KEY ] ) ? sanitize_key( (string) $raw[ Wenpai_Admin_Settings::TAB_KEY ] ) : 'filing';
		$tab     = in_array( $raw_tab, array( 'audit_access', 'audit_adlaw' ), true )
			? 'audit'
			: self::normalize_tab( $raw_tab );
		if ( ! in_array( $tab, array( 'settings', 'badges', 'audit', 'tools' ), true ) ) {
			$tab = 'settings';
		}

		$sanitized = $fw->sanitize( $raw );
		SettingsStore::save_network( $sanitized );

		if ( isset( $_POST['_wenpai_hide_subsite_menu_present'] ) ) {
			MultisiteStore::set_subsite_menu_hidden( ! empty( $_POST['_wenpai_hide_subsite_menu'] ) );
		}
		if ( isset( $_POST['_wenpai_lock_scope'] ) ) {
			$lock_scope   = sanitize_key( wp_unslash( (string) $_POST['_wenpai_lock_scope'] ) );
			$scope_keys   = MultisiteStore::SECTION_KEY_GROUPS[ $lock_scope ] ?? array();
			$posted_locks = isset( $_POST['_wenpai_locked_keys'] ) && is_array( $_POST['_wenpai_locked_keys'] )
				? array_map( 'sanitize_key', wp_unslash( $_POST['_wenpai_locked_keys'] ) )
				: array();
			if ( array() !== $scope_keys ) {
				$kept = array_values( array_diff( MultisiteStore::get_locked_keys(), $scope_keys ) );
				$add  = array_values( array_intersect( $scope_keys, $posted_locks ) );
				MultisiteStore::set_locked_keys( array_merge( $kept, $add ) );
			}
		}

		$mode    = isset( $_POST['_wpicp_mode'] ) ? sanitize_key( wp_unslash( (string) $_POST['_wpicp_mode'] ) ) : '';
		$section = isset( $_POST['_wpicp_section'] ) ? sanitize_key( wp_unslash( (string) $_POST['_wpicp_section'] ) ) : '';
		if ( '' === $section && 'settings' === $tab && in_array( $raw_tab, array( 'filing', 'display', 'modules' ), true ) ) {
			$section = $raw_tab;
		}
		$args = array(
			'page'    => 'wpicp',
			'tab'     => $tab,
			'updated' => 'true',
		);
		if ( 'advanced' === $mode ) {
			$args['mode'] = 'advanced';
		}
		if ( '' !== $section ) {
			$args['section'] = $section;
		}

		wp_safe_redirect( add_query_arg( $args, network_admin_url( 'settings.php' ) ) );
		exit;
	}

	/**
	 * Stream a standalone compliant keepalive `index.html` download for cloud provider verification.
	 *
	 * @return void
	 */
	public static function handle_export_keepalive_html() {
		if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'manage_network_options' ) ) {
			wp_die( esc_html__( '您没有权限导出保活页面。', 'wpicp' ), 403 );
		}
		check_admin_referer( 'wpicp_export_keepalive_html' );

		$html = AccessMonitor::generate_keepalive_html();
		nocache_headers();
		header( 'Content-Type: text/html; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="index.html"' );
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- self-contained HTML download escaped inside generator.
		echo $html;
		exit;
	}

	/**
	 * Enqueue kit CSS/JS, media modal, and WPICP admin script on WPICP admin pages only.
	 *
	 * Works both standalone (`options-general.php?page=wpicp`), grouped under the WPCY parent menu
	 * (`Wenpai_Admin_Menu::url( 'wpicp' )`), and in Network Admin (`settings.php?page=wpicp`), without leaking
	 * WPICP assets onto sibling WenPai plugin screens.
	 *
	 * @param string $hook_suffix Optional WordPress admin hook suffix.
	 * @return void
	 */
	public static function enqueue_assets( $hook_suffix = '' ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only page routing check.
		$page    = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( (string) $_GET['page'] ) ) : '';
		$is_page = in_array( $page, array( 'wpicp', 'wpicp_license_settings' ), true );
		if ( ! $is_page && is_string( $hook_suffix ) && '' !== $hook_suffix ) {
			$expected_hook = class_exists( 'Wenpai_Admin_Menu', false ) ? Wenpai_Admin_Menu::hook( 'wpicp' ) : '';
			$is_page       = ( '' !== $expected_hook && $hook_suffix === $expected_hook )
				|| '_page_wpicp' === substr( $hook_suffix, -11 );
		}
		if ( ! $is_page ) {
			return;
		}

		if ( class_exists( 'Wenpai_Admin_Loader', false ) ) {
			Wenpai_Admin_Loader::enqueue( array( 'body' => 'wpicp-admin' ) );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only tab check.
		$tab = isset( $_GET['tab'] ) ? self::normalize_tab( wp_unslash( (string) $_GET['tab'] ) ) : 'overview';
		if ( 'badges' === $tab && SettingsStore::module_enabled( 'module_badges' ) && function_exists( 'wp_enqueue_media' ) ) {
			wp_enqueue_media();
		}

		if ( ! defined( 'WPICP_PLUGIN_URL' ) ) {
			return;
		}
		$ver = defined( 'WPICP_VERSION' ) ? WPICP_VERSION : '1.1.0';

		wp_enqueue_style(
			'wpicp-frontend',
			WPICP_PLUGIN_URL . 'assets/css/frontend.css',
			array( Wenpai_Admin_Loader::STYLE_HANDLE ),
			$ver
		);

		wp_enqueue_style(
			'wpicp-admin',
			WPICP_PLUGIN_URL . 'assets/css/admin.css',
			array( Wenpai_Admin_Loader::STYLE_HANDLE, 'wpicp-frontend' ),
			$ver
		);

		$admin_parts = array(
			'wpicp-admin-core'         => 'assets/js/admin-parts/01-core.js',
			'wpicp-admin-badges'       => 'assets/js/admin-parts/02-badges.js',
			'wpicp-admin-certificates' => 'assets/js/admin-parts/03-certificates.js',
			'wpicp-admin-audit'        => 'assets/js/admin-parts/04-audit.js',
		);
		$prev_handle = Wenpai_Admin_Loader::SCRIPT_HANDLE;
		foreach ( $admin_parts as $part_handle => $part_rel ) {
			wp_register_script(
				$part_handle,
				WPICP_PLUGIN_URL . $part_rel,
				array( $prev_handle ),
				$ver,
				true
			);
			$prev_handle = $part_handle;
		}

		wp_enqueue_script(
			'wpicp-admin',
			WPICP_PLUGIN_URL . 'assets/js/admin.js',
			array_merge( array( Wenpai_Admin_Loader::SCRIPT_HANDLE ), array_keys( $admin_parts ) ),
			$ver,
			true
		);

		wp_localize_script(
			'wpicp-admin',
			'wpicpAdminData',
			array(
				'restScanSiteUrl'     => esc_url_raw( rest_url( 'wpicp/v1/ad-law/scan-site' ) ),
				'restAllowlistUrl'    => esc_url_raw( rest_url( 'wpicp/v1/ad-law/allowlist' ) ),
				'restAccessCheckUrl'  => esc_url_raw( rest_url( 'wpicp/v1/access/check' ) ),
				'restWordYeahSyncUrl' => esc_url_raw( rest_url( 'wpicp/v1/wordyeah/sync' ) ),
				'restModulesUrl'      => esc_url_raw( rest_url( 'wpicp/v1/modules' ) ),
				'isNetwork'           => function_exists( 'is_network_admin' ) && is_network_admin(),
				'restNonce'           => wp_create_nonce( 'wp_rest' ),
				'siteName'            => '' !== trim( (string) SettingsStore::effective()['icp_site_name'] )
					? (string) SettingsStore::effective()['icp_site_name']
					: (string) get_bloginfo( 'name' ),
				'siteDomain'          => (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ),
				'todayDate'           => function_exists( 'wp_date' ) ? wp_date( 'Y-m-d' ) : gmdate( 'Y-m-d' ),
				'i18n'                => array(
					'scanning'     => __( '正在扫描站点内容…', 'wpicp' ),
					'doneZero'     => __( '扫描完成，未发现《广告法》极限词风险。', 'wpicp' ),
					/* translators: %d: number of detected risk expressions */
					'doneHits'     => __( '扫描完成，共发现 %d 处风险表达。', 'wpicp' ),
					'failed'       => __( '巡检请求未完成，请稍后重试。', 'wpicp' ),
					'editPost'     => __( '直达编辑', 'wpicp' ),
					'addAllowlist' => __( '加入白名单', 'wpicp' ),
					'addedAllow'   => __( '已加入白名单', 'wpicp' ),
					'pickMedia'    => __( '选择媒体图片', 'wpicp' ),
					'useMedia'     => __( '使用此图片', 'wpicp' ),
					'checking'     => __( '检测中…', 'wpicp' ),
					'syncing'      => __( '同步中…', 'wpicp' ),
				),
			)
		);
	}
}
