<?php

// -----------------------------------------------------------------------------
// 9. AccessMonitor, WordYeahClient, and CertificateWatermark
// -----------------------------------------------------------------------------
wpicp_assert( \WenPai\ICP\Compliance\AccessMonitor::ip_in_rule( '47.115.120.18', '47.115.120.18' ), 'Exact IPv4 match passes' );
wpicp_assert( \WenPai\ICP\Compliance\AccessMonitor::ip_in_rule( '47.115.120.88', '47.115.120.0/24' ), 'IPv4 CIDR /24 match passes' );
wpicp_assert( ! \WenPai\ICP\Compliance\AccessMonitor::ip_in_rule( '104.21.12.34', '47.115.120.0/24' ), 'Out-of-range IPv4 fails CIDR match' );
wpicp_assert( \WenPai\ICP\Compliance\AccessMonitor::ip_in_rule( '2408:4005:100::12', '2408:4005:100::/48' ), 'IPv6 CIDR /48 match passes' );

$home_cfg  = \WenPai\ICP\Options\SettingsStore::normalize(
	array(
		'icp_number'         => '粤ICP备2023091240号-1',
		'icp_site_name'      => '文派示例站',
		'company_legal_name' => '文派科技有限公司',
	)
);
$good_html = '<!doctype html><html><head><title>文派示例站 - 首页</title></head><body><footer><a href="https://beian.miit.gov.cn/">粤ICP备2023091240号-1</a></footer></body></html>';
$home_ok   = \WenPai\ICP\Compliance\AccessMonitor::inspect_homepage_html( $good_html, 200, 62, $home_cfg );
wpicp_assert( true === $home_ok['ok'] && 4 === $home_ok['passed'], 'Valid homepage HTML passes all 4 MIIT checks' );

$legacy_link_html = '<!doctype html><html><head><title>文派示例站</title></head><body><a href="http://www.miitbeian.gov.cn/">粤ICP备2023091240号-1</a></body></html>';
$home_bad_link    = \WenPai\ICP\Compliance\AccessMonitor::inspect_homepage_html( $legacy_link_html, 200, 70, $home_cfg );
wpicp_assert( false === $home_bad_link['ok'] && 'bad' === $home_bad_link['checks'][2]['state'], 'Deprecated miitbeian.gov.cn link fails miit_link check' );

$blocked_html = '<!doctype html><html><head><title>提示</title></head><body>该域名因未备案被阻断访问</body></html>';
$home_blocked = \WenPai\ICP\Compliance\AccessMonitor::inspect_homepage_html( $blocked_html, 200, 30, $home_cfg );
wpicp_assert( false === $home_blocked['ok'] && 'bad' === $home_blocked['checks'][0]['state'], 'Cloud block splash page fails HTTP reachability check' );

$keepalive_doc = \WenPai\ICP\Compliance\AccessMonitor::generate_keepalive_html( $home_cfg );
wpicp_assert(
	false !== strpos( $keepalive_doc, '<title>文派示例站</title>' )
	&& false !== strpos( $keepalive_doc, '粤ICP备2023091240号-1' )
	&& false !== strpos( $keepalive_doc, 'https://beian.miit.gov.cn/' ),
	'Generated standalone keepalive index.html contains site title, ICP number, and MIIT URL'
);

// WordYeah remote ruleset payload sanitization, merging, and group filtering.
$wy_parsed = \WenPai\ICP\Compliance\WordYeahClient::sanitize_payload(
	array(
		'version'        => '2026.11',
		'terms'          => array(
			'无言远程测试词' => array(
				'category'    => 'regulated',
				'suggestions' => array( '合规表述' ),
			),
		),
		'safe_compounds' => array( '远程安全词组' ),
	)
);
wpicp_assert( '2026.11' === $wy_parsed['version'] && isset( $wy_parsed['terms']['无言远程测试词'] ), 'WordYeahClient sanitizes remote JSON payload cleanly' );

update_option(
	\WenPai\ICP\Compliance\WordYeahClient::CACHE_OPTION,
	array(
		'version'        => $wy_parsed['version'],
		'synced_at'      => '2026-11-22 10:00',
		'etag'           => '"wy-2026-11"',
		'terms'          => $wy_parsed['terms'],
		'safe_compounds' => $wy_parsed['safe_compounds'],
		'source'         => 'wordyeah-remote',
	)
);
\WenPai\ICP\Options\SettingsStore::save_site(
	array(
		'ad_law_remote_sync' => true,
		'ad_law_rule_groups' => array( 'absolute', 'promise', 'authority' ),
	)
);
$hits_without_reg = wpicp_scan_ad_law_html( '<p>包含无言远程测试词的内容</p>' );
wpicp_assert( 0 === count( $hits_without_reg ), 'Regulated category remote term is skipped when regulated group is unchecked' );

\WenPai\ICP\Options\SettingsStore::save_site(
	array(
		'ad_law_rule_groups' => array( 'absolute', 'promise', 'authority', 'regulated' ),
	)
);
$hits_with_reg = wpicp_scan_ad_law_html( '<p>包含无言远程测试词的内容</p>' );
wpicp_assert( 1 === count( $hits_with_reg ) && 'regulated' === $hits_with_reg[0]['category'], 'Regulated category remote term triggers when regulated group is enabled' );

// CertificateWatermark template interpolation & frontend output URL/anti-save attrs.
$wm_resolved = \WenPai\ICP\Media\CertificateWatermark::resolve_text( '仅供 {site_name} ({domain}) 于 {date} 使用', $home_cfg );
wpicp_assert(
	false !== strpos( $wm_resolved, '文派示例站' ) && false !== strpos( $wm_resolved, 'example.com' ),
	'CertificateWatermark interpolates {site_name}, {domain}, and {date}'
);
\WenPai\ICP\Options\SettingsStore::save_site(
	array(
		'cert_watermark_enabled' => true,
		'cert_watermark_engine'  => 'server',
		'cert_anti_save'         => true,
	)
);
$wm_certs_html = do_test_shortcode( 'wpicp_certificates' );
if ( \WenPai\ICP\Media\CertificateWatermark::gd_available() ) {
	wpicp_assert(
		false !== strpos( $wm_certs_html, 'wpicp/v1/certificate/42' )
		&& false !== strpos( $wm_certs_html, 'data-wpicp-anti-save="1"' ),
		'Certificate gallery routes image through server watermark REST endpoint and sets anti-save attribute'
	);
} else {
	wpicp_assert(
		false !== strpos( $wm_certs_html, 'https://example.com/uploads/img-42-full.png' )
		&& false !== strpos( $wm_certs_html, 'data-wpicp-anti-save="1"' ),
		'Certificate gallery falls back cleanly to attachment URL when GD is unavailable and sets anti-save attribute'
	);
}

// Public Certificates Directory & 4 Native Gutenberg Blocks.
\WenPai\ICP\Options\SettingsStore::save_site(
	array(
		'certificates' => array(
			array(
				'image_id'   => 42,
				'title'      => '企业营业执照副本',
				'type'       => '营业执照',
				'number'     => '91440106MA9W00001X',
				'expires_at' => '',
				'visible'    => true,
			),
			array(
				'image_id'   => 43,
				'title'      => '食品经营许可证',
				'type'       => '食品经营许可',
				'number'     => 'JY14401060008888',
				'expires_at' => '2029-12-31',
				'visible'    => true,
			),
			array(
				'image_id'   => 44,
				'title'      => '软件著作权登记证书',
				'type'       => '软件著作权',
				'number'     => '2025SR0123456',
				'expires_at' => '',
				'visible'    => true,
			),
		),
	)
);
$dir_html = \WenPai\ICP\Blocks\ComplianceBlocks::render_certificates_directory_block(
	array(
		'columns'     => 3,
		'showHeader'  => true,
		'showFilters' => true,
		'showBadges'  => true,
	)
);
wpicp_assert(
	false !== strpos( $dir_html, 'data-wpicp-cert-dir="1"' )
	&& false !== strpos( $dir_html, '食品经营许可' )
	&& false !== strpos( $dir_html, '软件著作权' )
	&& false !== strpos( $dir_html, 'data-wpicp-dir-prev' )
	&& false === strpos( $dir_html, 'style=' ),
	'Certificates directory block renders custom categories, filters, prev/next dialog, and zero inline styles'
);

$field_block_html = \WenPai\ICP\Blocks\ComplianceBlocks::render_filing_field_block(
	array(
		'field'  => 'icp',
		'prefix' => '备案号：',
	)
);
wpicp_assert(
	false !== strpos( $field_block_html, '备案号：' )
	&& false !== strpos( $field_block_html, 'https://beian.miit.gov.cn/' ),
	'Single filing-field block renders prefix and official MIIT link'
);

$bar_with_cert_link = do_test_shortcode( 'wpicp' );
wpicp_assert(
	false !== strpos( $bar_with_cert_link, '?page_id=18' ),
	'Compliance bar renders bound certificates directory page link when certificates_page is set'
);

// -----------------------------------------------------------------------------
// 11. Optional Feature Module Switches (Plan A: 3 -> 5 Dynamic Tabs & Gating)
// -----------------------------------------------------------------------------
wpicp_assert(
	'settings' === \WenPai\ICP\Admin\AdminPage::normalize_tab( 'filing' )
	&& 'settings' === \WenPai\ICP\Admin\AdminPage::normalize_tab( 'display' )
	&& 'settings' === \WenPai\ICP\Admin\AdminPage::normalize_tab( 'modules' ),
	'Legacy filing/display/modules tab aliases resolve to settings'
);

$fresh_shell   = \WenPai\ICP\Admin\AdminPage::shell_args( 'overview', array(), \WenPai\ICP\Options\SettingsStore::defaults() );
$fresh_tab_ids = array_column( $fresh_shell['tabs'], 'id' );
wpicp_assert(
	array( 'overview', 'settings', 'tools' ) === $fresh_tab_ids,
	'Fresh defaults show only 3 core tabs (overview, settings, tools)'
);

$badges_only_shell = \WenPai\ICP\Admin\AdminPage::shell_args(
	'overview',
	array(),
	array_merge( \WenPai\ICP\Options\SettingsStore::defaults(), array( 'module_badges' => true ) )
);
wpicp_assert(
	array( 'overview', 'settings', 'badges', 'tools' ) === array_column( $badges_only_shell['tabs'], 'id' ),
	'Enabling module_badges reveals the badges tab (4 tabs)'
);

$all_mods_shell = \WenPai\ICP\Admin\AdminPage::shell_args(
	'overview',
	array(),
	array_merge(
		\WenPai\ICP\Options\SettingsStore::defaults(),
		array(
			'module_badges' => true,
			'module_access' => true,
			'module_adlaw'  => true,
		)
	)
);
wpicp_assert(
	array( 'overview', 'settings', 'badges', 'audit', 'tools' ) === array_column( $all_mods_shell['tabs'], 'id' ),
	'Enabling all optional modules reveals all 5 tabs'
);

// Disabling module_badges explicitly must stay false even when certificates/badges data exist, and suppress output non-destructively.
\WenPai\ICP\Options\SettingsStore::save_site( array( 'module_badges' => false ) );
$after_disable = \WenPai\ICP\Options\SettingsStore::effective();
wpicp_assert(
	false === $after_disable['module_badges'] && 3 === count( $after_disable['certificates'] ),
	'Explicit module_badges=false persists while preserving stored certificates data'
);
wpicp_assert( '' === do_test_shortcode( 'wpicp_badges' ), '[wpicp_badges] outputs empty when module_badges is off' );
wpicp_assert( '' === do_test_shortcode( 'wpicp_certificates' ), '[wpicp_certificates] outputs empty when module_badges is off' );

\WenPai\ICP\Options\SettingsStore::save_site( array( 'module_badges' => true ) );
wpicp_assert( false !== strpos( do_test_shortcode( 'wpicp_certificates' ), 'wpicp-certificates' ), 'Re-enabling module_badges restores certificate output immediately' );

// -----------------------------------------------------------------------------
// 12. WPMind Semantic Review & Ecosystem Integration (M2-4)
// -----------------------------------------------------------------------------
// 12a. Default settings keep ai_engine=offline and ai_review_enabled=false; syncs both keys.
$wpmind_defaults = \WenPai\ICP\Options\SettingsStore::defaults();
wpicp_assert(
	'offline' === $wpmind_defaults['ai_engine'] && false === $wpmind_defaults['ai_review_enabled'],
	'Defaults keep ai_engine=offline and ai_review_enabled=false'
);

\WenPai\ICP\Options\SettingsStore::save_site(
	array(
		'module_adlaw'      => true,
		'ad_law_enabled'    => true,
		'ai_review_enabled' => true,
	)
);
$cfg_ai_on = \WenPai\ICP\Options\SettingsStore::effective();
wpicp_assert(
	'wpmind' === $cfg_ai_on['ai_engine'] && true === $cfg_ai_on['ai_review_enabled'],
	'Saving ai_review_enabled=true syncs ai_engine to wpmind'
);

\WenPai\ICP\Options\SettingsStore::save_site( array( 'ai_engine' => 'offline' ) );
$cfg_ai_off = \WenPai\ICP\Options\SettingsStore::effective();
wpicp_assert(
	'offline' === $cfg_ai_off['ai_engine'] && false === $cfg_ai_off['ai_review_enabled'],
	'Saving ai_engine=offline syncs ai_review_enabled to false'
);

// 12b. Offline-only fallback when WPMind is disabled or unavailable.
$review_html = '<p>本产品采用全网最低定价，同时引用历史文献中关于“世界第一高峰珠穆朗玛峰”的地理表述。</p>';
$offline_raw = \WenPai\ICP\Compliance\AdLawScanner::scan_html( $review_html );
wpicp_assert( 2 === count( $offline_raw ), 'Offline scanner detects both 全网最低 and 世界第一 candidates' );

$fallback_disabled = \WenPai\ICP\Compliance\AdLawScanner::scan_with_review( $review_html );
wpicp_assert(
	2 === count( $fallback_disabled ) && ! isset( $fallback_disabled[0]['ai_reviewed'] ),
	'scan_with_review returns untouched offline hits when ai_engine is offline'
);

\WenPai\ICP\Options\SettingsStore::save_site( array( 'ai_engine' => 'wpmind' ) );
$fallback_unavail = \WenPai\ICP\Compliance\AdLawScanner::scan_with_review( $review_html );
wpicp_assert(
	2 === count( $fallback_unavail ) && ! isset( $fallback_unavail[0]['ai_reviewed'] ),
	'scan_with_review falls back cleanly to offline hits when WPMind is unavailable'
);

// 12c. Capability gate & status payload reflect missing vs available states.
$gate_missing = \WenPai\ICP\Compliance\WpmindReviewer::choice_gate();
wpicp_assert( true === $gate_missing['disabled'] && '推荐' === $gate_missing['hint'], 'choice_gate disables wpmind with 推荐 hint when missing' );

// 12d. Semantic review path via wpmind_structured filter (verifies context=wpicp_adlaw, filters false positive, enriches violation).
$captured_context = '';
$captured_schema  = array();
add_filter(
	'wpmind_is_available',
	static function () {
		return true;
	}
);
add_filter(
	'wpmind_structured',
	static function ( $fallback, $messages, $schema, $opts ) use ( &$captured_context, &$captured_schema ) {
		unset( $fallback, $messages );
		$captured_context = isset( $opts['context'] ) ? (string) $opts['context'] : '';
		$captured_schema  = is_array( $schema ) ? $schema : array();
		return array(
			'data' => array(
				'items' => array(
					array(
						'index'        => 0,
						'is_violation' => true,
						'confidence'   => 'high',
						'reason'       => '商业促销语境中使用绝对化最低价宣传',
						'suggestion'   => '限时诚意价',
					),
					array(
						'index'        => 1,
						'is_violation' => false,
						'confidence'   => 'high',
						'reason'       => '客观地理事实陈述，非商业广告宣传',
						'suggestion'   => '',
					),
				),
			),
		);
	},
	10,
	4
);

$gate_avail = \WenPai\ICP\Compliance\WpmindReviewer::choice_gate();
$stat_avail = \WenPai\ICP\Compliance\WpmindReviewer::status_payload();
wpicp_assert( false === $gate_avail['disabled'] && '' === $gate_avail['hint'], 'choice_gate enables wpmind option when WPMind is available' );
wpicp_assert( 'ok' === $stat_avail['level'] && '已就绪' === $stat_avail['text'], 'status_payload reports ok/已就绪 when WPMind is available' );

$reviewed_hits = apply_filters( 'wenpai_ad_law_scan', array(), $review_html, array() );
wpicp_assert( 'wpicp_adlaw' === $captured_context, 'WpmindReviewer passes context=wpicp_adlaw for usage attribution' );
wpicp_assert( isset( $captured_schema['properties']['items'] ), 'WpmindReviewer passes structured items JSON Schema' );
wpicp_assert(
	1 === count( $reviewed_hits )
	&& '全网最低' === $reviewed_hits[0]['term']
	&& true === $reviewed_hits[0]['ai_reviewed']
	&& 'violation' === $reviewed_hits[0]['ai_verdict']
	&& 'high' === $reviewed_hits[0]['ai_confidence']
	&& '限时诚意价' === $reviewed_hits[0]['suggestions'][0],
	'Semantic review filters out factual false positive and enriches genuine violation with AI suggestion'
);

$kept_fp = \WenPai\ICP\Compliance\AdLawScanner::scan_with_review( $review_html, array(), array( 'keep_false_positives' => true ) );
wpicp_assert(
	2 === count( $kept_fp ) && 'false_positive' === $kept_fp[1]['ai_verdict'],
	'keep_false_positives retains non-violations tagged with ai_verdict=false_positive'
);

// 12e. Fallback on WP_Error from wpmind_structured.
remove_all_filters( 'wpmind_structured' );
add_filter(
	'wpmind_structured',
	static function () {
		return new WP_Error( 'wpmind_timeout', 'Upstream timeout' );
	},
	10,
	4
);
$error_fallback = \WenPai\ICP\Compliance\AdLawScanner::scan_with_review( $review_html );
wpicp_assert(
	2 === count( $error_fallback ) && ! isset( $error_fallback[0]['ai_reviewed'] ),
	'WP_Error from wpmind_structured falls back cleanly to original offline findings'
);

// 12f. Fallback to wpmind_chat (JSON mode with markdown code fence) when wpmind_structured is absent.
remove_all_filters( 'wpmind_structured' );
$chat_context = '';
add_filter(
	'wpmind_chat',
	static function ( $fallback, $messages, $opts ) use ( &$chat_context ) {
		unset( $fallback, $messages );
		$chat_context = isset( $opts['context'] ) ? (string) $opts['context'] : '';
		return array(
			'content' => "```json\n{\"items\":[{\"index\":0,\"is_violation\":true,\"confidence\":\"medium\",\"reason\":\"促销绝对化\",\"suggestion\":\"诚意价\"},{\"index\":1,\"is_violation\":false,\"confidence\":\"high\",\"reason\":\"客观陈述\"}]}\n```",
		);
	},
	10,
	3
);
$chat_reviewed = \WenPai\ICP\Compliance\AdLawScanner::scan_with_review( $review_html );
wpicp_assert(
	'wpicp_adlaw' === $chat_context && 1 === count( $chat_reviewed ) && '全网最低' === $chat_reviewed[0]['term'],
	'wpmind_chat fallback decodes fenced JSON and filters false positive cleanly'
);

remove_all_filters( 'wpmind_chat' );
remove_all_filters( 'wpmind_is_available' );

// 12g. wpmind_ecosystem_integrations output when enabled vs disabled.
$eco_enabled = apply_filters(
	'wpmind_ecosystem_integrations',
	array(),
	array(
		'wpicp' => array(
			'requests' => 7,
			'tokens'   => 1280,
		),
	)
);
wpicp_assert(
	1 === count( $eco_enabled )
	&& 'wpicp' === $eco_enabled[0]['slug']
	&& true === $eco_enabled[0]['active']
	&& '广告法语义复核' === $eco_enabled[0]['feature']
	&& 7 === $eco_enabled[0]['requests']
	&& 1280 === $eco_enabled[0]['tokens']
	&& false !== strpos( $eco_enabled[0]['settings_url'], 'tab=audit' )
	&& false !== strpos( $eco_enabled[0]['settings_url'], 'section=adlaw' ),
	'wpmind_ecosystem_integrations registers active WPICP entry when AI review is enabled'
);

// Updating an existing pre-populated wpicp entry must not duplicate it.
$eco_dedup = apply_filters(
	'wpmind_ecosystem_integrations',
	array(
		array(
			'slug'   => 'wpslug',
			'name'   => '文派别名',
			'active' => true,
		),
		array(
			'slug'    => 'wpicp',
			'name'    => 'Old Placeholder',
			'feature' => '旧文案',
			'active'  => true,
		),
	),
	array()
);
wpicp_assert(
	2 === count( $eco_dedup ) && '广告法语义复核' === $eco_dedup[1]['feature'],
	'wpmind_ecosystem_integrations updates existing wpicp entry in place without duplicating'
);

// Disabled ai_engine must not register an active entry and strips zero-request placeholders.
\WenPai\ICP\Options\SettingsStore::save_site( array( 'ai_engine' => 'offline' ) );
$eco_disabled = apply_filters(
	'wpmind_ecosystem_integrations',
	array(
		array(
			'slug'     => 'wpicp',
			'name'     => 'Stale',
			'requests' => 0,
			'active'   => true,
		),
	),
	array()
);
wpicp_assert( 0 === count( $eco_disabled ), 'wpmind_ecosystem_integrations omits wpicp when AI review is disabled' );

// Turning off module_adlaw while ai_engine=wpmind also marks integration inactive.
\WenPai\ICP\Options\SettingsStore::save_site(
	array(
		'ai_engine'    => 'wpmind',
		'module_adlaw' => false,
	)
);
$eco_mod_off = apply_filters( 'wpmind_ecosystem_integrations', array(), array() );
wpicp_assert( 0 === count( $eco_mod_off ), 'wpmind_ecosystem_integrations returns empty when module_adlaw is disabled' );
