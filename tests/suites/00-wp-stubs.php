<?php

function add_filter( $tag, $cb, $priority = 10, $accepted_args = 1 ) {
	$GLOBALS['_test_filters'][ $tag ][ $priority ][] = array(
		'cb'   => $cb,
		'args' => $accepted_args,
	);
	return true;
}

function add_action( $tag, $cb, $priority = 10, $accepted_args = 1 ) {
	return add_filter( $tag, $cb, $priority, $accepted_args );
}

function apply_filters( $tag, $value, ...$extra ) {
	if ( empty( $GLOBALS['_test_filters'][ $tag ] ) ) {
		return $value;
	}
	ksort( $GLOBALS['_test_filters'][ $tag ] );
	$all_args = array_merge( array( $value ), $extra );
	foreach ( $GLOBALS['_test_filters'][ $tag ] as $callbacks ) {
		foreach ( $callbacks as $entry ) {
			$slice        = array_slice( $all_args, 0, max( 1, (int) $entry['args'] ) );
			$value        = call_user_func_array( $entry['cb'], $slice );
			$all_args[0] = $value;
		}
	}
	return $value;
}

function do_action( $tag, ...$args ) {
	if ( empty( $GLOBALS['_test_filters'][ $tag ] ) ) {
		return;
	}
	ksort( $GLOBALS['_test_filters'][ $tag ] );
	foreach ( $GLOBALS['_test_filters'][ $tag ] as $callbacks ) {
		foreach ( $callbacks as $entry ) {
			$slice = array_slice( $args, 0, (int) $entry['args'] );
			call_user_func_array( $entry['cb'], $slice );
		}
	}
}

function has_filter( $tag ) {
	return ! empty( $GLOBALS['_test_filters'][ $tag ] );
}

function remove_all_filters( $tag ) {
	unset( $GLOBALS['_test_filters'][ $tag ] );
	return true;
}

if ( ! class_exists( 'WP_Error' ) ) {
	class WP_Error {
		public $code;
		public $message;
		public $data;

		public function __construct( $code = '', $message = '', $data = '' ) {
			$this->code    = (string) $code;
			$this->message = (string) $message;
			$this->data    = $data;
		}

		public function get_error_code() {
			return $this->code;
		}

		public function get_error_message() {
			return $this->message;
		}
	}
}

if ( ! function_exists( 'is_wp_error' ) ) {
	function is_wp_error( $thing ) {
		return $thing instanceof WP_Error;
	}
}

function get_option( $key, $fallback = false ) {
	$pre = apply_filters( 'pre_option_' . $key, false, $key, $fallback );
	if ( false !== $pre ) {
		return $pre;
	}
	return array_key_exists( $key, $GLOBALS['_test_options'] ) ? $GLOBALS['_test_options'][ $key ] : $fallback;
}

function update_option( $key, $value, $autoload = null ) {
	unset( $autoload );
	$existed   = array_key_exists( $key, $GLOBALS['_test_options'] );
	$old_value = $existed ? $GLOBALS['_test_options'][ $key ] : false;
	$filtered  = apply_filters( 'pre_update_option_' . $key, $value, $old_value, $key );
	if ( $existed && $filtered === $old_value ) {
		return false;
	}
	$GLOBALS['_test_options'][ $key ] = $filtered;
	if ( $existed ) {
		do_action( 'update_option_' . $key, $old_value, $filtered, $key );
	} else {
		do_action( 'add_option_' . $key, $key, $filtered );
	}
	return true;
}

function add_option( $key, $value = '', $deprecated = '', $autoload = 'yes' ) {
	unset( $deprecated, $autoload );
	if ( array_key_exists( $key, $GLOBALS['_test_options'] ) ) {
		return false;
	}
	$GLOBALS['_test_options'][ $key ] = $value;
	do_action( 'add_option_' . $key, $key, $value );
	return true;
}

function delete_option( $key ) {
	unset( $GLOBALS['_test_options'][ $key ] );
	return true;
}

function get_site_option( $key, $fallback = false ) {
	return array_key_exists( $key, $GLOBALS['_test_site_options'] ) ? $GLOBALS['_test_site_options'][ $key ] : $fallback;
}

function update_site_option( $key, $value ) {
	$existed                                = array_key_exists( $key, $GLOBALS['_test_site_options'] );
	$old                                    = $existed ? $GLOBALS['_test_site_options'][ $key ] : false;
	$GLOBALS['_test_site_options'][ $key ] = $value;
	if ( $existed ) {
		do_action( 'update_site_option_' . $key, $key, $value, $old );
	} else {
		do_action( 'add_site_option_' . $key, $key, $value );
	}
	return true;
}

function delete_site_option( $key ) {
	unset( $GLOBALS['_test_site_options'][ $key ] );
	return true;
}

function is_multisite() {
	return (bool) $GLOBALS['_test_is_multisite'];
}

function is_network_admin() {
	return (bool) $GLOBALS['_test_is_net_admin'];
}

function is_admin() {
	return true;
}

function wp_doing_ajax() {
	return false;
}

function current_user_can() {
	return true;
}

function is_plugin_active( $plugin ) {
	return in_array( $plugin, $GLOBALS['_test_active_plugins'], true );
}

function is_plugin_active_for_network( $plugin ) {
	return in_array( 'net:' . $plugin, $GLOBALS['_test_active_plugins'], true );
}

function deactivate_plugins( $plugins, $silent = false, $network_wide = null ) {
	unset( $silent, $network_wide );
	foreach ( (array) $plugins as $p ) {
		$GLOBALS['_test_active_plugins'] = array_values(
			array_diff( $GLOBALS['_test_active_plugins'], array( $p, 'net:' . $p ) )
		);
	}
}

$GLOBALS['_test_activation_hooks']       = array();
$GLOBALS['_test_deactivation_hooks']     = array();
$GLOBALS['_test_cleared_crons']          = array();
$GLOBALS['_test_cleared_crons_by_blog']  = array();
$GLOBALS['_test_transients']             = array();
$GLOBALS['_test_site_transients']        = array();
$GLOBALS['_test_blog_id']                = 1;
$GLOBALS['_test_blog_stack']             = array();
$GLOBALS['_test_blogs']                  = array();
$GLOBALS['_test_sites']                  = array( 1 );

function register_activation_hook( $file, $cb ) {
	$GLOBALS['_test_activation_hooks'][ (string) $file ] = $cb;
}

function register_deactivation_hook( $file, $cb ) {
	$GLOBALS['_test_deactivation_hooks'][ (string) $file ] = $cb;
}

function wp_clear_scheduled_hook( $hook ) {
	$hook_name                                                = (string) $hook;
	$blog_id                                                  = (int) ( $GLOBALS['_test_blog_id'] ?? 1 );
	$GLOBALS['_test_cleared_crons'][]                         = $hook_name;
	$GLOBALS['_test_cleared_crons_by_blog'][ $blog_id ][]     = $hook_name;
	return 0;
}

function get_transient( $key ) {
	return array_key_exists( $key, $GLOBALS['_test_transients'] ) ? $GLOBALS['_test_transients'][ $key ] : false;
}

function set_transient( $key, $value, $expiration = 0 ) {
	unset( $expiration );
	$GLOBALS['_test_transients'][ $key ] = $value;
	return true;
}

function delete_transient( $key ) {
	unset( $GLOBALS['_test_transients'][ $key ] );
	return true;
}

function get_site_transient( $key ) {
	return array_key_exists( $key, $GLOBALS['_test_site_transients'] ) ? $GLOBALS['_test_site_transients'][ $key ] : false;
}

function set_site_transient( $key, $value, $expiration = 0 ) {
	unset( $expiration );
	$GLOBALS['_test_site_transients'][ $key ] = $value;
	return true;
}

function delete_site_transient( $key ) {
	unset( $GLOBALS['_test_site_transients'][ $key ] );
	return true;
}

function get_sites( $args = array() ) {
	unset( $args );
	return array_values( array_map( 'intval', (array) ( $GLOBALS['_test_sites'] ?? array( 1 ) ) ) );
}

function switch_to_blog( $new_blog_id ) {
	$cur                           = (int) ( $GLOBALS['_test_blog_id'] ?? 1 );
	$target                        = (int) $new_blog_id;
	$GLOBALS['_test_blogs'][ $cur ] = array(
		'options'    => $GLOBALS['_test_options'],
		'transients' => $GLOBALS['_test_transients'],
	);
	$GLOBALS['_test_blog_stack'][] = $cur;
	$GLOBALS['_test_blog_id']      = $target;
	if ( ! isset( $GLOBALS['_test_blogs'][ $target ] ) ) {
		$GLOBALS['_test_blogs'][ $target ] = array(
			'options'    => array(),
			'transients' => array(),
		);
	}
	$GLOBALS['_test_options']    = $GLOBALS['_test_blogs'][ $target ]['options'];
	$GLOBALS['_test_transients'] = $GLOBALS['_test_blogs'][ $target ]['transients'];
	return true;
}

function restore_current_blog() {
	$cur                           = (int) ( $GLOBALS['_test_blog_id'] ?? 1 );
	$GLOBALS['_test_blogs'][ $cur ] = array(
		'options'    => $GLOBALS['_test_options'],
		'transients' => $GLOBALS['_test_transients'],
	);
	if ( empty( $GLOBALS['_test_blog_stack'] ) ) {
		return false;
	}
	$prev                        = (int) array_pop( $GLOBALS['_test_blog_stack'] );
	$GLOBALS['_test_blog_id']    = $prev;
	$GLOBALS['_test_options']    = $GLOBALS['_test_blogs'][ $prev ]['options'] ?? array();
	$GLOBALS['_test_transients'] = $GLOBALS['_test_blogs'][ $prev ]['transients'] ?? array();
	return true;
}

function register_setting() {}
function load_plugin_textdomain() {}

function plugin_dir_path( $file ) {
	return rtrim( dirname( $file ), '/\\' ) . '/';
}
function plugin_dir_url( $file ) {
	unset( $file );
	return 'https://example.com/wp-content/plugins/wpicp/';
}
function plugin_basename( $file ) {
	return 'wpicp/' . basename( $file );
}
function trailingslashit( $s ) {
	return rtrim( (string) $s, '/\\' ) . '/';
}
function esc_html( $s ) {
	return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' );
}
function esc_attr( $s ) {
	return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' );
}
function esc_url( $s ) {
	return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' );
}
function esc_url_raw( $s ) {
	return trim( (string) $s );
}
function esc_textarea( $s ) {
	return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' );
}
function __( $s ) {
	return (string) $s;
}
function _x( $s ) {
	return (string) $s;
}
function esc_html__( $s ) {
	return esc_html( $s );
}
function esc_attr__( $s ) {
	return esc_attr( $s );
}
function absint( $v ) {
	return abs( (int) $v );
}
function sanitize_text_field( $s ) {
	return trim( strip_tags( (string) $s ) );
}
function sanitize_textarea_field( $s ) {
	return trim( strip_tags( (string) $s ) );
}
function sanitize_email( $s ) {
	return filter_var( trim( (string) $s ), FILTER_VALIDATE_EMAIL ) ? trim( (string) $s ) : '';
}
function sanitize_key( $s ) {
	return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $s ) );
}
function sanitize_html_class( $s ) {
	return preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) $s );
}
function wp_strip_all_tags( $s ) {
	return trim( strip_tags( (string) $s ) );
}
function wp_parse_args( $args, $defaults = array() ) {
	return array_merge( (array) $defaults, (array) $args );
}
function wp_parse_url( $url, $component = -1 ) {
	return parse_url( (string) $url, $component );
}
function wp_unslash( $s ) {
	return $s;
}
function wp_kses_post( $s ) {
	return (string) $s;
}
function wp_kses( $s ) {
	return (string) $s;
}
function wp_kses_allowed_html() {
	return array();
}
function wp_json_encode( $d ) {
	return json_encode( $d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
}
function wp_date( $f ) {
	return gmdate( $f );
}
function admin_url( $p = '' ) {
	return 'https://example.com/wp-admin/' . ltrim( (string) $p, '/' );
}
function network_admin_url( $p = '' ) {
	return 'https://example.com/wp-admin/network/' . ltrim( (string) $p, '/' );
}
function home_url( $p = '' ) {
	return 'https://example.com/' . ltrim( (string) $p, '/' );
}
function rest_url( $p = '' ) {
	return 'https://example.com/wp-json/' . ltrim( (string) $p, '/' );
}
function get_bloginfo( $show = '' ) {
	return 'name' === $show ? '文派示例站' : 'https://example.com';
}
function add_query_arg( $args, $url = '' ) {
	if ( ! is_array( $args ) || empty( $args ) ) {
		return (string) $url;
	}
	$sep = false === strpos( (string) $url, '?' ) ? '?' : '&';
	return (string) $url . $sep . http_build_query( $args );
}
function get_privacy_policy_url() {
	return 'https://example.com/policy/';
}
function wp_get_attachment_image( $id, $size = 'thumbnail', $icon = false, $attr = array() ) {
	unset( $size, $icon );
	$cls = isset( $attr['class'] ) ? ' class="' . esc_attr( $attr['class'] ) . '"' : '';
	return '<img src="https://example.com/uploads/img-' . (int) $id . '.png"' . $cls . ' alt="">';
}
function wp_get_attachment_image_url( $id ) {
	return 'https://example.com/uploads/img-' . (int) $id . '-full.png';
}
function get_permalink( $id ) {
	return 'https://example.com/?page_id=' . (int) $id;
}

function add_shortcode( $tag, $cb ) {
	$GLOBALS['_test_shortcodes'][ $tag ] = $cb;
}
function shortcode_atts( $pairs, $atts ) {
	$atts = (array) $atts;
	$out  = array();
	foreach ( $pairs as $name => $default ) {
		$out[ $name ] = array_key_exists( $name, $atts ) ? $atts[ $name ] : $default;
	}
	return $out;
}
function do_test_shortcode( $tag, $atts = array() ) {
	if ( ! isset( $GLOBALS['_test_shortcodes'][ $tag ] ) ) {
		return '';
	}
	return call_user_func( $GLOBALS['_test_shortcodes'][ $tag ], $atts );
}

$GLOBALS['_test_enqueued_styles']  = array();
$GLOBALS['_test_enqueued_scripts'] = array();
$GLOBALS['_test_registered_scripts'] = array();

function plugins_url( $path = '', $plugin = '' ) {
	unset( $plugin );
	return 'https://example.com/wp-content/plugins/wpicp/' . ltrim( (string) $path, '/' );
}
function wp_register_style( $handle, $src = '', $deps = array(), $ver = false ) {
	unset( $handle, $src, $deps, $ver );
	return true;
}
function wp_enqueue_style( $handle, $src = '', $deps = array(), $ver = false ) {
	unset( $src, $deps, $ver );
	$GLOBALS['_test_enqueued_styles'][] = (string) $handle;
}
function wp_register_script( $handle, $src = '', $deps = array(), $ver = false, $in_footer = false ) {
	unset( $src, $deps, $ver, $in_footer );
	$GLOBALS['_test_registered_scripts'][] = (string) $handle;
	return true;
}
function wp_enqueue_script( $handle, $src = '', $deps = array(), $ver = false, $in_footer = false ) {
	unset( $src, $deps, $ver, $in_footer );
	$GLOBALS['_test_enqueued_scripts'][] = (string) $handle;
}
function wp_localize_script( $handle, $object_name, $l10n ) {
	unset( $handle, $object_name, $l10n );
	return true;
}
function wp_create_nonce( $action = -1 ) {
	return 'nonce_' . sanitize_key( (string) $action );
}
function add_options_page( $page_title, $menu_title, $capability, $menu_slug, $cb = '' ) {
	unset( $page_title, $menu_title, $capability, $cb );
	return 'settings_page_' . sanitize_key( (string) $menu_slug );
}
function add_menu_page( $page_title, $menu_title, $capability, $menu_slug, $cb = '', $icon = '', $pos = null ) {
	unset( $page_title, $menu_title, $capability, $cb, $icon, $pos );
	return 'toplevel_page_' . sanitize_key( (string) $menu_slug );
}
function add_submenu_page( $parent_slug, $page_title, $menu_title, $capability, $menu_slug, $cb = '' ) {
	unset( $page_title, $menu_title, $capability, $cb );
	return sanitize_key( (string) $parent_slug ) . '_page_' . sanitize_key( (string) $menu_slug );
}
function esc_html_e( $s ) {
	echo esc_html( $s );
}
function esc_attr_e( $s ) {
	echo esc_attr( $s );
}
