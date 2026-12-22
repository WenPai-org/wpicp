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
		public function get_error_data() {
			return $this->data;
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

function current_user_can( $cap = 'manage_options' ) {
	if ( 'manage_network_options' === $cap ) {
		return ! empty( $GLOBALS['_test_is_super_admin'] );
	}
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

function register_activation_hook() {}
function register_deactivation_hook() {}
function wp_clear_scheduled_hook( $hook = '' ) {
	unset( $GLOBALS['_test_crons'][ (string) $hook ] );
	return 1;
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
$GLOBALS['_test_options']        = array();
$GLOBALS['_test_site_options']   = array();
$GLOBALS['_test_blogs']          = array( 1 => array(), 2 => array() );
$GLOBALS['_test_blog_id']        = 1;
$GLOBALS['_test_filters']        = array();
$GLOBALS['_test_shortcodes']     = array();
$GLOBALS['_test_active_plugins'] = array();
$GLOBALS['_test_is_multisite']   = false;
$GLOBALS['_test_is_net_admin']   = false;
$GLOBALS['_test_is_super_admin'] = true;
$GLOBALS['_test_env_type']       = 'local';
$GLOBALS['_test_http_posts']     = array();
$GLOBALS['_test_crons']          = array();

function is_super_admin( $user_id = false ): bool { unset( $user_id ); return ! empty( $GLOBALS['_test_is_super_admin'] ); }
function wp_get_environment_type(): string { return (string) $GLOBALS['_test_env_type']; }
function get_current_blog_id(): int { return (int) $GLOBALS['_test_blog_id']; }
function get_site( $blog_id ) { $id = (int) $blog_id; return isset( $GLOBALS['_test_blogs'][ $id ] ) ? (object) array( 'blog_id' => $id ) : null; }
function get_sites( array $args = array() ): array { unset( $args ); return array_keys( $GLOBALS['_test_blogs'] ); }
function switch_to_blog( int $new_blog_id ): bool {
	$cur = (int) $GLOBALS['_test_blog_id'];
	$GLOBALS['_test_blogs'][ $cur ] = $GLOBALS['_test_options'];
	$GLOBALS['_test_blog_id_prev'][] = $cur;
	$GLOBALS['_test_blog_id'] = $new_blog_id;
	$GLOBALS['_test_options'] = $GLOBALS['_test_blogs'][ $new_blog_id ] ?? array();
	return true;
}
function restore_current_blog(): bool {
	$cur = (int) $GLOBALS['_test_blog_id'];
	$GLOBALS['_test_blogs'][ $cur ] = $GLOBALS['_test_options'];
	$prev = ! empty( $GLOBALS['_test_blog_id_prev'] ) ? (int) array_pop( $GLOBALS['_test_blog_id_prev'] ) : 1;
	$GLOBALS['_test_blog_id'] = $prev;
	$GLOBALS['_test_options'] = $GLOBALS['_test_blogs'][ $prev ] ?? array();
	return true;
}
function delete_blog_option( int $blog_id, string $key ): bool {
	if ( (int) $GLOBALS['_test_blog_id'] === $blog_id ) { unset( $GLOBALS['_test_options'][ $key ] ); }
	unset( $GLOBALS['_test_blogs'][ $blog_id ][ $key ] );
	return true;
}
function wp_next_scheduled( string $hook ) { return $GLOBALS['_test_crons'][ $hook ] ?? false; }
function wp_schedule_event( int $ts, string $rec, string $hook ): bool { unset( $rec ); $GLOBALS['_test_crons'][ $hook ] = $ts; return true; }
function wp_unschedule_event( int $ts, string $hook ): bool { unset( $ts ); unset( $GLOBALS['_test_crons'][ $hook ] ); return true; }
function get_locale(): string { return 'zh_CN'; }
function remove_query_arg( $keys, string $url = '' ): string { unset( $keys ); return $url; }
function selected( $s, $cur = true, $disp = true ): string { $o = ( (string) $s === (string) $cur ) ? ' selected="selected"' : ''; if ( $disp ) { echo $o; } return $o; }
function checked( $c, $cur = true, $disp = true ): string { $o = ( (string) $c === (string) $cur ) ? ' checked="checked"' : ''; if ( $disp ) { echo $o; } return $o; }
function disabled( $d, $cur = true, $disp = true ): string { $o = ( (string) $d === (string) $cur ) ? ' disabled="disabled"' : ''; if ( $disp ) { echo $o; } return $o; }
function remove_filter( string $tag, $cb, int $prio = 10 ): bool {
	if ( empty( $GLOBALS['_test_filters'][ $tag ][ $prio ] ) ) { return false; }
	foreach ( $GLOBALS['_test_filters'][ $tag ][ $prio ] as $idx => $entry ) {
		if ( $entry['cb'] === $cb ) { unset( $GLOBALS['_test_filters'][ $tag ][ $prio ][ $idx ] ); }
	}
	return true;
}
function remove_action( string $tag, $cb, int $prio = 10 ): bool { return remove_filter( $tag, $cb, $prio ); }
if ( ! function_exists( 'wp_remote_retrieve_response_code' ) ) { function wp_remote_retrieve_response_code( array $r ): int { return (int) ( $r['response']['code'] ?? 0 ); } }
if ( ! function_exists( 'wp_remote_retrieve_body' ) ) { function wp_remote_retrieve_body( array $r ): string { return (string) ( $r['body'] ?? '' ); } }
if ( ! function_exists( 'wp_remote_retrieve_header' ) ) { function wp_remote_retrieve_header( array $r, string $h ): string { return (string) ( $r['headers'][ strtolower( $h ) ] ?? '' ); } }
function wp_safe_remote_request( string $url, array $args = array() ): array {
	$pre = apply_filters( 'pre_http_request', array( 'response' => array( 'code' => 202 ), 'headers' => array(), 'body' => '{"ok":true}' ), $args, $url );
	$GLOBALS['_test_http_posts'][] = array( 'url' => $url, 'args' => $args );
	return is_array( $pre ) ? $pre : array( 'response' => array( 'code' => 202 ), 'headers' => array(), 'body' => '{"ok":true}' );
}
function wp_remote_request( string $url, array $args = array() ): array { return wp_safe_remote_request( $url, $args ); }
if ( ! class_exists( 'WP_CLI' ) ) {
	class WP_CLI {
		public static $last_line = '';
		public static $last_success = '';
		public static $last_error = '';
		public static function line( string $m ): void { self::$last_line = $m; }
		public static function success( string $m ): void { self::$last_success = $m; }
		public static function error( string $m ): void { self::$last_error = $m; }
		public static function add_command( string $n, $c ): bool { $GLOBALS['_test_cli_cmds'][ $n ] = $c; return true; }
	}
}
define( 'WP_CLI', true );
