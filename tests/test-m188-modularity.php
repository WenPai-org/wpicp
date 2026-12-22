<?php
/**
 * Offline modularity, syntax, dependency-chain, and line-budget gate for Wave 43 M-188.
 *
 * Run: php tests/test-m188-modularity.php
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

// 1. Line budgets, zero eval(), no ES import/export, and syntax checks.
$js_files = array(
	'assets/js/admin.js'                      => 100,
	'assets/js/admin-parts/01-core.js'         => 500,
	'assets/js/admin-parts/02-badges.js'       => 500,
	'assets/js/admin-parts/03-certificates.js' => 500,
	'assets/js/admin-parts/04-audit.js'        => 500,
);

foreach ( $js_files as $rel => $budget ) {
	$abs = $plugin_root . '/' . $rel;
	$check( is_file( $abs ), "File exists: {$rel}" );
	if ( is_file( $abs ) ) {
		$line_count = count( file( $abs ) );
		$check( $line_count <= $budget, "{$rel} line count ({$line_count}L) <= {$budget}L" );

		$src = (string) file_get_contents( $abs );
		$check( 0 === preg_match( '/\beval\s*\(/i', $src ), "Zero eval() in {$rel}" );
		$check( 0 === preg_match( '/^\s*(import|export)\b/m', $src ), "No ES module import/export in {$rel}" );

		$out  = array();
		$code = 0;
		exec( 'node --check ' . escapeshellarg( $abs ) . ' 2>&1', $out, $code );
		$check( 0 === $code, "node --check clean: {$rel}" );
	}
}

$trait_rel = 'src/Admin/AdminPageActionsTrait.php';
$trait_abs = $plugin_root . '/' . $trait_rel;
$check( is_file( $trait_abs ), "File exists: {$trait_rel}" );
$trait_lines = is_file( $trait_abs ) ? count( file( $trait_abs ) ) : 0;
$check( $trait_lines <= 500, "{$trait_rel} line count ({$trait_lines}L) <= 500L" );

$php_out  = array();
$php_code = 0;
exec( 'php -l ' . escapeshellarg( $trait_abs ) . ' 2>&1', $php_out, $php_code );
$check( 0 === $php_code, "php -l clean: {$trait_rel}" );

// 2. Verify AdminPageActionsTrait registers all assets/js/admin-parts/*.js in order and preserves wpicp-admin + wp_localize_script.
$trait_src = (string) file_get_contents( $trait_abs );
$check( str_contains( $trait_src, 'wp_register_script(' ), 'AdminPageActionsTrait calls wp_register_script()' );
$check( str_contains( $trait_src, "'wpicp-admin'" ), "AdminPageActionsTrait preserves 'wpicp-admin' handle" );
$check( str_contains( $trait_src, 'Wenpai_Admin_Loader::SCRIPT_HANDLE' ), 'AdminPageActionsTrait preserves Wenpai_Admin_Loader::SCRIPT_HANDLE dependency' );
$check( str_contains( $trait_src, "wp_localize_script(\n\t\t\t'wpicp-admin',\n\t\t\t'wpicpAdminData'," ), 'AdminPageActionsTrait preserves wp_localize_script(wpicp-admin, wpicpAdminData)' );

$ordered_parts = array(
	'assets/js/admin-parts/01-core.js',
	'assets/js/admin-parts/02-badges.js',
	'assets/js/admin-parts/03-certificates.js',
	'assets/js/admin-parts/04-audit.js',
);
$last_pos = -1;
foreach ( $ordered_parts as $part_rel ) {
	$pos = strpos( $trait_src, $part_rel );
	$check( false !== $pos, "AdminPageActionsTrait registers {$part_rel}" );
	$check( false !== $pos && $pos > $last_pos, "AdminPageActionsTrait preserves load order for {$part_rel}" );
	if ( false !== $pos ) {
		$last_pos = $pos;
	}
}

// 3. Verify every disk file under assets/js/admin-parts/*.js is referenced by AdminPageActionsTrait.
$disk_parts = glob( $plugin_root . '/assets/js/admin-parts/*.js' );
$disk_parts = is_array( $disk_parts ) ? $disk_parts : array();
sort( $disk_parts );
$check( count( $disk_parts ) === count( $ordered_parts ), 'Exact match between disk admin-parts/*.js count and registered count' );
foreach ( $disk_parts as $disk_abs ) {
	$rel = 'assets/js/admin-parts/' . basename( $disk_abs );
	$check( str_contains( $trait_src, $rel ), "Disk part {$rel} is wired in AdminPageActionsTrait" );
}

// 4. Verify zero non-prototype/non-lib/non-test >550L JS/PHP files remain across wpicp.
$over_550 = array();
$it       = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $plugin_root ) );
foreach ( $it as $file_info ) {
	if ( ! $file_info->isFile() ) {
		continue;
	}
	$ext = $file_info->getExtension();
	if ( 'php' !== $ext && 'js' !== $ext ) {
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
$check( empty( $over_550 ), 'Zero production PHP/JS files >550L across wpicp: ' . ( empty( $over_550 ) ? 'clean' : implode( ', ', $over_550 ) ) );

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit( $failed > 0 ? 1 : 0 );
