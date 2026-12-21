<?php
/**
 * Offline unit test suite for WPICP 4.0 `wpicp/*` Core Abilities & WPBee external tools (G-WPMU-06).
 *
 * Run: php -d error_reporting=E_ALL tests/unit-wpicp-abilities.php
 *
 * @package WenPai\ICP\Tests
 */

declare(strict_types=1);

$plugin_root = dirname( __DIR__ );

define( 'ABSPATH', $plugin_root . '/' );
if ( ! defined( 'HOUR_IN_SECONDS' ) ) {
	define( 'HOUR_IN_SECONDS', 3600 );
	define( 'DAY_IN_SECONDS', 86400 );
}

$GLOBALS['_test_options']            = array();
$GLOBALS['_test_site_options']       = array();
$GLOBALS['_test_filters']            = array();
$GLOBALS['_test_shortcodes']         = array();
$GLOBALS['_test_active_plugins']     = array();
$GLOBALS['_test_is_multisite']       = false;
$GLOBALS['_test_is_net_admin']       = false;
$GLOBALS['_test_caps']               = array( 'manage_options' => true, 'edit_posts' => true );
$GLOBALS['_test_posts']              = array();
$GLOBALS['_test_ability_categories'] = array();
$GLOBALS['_test_abilities']          = array();
$GLOBALS['_test_option_write_count'] = 0;
$GLOBALS['_test_http_call_count']    = 0;
$GLOBALS['_test_blog_id']            = 1;

require_once __DIR__ . '/suites/wpicp-abilities-stubs.php';
require_once $plugin_root . '/wpicp.php';

do_action( 'plugins_loaded' );
do_action( 'init' );
do_action( 'wp_abilities_api_categories_init' );
do_action( 'wp_abilities_api_init' );

$passed = 0;
$failed = 0;

function assert_ability( bool $cond, string $label ): void {
	global $passed, $failed;
	if ( $cond ) {
		++$passed;
	} else {
		++$failed;
		fwrite( STDERR, "[FAIL] {$label}\n" );
	}
}

// 1. Metadata & modularity guard: zero mcp-adapter dependency, all modified/added files <= 500L.
$main_header = (string) file_get_contents( $plugin_root . '/wpicp.php' );
$readme_txt  = (string) file_get_contents( $plugin_root . '/readme.txt' );
assert_ability( false === stripos( $main_header, 'mcp-adapter' ), 'wpicp.php does not require mcp-adapter' );
assert_ability( false === stripos( $readme_txt, 'mcp-adapter' ), 'readme.txt does not require mcp-adapter' );

foreach ( array(
	'src/Plugin.php',
	'src/Abilities/AbilitiesRegistrar.php',
	'src/Abilities/AbilitiesDefinitionsTrait.php',
	'src/Abilities/AbilitiesReadExecutorsTrait.php',
	'src/Abilities/AbilitiesFilingExecutorsTrait.php',
	'tests/suites/wpicp-abilities-stubs.php',
	'tests/unit-wpicp-abilities.php',
) as $rel_file ) {
	$lines = count( (array) file( $plugin_root . '/' . $rel_file ) );
	assert_ability( $lines > 0 && $lines <= 500, "{$rel_file} stays <= 500 lines ({$lines}L)" );
}

// 2. Dual-channel registration (WP 6.9+ Core Abilities API + wpbee_connect_external_tools).
$expected_names = array(
	'wpicp/compliance-status',
	'wpicp/ad-law-scan',
	'wpicp/filing-get',
	'wpicp/filing-update',
);
assert_ability( isset( $GLOBALS['_test_ability_categories']['wpicp'] ), 'Registers wpicp ability category' );
assert_ability( $expected_names === array_keys( $GLOBALS['_test_abilities'] ), 'Registers exact 4 Core Abilities' );

$wpbee_tools = apply_filters( 'wpbee_connect_external_tools', array() );
assert_ability( $expected_names === array_keys( $wpbee_tools ), 'Registers exact 4 tools keyed by name on wpbee_connect_external_tools' );

foreach ( $expected_names as $tname ) {
	$core = $GLOBALS['_test_abilities'][ $tname ];
	$ext  = $wpbee_tools[ $tname ];
	assert_ability( 'wpicp' === $ext['category'] && 'wpicp' === $core['category'], "{$tname} uses category wpicp" );
	assert_ability( is_string( $ext['label'] ) && '' !== trim( $ext['label'] ), "{$tname} has non-empty label" );
	assert_ability( is_string( $ext['description'] ) && '' !== trim( $ext['description'] ), "{$tname} has non-empty description" );
	assert_ability( 'object' === ( $ext['input_schema']['type'] ?? '' ) && false === ( $ext['input_schema']['additionalProperties'] ?? true ), "{$tname} enforces object input_schema with additionalProperties=false" );
	assert_ability( is_bool( $ext['annotations']['readonly'] ) && is_bool( $ext['annotations']['destructive'] ) && is_bool( $ext['annotations']['idempotent'] ) && is_bool( $ext['annotations']['requires_confirm'] ), "{$tname} has boolean annotations" );
	assert_ability( true === ( $core['meta']['public'] ?? false ) && true === ( $core['meta']['show_in_rest'] ?? false ), "{$tname} Core Ability is public in REST" );
}

assert_ability(
	false === $wpbee_tools['wpicp/filing-update']['annotations']['readonly']
	&& false === $wpbee_tools['wpicp/filing-update']['annotations']['destructive']
	&& true === $wpbee_tools['wpicp/filing-update']['annotations']['requires_confirm']
	&& true === ( $wpbee_tools['wpicp/filing-update']['input_schema']['properties']['dry_run']['default'] ?? false ),
	'wpicp/filing-update enforces requires_confirm=true, destructive=false (POST routing), and dry_run default=true'
);

$null_valid = apply_filters( 'wp_ability_validate_input', new WP_Error( 'invalid_type', 'not object' ), null, 'wpicp/compliance-status' );
assert_ability( true === $null_valid, 'wp_ability_validate_input permits null input on optional-input wpicp ability' );

$preset_map = array( 'wpicp/filing-get' => array( 'label' => 'Pinned' ) );
$merged_ext = apply_filters( 'wpbee_connect_external_tools', $preset_map );
assert_ability( 'Pinned' === ( $merged_ext['wpicp/filing-get']['label'] ?? '' ) && 4 === count( $merged_ext ), 'Preserves pre-existing tool entry on wpbee_connect_external_tools' );

// 3. Permission refusal matrix across roles.
$GLOBALS['_test_caps'] = array();
foreach ( $expected_names as $tname ) {
	$perm = call_user_func( $wpbee_tools[ $tname ]['permission_callback'], array() );
	$res  = call_user_func( $wpbee_tools[ $tname ]['execute_callback'], array() );
	assert_ability( false === $perm, "Unprivileged user denied permission_callback on {$tname}" );
	assert_ability( is_wp_error( $res ) && 403 === ( $res->get_error_data()['status'] ?? 0 ), "Unprivileged user receives 403 WP_Error on {$tname}" );
}

$GLOBALS['_test_caps'] = array( 'edit_posts' => true );
assert_ability( true === call_user_func( $wpbee_tools['wpicp/ad-law-scan']['permission_callback'], array() ), 'Editor with edit_posts allowed on wpicp/ad-law-scan' );
assert_ability( false === call_user_func( $wpbee_tools['wpicp/compliance-status']['permission_callback'], array() ), 'Editor denied on wpicp/compliance-status' );
assert_ability( false === call_user_func( $wpbee_tools['wpicp/filing-get']['permission_callback'], array() ), 'Editor denied on wpicp/filing-get' );
assert_ability( false === call_user_func( $wpbee_tools['wpicp/filing-update']['permission_callback'], array() ), 'Editor denied on wpicp/filing-update' );

$GLOBALS['_test_posts'][91] = (object) array(
	'ID'           => 91,
	'post_title'   => '私密草稿',
	'post_excerpt' => '',
	'post_content' => '<p>全网第一</p>',
	'post_status'  => 'private',
);
$priv_deny = call_user_func( $wpbee_tools['wpicp/ad-law-scan']['execute_callback'], array( 'post_id' => 91 ) );
assert_ability( is_wp_error( $priv_deny ) && 403 === ( $priv_deny->get_error_data()['status'] ?? 0 ), 'Editor without private-post capability is denied 403 on private post_id' );

// 4. Offline Ad-Law scan: trigger hits, risk levels, safe compounds zero false-positive, zero HTTP & zero DB writes.
$writes_before = $GLOBALS['_test_option_write_count'];
$http_before   = $GLOBALS['_test_http_call_count'];

$hit_scan = call_user_func(
	$wpbee_tools['wpicp/ad-law-scan']['execute_callback'],
	array( 'content' => '本方案采用国家级架构，价格 < 99 元，全网第一且100%有效！' )
);
assert_ability( is_array( $hit_scan ) && false === $hit_scan['clean'] && 3 === $hit_scan['count'], 'Detects all 3 triggers in plain text with < character' );
assert_ability( 'high' === $hit_scan['highest_risk_level'] && 'offline' === $hit_scan['mode'], 'Reports high risk level and offline mode' );
$found_terms = array_column( $hit_scan['findings'], 'term' );
assert_ability( in_array( '国家级', $found_terms, true ) && in_array( '全网第一', $found_terms, true ) && in_array( '100%有效', $found_terms, true ), 'Returns exact matched trigger terms' );
foreach ( $hit_scan['findings'] as $f ) {
	assert_ability(
		in_array( $f['risk_level'], array( 'high', 'medium' ), true )
		&& '' !== $f['excerpt']
		&& ! empty( $f['suggestions'] ),
		"Finding {$f['term']} includes risk_level, excerpt, and suggestions"
	);
}

$clean_scan = call_user_func(
	$wpbee_tools['wpicp/ad-law-scan']['execute_callback'],
	array( 'content' => '我们在第一时间完成第一步部署，为每条记录分配唯一标识符，提供稳定可靠的企业级服务。' )
);
assert_ability( is_array( $clean_scan ) && true === $clean_scan['clean'] && 0 === $clean_scan['count'] && 'none' === $clean_scan['highest_risk_level'], 'Normal compliant prose with safe compounds produces zero false positives' );

$GLOBALS['_test_posts'][42] = (object) array(
	'ID'           => 42,
	'post_title'   => '年度产品介绍',
	'post_excerpt' => '第一时间响应客户需求',
	'post_content' => '<!-- 永久免费 --><script>var s="最佳";</script><div id="intro"><p>业内独一无二的设计</p></div>',
	'post_status'  => 'publish',
);
$post_scan = call_user_func( $wpbee_tools['wpicp/ad-law-scan']['execute_callback'], array( 'post_id' => 42 ) );
assert_ability( is_array( $post_scan ) && 1 === $post_scan['count'] && '独一无二' === $post_scan['findings'][0]['term'], 'post_id scan strips script/comments, ignores safe excerpt, and locates trigger' );

$missing_post = call_user_func( $wpbee_tools['wpicp/ad-law-scan']['execute_callback'], array( 'post_id' => 9999 ) );
assert_ability( is_wp_error( $missing_post ) && 404 === ( $missing_post->get_error_data()['status'] ?? 0 ), 'Non-existent post_id returns 404 WP_Error' );

$empty_scan_req = call_user_func( $wpbee_tools['wpicp/ad-law-scan']['execute_callback'], array() );
assert_ability( is_wp_error( $empty_scan_req ) && 400 === ( $empty_scan_req->get_error_data()['status'] ?? 0 ), 'Missing both post_id and content returns 400 WP_Error' );

assert_ability( $writes_before === $GLOBALS['_test_option_write_count'], 'wpicp/ad-law-scan performs zero database writes' );
assert_ability( $http_before === $GLOBALS['_test_http_call_count'], 'wpicp/ad-law-scan performs zero external HTTP requests' );

// 5. Compliance status, filing-get, and filing-update (dry_run default, validation, commit, multisite lock).
$GLOBALS['_test_caps'] = array( 'manage_options' => true, 'edit_posts' => true );

\WenPai\ICP\Options\SettingsStore::save_site(
	array(
		'icp_number'           => '京ICP备2021008888号-1',
		'province_abbr'        => '京',
		'public_security_code' => '11010802030294',
		'company_legal_name'   => '文派（北京）科技有限公司',
		'auto_footer'          => false,
	)
);
update_option(
	\WenPai\ICP\Rest\AuditController::SUMMARY_OPTION,
	array(
		'last_scan_at'  => 1796630000,
		'scanned_posts' => 28,
		'total_hits'    => 3,
	)
);

$status_res = call_user_func( $wpbee_tools['wpicp/compliance-status']['execute_callback'], array() );
assert_ability(
	'single' === $status_res['source']
	&& '京ICP备2021008888号-1' === $status_res['icp_number']
	&& '京公网安备11010802030294号' === $status_res['police_number']
	&& '文派（北京）科技有限公司' === $status_res['company_name']
	&& false === $status_res['show_footer']
	&& 28 === $status_res['ad_law_audit']['scanned_posts']
	&& 3 === $status_res['ad_law_audit']['total_hits'],
	'wpicp/compliance-status returns filing fields, show_footer switch, and recent Ad-Law scan stats'
);

$get_single = call_user_func( $wpbee_tools['wpicp/filing-get']['execute_callback'], array() );
assert_ability( 'single' === $get_single['source'] && '京ICP备2021008888号-1' === $get_single['icp_number'], 'wpicp/filing-get reports source=single on single-site' );

$bad_field = call_user_func( $wpbee_tools['wpicp/filing-update']['execute_callback'], array( 'allow_subsite_override' => true ) );
assert_ability( is_wp_error( $bad_field ) && 'wpicp_field_forbidden' === $bad_field->get_error_code(), 'Rejects non-whitelisted field on wpicp/filing-update' );

$bad_icp = call_user_func( $wpbee_tools['wpicp/filing-update']['execute_callback'], array( 'icp_number' => 'INVALID-ICP-999' ) );
assert_ability( is_wp_error( $bad_icp ) && 'wpicp_invalid_icp_number' === $bad_icp->get_error_code(), 'Rejects malformed ICP number' );

$bad_police = call_user_func( $wpbee_tools['wpicp/filing-update']['execute_callback'], array( 'police_number' => '粤公网安备12345号' ) );
assert_ability( is_wp_error( $bad_police ) && 'wpicp_invalid_police_number' === $bad_police->get_error_code(), 'Rejects non-14-digit police filing number' );

$writes_pre_dry = $GLOBALS['_test_option_write_count'];
$dry_res        = call_user_func(
	$wpbee_tools['wpicp/filing-update']['execute_callback'],
	array(
		'icp_number'    => '粤ICP备2023091240号-2',
		'police_number' => '粤公网安备44010602008899号',
		'company_name'  => '文派（广州）网络有限公司',
		'show_footer'   => true,
	)
);
assert_ability(
	is_array( $dry_res )
	&& true === $dry_res['dry_run']
	&& false === $dry_res['saved']
	&& 4 === $dry_res['changed_count']
	&& '京ICP备2021008888号-1' === $dry_res['diff']['icp_number']['from']
	&& '粤ICP备2023091240号-2' === $dry_res['diff']['icp_number']['to']
	&& '粤公网安备44010602008899号' === $dry_res['diff']['police_number']['to'],
	'wpicp/filing-update defaults to dry_run=true and computes exact before/after diff'
);
assert_ability( $writes_pre_dry === $GLOBALS['_test_option_write_count'], 'Default dry_run=true performs zero database writes' );
assert_ability( '京ICP备2021008888号-1' === \WenPai\ICP\Options\SettingsStore::effective()['icp_number'], 'Stored settings remain unchanged after dry_run=true' );

$commit_res   = call_user_func(
	$wpbee_tools['wpicp/filing-update']['execute_callback'],
	array(
		'icp_number'    => '粤ICP备2023091240号-2',
		'police_number' => '粤公网安备44010602008899号',
		'company_name'  => '文派（广州）网络有限公司',
		'show_footer'   => true,
		'dry_run'       => false,
	)
);
$after_commit = \WenPai\ICP\Options\SettingsStore::effective();
assert_ability(
	is_array( $commit_res )
	&& false === $commit_res['dry_run']
	&& true === $commit_res['saved']
	&& '粤ICP备2023091240号-2' === $after_commit['icp_number']
	&& '粤公网安备44010602008899号' === $after_commit['public_security_number']
	&& '44010602008899' === $after_commit['public_security_code']
	&& '文派（广州）网络有限公司' === $after_commit['company_legal_name']
	&& true === $after_commit['auto_footer'],
	'Explicit dry_run=false persists all 4 whitelisted filing fields accurately'
);

// 6. Multisite inheritance, subsite override preservation, and network lock 403 refusal.
$GLOBALS['_test_is_multisite'] = true;
$GLOBALS['_test_blog_id']      = 2;
delete_option( \WenPai\ICP\Options\SettingsStore::OPTION_SITE );

\WenPai\ICP\Options\SettingsStore::save_network(
	array(
		'icp_number'             => '沪ICP备2024000001号',
		'province_abbr'          => '沪',
		'public_security_code'   => '31011502001122',
		'company_legal_name'     => '文派控股集团有限公司',
		'auto_footer'            => true,
		'allow_subsite_override' => true,
	)
);

$ms_inherited = call_user_func( $wpbee_tools['wpicp/filing-get']['execute_callback'], array() );
assert_ability( 'network_inherited' === $ms_inherited['source'] && '沪ICP备2024000001号' === $ms_inherited['icp_number'], 'Multisite subsite without local option reports source=network_inherited' );

$sub_update    = call_user_func(
	$wpbee_tools['wpicp/filing-update']['execute_callback'],
	array(
		'icp_number' => '沪ICP备2024000001号-2',
		'dry_run'    => false,
	)
);
$ms_overridden = call_user_func( $wpbee_tools['wpicp/filing-get']['execute_callback'], array() );
assert_ability(
	! is_wp_error( $sub_update )
	&& 'subsite_override' === $ms_overridden['source']
	&& '沪ICP备2024000001号-2' === $ms_overridden['icp_number']
	&& '文派控股集团有限公司' === $ms_overridden['company_name']
	&& true === $ms_overridden['show_footer'],
	'Multisite subsite override updates icp_number while preserving inherited network fields'
);

\WenPai\ICP\Options\SettingsStore::save_network( array( 'allow_subsite_override' => false ) );
$ms_locked_get = call_user_func( $wpbee_tools['wpicp/filing-get']['execute_callback'], array() );
assert_ability(
	'network_inherited' === $ms_locked_get['source']
	&& true === $ms_locked_get['network_locked']
	&& '沪ICP备2024000001号' === $ms_locked_get['icp_number'],
	'Locked multisite reports source=network_inherited and returns network settings'
);

$writes_pre_lock = $GLOBALS['_test_option_write_count'];
$locked_dry      = call_user_func( $wpbee_tools['wpicp/filing-update']['execute_callback'], array( 'icp_number' => '粤ICP备2023091240号-9' ) );
$locked_write    = call_user_func( $wpbee_tools['wpicp/filing-update']['execute_callback'], array( 'icp_number' => '粤ICP备2023091240号-9', 'dry_run' => false ) );
assert_ability(
	is_wp_error( $locked_dry )
	&& 'wpicp_network_locked' === $locked_dry->get_error_code()
	&& 403 === ( $locked_dry->get_error_data()['status'] ?? 0 ),
	'Locked multisite refuses dry_run subsite override with 403 wpicp_network_locked'
);
assert_ability(
	is_wp_error( $locked_write )
	&& 'wpicp_network_locked' === $locked_write->get_error_code()
	&& 403 === ( $locked_write->get_error_data()['status'] ?? 0 )
	&& $writes_pre_lock === $GLOBALS['_test_option_write_count'],
	'Locked multisite refuses dry_run=false subsite override with 403 and zero DB writes'
);

if ( $failed > 0 ) {
	fwrite( STDERR, "FAILED: {$failed} failed, {$passed} passed\n" );
	exit( 1 );
}

echo "PASS: unit-wpicp-abilities ({$passed} assertions, 0 failed)\n";
