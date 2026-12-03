<?php
/**
 * Minimal WordPress function stubs for offline WPICP 4.0 prototype rendering.
 *
 * @package WenPai\ICP
 */

if ( ! function_exists( 'esc_html' ) ) {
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
	function esc_html__( $s ) {
		return esc_html( $s );
	}
	function esc_attr__( $s ) {
		return esc_attr( $s );
	}
	function esc_html_e( $s ) {
		echo esc_html( $s );
	}
	function esc_attr_e( $s ) {
		echo esc_attr( $s );
	}
	function __( $s ) {
		return (string) $s;
	}
	function _x( $s ) {
		return (string) $s;
	}
	function esc_html_x( $s ) {
		return esc_html( $s );
	}
	function esc_attr_x( $s ) {
		return esc_attr( $s );
	}
	function absint( $v ) {
		return abs( (int) $v );
	}
	function trailingslashit( $s ) {
		return rtrim( (string) $s, '/\\' ) . '/';
	}
	function wp_parse_args( $args, $defaults = array() ) {
		if ( is_array( $args ) ) {
			$r = $args;
		} elseif ( is_object( $args ) ) {
			$r = get_object_vars( $args );
		} else {
			parse_str( (string) $args, $r );
		}
		return array_merge( (array) $defaults, $r );
	}
	function wp_parse_url( $url, $component = -1 ) {
		return parse_url( (string) $url, $component );
	}
	function wp_strip_all_tags( $s ) {
		return trim( strip_tags( (string) $s ) );
	}
	function sanitize_html_class( $s ) {
		return preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) $s );
	}
	function sanitize_text_field( $s ) {
		return trim( strip_tags( (string) $s ) );
	}
	function sanitize_textarea_field( $s ) {
		return trim( strip_tags( (string) $s ) );
	}
	function sanitize_email( $s ) {
		return trim( (string) $s );
	}
	function sanitize_key( $s ) {
		return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $s ) );
	}
	function wp_kses( $s ) {
		return (string) $s;
	}
	function wp_kses_post( $s ) {
		return (string) $s;
	}
	function wp_kses_allowed_html() {
		return array();
	}
	function get_bloginfo( $show = '' ) {
		return 'name' === $show ? '文派示例站' : 'https://example.com';
	}
	function home_url( $p = '' ) {
		return 'https://example.com' . $p;
	}
	function current_time( $type = 'mysql' ) {
		unset( $type );
		return gmdate( 'Y-m-d H:i:s' );
	}
	function wp_date( $fmt, $timestamp = null ) {
		return gmdate( $fmt, null === $timestamp ? time() : (int) $timestamp );
	}
	function wp_nonce_url( $url, $action = -1 ) {
		unset( $action );
		return (string) $url;
	}
	function rest_url( $path = '' ) {
		return 'https://example.com/wp-json/' . ltrim( (string) $path, '/' );
	}
	function wp_unslash( $s ) {
		return $s;
	}
	function is_admin() {
		return true;
	}
	function is_multisite() {
		return false;
	}
	function is_network_admin() {
		return false;
	}
	function wp_doing_ajax() {
		return false;
	}
	function current_user_can() {
		return true;
	}
	function add_action() {}
	function add_filter() {}
	function apply_filters( $tag, $val ) {
		unset( $tag );
		return $val;
	}
	function register_setting() {}
	function get_option( $k, $default = false ) {
		return array_key_exists( $k, $GLOBALS['_wp_options'] ) ? $GLOBALS['_wp_options'][ $k ] : $default;
	}
	function update_option( $k, $v ) {
		$GLOBALS['_wp_options'][ $k ] = $v;
		return true;
	}
	function delete_option( $k ) {
		unset( $GLOBALS['_wp_options'][ $k ] );
		return true;
	}
	function get_site_option( $k, $default = false ) {
		return get_option( $k, $default );
	}
	function get_privacy_policy_url() {
		return isset( $GLOBALS['_wp_options']['_privacy_url'] ) ? (string) $GLOBALS['_wp_options']['_privacy_url'] : '';
	}
	function get_settings_errors() {
		return array();
	}
	function settings_fields( $group ) {
		echo '<input type="hidden" name="option_page" value="' . esc_attr( $group ) . '">';
	}
	function wp_nonce_field( $a = -1, $n = '_wpnonce', $r = true, $e = true ) {
		unset( $a, $r );
		$h = '<input type="hidden" name="' . esc_attr( $n ) . '" value="demo">';
		if ( $e ) {
			echo $h;
		}
		return $h;
	}
	function wp_referer_field( $echo = true ) {
		$h = '<input type="hidden" name="_wp_http_referer" value="demo">';
		if ( $echo ) {
			echo $h;
		}
		return $h;
	}
	function wp_create_nonce() {
		return 'demo';
	}
	function admin_url( $p = '' ) {
		return '#' . ltrim( (string) $p, '/' );
	}
	function add_query_arg( $args, $url = '' ) {
		if ( ! is_array( $args ) ) {
			return (string) $url;
		}
		$sep = false === strpos( (string) $url, '?' ) ? '?' : '&';
		return (string) $url . $sep . http_build_query( $args );
	}
	function remove_query_arg( $key, $url = '' ) {
		unset( $key );
		return (string) $url;
	}
	function selected( $a, $b, $e = true ) {
		$r = (string) $a === (string) $b ? ' selected="selected"' : '';
		if ( $e ) {
			echo $r;
		}
		return $r;
	}
	function checked( $a, $b = true, $e = true ) {
		$r = (bool) $a === (bool) $b ? ' checked="checked"' : '';
		if ( $e ) {
			echo $r;
		}
		return $r;
	}
	function disabled( $a, $b = true, $e = true ) {
		$r = (bool) $a === (bool) $b ? ' disabled="disabled"' : '';
		if ( $e ) {
			echo $r;
		}
		return $r;
	}
	function wp_json_encode( $d ) {
		return json_encode( $d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
	}
}
