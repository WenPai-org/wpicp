<?php
/**
 * Pure PHP CLI offline unit tests verifying TLS sslverify and safe HTTP transport in wpicp.
 */

declare(strict_types=1);

define( 'ABSPATH', __DIR__ . '/../' );
define( 'WPICP_VERSION', '4.0.0' );

$GLOBALS['__wp_safe_calls']   = array();
$GLOBALS['__wp_unsafe_calls'] = array();
$GLOBALS['__wp_options']      = array();

function __( string $text, string $domain = 'default' ): string {
	return $text;
}

function wp_parse_url( string $url, int $component = -1 ) {
	return -1 === $component ? parse_url( $url ) : parse_url( $url, $component );
}

function is_wp_error( $thing ): bool {
	return $thing instanceof WP_Error;
}

if ( ! class_exists( 'WP_Error' ) ) {
	class WP_Error {
		public string $code;
		public string $message;
		public function __construct( string $code = '', string $message = '' ) {
			$this->code    = $code;
			$this->message = $message;
		}
	}
}

function wp_safe_remote_get( string $url, array $args = array() ): array {
	$GLOBALS['__wp_safe_calls'][] = array(
		'method' => 'GET',
		'url'    => $url,
		'args'   => $args,
	);
	return array(
		'response' => array( 'code' => 200 ),
		'headers'  => array(),
		'body'     => '<html><head><title>文派测试站</title></head><body><a href="https://beian.miit.gov.cn/">京ICP备2026000001号</a></body></html>',
	);
}

function wp_safe_remote_post( string $url, array $args = array() ): array {
	$GLOBALS['__wp_safe_calls'][] = array(
		'method' => 'POST',
		'url'    => $url,
		'args'   => $args,
	);
	return array(
		'response' => array( 'code' => 200 ),
		'headers'  => array(),
		'body'     => '{}',
	);
}

function wp_remote_get( string $url, array $args = array() ): array {
	$GLOBALS['__wp_unsafe_calls'][] = array( 'method' => 'GET', 'url' => $url, 'args' => $args );
	return array( 'response' => array( 'code' => 200 ), 'body' => '' );
}

function wp_remote_post( string $url, array $args = array() ): array {
	$GLOBALS['__wp_unsafe_calls'][] = array( 'method' => 'POST', 'url' => $url, 'args' => $args );
	return array( 'response' => array( 'code' => 200 ), 'body' => '' );
}

function wp_remote_retrieve_response_code( array $response ): int {
	return (int) ( $response['response']['code'] ?? 0 );
}

function wp_remote_retrieve_body( array $response ): string {
	return (string) ( $response['body'] ?? '' );
}

function wp_remote_retrieve_header( array $response, string $header ): string {
	return (string) ( $response['headers'][ strtolower( $header ) ] ?? '' );
}

function get_option( string $key, $default = false ) {
	return array_key_exists( $key, $GLOBALS['__wp_options'] ) ? $GLOBALS['__wp_options'][ $key ] : $default;
}

function update_option( string $key, $value, $autoload = null ): bool {
	$GLOBALS['__wp_options'][ $key ] = $value;
	return true;
}

function apply_filters( string $tag, $value ) {
	return $value;
}

function wp_json_encode( $data ): string {
	return (string) json_encode( $data );
}

function wp_strip_all_tags( string $text ): string {
	return trim( strip_tags( $text ) );
}

$passed = 0;
$failed = 0;

function assert_true( bool $cond, string $label ): void {
	global $passed, $failed;
	if ( $cond ) {
		++$passed;
		echo "[PASS] {$label}\n";
	} else {
		++$failed;
		fwrite( STDERR, "[FAIL] {$label}\n" );
	}
}

// 1. Static source scan across all first-party PHP files (wpicp.php & src/)
$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( __DIR__ . '/../src' ) );
$first_party = array( __DIR__ . '/../wpicp.php' );
foreach ( $it as $file ) {
	if ( $file->isFile() && 'php' === $file->getExtension() ) {
		$first_party[] = $file->getPathname();
	}
}

$disabled_tls_hits = 0;
$bare_remote_hits  = 0;
foreach ( $first_party as $fp ) {
	$src = (string) file_get_contents( $fp );
	if ( preg_match( '/sslverify[\'"]?\s*=>\s*false/i', $src ) ) {
		++$disabled_tls_hits;
	}
	if ( preg_match( '/\bwp_remote_(?:get|post|head|request)\s*\(/', $src ) ) {
		++$bare_remote_hits;
	}
}

assert_true( count( $first_party ) >= 10, 'Scanned all first-party PHP files under wpicp.php and src/' );
assert_true( 0 === $disabled_tls_hits, 'First-party PHP has 0 disabled TLS sslverify occurrences' );
assert_true( 0 === $bare_remote_hits, 'First-party PHP has 0 bare wp_remote_{get,post,head,request} calls' );

// 2. Runtime verification of AccessMonitor::check_homepage_url & probe_keepalive_url
require_once __DIR__ . '/../src/Compliance/AccessMonitor.php';

$cfg = array(
	'icp_number'            => '京ICP备2026000001号',
	'icp_site_name'         => '文派测试站',
	'site_name'             => '文派测试站',
	'expected_provider_ips' => '',
	'keepalive_keyword'     => '京ICP备2026000001号',
);

$hp = \WenPai\ICP\Compliance\AccessMonitor::check_homepage_url( 'https://wenpai.org/', $cfg );
assert_true( ! empty( $hp['ok'] ), 'AccessMonitor::check_homepage_url succeeds on compliant HTML' );
assert_true( 1 === count( $GLOBALS['__wp_safe_calls'] ), 'check_homepage_url uses wp_safe_remote_get' );
assert_true( 0 === count( $GLOBALS['__wp_unsafe_calls'] ), 'check_homepage_url never calls bare wp_remote_get' );
assert_true( true === ( $GLOBALS['__wp_safe_calls'][0]['args']['sslverify'] ?? null ), 'check_homepage_url enforces sslverify => true' );
assert_true( ( $GLOBALS['__wp_safe_calls'][0]['args']['timeout'] ?? 99 ) <= 10, 'check_homepage_url enforces timeout <= 10' );
assert_true( ( $GLOBALS['__wp_safe_calls'][0]['args']['redirection'] ?? 99 ) <= 2, 'check_homepage_url enforces redirection <= 2' );

$GLOBALS['__wp_safe_calls'] = array();
\WenPai\ICP\Compliance\AccessMonitor::probe_keepalive_url( 'https://wenpai.org/', $cfg );
assert_true( 1 === count( $GLOBALS['__wp_safe_calls'] ), 'probe_keepalive_url uses wp_safe_remote_get' );
assert_true( true === ( $GLOBALS['__wp_safe_calls'][0]['args']['sslverify'] ?? null ), 'probe_keepalive_url enforces sslverify => true' );
assert_true( ( $GLOBALS['__wp_safe_calls'][0]['args']['timeout'] ?? 99 ) <= 10, 'probe_keepalive_url enforces timeout <= 10' );
assert_true( ( $GLOBALS['__wp_safe_calls'][0]['args']['redirection'] ?? 99 ) <= 2, 'probe_keepalive_url enforces redirection <= 2' );

// 3. Runtime verification of WordYeahClient::sync_now
require_once __DIR__ . '/../src/Compliance/WordYeahClient.php';
$GLOBALS['__wp_safe_calls'] = array();
\WenPai\ICP\Compliance\WordYeahClient::sync_now( true );
assert_true( 1 === count( $GLOBALS['__wp_safe_calls'] ), 'WordYeahClient::sync_now uses wp_safe_remote_get' );
assert_true( true === ( $GLOBALS['__wp_safe_calls'][0]['args']['sslverify'] ?? null ), 'WordYeahClient::sync_now enforces sslverify => true' );
assert_true( ( $GLOBALS['__wp_safe_calls'][0]['args']['redirection'] ?? 99 ) <= 2, 'WordYeahClient::sync_now enforces redirection <= 2' );

// 4. Runtime verification of Updater::api_request
require_once __DIR__ . '/../src/Updater.php';
$GLOBALS['__wp_safe_calls'] = array();
$u_ref = new ReflectionClass( '\WenPai\ICP\Updater' );
$u_obj = $u_ref->newInstanceWithoutConstructor();
$u_m   = $u_ref->getMethod( 'api_request' );
$u_m->setAccessible( true );
$u_m->invoke( $u_obj, 'update-check', array( 'slug' => 'wpicp' ) );
assert_true( 1 === count( $GLOBALS['__wp_safe_calls'] ) && 'POST' === $GLOBALS['__wp_safe_calls'][0]['method'], 'Updater::api_request POST uses wp_safe_remote_post' );
assert_true( true === ( $GLOBALS['__wp_safe_calls'][0]['args']['sslverify'] ?? null ), 'Updater::api_request enforces sslverify => true' );
assert_true( 0 === count( $GLOBALS['__wp_unsafe_calls'] ), 'No bare wp_remote_* calls invoked across all runtime checks' );

echo "\nSummary: {$passed} passed, {$failed} failed\n";
exit( 0 === $failed ? 0 : 1 );
