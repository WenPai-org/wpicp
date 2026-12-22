<?php
/**
 * Offline unit test verifying WPICP Updater delegation to WenPai\PluginCore\Updater\UpdaterClient,
 * whitelabel brand callback, EcoServiceGuard short-circuit in WordYeahClient, and AgentControlState.
 */

declare(strict_types=1);

define( 'ABSPATH', dirname( __DIR__ ) . '/' );
define( 'WENPAI_CORE_UNIT_TEST', true );
define( 'WPICP_VERSION', '4.0.0' );
define( 'WPICP_PLUGIN_DIR', dirname( __DIR__ ) . '/' );
define( 'WP_PLUGIN_DIR', sys_get_temp_dir() . '/wpicp-plugincore-nonexistent' );

$GLOBALS['wpicp_pc_filters']         = array();
$GLOBALS['wpicp_pc_actions']         = array();
$GLOBALS['wpicp_pc_overrides']       = array();
$GLOBALS['wpicp_pc_site_transients'] = array();
$GLOBALS['wpicp_pc_options']         = array();
$GLOBALS['wpicp_pc_brand']           = '';
$GLOBALS['wpicp_pc_agent_mode']      = 'hybrid';
$GLOBALS['wpicp_pc_http_calls']      = 0;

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
		public function get_error_code() { return $this->code; }
		public function get_error_message() { return $this->message; }
		public function get_error_data() { return $this->data; }
	}
}
function is_wp_error( $thing ): bool { return $thing instanceof WP_Error; }
function __( string $t, string $d = 'default' ): string { unset( $d ); return $t; }
function esc_html( string $t ): string { return htmlspecialchars( $t, ENT_QUOTES, 'UTF-8' ); }
function wp_json_encode( $d ) { return json_encode( $d ); }
function wp_safe_remote_get( string $url, array $args = array() ): array {
	unset( $url, $args );
	++$GLOBALS['wpicp_pc_http_calls'];
	return array( 'response' => array( 'code' => 200 ), 'headers' => array(), 'body' => '{}' );
}
function wp_remote_retrieve_response_code( array $r ): int { return (int) ( $r['response']['code'] ?? 0 ); }
function wp_remote_retrieve_body( array $r ): string { return (string) ( $r['body'] ?? '' ); }
function wp_remote_retrieve_header( array $r, string $h ): string { return (string) ( $r['headers'][ strtolower( $h ) ] ?? '' ); }
function add_filter( string $tag, $cb, int $prio = 10, int $args = 1 ): bool {
	$GLOBALS['wpicp_pc_filters'][ $tag ][] = array( 'cb' => $cb, 'prio' => $prio, 'args' => $args );
	return true;
}
function add_action( string $tag, $cb, int $prio = 10, int $args = 1 ): bool {
	$GLOBALS['wpicp_pc_actions'][ $tag ][] = array( 'cb' => $cb, 'prio' => $prio, 'args' => $args );
	return true;
}
function apply_filters( string $tag, $val, ...$extra ) {
	unset( $extra );
	if ( 'wenpai_core_pre_resolve_host' === $tag ) {
		return array( '93.184.216.34' );
	}
	if ( 'wenpai_plugin_display' === $tag && '' !== $GLOBALS['wpicp_pc_brand'] && is_array( $val ) ) {
		$val['brand']      = $GLOBALS['wpicp_pc_brand'];
		$val['whitelabel'] = true;
		return $val;
	}
	if ( 'wenpai_agent_control_state' === $tag ) {
		return array(
			'active' => 'hybrid' !== $GLOBALS['wpicp_pc_agent_mode'],
			'mode'   => $GLOBALS['wpicp_pc_agent_mode'],
		);
	}
	if ( array_key_exists( $tag, $GLOBALS['wpicp_pc_overrides'] ) ) {
		return $GLOBALS['wpicp_pc_overrides'][ $tag ];
	}
	return $val;
}
function get_site_transient( string $k ) {
	return array_key_exists( $k, $GLOBALS['wpicp_pc_site_transients'] ) ? $GLOBALS['wpicp_pc_site_transients'][ $k ] : false;
}
function set_site_transient( string $k, $v, int $ttl = 0 ): bool {
	unset( $ttl );
	$GLOBALS['wpicp_pc_site_transients'][ $k ] = $v;
	return true;
}
function delete_site_transient( string $k ): bool {
	unset( $GLOBALS['wpicp_pc_site_transients'][ $k ] );
	return true;
}
function get_option( string $k, $default = false ) {
	return array_key_exists( $k, $GLOBALS['wpicp_pc_options'] ) ? $GLOBALS['wpicp_pc_options'][ $k ] : $default;
}
function update_option( string $k, $v ): bool {
	$GLOBALS['wpicp_pc_options'][ $k ] = $v;
	return true;
}
function current_user_can( string $cap ): bool { return 'manage_options' === $cap; }

spl_autoload_register(
	static function ( $class_name ) {
		$prefix = 'WenPai\\ICP\\';
		if ( 0 !== strncmp( $prefix, $class_name, strlen( $prefix ) ) ) {
			return;
		}
		$file = WPICP_PLUGIN_DIR . 'src/' . str_replace( '\\', '/', substr( $class_name, strlen( $prefix ) ) ) . '.php';
		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
);

require_once dirname( __DIR__ ) . '/lib/wenpai-admin-ui/core/load.php';
wenpai_plugin_core_boot();

$pass   = 0;
$fail   = 0;
$assert = static function ( bool $cond, string $label ) use ( &$pass, &$fail ): void {
	if ( $cond ) {
		++$pass;
	} else {
		++$fail;
		fwrite( STDERR, "FAIL: {$label}\n" );
	}
};

$assert( class_exists( '\WenPai\PluginCore\Updater\UpdaterClient' ), 'core/load.php boots UpdaterClient' );
$assert( class_exists( '\WenPai\PluginCore\Ecosystem\EcoServiceGuard' ), 'core/load.php boots EcoServiceGuard' );
$assert( class_exists( '\WenPai\PluginCore\ControlPlane\AgentControlState' ), 'core/load.php boots AgentControlState' );

// 1. Updater delegates to UpdaterClient and registers all hooks.
$GLOBALS['wpicp_pc_filters'] = array();
$GLOBALS['wpicp_pc_actions'] = array();
$captured_url                = '';
$updater                     = new \WenPai\ICP\Updater(
	'wpicp/wpicp.php',
	'4.0.0',
	array(
		'transport' => static function ( string $url, array $args ) use ( &$captured_url ): array {
			unset( $args );
			$captured_url = $url;
			if ( false !== strpos( $url, '/update-check' ) ) {
				return array(
					'response' => array( 'code' => 200 ),
					'body'     => json_encode(
						array(
							'plugins' => array(
								'wpicp/wpicp.php' => array(
									'slug'    => 'wpicp',
									'version' => '4.0.1',
									'url'     => 'https://wpcy.com/icp',
									'package' => 'https://updates.wenpai.net/releases/wpicp-4.0.1.zip',
									'icons'   => array(
										'svg' => 'https://updates.wenpai.net/bad.svg',
										'2x'  => 'https://updates.wenpai.net/ok.png',
									),
								),
							),
						)
					),
				);
			}
			return array(
				'response' => array( 'code' => 200 ),
				'body'     => json_encode( array( 'name' => '文派备案', 'slug' => 'wpicp', 'version' => '4.0.1' ) ),
			);
		},
	)
);

$assert( $updater->client() instanceof \WenPai\PluginCore\Updater\UpdaterClient, 'WPICP Updater delegates to UpdaterClient' );
$assert( $updater->is_registered(), 'WPICP Updater registers hooks when not overridden' );
$assert( ! empty( $GLOBALS['wpicp_pc_filters']['update_plugins_updates.wenpai.net'] ), 'registers update_plugins_updates.wenpai.net' );
$assert( ! empty( $GLOBALS['wpicp_pc_filters']['plugins_api'] ), 'registers plugins_api' );
$assert( ! empty( $GLOBALS['wpicp_pc_filters']['upgrader_pre_download'] ), 'registers upgrader_pre_download integrity guard' );
$assert( ! empty( $GLOBALS['wpicp_pc_actions']['upgrader_process_complete'] ), 'registers upgrader_process_complete cache flush' );

$upd = $updater->check_update( false, array( 'Version' => '4.0.0' ), 'wpicp/wpicp.php', array() );
$assert( 'https://updates.wenpai.net/api/v1/update-check' === $captured_url, 'update-check hits updates.wenpai.net/api/v1/update-check' );
$assert( is_object( $upd ) && '4.0.1' === ( $upd->new_version ?? '' ), 'check_update returns newer version payload' );
$assert( is_object( $upd ) && ! isset( $upd->icons['svg'] ) && isset( $upd->icons['2x'] ), 'check_update strips svg icon' );

// 2. Whitelabel brand_callback.
$GLOBALS['wpicp_pc_brand'] = '企业合规中心';
$info                      = $updater->plugin_info( false, 'plugin_information', (object) array( 'slug' => 'wpicp' ) );
$assert( is_object( $info ) && '企业合规中心' === ( $info->name ?? '' ), 'plugin_info applies whitelabel brand_callback' );
$GLOBALS['wpicp_pc_brand'] = '';

// 3. Cooperative override filters.
$GLOBALS['wpicp_pc_filters']   = array();
$GLOBALS['wpicp_pc_overrides'] = array( 'wpicp_updater_override' => true );
$y1                            = new \WenPai\ICP\Updater( 'wpicp/wpicp.php', '4.0.0' );
$assert( ! $y1->is_registered() && empty( $GLOBALS['wpicp_pc_filters']['update_plugins_updates.wenpai.net'] ), 'yields on wpicp_updater_override' );

$GLOBALS['wpicp_pc_filters']   = array();
$GLOBALS['wpicp_pc_overrides'] = array( 'wenpai_updater_override' => true );
$y2                            = new \WenPai\ICP\Updater( 'wpicp/wpicp.php', '4.0.0' );
$assert( ! $y2->is_registered() && empty( $GLOBALS['wpicp_pc_filters']['update_plugins_updates.wenpai.net'] ), 'yields on wenpai_updater_override' );
$GLOBALS['wpicp_pc_overrides'] = array();

// 4. EcoServiceGuard wired into WordYeahClient::sync_now() short-circuits in offline preset.
$eco = new \WenPai\PluginCore\Ecosystem\EcoServiceGuard( 'wpicp', array( 'wpbridge_updates', 'wpcy_icp_compliance' ) );
$eco->apply_preset( \WenPai\PluginCore\Ecosystem\EcoServiceGuard::PRESET_OFFLINE );
$GLOBALS['wpicp_pc_http_calls'] = 0;
$sync_res                       = \WenPai\ICP\Compliance\WordYeahClient::sync_now( true );
$assert( false === ( $sync_res['ok'] ?? true ) && 'disabled' === ( $sync_res['status'] ?? '' ) && 0 === $GLOBALS['wpicp_pc_http_calls'], 'EcoServiceGuard offline preset short-circuits WordYeahClient::sync_now with 0 HTTP calls' );

// 5. AgentControlState readiness.
$GLOBALS['wpicp_pc_agent_mode'] = 'freeze';
$frozen                         = \WenPai\PluginCore\ControlPlane\AgentControlState::assert_human_write_allowed( 'wpicp' );
$assert( is_wp_error( $frozen ) && 'SYSTEM_FROZEN_READONLY' === $frozen->get_error_code(), 'AgentControlState blocks writes in freeze mode' );

if ( $fail > 0 ) {
	fwrite( STDERR, "FAILED: {$fail} failed ({$pass} passed)\n" );
	exit( 1 );
}
echo "PASS unit-plugincore-updater ({$pass}/{$pass})\n";
