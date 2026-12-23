<?php
/**
 * Wave-7 S2 unlock gates (wp-china-yes & wpmind) and KPI empty state unit tests for WPICP.
 *
 * @package WPICP
 */

declare( strict_types=1 );

// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped

define( 'ABSPATH', __DIR__ . '/' );
define( 'WPICP_VERSION', '2.1.0' );
define( 'WPICP_DIR', dirname( __DIR__ ) . '/' );
define( 'WPICP_FILE', dirname( __DIR__ ) . '/wpicp.php' );

$GLOBALS['wpicp_w7_options'] = array();
$GLOBALS['wpicp_w7_filters'] = array();

if ( ! function_exists( '__' ) ) {
	function __( $text, $domain = 'default' ) {
		unset( $domain );
		return (string) $text;
	}
}
if ( ! function_exists( 'esc_html' ) ) {
	function esc_html( $text ) {
		return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
	}
}
if ( ! function_exists( 'esc_attr' ) ) {
	function esc_attr( $text ) {
		return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
	}
}
if ( ! function_exists( 'esc_url' ) ) {
	function esc_url( $url ) {
		return htmlspecialchars( (string) $url, ENT_QUOTES, 'UTF-8' );
	}
}
if ( ! function_exists( 'esc_html__' ) ) {
	function esc_html__( $text, $domain = 'default' ) {
		return esc_html( __( $text, $domain ) );
	}
}
if ( ! function_exists( 'sanitize_key' ) ) {
	function sanitize_key( $key ) {
		return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) );
	}
}
if ( ! function_exists( 'sanitize_html_class' ) ) {
	function sanitize_html_class( $class, $fallback = '' ) {
		$s = preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) $class );
		return '' !== $s ? $s : (string) $fallback;
	}
}
if ( ! function_exists( 'sanitize_text_field' ) ) {
	function sanitize_text_field( $text ) {
		return trim( strip_tags( (string) $text ) );
	}
}
if ( ! function_exists( 'wp_kses_post' ) ) {
	function wp_kses_post( $data ) {
		return (string) $data;
	}
}
if ( ! function_exists( 'wp_parse_url' ) ) {
	function wp_parse_url( $url, $component = -1 ) {
		return parse_url( (string) $url, $component );
	}
}
if ( ! function_exists( 'wp_parse_args' ) ) {
	function wp_parse_args( $args, $defaults = array() ) {
		return array_merge( (array) $defaults, is_array( $args ) ? $args : array() );
	}
}
if ( ! function_exists( 'get_option' ) ) {
	function get_option( $name, $default = false ) {
		return array_key_exists( $name, $GLOBALS['wpicp_w7_options'] ) ? $GLOBALS['wpicp_w7_options'][ $name ] : $default;
	}
}
if ( ! function_exists( 'update_option' ) ) {
	function update_option( $name, $value ) {
		$GLOBALS['wpicp_w7_options'][ $name ] = $value;
		return true;
	}
}
if ( ! function_exists( 'apply_filters' ) ) {
	function apply_filters( $tag, $value ) {
		$args = array_slice( func_get_args(), 1 );
		if ( isset( $GLOBALS['wpicp_w7_filters'][ $tag ] ) ) {
			foreach ( $GLOBALS['wpicp_w7_filters'][ $tag ] as $cb ) {
				$args[0] = call_user_func_array( $cb, $args );
			}
		}
		return $args[0];
	}
}
if ( ! function_exists( 'add_filter' ) ) {
	function add_filter( $tag, $cb ) {
		$GLOBALS['wpicp_w7_filters'][ $tag ][] = $cb;
	}
}
if ( ! function_exists( 'add_action' ) ) {
	function add_action() {}
}
if ( ! function_exists( 'admin_url' ) ) {
	function admin_url( $path = '' ) {
		return 'https://example.test/wp-admin/' . ltrim( (string) $path, '/' );
	}
}
if ( ! function_exists( 'wp_json_encode' ) ) {
	function wp_json_encode( $data ) {
		return json_encode( $data );
	}
}
if ( ! function_exists( 'checked' ) ) {
	function checked( $checked, $current = true, $display = true ) {
		$out = ( (string) $checked === (string) $current ) ? ' checked="checked"' : '';
		if ( $display ) {
			echo $out;
		}
		return $out;
	}
}
if ( ! function_exists( 'disabled' ) ) {
	function disabled( $disabled, $current = true, $display = true ) {
		$out = ( (string) $disabled === (string) $current ) ? ' disabled="disabled"' : '';
		if ( $display ) {
			echo $out;
		}
		return $out;
	}
}
if ( ! function_exists( 'selected' ) ) {
	function selected( $selected, $current = true, $display = true ) {
		$out = ( (string) $selected === (string) $current ) ? ' selected="selected"' : '';
		if ( $display ) {
			echo $out;
		}
		return $out;
	}
}
if ( ! function_exists( 'add_settings_error' ) ) {
	function add_settings_error() {}
}
if ( ! function_exists( 'get_post_types' ) ) {
	function get_post_types( $args = array(), $output = 'objects' ) {
		unset( $args, $output );
		return array(
			'post' => (object) array( 'name' => 'post', 'label' => '文章' ),
			'page' => (object) array( 'name' => 'page', 'label' => '页面' ),
		);
	}
}
if ( ! function_exists( 'is_multisite' ) ) {
	function is_multisite() {
		return false;
	}
}

spl_autoload_register(
	static function ( $class ) {
		$prefix = 'WenPai\\ICP\\';
		if ( 0 !== strpos( $class, $prefix ) ) {
			return;
		}
		$rel  = str_replace( '\\', '/', substr( $class, strlen( $prefix ) ) );
		$file = WPICP_DIR . 'src/' . $rel . '.php';
		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
);

require_once WPICP_DIR . 'lib/wenpai-admin-ui/php/class-wenpai-admin-icons.php';
require_once WPICP_DIR . 'lib/wenpai-admin-ui/php/class-wenpai-admin-ui.php';
require_once WPICP_DIR . 'lib/wenpai-admin-ui/php/class-wenpai-admin-settings.php';

$passed = 0;
$failed = 0;
$assert = static function ( $cond, $msg ) use ( &$passed, &$failed ) {
	if ( $cond ) {
		++$passed;
	} else {
		++$failed;
		fwrite( STDERR, "FAIL: {$msg}\n" );
	}
};

$fw = \WenPai\ICP\Options\SettingsStore::register_framework();
$assert( $fw instanceof Wenpai_Admin_Settings, 'WPICP settings framework boots' );

// 1. Locked states render disabled controls + native locked unlock gate.
$GLOBALS['wpicp_w7_filters']['wenpai_is_wp_china_yes_active'] = array( static fn() => false );
$GLOBALS['wpicp_w7_filters']['wenpai_is_wpmind_active']       = array( static fn() => false );

$wpcy_html   = $fw->field_html( 'wpcy_suite_compliance_sync' );
$wpmind_html = $fw->field_html( 'adlaw_wpmind_review' );
$assert( false !== strpos( $wpcy_html, 'data-wenpai-unlock-gate="wp-china-yes"' ), 'wpcy_suite_compliance_sync renders wp-china-yes unlock gate' );
$assert( false !== strpos( $wpcy_html, 'data-wenpai-unlock-state="locked"' ), 'wpcy_suite_compliance_sync gate state is locked' );
$assert( false !== strpos( $wpcy_html, 'disabled' ), 'wpcy_suite_compliance_sync toggle disabled when wp-china-yes inactive' );
$assert( false !== strpos( $wpmind_html, 'data-wenpai-unlock-gate="wpmind"' ), 'adlaw_wpmind_review renders wpmind unlock gate' );
$assert( false !== strpos( $wpmind_html, 'data-wenpai-unlock-state="locked"' ), 'adlaw_wpmind_review gate state is locked' );
$assert( false !== strpos( $wpmind_html, 'disabled' ), 'adlaw_wpmind_review toggle disabled when wpmind inactive' );

// 2. Server-side sanitize() rejects forged POST mutations for locked fields.
$GLOBALS['wpicp_w7_options'][ \WenPai\ICP\Options\SettingsStore::OPTION_SITE ] = array_merge(
	\WenPai\ICP\Options\SettingsStore::defaults(),
	array(
		'wpcy_suite_compliance_sync' => false,
		'adlaw_wpmind_review'        => false,
	)
);
$forged = $fw->sanitize(
	array(
		'wpcy_suite_compliance_sync' => '1',
		'adlaw_wpmind_review'        => '1',
	)
);
$assert( false === (bool) $forged['wpcy_suite_compliance_sync'], 'server-side sanitize rejects forged wpcy_suite_compliance_sync when locked' );
$assert( false === (bool) $forged['adlaw_wpmind_review'], 'server-side sanitize rejects forged adlaw_wpmind_review when locked' );

// 3. Unlocked states allow saving & render unlocked badge.
$GLOBALS['wpicp_w7_filters']['wenpai_is_wp_china_yes_active'] = array( static fn() => true );
$GLOBALS['wpicp_w7_filters']['wenpai_is_wpmind_active']       = array( static fn() => true );
$saved = $fw->sanitize(
	array(
		'ad_law_enabled'             => '1',
		'wpcy_suite_compliance_sync' => '1',
		'adlaw_wpmind_review'        => '1',
	)
);
$assert( true === (bool) $saved['wpcy_suite_compliance_sync'], 'server-side sanitize accepts wpcy_suite_compliance_sync when unlocked' );
$assert( true === (bool) $saved['adlaw_wpmind_review'], 'server-side sanitize accepts adlaw_wpmind_review when unlocked' );

$unlocked = Wenpai_Admin_UI::unlock_gate_html( array( 'requires_plugin' => 'wpmind' ) );
$assert( false !== strpos( $unlocked, 'data-wenpai-unlock-state="unlocked"' ) && false !== strpos( $unlocked, '已联动' ), 'unlock_gate switches to unlocked + 已联动 when active' );

// 4. White-label hides official wpcy.com / wenpai.org links.
$GLOBALS['wpicp_w7_filters']['wenpai_is_wp_china_yes_active'] = array( static fn() => false );
$wl = Wenpai_Admin_UI::unlock_gate_html( array( 'requires_plugin' => 'wp-china-yes', 'whitelabel' => true ) );
$assert( false === strpos( $wl, 'wpcy.com' ) && false === strpos( $wl, 'wenpai.org' ), 'white-label hides official links on wp-china-yes gate' );

// 5. Overview & audit KPI templates use empty => true + empty_text for unset states.
$ov_src     = (string) file_get_contents( WPICP_DIR . 'templates/admin/parts/overview-stats.php' );
$access_src = (string) file_get_contents( WPICP_DIR . 'templates/admin/parts/audit-access.php' );
$adlaw_src  = (string) file_get_contents( WPICP_DIR . 'templates/admin/parts/audit-adlaw.php' );
$assert( false !== strpos( $ov_src, "'empty'      => true" ), 'overview-stats uses empty => true for unset states' );
$assert( false !== strpos( $access_src, "'empty'      => true" ), 'audit-access uses empty => true for unset states' );
$assert( false !== strpos( $adlaw_src, "'empty'      => true" ), 'audit-adlaw uses empty => true for unset states' );

$stat_html = Wenpai_Admin_UI::statbar_html(
	array(
		'items' => array(
			array( 'label' => '广告法风险', 'empty' => true, 'empty_text' => '未执行' ),
		),
	)
);
$assert( false !== strpos( $stat_html, 'is-empty' ) && false !== strpos( $stat_html, '—' ) && false !== strpos( $stat_html, '未执行' ), 'statbar renders muted em-dash + empty_text subline' );

echo "PASS wpicp wave7-s2-unlock-gates: {$passed} passed, {$failed} failed\n";
exit( $failed > 0 ? 1 : 0 );
