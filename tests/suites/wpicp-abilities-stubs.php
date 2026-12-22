<?php
/**
 * Controllable WordPress 6.9+ Core Abilities & option stubs for `tests/unit-wpicp-abilities.php`.
 *
 * @package WenPai\ICP\Tests
 */

declare(strict_types=1);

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
			$slice       = array_slice( $all_args, 0, max( 1, (int) $entry['args'] ) );
			$value       = call_user_func_array( $entry['cb'], $slice );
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

class WP_Error {
	public string $code;
	public string $message;
	public $data;

	public function __construct( $code = '', $message = '', $data = '' ) {
		$this->code    = (string) $code;
		$this->message = (string) $message;
		$this->data    = $data;
	}

	public function get_error_code(): string {
		return $this->code;
	}

	public function get_error_message(): string {
		return $this->message;
	}

	public function get_error_data() {
		return $this->data;
	}
}

function is_wp_error( $thing ): bool {
	return $thing instanceof WP_Error;
}

function get_option( $key, $fallback = false ) {
	return array_key_exists( $key, $GLOBALS['_test_options'] ) ? $GLOBALS['_test_options'][ $key ] : $fallback;
}

function update_option( $key, $value, $autoload = null ) {
	unset( $autoload );
	++$GLOBALS['_test_option_write_count'];
	$existed                         = array_key_exists( $key, $GLOBALS['_test_options'] );
	$old_value                       = $existed ? $GLOBALS['_test_options'][ $key ] : false;
	$GLOBALS['_test_options'][ $key ] = $value;
	if ( $existed ) {
		do_action( 'update_option_' . $key, $old_value, $value, $key );
	} else {
		do_action( 'add_option_' . $key, $key, $value );
	}
	return true;
}

function add_option( $key, $value = '' ) {
	if ( array_key_exists( $key, $GLOBALS['_test_options'] ) ) {
		return false;
	}
	return update_option( $key, $value );
}

function delete_option( $key ) {
	unset( $GLOBALS['_test_options'][ $key ] );
	return true;
}

function get_site_option( $key, $fallback = false ) {
	return array_key_exists( $key, $GLOBALS['_test_site_options'] ) ? $GLOBALS['_test_site_options'][ $key ] : $fallback;
}

function update_site_option( $key, $value ) {
	++$GLOBALS['_test_option_write_count'];
	$existed                              = array_key_exists( $key, $GLOBALS['_test_site_options'] );
	$old                                  = $existed ? $GLOBALS['_test_site_options'][ $key ] : false;
	$GLOBALS['_test_site_options'][ $key ] = $value;
	if ( $existed ) {
		do_action( 'update_site_option_' . $key, $key, $value, $old );
	} else {
		do_action( 'add_site_option_' . $key, $key, $value );
	}
	return true;
}

function is_multisite(): bool {
	return ! empty( $GLOBALS['_test_is_multisite'] );
}

function is_network_admin(): bool {
	return ! empty( $GLOBALS['_test_is_net_admin'] );
}

function get_current_blog_id(): int {
	return isset( $GLOBALS['_test_blog_id'] ) ? (int) $GLOBALS['_test_blog_id'] : 1;
}

function is_admin(): bool {
	return true;
}

function wp_doing_ajax(): bool {
	return false;
}

function current_user_can( string $cap, ...$extra ): bool {
	if ( 'edit_post' === $cap && isset( $extra[0] ) ) {
		$key = 'edit_post:' . (int) $extra[0];
		if ( array_key_exists( $key, $GLOBALS['_test_caps'] ) ) {
			return (bool) $GLOBALS['_test_caps'][ $key ];
		}
	}
	return ! empty( $GLOBALS['_test_caps'][ $cap ] );
}

function get_post( $post_id ) {
	$id = (int) $post_id;
	return $GLOBALS['_test_posts'][ $id ] ?? null;
}

function wp_has_ability_category( string $slug ): bool {
	return isset( $GLOBALS['_test_ability_categories'][ $slug ] );
}

function wp_register_ability_category( string $slug, array $args ): array {
	$GLOBALS['_test_ability_categories'][ $slug ] = $args;
	return $args;
}

function wp_has_ability( string $name ): bool {
	return isset( $GLOBALS['_test_abilities'][ $name ] );
}

function wp_register_ability( string $name, array $args ): array {
	$GLOBALS['_test_abilities'][ $name ] = $args;
	return $args;
}

function wp_get_abilities(): array {
	return $GLOBALS['_test_abilities'];
}

function wp_safe_remote_get( string $url, array $args = array() ): array {
	unset( $url, $args );
	++$GLOBALS['_test_http_call_count'];
	return array( 'response' => array( 'code' => 200 ), 'body' => '' );
}

function wp_remote_get( string $url, array $args = array() ): array {
	return wp_safe_remote_get( $url, $args );
}

function is_plugin_active( string $plugin ): bool {
	return in_array( $plugin, $GLOBALS['_test_active_plugins'], true );
}
function register_activation_hook() {}
function register_deactivation_hook() {}
function wp_clear_scheduled_hook() {}
function register_setting() {}
function load_plugin_textdomain() {}
function add_shortcode( $tag, $cb ) {
	$GLOBALS['_test_shortcodes'][ $tag ] = $cb;
}
function plugin_dir_path( $file ): string {
	return rtrim( dirname( (string) $file ), '/\\' ) . '/';
}
function plugin_dir_url(): string {
	return 'https://example.com/wp-content/plugins/wpicp/';
}
function plugin_basename( $file ): string {
	return 'wpicp/' . basename( (string) $file );
}
function trailingslashit( $s ): string {
	return rtrim( (string) $s, '/\\' ) . '/';
}
function esc_html( $s ): string {
	return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' );
}
function esc_attr( $s ): string {
	return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' );
}
function esc_url( $s ): string {
	return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' );
}
function esc_url_raw( $s ): string {
	return trim( (string) $s );
}
function __( $s ): string {
	return (string) $s;
}
function esc_html__( $s ): string {
	return esc_html( $s );
}
function absint( $v ): int {
	return abs( (int) $v );
}
function sanitize_text_field( $s ): string {
	return trim( strip_tags( (string) $s ) );
}
function sanitize_textarea_field( $s ): string {
	return trim( strip_tags( (string) $s ) );
}
function sanitize_email( $s ): string {
	return filter_var( trim( (string) $s ), FILTER_VALIDATE_EMAIL ) ? trim( (string) $s ) : '';
}
function sanitize_key( $s ): string {
	return (string) preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $s ) );
}
function sanitize_html_class( $s ): string {
	return (string) preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) $s );
}
function wp_strip_all_tags( $s ): string {
	return trim( strip_tags( (string) $s ) );
}
function wp_parse_args( $args, $defaults = array() ): array {
	return array_merge( (array) $defaults, (array) $args );
}
function wp_parse_url( $url, $component = -1 ) {
	return -1 === $component ? parse_url( (string) $url ) : parse_url( (string) $url, $component );
}
function admin_url( $p = '' ): string {
	return 'https://example.com/wp-admin/' . ltrim( (string) $p, '/' );
}
function network_admin_url( $p = '' ): string {
	return 'https://example.com/wp-admin/network/' . ltrim( (string) $p, '/' );
}
function get_privacy_policy_url(): string {
	return 'https://example.com/policy/';
}
function add_query_arg( $args, $url = '' ): string {
	if ( ! is_array( $args ) || empty( $args ) ) {
		return (string) $url;
	}
	$sep = false === strpos( (string) $url, '?' ) ? '?' : '&';
	return (string) $url . $sep . http_build_query( $args );
}
