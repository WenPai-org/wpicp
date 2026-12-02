<?php
/**
 * Offline modularity, syntax, autoload, and reflection integrity gate for Wave 21 M-79.
 *
 * Run: php tests/test-m79-modularity.php
 *
 * @package WenPai\ICP\Tests
 */

$plugin_root = dirname( __DIR__ );

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', $plugin_root . '/' );
}
if ( ! defined( 'WPICP_PLUGIN_DIR' ) ) {
	define( 'WPICP_PLUGIN_DIR', $plugin_root . '/' );
}

$passed = 0;
$failed = 0;

$check = static function ( $cond, $label ) use ( &$passed, &$failed ) {
	if ( $cond ) {
		++$passed;
		echo "[PASS] {$label}\n";
	} else {
		++$failed;
		echo "[FAIL] {$label}\n";
	}
};

// 1. Line budgets: main classes <= 320L, all split trait files <= 480L.
$main_files = array(
	'src/Options/SettingsStore.php' => 320,
	'src/Frontend/Renderer.php'     => 320,
);
$trait_files = array(
	'src/Options/SettingsNormalizeTrait.php'       => 480,
	'src/Options/SettingsSyncTrait.php'            => 480,
	'src/Options/SettingsFrameworkFilingTrait.php' => 480,
	'src/Options/SettingsFrameworkAuditTrait.php'  => 480,
	'src/Frontend/RendererShortcodesTrait.php'     => 480,
	'src/Frontend/RendererCertificatesTrait.php'   => 480,
	'src/Frontend/RendererBarTrait.php'            => 480,
);

$all_files = array_merge( $main_files, $trait_files );
foreach ( $all_files as $rel => $budget ) {
	$abs = $plugin_root . '/' . $rel;
	$check( is_file( $abs ), "File exists: {$rel}" );
	if ( is_file( $abs ) ) {
		$line_count = count( file( $abs ) );
		$check( $line_count <= $budget, "{$rel} line count ({$line_count}L) <= {$budget}L" );

		// 2. php -l syntax check.
		$out  = array();
		$code = 0;
		exec( 'php -l ' . escapeshellarg( $abs ) . ' 2>&1', $out, $code );
		$check( 0 === $code, "php -l clean: {$rel}" );
	}
}

// 3. PSR-4 autoload registration matching wpicp.php.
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

$check( class_exists( 'WenPai\\ICP\\Options\\SettingsStore' ), 'PSR-4 autoloads WenPai\\ICP\\Options\\SettingsStore' );
$check( class_exists( 'WenPai\\ICP\\Frontend\\Renderer' ), 'PSR-4 autoloads WenPai\\ICP\\Frontend\\Renderer' );

// 4. Reflection completeness for SettingsStore.
$ref_store = new ReflectionClass( 'WenPai\\ICP\\Options\\SettingsStore' );
$check( 'wpicp_settings' === $ref_store->getConstant( 'OPTION_SITE' ), 'SettingsStore::OPTION_SITE preserved' );
$check( 'wpicp_network_settings' === $ref_store->getConstant( 'OPTION_NETWORK' ), 'SettingsStore::OPTION_NETWORK preserved' );
$check( 1 === $ref_store->getConstant( 'SCHEMA_VERSION' ), 'SettingsStore::SCHEMA_VERSION preserved' );

$expected_store_public = array(
	'register_hooks',
	'defaults',
	'optional_modules',
	'module_enabled',
	'normalize',
	'allows_subsite_override',
	'effective',
	'fallback_from_legacy',
	'save_site',
	'save_network',
	'on_site_option_added',
	'on_site_option_updated',
	'on_network_option_saved',
	'on_network_option_updated',
	'on_core_icp_added',
	'on_core_icp_updated',
	'on_core_mps_added',
	'on_core_mps_updated',
	'mirror_to_core_and_legacy',
	'bridge_get_network_option',
	'bridge_update_network_option',
	'register_framework',
);
$missing_store = array();
foreach ( $expected_store_public as $method ) {
	if ( ! $ref_store->hasMethod( $method ) ) {
		$missing_store[] = $method;
		continue;
	}
	$rm = $ref_store->getMethod( $method );
	if ( ! $rm->isPublic() || ! $rm->isStatic() ) {
		$missing_store[] = $method . '(visibility/static mismatch)';
	}
}
$check( empty( $missing_store ), 'SettingsStore preserves all ' . count( $expected_store_public ) . ' public static methods' );

// 5. Reflection completeness for Renderer.
$ref_renderer = new ReflectionClass( 'WenPai\\ICP\\Frontend\\Renderer' );
$expected_renderer_public = array(
	'register_hooks',
	'register_shortcodes',
	'register_assets',
	'enqueue_assets',
	'maybe_render_auto_footer',
	'shortcode_wpicp',
	'shortcode_license',
	'shortcode_wangan',
	'shortcode_province',
	'shortcode_province_abbr',
	'shortcode_company',
	'shortcode_email',
	'shortcode_phone',
	'shortcode_edi',
	'shortcode_app',
	'shortcode_miniapp',
	'shortcode_certificates',
	'render_certificates_directory',
	'render_certificates_link',
	'shortcode_badges',
	'render_badges_list',
	'render_compliance_bar',
);
$missing_renderer = array();
foreach ( $expected_renderer_public as $method ) {
	if ( ! $ref_renderer->hasMethod( $method ) ) {
		$missing_renderer[] = $method;
		continue;
	}
	$rm = $ref_renderer->getMethod( $method );
	if ( ! $rm->isPublic() || ! $rm->isStatic() ) {
		$missing_renderer[] = $method . '(visibility/static mismatch)';
	}
}
$check( empty( $missing_renderer ), 'Renderer preserves all ' . count( $expected_renderer_public ) . ' public static methods' );

// 6. Basic offline behavior check on SettingsStore::defaults().
$defaults = \WenPai\ICP\Options\SettingsStore::defaults();
$check( is_array( $defaults ) && array_key_exists( 'icp_number', $defaults ) && array_key_exists( 'footer_items', $defaults ), 'SettingsStore::defaults() returns expected schema keys' );

echo "\nSummary: {$passed} passed, {$failed} failed\n";
exit( $failed > 0 ? 1 : 0 );
