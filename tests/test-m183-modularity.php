<?php
/**
 * Offline modularity, syntax, standalone load, reflection, and template-partial gate for Wave 42 M-183.
 *
 * Run: php tests/test-m183-modularity.php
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

// 1. Line budgets, zero eval(), and php -l syntax for all M-183 files (<= 500L).
$budgets = array(
	'src/Admin/AdminPage.php'                      => 200,
	'src/Admin/AdminPageActionsTrait.php'          => 500,
	'src/Admin/AdminPageShellTrait.php'            => 500,
	'templates/admin/badges.php'                   => 250,
	'templates/admin/parts/badges-presets.php'     => 500,
	'templates/admin/parts/badges-custom.php'      => 500,
	'templates/admin/parts/badges-certificates.php' => 500,
	'templates/admin/audit.php'                    => 200,
	'templates/admin/parts/audit-access.php'       => 500,
	'templates/admin/parts/audit-adlaw.php'        => 500,
	'templates/admin/overview.php'                 => 200,
	'templates/admin/parts/overview-stats.php'     => 500,
	'templates/admin/parts/overview-cards.php'     => 500,
	'templates/admin/parts/overview-preview.php'   => 500,
);

foreach ( $budgets as $rel => $budget ) {
	$abs = $plugin_root . '/' . $rel;
	$check( is_file( $abs ), "File exists: {$rel}" );
	if ( is_file( $abs ) ) {
		$line_count = count( file( $abs ) );
		$check( $line_count <= $budget, "{$rel} line count ({$line_count}L) <= {$budget}L" );

		$src = (string) file_get_contents( $abs );
		$check( 0 === preg_match( '/\beval\s*\(/i', $src ), "Zero eval() in {$rel}" );

		$out  = array();
		$code = 0;
		exec( 'php -l ' . escapeshellarg( $abs ) . ' 2>&1', $out, $code );
		$check( 0 === $code, "php -l clean: {$rel}" );
	}
}

// 2. Verify zero production (non-prototype, non-lib, non-tests) PHP files > 550L across plugin.
$over_550 = array();
$it       = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $plugin_root ) );
foreach ( $it as $file_info ) {
	if ( ! $file_info->isFile() || 'php' !== $file_info->getExtension() ) {
		continue;
	}
	$abs = $file_info->getPathname();
	$rel = ltrim( str_replace( $plugin_root, '', $abs ), '/' );
	if (
		str_starts_with( $rel, '.git/' )
		|| str_starts_with( $rel, 'prototypes/' )
		|| str_starts_with( $rel, 'lib/' )
		|| str_starts_with( $rel, 'tests/' )
		|| str_starts_with( $rel, 'vendor/' )
		|| str_starts_with( $rel, 'node_modules/' )
	) {
		continue;
	}
	$lines = count( file( $abs ) );
	if ( $lines > 550 ) {
		$over_550[] = "{$rel}({$lines}L)";
	}
}
$check( empty( $over_550 ), 'Zero production PHP files >550L: ' . ( empty( $over_550 ) ? 'clean' : implode( ', ', $over_550 ) ) );

// 3. Standalone require_once loading without PSR-4 autoloader + ReflectionClass preservation.
require_once $plugin_root . '/src/Admin/AdminPage.php';
$check( class_exists( 'WenPai\\ICP\\Admin\\AdminPage', false ), 'Standalone load WenPai\\ICP\\Admin\\AdminPage' );

$ref    = new ReflectionClass( 'WenPai\\ICP\\Admin\\AdminPage' );
$traits = $ref->getTraitNames();
$check( in_array( 'WenPai\\ICP\\Admin\\AdminPageActionsTrait', $traits, true ), 'AdminPage uses AdminPageActionsTrait' );
$check( in_array( 'WenPai\\ICP\\Admin\\AdminPageShellTrait', $traits, true ), 'AdminPage uses AdminPageShellTrait' );

$expected_methods = array(
	'register_hooks',
	'register_actions',
	'display_meta',
	'register_site_menu',
	'register_network_menu',
	'handle_network_save',
	'handle_export_keepalive_html',
	'enqueue_assets',
	'register_plugin_links',
	'filter_network_action_links',
	'get_settings_instance',
	'normalize_tab',
	'tab_url',
	'brand_mark_svg',
	'shell_tab_url',
	'settings_section_url',
	'shell_args',
	'render_page',
);
$missing_methods = array();
foreach ( $expected_methods as $method ) {
	if ( ! $ref->hasMethod( $method ) ) {
		$missing_methods[] = $method;
		continue;
	}
	$rm = $ref->getMethod( $method );
	if ( ! $rm->isPublic() || ! $rm->isStatic() ) {
		$missing_methods[] = $method . '(visibility/static mismatch)';
	}
}
$check( empty( $missing_methods ), 'AdminPage preserves all ' . count( $expected_methods ) . ' public static methods' );

// 4. Template partial inclusion and ABSPATH guard checks.
$template_partials = array(
	'templates/admin/badges.php'   => array(
		'parts/badges-presets.php',
		'parts/badges-custom.php',
		'parts/badges-certificates.php',
	),
	'templates/admin/audit.php'    => array(
		'parts/audit-access.php',
		'parts/audit-adlaw.php',
	),
	'templates/admin/overview.php' => array(
		'parts/overview-stats.php',
		'parts/overview-cards.php',
		'parts/overview-preview.php',
	),
);

foreach ( $template_partials as $tpl => $partials ) {
	$tpl_src = (string) file_get_contents( $plugin_root . '/' . $tpl );
	foreach ( $partials as $part ) {
		$check( str_contains( $tpl_src, $part ), "{$tpl} requires {$part}" );
		$part_src = (string) file_get_contents( $plugin_root . '/templates/admin/' . $part );
		$check( str_contains( $part_src, 'ABSPATH' ), "templates/admin/{$part} has ABSPATH guard" );
	}
}

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit( $failed > 0 ? 1 : 0 );
