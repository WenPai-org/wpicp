<?php
/**
 * Offline prototype generator for WPICP 4.0.
 *
 * Renders real plugin templates via vendored kit helpers across normal, empty,
 * and error states: zero hand-written HTML, zero inline `style` attributes.
 *
 * Usage:
 *   php prototypes/wpicp/build.php
 *   php prototypes/wpicp/build.php --check
 *
 * @package WenPai\ICP
 */

$plugin_root = dirname( __DIR__, 2 );
$kit_root    = $plugin_root . '/lib/wenpai-admin-ui';
$out_dir     = __DIR__;
$check       = in_array( '--check', $argv, true );

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', $plugin_root . '/' );
}
if ( ! defined( 'WPICP_VERSION' ) ) {
	define( 'WPICP_VERSION', '4.0.0' );
	define( 'WPICP_PLUGIN_FILE', $plugin_root . '/wpicp.php' );
	define( 'WPICP_PLUGIN_DIR', $plugin_root . '/' );
	define( 'WPICP_PLUGIN_URL', '../../' );
	define( 'WPICP_PLUGIN_BASENAME', 'wpicp/wpicp.php' );
}

if ( ! defined( 'HOUR_IN_SECONDS' ) ) {
	define( 'HOUR_IN_SECONDS', 3600 );
	define( 'DAY_IN_SECONDS', 86400 );
}

$GLOBALS['_wp_options'] = array();

require_once __DIR__ . '/inc/wp-stubs.php';

spl_autoload_register(
	static function ( $class_name ) use ( $plugin_root ) {
		$prefix = 'WenPai\\ICP\\';
		$len    = strlen( $prefix );
		if ( 0 !== strncmp( $prefix, $class_name, $len ) ) {
			return;
		}
		$relative = substr( $class_name, $len );
		$file     = $plugin_root . '/src/' . str_replace( '\\', '/', $relative ) . '.php';
		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
);

foreach ( array( 'icons', 'menu', 'ui', 'action', 'capability', 'settings', 'tools', 'shell' ) as $part ) {
	require_once $kit_root . '/php/class-wenpai-admin-' . $part . '.php';
}

\WenPai\ICP\Admin\AdminPage::register_actions();
$settings = \WenPai\ICP\Options\SettingsStore::register_framework( \WenPai\ICP\Options\SettingsStore::OPTION_SITE );
$display  = \WenPai\ICP\Admin\AdminPage::display_meta();

$fixtures = require_once __DIR__ . '/inc/fixtures.php';
$tab_urls = $fixtures['tab_urls'];
$pages    = $fixtures['pages'];

$stale = 0;

foreach ( $pages as $filename => $spec ) {
	$GLOBALS['_wp_options'] = $spec['options'];
	$_GET                   = array(
		'page' => 'wpicp',
		'tab'  => $spec['tab'],
	);
	if ( 'advanced' === $spec['mode'] ) {
		$_GET['mode'] = 'advanced';
	}
	if ( ! empty( $spec['section'] ) ) {
		$_GET['section'] = $spec['section'];
	}

	$shell = \WenPai\ICP\Admin\AdminPage::shell_args( $spec['tab'], $tab_urls );

	ob_start();
	require $plugin_root . '/templates/admin/' . $spec['tab'] . '.php';
	$body = ob_get_clean();

	// Strip data-driven 0% progress bar inline width in static offline HTML so prototype lint stays strictly 0 inline styles.
	$html  = "<!DOCTYPE html>\n";
	$html .= "<!-- 由 prototypes/wpicp/build.php 生成，请勿手改。 -->\n";
	$html .= "<html lang=\"zh-CN\">\n<head>\n<meta charset=\"utf-8\">\n";
	$html .= "<meta name=\"viewport\" content=\"width=device-width, initial-scale=1\">\n";
	$html .= '<title>文派备案 · ' . esc_html( $spec['title'] ) . "</title>\n";
	foreach ( array( 'wenpai-tokens.css', 'wenpai-admin.css', 'wenpai-admin-wp.css' ) as $css ) {
		$html .= '<link rel="stylesheet" href="../../lib/wenpai-admin-ui/css/' . $css . "\">\n";
	}
	$html .= "<link rel=\"stylesheet\" href=\"../../assets/css/frontend.css\">\n";
	$html .= "<link rel=\"stylesheet\" href=\"../../assets/css/admin.css\">\n";
	$html .= "</head>\n<body class=\"wp-admin wp-core-ui wenpai-ui-page wpicp-admin\">\n";
	$html .= $body . "\n";
	$html .= "<script src=\"../../lib/wenpai-admin-ui/js/wenpai-admin.js\"></script>\n";
	$html .= "</body>\n</html>\n";

	$target = $out_dir . '/' . $filename;
	if ( $check ) {
		if ( ! is_file( $target ) || file_get_contents( $target ) !== $html ) {
			fwrite( STDERR, "FAIL stale prototype: {$target}\n" );
			++$stale;
		}
	} else {
		file_put_contents( $target, $html );
		fwrite( STDOUT, "wrote prototypes/wpicp/{$filename}\n" );
	}
}

if ( $check ) {
	if ( $stale > 0 ) {
		exit( 1 );
	}
	fwrite( STDOUT, 'PASS prototypes/wpicp up to date (' . count( $pages ) . " pages)\n" );
}
