<?php
/**
 * Offline modularity, syntax, script-order, and VM block-registration gate for Wave 47 M-207.
 *
 * Run: php tests/test-m207-modularity.php
 *
 * @package WenPai\ICP\Tests
 */

$plugin_root = dirname( __DIR__ );

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', $plugin_root . '/' );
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

// 1. M-207 file budgets (<=500L) and syntax checks.
$budgets = array(
	'templates/admin/settings.php'               => 500,
	'templates/admin/parts/settings-display.php' => 500,
	'templates/admin/parts/settings-modules.php' => 500,
	'assets/js/blocks-parts/01-primary-blocks.js' => 500,
	'assets/js/blocks.js'                        => 500,
	'src/Blocks/ComplianceBlocks.php'            => 500,
);

foreach ( $budgets as $rel => $budget ) {
	$abs = $plugin_root . '/' . $rel;
	$check( is_file( $abs ), "File exists: {$rel}" );
	if ( ! is_file( $abs ) ) {
		continue;
	}
	$line_count = count( file( $abs ) );
	$check( $line_count <= $budget, "{$rel} line count ({$line_count}L) <= {$budget}L" );

	$src = (string) file_get_contents( $abs );
	$check( 0 === preg_match( '/\beval\s*\(/i', $src ), "Zero eval() in {$rel}" );

	$out  = array();
	$code = 0;
	if ( str_ends_with( $rel, '.php' ) ) {
		exec( 'php -l ' . escapeshellarg( $abs ) . ' 2>&1', $out, $code );
		$check( 0 === $code, "php -l clean: {$rel}" );
	} elseif ( str_ends_with( $rel, '.js' ) ) {
		exec( 'node --check ' . escapeshellarg( $abs ) . ' 2>&1', $out, $code );
		$check( 0 === $code, "node --check clean: {$rel}" );
	}
}

// 2. Repo-wide sweep: 0 non-prototype, non-vendor, non-test .php/.js files >500L.
$over_500 = array();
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
	if ( $lines > 500 ) {
		$over_500[] = "{$rel}({$lines}L)";
	}
}
$check( empty( $over_500 ), 'Zero production PHP/JS files >500L: ' . ( empty( $over_500 ) ? 'clean' : implode( ', ', $over_500 ) ) );

// 3. Template partial inclusion and ABSPATH guard checks.
$settings_src = (string) file_get_contents( $plugin_root . '/templates/admin/settings.php' );
foreach ( array( 'parts/settings-display.php', 'parts/settings-modules.php' ) as $part ) {
	$check( str_contains( $settings_src, $part ), "templates/admin/settings.php requires {$part}" );
	$part_src = (string) file_get_contents( $plugin_root . '/templates/admin/' . $part );
	$check( str_contains( $part_src, 'ABSPATH' ), "templates/admin/{$part} has ABSPATH guard" );
}

// 4. ComplianceBlocks.php wp_register_script dependency order.
$cb_src     = (string) file_get_contents( $plugin_root . '/src/Blocks/ComplianceBlocks.php' );
$pos_part01 = strpos( $cb_src, "'wpicp-blocks-part-01'" );
$pos_editor = strpos( $cb_src, "'wpicp-blocks-editor'" );
$check( false !== $pos_part01 && false !== $pos_editor && $pos_part01 < $pos_editor, 'ComplianceBlocks registers wpicp-blocks-part-01 before wpicp-blocks-editor' );
$check( str_contains( $cb_src, 'assets/js/blocks-parts/01-primary-blocks.js' ), 'ComplianceBlocks references assets/js/blocks-parts/01-primary-blocks.js' );
$check( str_contains( $cb_src, "array( 'wpicp-blocks-part-01' )" ), 'wpicp-blocks-editor depends on wpicp-blocks-part-01' );

// 5. Node VM smoke test verifying all 4 Gutenberg blocks register cleanly.
$node_script = <<<'JS'
const fs = require("fs");
const vm = require("vm");
const registered = [];
const sandbox = {
  wp: {
    blocks: {
      registerBlockType: (name, cfg) => registered.push(name),
      createBlock: (name, attrs) => ({ name, attrs }),
    },
    element: { createElement: () => null, Fragment: Symbol("Fragment") },
    blockEditor: { InspectorControls: "IC", useBlockProps: () => ({}) },
    components: { PanelBody: "PB", SelectControl: "SC", TextControl: "TC", ToggleControl: "TG", ExternalLink: "EL" },
    serverSideRender: "SSR",
  },
  wpicpBlocksData: { manageUrl: "/wp-admin/settings", certsUrl: "/wp-admin/certs" },
};
sandbox.window = sandbox;
const ctx = vm.createContext(sandbox);
for (const rel of ["assets/js/blocks-parts/01-primary-blocks.js", "assets/js/blocks.js"]) {
  vm.runInContext(fs.readFileSync(rel, "utf8"), ctx, { filename: rel });
}
const expected = [
  "wpicp/compliance-bar",
  "wpicp/trust-badges",
  "wpicp/certificates-directory",
  "wpicp/filing-field",
];
if (JSON.stringify(registered) !== JSON.stringify(expected)) {
  console.error("Unexpected blocks:", registered);
  process.exit(1);
}
JS;
$out  = array();
$code = 0;
exec( 'cd ' . escapeshellarg( $plugin_root ) . ' && node -e ' . escapeshellarg( $node_script ) . ' 2>&1', $out, $code );
$check( 0 === $code, 'Node VM registers all 4 Gutenberg blocks in order' );

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit( $failed > 0 ? 1 : 0 );
