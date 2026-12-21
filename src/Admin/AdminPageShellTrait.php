<?php
/**
 * AdminPage menus, plugin links, URL helpers, and WenPai shell configuration trait.
 *
 * @package WenPai\ICP
 */

namespace WenPai\ICP\Admin;

use WenPai\ICP\Options\SettingsStore;
use Wenpai_Admin_Icons;
use Wenpai_Admin_Menu;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Provides menu registration, action links, URL normalization, and shell args for AdminPage.
 */
trait AdminPageShellTrait {

	/**
	 * Resolve suite-wide display metadata via `wenpai_plugin_display` white-label contract.
	 *
	 * @return array{
	 *     brand:string,
	 *     plugin_name:string,
	 *     homepage_url:string,
	 *     help_url:string,
	 *     feedback_url:string,
	 *     docs_url:string,
	 *     news_feed_url:string,
	 *     whitelabel:bool,
	 *     hide_links:bool
	 * }
	 */
	public static function display_meta() {
		$default_brand = __( '文派备案', 'wpicp' );
		$defaults      = array(
			'brand'         => $default_brand,
			'plugin_name'   => 'WPICP',
			'homepage_url'  => 'https://wpcy.com/icp',
			'help_url'      => 'https://wpcy.com/icp',
			'feedback_url'  => 'https://wpcy.com/support',
			'docs_url'      => 'https://wpcy.com/document',
			'news_feed_url' => 'https://wptea.com/wp-json/wp/v2/posts',
			'whitelabel'    => false,
			'hide_links'    => false,
		);

		$filtered = function_exists( 'apply_filters' )
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Shared WenPai suite display contract.
			? apply_filters( 'wenpai_plugin_display', $defaults, 'wpicp' )
			: $defaults;

		if ( ! is_array( $filtered ) ) {
			$filtered = $defaults;
		}

		$merged = array_merge( $defaults, $filtered );

		$brand       = isset( $merged['brand'] ) && is_scalar( $merged['brand'] ) && '' !== trim( (string) $merged['brand'] )
			? trim( (string) $merged['brand'] )
			: $default_brand;
		$plugin_name = isset( $merged['plugin_name'] ) && is_scalar( $merged['plugin_name'] ) && '' !== trim( (string) $merged['plugin_name'] )
			? trim( (string) $merged['plugin_name'] )
			: 'WPICP';

		$const_wl   = ( defined( 'WPCY_WHITELABEL' ) && (bool) constant( 'WPCY_WHITELABEL' ) )
			|| ( defined( 'WPCY_WHITELABEL_HIDE_LINKS' ) && (bool) constant( 'WPCY_WHITELABEL_HIDE_LINKS' ) );
		$hide_links = ! empty( $merged['hide_links'] ) || ! empty( $merged['whitelabel'] ) || $const_wl;
		$whitelabel = $hide_links;

		$homepage_url = isset( $merged['homepage_url'] ) && is_scalar( $merged['homepage_url'] ) ? trim( (string) $merged['homepage_url'] ) : '';
		$help_url     = isset( $merged['help_url'] ) && is_scalar( $merged['help_url'] ) ? trim( (string) $merged['help_url'] ) : '';
		if ( $homepage_url !== $defaults['homepage_url'] && $help_url === $defaults['help_url'] ) {
			$help_url = $homepage_url;
		} elseif ( $help_url !== $defaults['help_url'] && $homepage_url === $defaults['homepage_url'] ) {
			$homepage_url = $help_url;
		}
		$docs_url     = isset( $merged['docs_url'] ) && is_scalar( $merged['docs_url'] ) ? trim( (string) $merged['docs_url'] ) : '';
		$feedback_url = isset( $merged['feedback_url'] ) && is_scalar( $merged['feedback_url'] ) ? trim( (string) $merged['feedback_url'] ) : '';
		$news_url     = isset( $merged['news_feed_url'] ) && is_scalar( $merged['news_feed_url'] ) ? trim( (string) $merged['news_feed_url'] ) : '';

		if ( $hide_links ) {
			if ( $homepage_url === $defaults['homepage_url'] ) {
				$homepage_url = '';
			}
			if ( $help_url === $defaults['help_url'] ) {
				$help_url = '';
			}
			if ( $docs_url === $defaults['docs_url'] ) {
				$docs_url = '';
			}
			if ( $feedback_url === $defaults['feedback_url'] ) {
				$feedback_url = '';
			}
			if ( $news_url === $defaults['news_feed_url'] ) {
				$news_url = '';
			}
		}

		return array(
			'brand'         => $brand,
			'plugin_name'   => $plugin_name,
			'homepage_url'  => $homepage_url,
			'help_url'      => $help_url,
			'feedback_url'  => $feedback_url,
			'docs_url'      => $docs_url,
			'news_feed_url' => $news_url,
			'whitelabel'    => $whitelabel,
			'hide_links'    => $hide_links,
		);
	}

	/**
	 * Resolve white-label-safe plugin name for footer and diagnostics summaries (D-53).
	 *
	 * @param array<string, mixed>|null $display Optional resolved display metadata.
	 * @return string
	 */
	public static function footer_plugin_name( ?array $display = null ) {
		$meta          = is_array( $display ) ? $display : self::display_meta();
		$default_brand = __( '文派备案', 'wpicp' );
		$plugin_name   = isset( $meta['plugin_name'] ) && is_scalar( $meta['plugin_name'] ) && '' !== trim( (string) $meta['plugin_name'] )
			? trim( (string) $meta['plugin_name'] )
			: 'WPICP';
		$brand         = isset( $meta['brand'] ) && is_scalar( $meta['brand'] ) && '' !== trim( (string) $meta['brand'] )
			? trim( (string) $meta['brand'] )
			: $default_brand;

		if ( ! empty( $meta['whitelabel'] ) && 'WPICP' === $plugin_name && $brand !== $default_brand ) {
			return $brand;
		}
		return $plugin_name;
	}

	/**
	 * Register single-site / subsite menu entry (`设置 → 备案` or WPCY suite submenu).
	 *
	 * @return void
	 */
	public static function register_site_menu() {
		if ( ! class_exists( 'Wenpai_Admin_Menu', false ) ) {
			return;
		}
		$display = self::display_meta();
		Wenpai_Admin_Menu::register(
			array(
				'slug'         => 'wpicp',
				'label'        => __( '备案', 'wpicp' ),
				'title'        => $display['brand'],
				'capability'   => 'manage_options',
				'render'       => array( __CLASS__, 'render_page' ),
				'legacy_slugs' => array( 'wpicp_license_settings' ),
			)
		);
	}

	/**
	 * Register Multisite Network Admin menu entry (`设置 → 备案`).
	 *
	 * @return void
	 */
	public static function register_network_menu() {
		if ( ! class_exists( 'Wenpai_Admin_Menu', false ) ) {
			return;
		}
		$display = self::display_meta();
		Wenpai_Admin_Menu::register(
			array(
				'slug'       => 'wpicp',
				'label'      => __( '备案', 'wpicp' ),
				'title'      => $display['brand'],
				'capability' => 'manage_network_options',
				'network'    => true,
				'render'     => array( __CLASS__, 'render_page' ),
			)
		);
	}

	/**
	 * Add quick links on `plugins.php`.
	 *
	 * @param string[] $links Existing action links.
	 * @return string[]
	 */
	public static function filter_action_links( $links ) {
		if ( ! is_array( $links ) ) {
			$links = array();
		}
		$cfg     = SettingsStore::effective();
		$set_url = self::tab_url( 'settings', false );
		$custom  = array(
			'settings' => '<a href="' . esc_url( $set_url ) . '">' . esc_html__( '设置', 'wpicp' ) . '</a>',
		);
		if ( SettingsStore::module_enabled( 'module_access', $cfg ) || SettingsStore::module_enabled( 'module_adlaw', $cfg ) ) {
			$audit_url       = self::tab_url( 'audit', false );
			$custom['audit'] = '<a href="' . esc_url( $audit_url ) . '">' . esc_html__( '巡检', 'wpicp' ) . '</a>';
		}
		return array_merge( $custom, $links );
	}

	/**
	 * Add quick links on Multisite Network `plugins.php`.
	 *
	 * @param string[] $links Existing network action links.
	 * @return string[]
	 */
	public static function filter_network_action_links( $links ) {
		if ( ! is_array( $links ) ) {
			$links = array();
		}
		$set_url = self::tab_url( 'settings', true );
		$custom  = array(
			'settings' => '<a href="' . esc_url( $set_url ) . '">' . esc_html__( '网络设置', 'wpicp' ) . '</a>',
		);
		return array_merge( $custom, $links );
	}

	/**
	 * Normalize raw `?tab=` parameter, mapping legacy `filing` / `display` aliases onto `settings`.
	 *
	 * @param string $raw Raw tab slug.
	 * @return string
	 */
	public static function normalize_tab( $raw ) {
		$key = sanitize_key( (string) $raw );
		if ( in_array( $key, array( 'filing', 'display', 'modules' ), true ) ) {
			return 'settings';
		}
		$allowed = array( 'overview', 'settings', 'badges', 'audit', 'tools', 'help' );
		return in_array( $key, $allowed, true ) ? $key : 'overview';
	}

	/**
	 * Build URL for a tab in single-site or network admin.
	 *
	 * @param string               $tab        Tab id (`overview`, `filing`, `badges`, `display`, `audit`, `tools`, `help`).
	 * @param bool|null            $is_network Null auto-detects `is_network_admin()`.
	 * @param array<string, mixed> $extra      Optional extra query parameters.
	 * @return string
	 */
	public static function tab_url( $tab, $is_network = null, array $extra = array() ) {
		$tab = self::normalize_tab( $tab );
		if ( null === $is_network ) {
			$is_network = function_exists( 'is_network_admin' ) && is_network_admin();
		}
		$query = array_merge( array( 'tab' => $tab ), $extra );
		if ( 'overview' === $tab && empty( $extra ) ) {
			unset( $query['tab'] );
		}
		if ( $is_network && function_exists( 'network_admin_url' ) ) {
			return add_query_arg( array_merge( array( 'page' => 'wpicp' ), $query ), network_admin_url( 'settings.php' ) );
		}
		if ( class_exists( 'Wenpai_Admin_Menu', false ) ) {
			return Wenpai_Admin_Menu::url( 'wpicp', $query );
		}
		return add_query_arg( array_merge( array( 'page' => 'wpicp' ), $query ), admin_url( 'options-general.php' ) );
	}

	/**
	 * Dedicated monochrome brand mark SVG for WPICP (distinct from Remix page icons, D-04).
	 *
	 * @return string
	 */
	public static function brand_mark_svg() {
		return '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
			. '<rect x="3.5" y="3.5" width="17" height="17" rx="4"/>'
			. '<path d="M8 9.25h8M8 12.75h5"/>'
			. '<circle cx="15.5" cy="14.75" r="2.25"/>'
			. '</svg>';
	}

	/**
	 * Resolve a tab URL from `$shell` by tab id (safe when optional tabs are hidden).
	 *
	 * @param array<string, mixed> $shell    Shell config from `shell_args()`.
	 * @param string               $id       Tab id (`overview`, `filing`, `badges`, `display`, `audit`, `tools`, `help`).
	 * @param string               $fallback Optional fallback URL.
	 * @return string
	 */
	public static function shell_tab_url( array $shell, $id, $fallback = '' ) {
		$id = self::normalize_tab( $id );
		if ( 'help' === $id && ! empty( $shell['help_url'] ) ) {
			return (string) $shell['help_url'];
		}
		if ( isset( $shell['tab_urls'][ $id ] ) && '' !== (string) $shell['tab_urls'][ $id ] ) {
			return (string) $shell['tab_urls'][ $id ];
		}
		if ( isset( $shell['tabs'] ) && is_array( $shell['tabs'] ) ) {
			foreach ( $shell['tabs'] as $tab ) {
				if ( is_array( $tab ) && isset( $tab['id'], $tab['url'] ) && (string) $tab['id'] === $id ) {
					return (string) $tab['url'];
				}
			}
		}
		return '' !== $fallback ? $fallback : self::tab_url( $id );
	}

	/**
	 * Resolve a URL to a specific sub-section inside `settings` (`filing`, `display`, `modules`).
	 *
	 * @param array<string, mixed> $shell   Shell config from `shell_args()`.
	 * @param string               $section Sub-section slug (`filing`, `display`, `modules`).
	 * @param string               $mode    Optional mode (`simple` or `advanced`).
	 * @return string
	 */
	public static function settings_section_url( array $shell, $section = 'filing', $mode = '' ) {
		$section  = in_array( (string) $section, array( 'filing', 'display', 'modules' ), true ) ? (string) $section : 'filing';
		$base_url = self::shell_tab_url( $shell, 'settings', '#settings' );
		$is_proto = false !== strpos( $base_url, '.html' );

		if ( $is_proto ) {
			if ( 'display' === $section ) {
				return 'advanced' === $mode ? 'display-advanced.html?section=display&mode=advanced' : 'display.html?section=display';
			}
			if ( 'modules' === $section ) {
				return 'settings-modules.html?section=modules';
			}
			return 'advanced' === $mode ? 'filing-advanced.html?mode=advanced' : 'filing.html';
		}

		$clean = remove_query_arg( array( 'section', 'mode' ), $base_url );
		if ( 'filing' !== $section ) {
			$clean = add_query_arg( 'section', $section, $clean );
		}
		if ( 'advanced' === $mode ) {
			$clean = add_query_arg( 'mode', 'advanced', $clean );
		}
		return $clean;
	}

	/**
	 * Build shared `Wenpai_Admin_Shell::open` / `close` configuration.
	 *
	 * Core tabs (`概览`, `设置`, `工具`) are always visible (3 tabs on fresh install);
	 * optional workspace tabs (`证照`, `巡检`) appear only when enabled in `设置 → 功能`
	 * (or when directly navigated to by URL), capping at 5 tabs total.
	 *
	 * @param string                    $current  Active tab (`overview`, `settings`, `badges`, `audit`, `tools`, `help`).
	 * @param array<string, string>     $tab_urls Optional offline prototype URL map.
	 * @param array<string, mixed>|null $settings Optional settings snapshot.
	 * @return array<string, mixed>
	 */
	public static function shell_args( $current, array $tab_urls = array(), ?array $settings = null ) {
		$current  = self::normalize_tab( $current );
		$display  = self::display_meta();
		$cfg      = is_array( $settings ) ? $settings : SettingsStore::effective();
		$url_for  = static function ( $id ) use ( $tab_urls ) {
			return isset( $tab_urls[ $id ] ) ? $tab_urls[ $id ] : self::tab_url( $id );
		};
		$ico      = static function ( $name ) {
			return class_exists( 'Wenpai_Admin_Icons', false ) ? Wenpai_Admin_Icons::svg( $name ) : '';
		};
		$mark_svg = self::brand_mark_svg();
		$ver      = defined( 'WPICP_VERSION' ) ? WPICP_VERSION : '4.0.0';

		$show_badges = SettingsStore::module_enabled( 'module_badges', $cfg ) || 'badges' === $current;
		$show_audit  = SettingsStore::module_enabled( 'module_access', $cfg )
			|| SettingsStore::module_enabled( 'module_adlaw', $cfg )
			|| 'audit' === $current;

		$tabs = array(
			array(
				'id'        => 'overview',
				'label'     => __( '概览', 'wpicp' ),
				'url'       => $url_for( 'overview' ),
				'icon_html' => $ico( 'overview' ),
			),
			array(
				'id'        => 'settings',
				'label'     => __( '设置', 'wpicp' ),
				'url'       => $url_for( 'settings' ),
				'icon_html' => $ico( 'settings' ),
			),
		);

		if ( $show_badges ) {
			$tabs[] = array(
				'id'        => 'badges',
				'label'     => __( '证照', 'wpicp' ),
				'url'       => $url_for( 'badges' ),
				'icon_html' => $ico( 'image' ),
			);
		}

		if ( $show_audit ) {
			$tabs[] = array(
				'id'        => 'audit',
				'label'     => __( '巡检', 'wpicp' ),
				'url'       => $url_for( 'audit' ),
				'icon_html' => $ico( 'search' ),
			);
		}

		$tabs[] = array(
			'id'        => 'tools',
			'label'     => __( '工具', 'wpicp' ),
			'url'       => $url_for( 'tools' ),
			'icon_html' => $ico( 'tools' ),
		);

		$all_tab_urls = array(
			'overview' => $url_for( 'overview' ),
			'settings' => $url_for( 'settings' ),
			'badges'   => $url_for( 'badges' ),
			'audit'    => $url_for( 'audit' ),
			'tools'    => $url_for( 'tools' ),
			'help'     => $url_for( 'help' ),
		);

		$footer_links = array();
		if ( '' !== $display['help_url'] ) {
			$footer_links[] = array(
				'url'   => $display['help_url'],
				'label' => __( '产品主页', 'wpicp' ),
			);
		}

		return array(
			'slug'               => 'wpicp',
			'name'               => $display['brand'],
			'mark_html'          => $mark_svg,
			'home_url'           => $url_for( 'overview' ),
			'current'            => $current,
			'tabs'               => $tabs,
			'tab_urls'           => $all_tab_urls,
			'help_url'           => $url_for( 'help' ),
			'help_label'         => __( '帮助', 'wpicp' ),
			'help_icon_html'     => $ico( 'help' ),
			'feedback_url'       => $display['feedback_url'],
			'feedback_label'     => __( '反馈', 'wpicp' ),
			'feedback_icon_html' => $ico( 'feedback' ),
			'whitelabel'         => ! empty( $display['whitelabel'] ),
			'version'            => self::footer_plugin_name( $display ) . ' ' . $ver,
			'doc_url'            => $display['docs_url'],
			'doc_label'          => __( '使用文档', 'wpicp' ),
			'links'              => $footer_links,
		);
	}
}
