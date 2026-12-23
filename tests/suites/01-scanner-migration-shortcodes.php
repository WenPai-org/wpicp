<?php

// -----------------------------------------------------------------------------
// 1. Ad-Law Offline Scanner Tests
// -----------------------------------------------------------------------------
$dict = \WenPai\ICP\Compliance\AdLawScanner::dictionary();
wpicp_assert( 45 === count( $dict ), 'Built-in Ad-Law dictionary has 45 expressions' );
wpicp_assert( 30 === count( \WenPai\ICP\Compliance\AdLawScanner::safe_compounds() ), 'Built-in safe compounds list has 30 expressions' );

foreach ( $dict as $term => $meta ) {
	$hits = wpicp_scan_ad_law_html( '<p>测试文案：' . $term . '</p>' );
	wpicp_assert( 1 === count( $hits ) && $hits[0]['term'] === $term, "Detects trigger term: {$term}" );
}

foreach ( \WenPai\ICP\Compliance\AdLawScanner::safe_compounds() as $safe ) {
	$hits = wpicp_scan_ad_law_html( '<p>我们在' . $safe . '完成了部署。</p>' );
	wpicp_assert( 0 === count( $hits ), "Safe compound produces zero false positives: {$safe}" );
}

// Fresh install defaults keep optional Ad-Law module disabled until explicitly enabled.
wpicp_assert( ! \WenPai\ICP\Compliance\AdLawScanner::is_enabled(), 'Ad-Law module is disabled by default on fresh install' );
wpicp_assert( 0 === count( apply_filters( 'wenpai_ad_law_scan', array(), '<p>全网第一</p>', array() ) ), 'wenpai_ad_law_scan returns empty when module_adlaw is off' );

\WenPai\ICP\Options\SettingsStore::save_site( array( 'module_adlaw' => true ) );
wpicp_assert( \WenPai\ICP\Compliance\AdLawScanner::is_enabled(), 'Enabling module_adlaw activates AdLawScanner' );

// Script / style / comment stripping + attribute scanning + longest-match-first.
$complex_html = '<!-- 永久免费 --><script>var x = "全网最低";</script><style>.best{content:"最佳";}</style>'
	. '<div id="hero" data-bs-id="cta-1"><img alt="全网第一的方案" src="x.png"><input placeholder="第一时间获取"></div>';
$complex_hits = apply_filters( 'wenpai_ad_law_scan', array(), $complex_html, array() );
wpicp_assert( 1 === count( $complex_hits ), 'Strips script/style/comments, skips safe compound in placeholder, and matches的全网第一 once' );
wpicp_assert( '全网第一' === $complex_hits[0]['term'], 'Longest-term-first matches 全网第一 without double-firing 第一' );
wpicp_assert( false !== strpos( $complex_hits[0]['selector'], '[alt]' ), 'Attribute hit selector carries [alt]' );

// Custom allowlist neutralizes term.
$allowed_hits = apply_filters( 'wenpai_ad_law_scan', array(), '<p>全网第一品牌</p>', array( '全网第一品牌' ) );
wpicp_assert( 0 === count( $allowed_hits ), 'Caller allowlist masks custom phrase' );

// -----------------------------------------------------------------------------
// 2. ICP & MPS Parsers + HTTPS Preset Badges
// -----------------------------------------------------------------------------
$icp_parsed = \WenPai\ICP\Options\BadgeCatalog::parse_icp( ' 粤ICP备2023091240号-3 ' );
wpicp_assert( $icp_parsed['valid'] && '粤' === $icp_parsed['province'] && '粤ICP备2023091240号' === $icp_parsed['subject'] && '3' === $icp_parsed['sequence'], 'Parses ICP subject and -3 sequence' );

$mps_parsed = \WenPai\ICP\Options\BadgeCatalog::parse_mps( '粤公网安备 44010602000000号' );
wpicp_assert( $mps_parsed['valid'] && '粤' === $mps_parsed['province'] && '44010602000000' === $mps_parsed['code'], 'Extracts province and 14-digit code from full Wangan string' );
wpicp_assert( 'https://beian.mps.gov.cn/#/query/webSearch?code=44010602000000' === $mps_parsed['url'], 'Builds MPS query URL' );

foreach ( \WenPai\ICP\Options\BadgeCatalog::presets( true ) as $pkey => $pdata ) {
	wpicp_assert( 0 === strpos( $pdata['url'], 'https://' ), "Preset {$pkey} URL uses HTTPS" );
	wpicp_assert( is_file( $plugin_root . '/assets/images/' . $pdata['file'] ), "Preset {$pkey} image exists on disk" );
}
wpicp_assert( is_file( $plugin_root . '/assets/images/gongan.png' ), 'gongan.png exists on disk' );

// -----------------------------------------------------------------------------
// 3. Legacy `wpicp-license` 17-Option Migration & Auto-Takeover
// -----------------------------------------------------------------------------
$GLOBALS['_test_options']        = array();
$GLOBALS['_test_active_plugins'] = array( 'wpicp-license/wpicp-license.php' );

$legacy_seed = array(
	'wpicp_license'                => '京ICP备2021008888号-2',
	'wpicp_wangan'                 => '11010802030294',
	'wpicp_province'               => '京',
	'wpicp_company'                => '文派（北京）网络科技有限公司',
	'wpicp_email'                  => 'report@wenpai.org',
	'wpicp_phone'                  => '010-88886666',
	'wpicp_edi'                    => '京B2-20240099',
	'wpicp_app'                    => '京ICP备2021008888号-3A',
	'wpicp_miniapp'                => '京ICP备2021008888号-4X',
	'wpicp_certificates'           => array( array( 'image_id' => 42, 'title' => '电子营业执照' ) ),
	'wpicp_certificates_page'      => 18,
	'wpicp_badges'                 => array( array( 'image_id' => 55, 'url' => 'http://partner.example.com' ) ),
	'wpicp_selected_presets'       => array( 'miit', '12377', 'szcert' ),
	'wpicp_allow_subsite_override' => '1',
	'wpicp_default_image_size'     => 'full',
	'wpicp_custom_css_class'       => 'legacy-footer-cls',
	'wpicp_tab_visibility'         => array( 'wpicp_license_tab' => '1' ),
);
foreach ( $legacy_seed as $k => $v ) {
	$GLOBALS['_test_options'][ $k ] = $v;
}

\WenPai\ICP\Migration\LegacyMigrator::on_activate( false );

wpicp_assert( ! is_plugin_active( 'wpicp-license/wpicp-license.php' ), 'Auto-deactivates wpicp-license/wpicp-license.php after migration' );
wpicp_assert( \WenPai\ICP\Migration\LegacyMigrator::consume_takeover_notice(), 'Queues one-time legacy takeover notice' );

$migrated = \WenPai\ICP\Options\SettingsStore::effective();
wpicp_assert( '京ICP备2021008888号-2' === $migrated['icp_number'], 'Migrates wpicp_license' );
wpicp_assert( '11010802030294' === $migrated['public_security_code'], 'Migrates wpicp_wangan' );
wpicp_assert( '京公网安备11010802030294号' === $migrated['public_security_number'], 'Computes public_security_number' );
wpicp_assert( '文派（北京）网络科技有限公司' === $migrated['company_legal_name'], 'Migrates wpicp_company' );
wpicp_assert( '京B2-20240099' === $migrated['edi_number'], 'Migrates wpicp_edi' );
wpicp_assert( '京ICP备2021008888号-3A' === $migrated['app_number'], 'Migrates wpicp_app' );
wpicp_assert( '京ICP备2021008888号-4X' === $migrated['miniapp_number'], 'Migrates wpicp_miniapp' );
wpicp_assert( 1 === count( $migrated['certificates'] ) && 42 === $migrated['certificates'][0]['image_id'], 'Migrates wpicp_certificates' );
wpicp_assert( 18 === $migrated['certificates_page'], 'Migrates wpicp_certificates_page' );
wpicp_assert( 'https://partner.example.com' === $migrated['badges'][0]['url'], 'Upgrades http:// badge URL to https://' );
wpicp_assert( in_array( 'szcert', $migrated['selected_presets'], true ), 'Preserves legacy preset key szcert' );
wpicp_assert( 'full' === $migrated['default_image_size'], 'Migrates wpicp_default_image_size' );
wpicp_assert( 'legacy-footer-cls' === $migrated['custom_css_class'], 'Migrates wpicp_custom_css_class' );

// -----------------------------------------------------------------------------
// 4. Bidirectional Sync (`zh_cn_l10n_icp_num`, `cn_icp`, `cn_ga`)
// -----------------------------------------------------------------------------
wpicp_assert( '京ICP备2021008888号-2' === get_option( 'zh_cn_l10n_icp_num' ), 'Mirrors ICP to zh_cn_l10n_icp_num on save' );

update_option( 'zh_cn_l10n_icp_num', '沪ICP备2024099999号-1' );
$after_core = \WenPai\ICP\Options\SettingsStore::effective();
wpicp_assert( '沪ICP备2024099999号-1' === $after_core['icp_number'], 'External change to zh_cn_l10n_icp_num syncs into wpicp_settings' );
wpicp_assert( '沪ICP备2024099999号-1' === get_option( 'wpicp_license' ), 'External change to zh_cn_l10n_icp_num updates legacy mirror wpicp_license' );
wpicp_assert( '沪ICP备2024099999号-1' === get_option( 'cn_icp' ), 'External change to zh_cn_l10n_icp_num updates cn_icp' );

update_option( 'cn_ga', '沪公网安备 31011502008888号' );
$after_ga = \WenPai\ICP\Options\SettingsStore::effective();
wpicp_assert( '沪' === $after_ga['province_abbr'] && '31011502008888' === $after_ga['public_security_code'], 'External change to cn_ga syncs province and code into wpicp_settings' );

// -----------------------------------------------------------------------------
// 5. Shortcodes (12 Legacy + `[wpicp]`) & Zero Inline Styles
// -----------------------------------------------------------------------------
\WenPai\ICP\Options\SettingsStore::save_site(
	array(
		'aigc_number'      => '上海-生成式AI备20250088号',
		'algorithm_number' => '网信算备310115123456701240019号',
	)
);

$bar_html     = do_test_shortcode( 'wpicp', array( 'preset' => 'badges' ) );
$icp_sc       = do_test_shortcode( 'wpicp_license' );
$wangan_sc    = do_test_shortcode( 'wpicp_wangan' );
$prov_sc      = do_test_shortcode( 'wpicp_province' );
$prov_abbr_sc = do_test_shortcode( 'wpicp_p' );
$comp_sc      = do_test_shortcode( 'wpicp_company' );
$email_sc     = do_test_shortcode( 'wpicp_email' );
$phone_sc     = do_test_shortcode( 'wpicp_phone' );
$edi_sc       = do_test_shortcode( 'wpicp_edi' );
$app_sc       = do_test_shortcode( 'wpicp_app' );
$mini_sc      = do_test_shortcode( 'wpicp_miniapp' );
$certs_sc     = do_test_shortcode( 'wpicp_certificates' );
$badges_sc    = do_test_shortcode( 'wpicp_badges' );
$badges_no_p  = do_test_shortcode( 'wpicp_badges', array( 'preset' => 'false' ) );

wpicp_assert( false !== strpos( $bar_html, '沪ICP备2024099999号-1' ) && false !== strpos( $bar_html, '上海-生成式AI备20250088号' ), '[wpicp] renders ICP and AIGC filing numbers' );
wpicp_assert( false !== strpos( $icp_sc, 'https://beian.miit.gov.cn/' ), '[wpicp_license] links to MIIT HTTPS' );
wpicp_assert( false !== strpos( $wangan_sc, 'gongan.png' ) && false !== strpos( $wangan_sc, 'beian.mps.gov.cn/#/query/webSearch?code=31011502008888' ), '[wpicp_wangan] uses gongan.png and MPS query URL' );
wpicp_assert( '上海' === $prov_sc && '沪' === $prov_abbr_sc, '[wpicp_province] and [wpicp_p] output province name and abbr' );
wpicp_assert( '文派（北京）网络科技有限公司' === $comp_sc, '[wpicp_company] outputs company name' );
wpicp_assert( 'report@wenpai.org' === $email_sc && '010-88886666' === $phone_sc, '[wpicp_email] and [wpicp_phone] output contact info' );
wpicp_assert( '京B2-20240099' === $edi_sc && '京ICP备2021008888号-3A' === $app_sc && '京ICP备2021008888号-4X' === $mini_sc, 'EDI/APP/MiniApp shortcodes output values' );
wpicp_assert( false !== strpos( $certs_sc, '<dialog' ) && false === strpos( $certs_sc, 'style=' ), '[wpicp_certificates] renders dialog lightbox with zero inline styles' );
wpicp_assert( false !== strpos( $badges_sc, '12377.jpg' ) && false === strpos( $badges_no_p, '12377.jpg' ), '[wpicp_badges] includes presets by default and excludes when preset="false"' );
wpicp_assert( false === strpos( $bar_html . $badges_sc, 'style=' ), 'All frontend outputs have zero inline style attributes' );

$dir_html       = \WenPai\ICP\Frontend\Renderer::render_certificates_directory( array( 'demo_fallback' => true ) );
$all_front_html = $bar_html . $wangan_sc . $certs_sc . $badges_sc . $dir_html;
preg_match_all( '/<img\b[^>]*>/i', $all_front_html, $front_imgs );
$all_imgs_cls_safe = ! empty( $front_imgs[0] );
foreach ( $front_imgs[0] as $img_tag ) {
	if ( ! preg_match( '/\bwidth="\d+"/', $img_tag ) || ! preg_match( '/\bheight="\d+"/', $img_tag ) || false === strpos( $img_tag, 'decoding="async"' ) ) {
		$all_imgs_cls_safe = false;
		break;
	}
}
wpicp_assert( $all_imgs_cls_safe && count( $front_imgs[0] ) >= 8, 'Every frontend badge, emblem, and certificate <img> carries explicit width, height, and decoding="async" for zero CLS' );

// -----------------------------------------------------------------------------
// 6. Multisite Inheritance (`allow_subsite_override`)
// -----------------------------------------------------------------------------
$GLOBALS['_test_is_multisite'] = true;
\WenPai\ICP\Options\SettingsStore::save_network(
	array(
		'icp_number'             => '粤ICP备2023000001号',
		'company_legal_name'     => '集团总部有限公司',
		'allow_subsite_override' => false,
	)
);
$ms_locked = \WenPai\ICP\Options\SettingsStore::effective();
wpicp_assert( '粤ICP备2023000001号' === $ms_locked['icp_number'], 'Multisite enforces network settings when allow_subsite_override is false' );

\WenPai\ICP\Options\SettingsStore::save_network( array( 'allow_subsite_override' => true ) );
$ms_override = \WenPai\ICP\Options\SettingsStore::effective();
wpicp_assert( '沪ICP备2024099999号-1' === $ms_override['icp_number'], 'Multisite allows subsite override when allow_subsite_override is true' );
$GLOBALS['_test_is_multisite'] = false;

// -----------------------------------------------------------------------------
// 7. 4 WenPai Suite Filter Contracts
// -----------------------------------------------------------------------------
$comp_contract = apply_filters( 'wenpai_site_compliance', array() );
wpicp_assert(
	true === $comp_contract['wpicp_active']
	&& 'wpicp' === $comp_contract['source']
	&& '沪ICP备2024099999号-1' === $comp_contract['icp_number']
	&& '沪公网安备31011502008888号' === $comp_contract['public_security_number']
	&& '上海-生成式AI备20250088号' === $comp_contract['aigc_number']
	&& '网信算备310115123456701240019号' === $comp_contract['algorithm_number'],
	'wenpai_site_compliance contract returns complete authoritative compliance fields'
);

$wpcy_status = apply_filters( 'wpcy_service_status', array(), array() );
wpicp_assert( isset( $wpcy_status['compliance'] ) && 'ok' === $wpcy_status['compliance']['state'], 'wpcy_service_status populates compliance entry' );

add_filter(
	'wenpai_plugin_display',
	static function ( $d, $slug ) {
		if ( 'wpicp' === $slug ) {
			$d['brand'] = '客户定制备案中心';
		}
		return $d;
	},
	20,
	2
);
$wl_meta = \WenPai\ICP\Admin\AdminPage::display_meta();
wpicp_assert( '客户定制备案中心' === $wl_meta['brand'], 'wenpai_plugin_display white-label contract overrides brand name' );

// -----------------------------------------------------------------------------
// 8. Self-Audit of `readme.txt` and `README.md`
// -----------------------------------------------------------------------------
$readme_txt_hits = wpicp_scan_ad_law_html( '<pre>' . esc_html( (string) file_get_contents( $plugin_root . '/readme.txt' ) ) . '</pre>' );
$readme_md_hits  = wpicp_scan_ad_law_html( '<pre>' . esc_html( (string) file_get_contents( $plugin_root . '/README.md' ) ) . '</pre>' );
wpicp_assert( 0 === count( $readme_txt_hits ), 'readme.txt contains zero prohibited Ad-Law superlatives' );
wpicp_assert( 0 === count( $readme_md_hits ), 'README.md contains zero prohibited Ad-Law superlatives' );
