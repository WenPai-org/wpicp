<?php
/**
 * Admin Certificates & Trust Badges Tab (`tab=badges`).
 *
 * @var Wenpai_Admin_Settings $settings
 * @var array<string, mixed>  $shell
 * @var array<string, string> $display
 * @package WenPai\ICP
 */

use WenPai\ICP\Admin\AdminPage;
use WenPai\ICP\Media\CertificateWatermark;
use WenPai\ICP\Options\BadgeCatalog;
use WenPai\ICP\Options\SettingsStore;

defined( 'ABSPATH' ) || exit;

$wpicp_is_network     = function_exists( 'is_network_admin' ) && is_network_admin();
$wpicp_is_ms          = function_exists( 'is_multisite' ) && is_multisite();
$wpicp_subsite_locked = $wpicp_is_ms && ! $wpicp_is_network && ! SettingsStore::allows_subsite_override();
$wpicp_option_name    = $settings->option();
$wpicp_effective      = SettingsStore::effective();

$wpicp_base_url     = AdminPage::shell_tab_url( $shell, 'badges', '#badges' );
$wpicp_overview_url = AdminPage::shell_tab_url( $shell, 'overview', '#overview' );
$wpicp_is_proto     = false !== strpos( $wpicp_base_url, '.html' );
$wpicp_mod_enabled  = SettingsStore::module_enabled( 'module_badges', $wpicp_effective );

$wpicp_groups  = array(
	'presets'      => __( '官方预设徽章', 'wpicp' ),
	'custom'       => __( '自定义合作徽章', 'wpicp' ),
	'certificates' => __( '电子证照亮照', 'wpicp' ),
);
$wpicp_section = Wenpai_Admin_UI::section( $wpicp_groups, 'presets' );

$wpicp_all_presets = BadgeCatalog::presets( true );
$wpicp_sel_presets = $settings->get( 'selected_presets' );
if ( ! is_array( $wpicp_sel_presets ) ) {
	$wpicp_sel_presets = array();
}
$wpicp_sel_presets = array_map( 'strval', $wpicp_sel_presets );

$wpicp_custom_badges = $settings->get( 'badges' );
if ( ! is_array( $wpicp_custom_badges ) ) {
	$wpicp_custom_badges = array();
}

$wpicp_certs = $settings->get( 'certificates' );
if ( ! is_array( $wpicp_certs ) ) {
	$wpicp_certs = array();
}

$wpicp_wm_text   = CertificateWatermark::resolve_text( (string) $wpicp_effective['cert_watermark_text'], $wpicp_effective );
$wpicp_wm_on     = ! empty( $wpicp_effective['cert_watermark_enabled'] );
$wpicp_wm_layout = (string) $wpicp_effective['cert_watermark_layout'];
$wpicp_wm_tone   = (string) $wpicp_effective['cert_watermark_tone'];
$wpicp_wm_cls    = 'wpicp-certificates__wm-admin';
if ( 'center' === $wpicp_wm_layout ) {
	$wpicp_wm_cls .= ' is-center';
} elseif ( 'corner' === $wpicp_wm_layout ) {
	$wpicp_wm_cls .= ' is-corner';
}
if ( in_array( $wpicp_wm_tone, array( 'light', 'strong', 'red' ), true ) ) {
	$wpicp_wm_cls .= ' is-' . $wpicp_wm_tone;
}

$wpicp_check_svg = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 13l4 4L19 7"/></svg>';

Wenpai_Admin_Shell::open( $shell );
Wenpai_Admin_Shell::page_head(
	__( '证照徽章', 'wpicp' ),
	__( '管理页脚权威信任徽标与电子营业执照防盗水印亮照。', 'wpicp' )
);

echo $settings->notices_html( false ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by kit.
if ( class_exists( 'Wenpai_Admin_Action', false ) ) {
	echo Wenpai_Admin_Action::notice_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by kit.
}

// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only network save confirmation flag.
if ( $wpicp_is_network && isset( $_GET['updated'] ) && 'true' === $_GET['updated'] ) {
	Wenpai_Admin_UI::notice(
		array(
			'level' => 'ok',
			'text'  => __( '多站点网络默认证照与徽章设置已保存。', 'wpicp' ),
		)
	);
}

if ( ! $wpicp_mod_enabled ) {
	$wpicp_gate_actions = array();
	if ( ! $wpicp_subsite_locked ) {
		$wpicp_gate_actions[] = array(
			'label'   => __( '立即开启此模块', 'wpicp' ),
			'type'    => 'button',
			'variant' => 'primary',
			'attrs'   => array( 'data-wpicp-module-enable' => 'module_badges' ),
		);
	}
	$wpicp_gate_actions[] = array(
		'label'   => __( '返回概览', 'wpicp' ),
		'href'    => $wpicp_overview_url,
		'variant' => 'ghost',
	);
	Wenpai_Admin_UI::next(
		array(
			'icon'    => 'image',
			'title'   => __( '「证照与徽章」模块尚未开启', 'wpicp' ),
			'desc'    => __( '开启后将在顶栏显示「证照」入口，并启用官方信任徽标、自定义徽章、电子证照水印亮照与前台合集页。', 'wpicp' ),
			'actions' => $wpicp_gate_actions,
		)
	);
	Wenpai_Admin_Shell::close( $shell );
	return;
}

if ( $wpicp_subsite_locked ) {
	$wpicp_net_actions = array();
	if ( function_exists( 'current_user_can' ) && current_user_can( 'manage_network_options' ) && function_exists( 'network_admin_url' ) ) {
		$wpicp_net_actions[] = array(
			'label'   => __( '前往网络管理中心修改', 'wpicp' ),
			'href'    => network_admin_url( 'settings.php?page=wpicp&tab=badges' ),
			'variant' => 'primary',
		);
	}
	Wenpai_Admin_UI::next(
		array(
			'icon'    => 'image',
			'title'   => __( '当前子站点继承多站点网络配置', 'wpicp' ),
			'desc'    => __( '网络超级管理员已关闭子站点独立覆盖，本站自动沿用全网统一的证照与信任徽章。', 'wpicp' ),
			'actions' => $wpicp_net_actions,
		)
	);
	Wenpai_Admin_Shell::close( $shell );
	return;
}

$wpicp_form_action = $wpicp_is_network && function_exists( 'network_admin_url' )
	? network_admin_url( 'edit.php?action=wpicp_save_network' )
	: 'options.php';
?>
<form class="wenpai-stack" method="post" action="<?php echo esc_url( $wpicp_form_action ); ?>">
<?php
if ( function_exists( 'settings_fields' ) ) {
	settings_fields( $settings->group() );
}
echo $settings->tab_input_html( 'badges' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by kit.
?>
<input type="hidden" name="_wpicp_section" value="<?php echo esc_attr( $wpicp_section ); ?>">

<?php
$wpicp_subnav_items = array();
foreach ( $wpicp_groups as $wpicp_gid => $wpicp_glabel ) {
	$wpicp_subnav_items[] = array(
		'id'      => $wpicp_gid,
		'label'   => $wpicp_glabel,
		'url'     => $wpicp_is_proto
			? ( 'presets' === $wpicp_gid ? 'badges.html' : 'badges-' . $wpicp_gid . '.html?section=' . $wpicp_gid )
			: add_query_arg( 'section', $wpicp_gid, remove_query_arg( 'section', $wpicp_base_url ) ),
		'current' => $wpicp_gid === $wpicp_section,
	);
}
Wenpai_Admin_UI::subnav(
	array(
		'label' => __( '证照与徽章分类', 'wpicp' ),
		'items' => $wpicp_subnav_items,
	)
);
?>

<div class="wenpai-stack" data-wenpai-groups data-wenpai-groups-default="presets">
<?php
require __DIR__ . '/parts/badges-presets.php';
require __DIR__ . '/parts/badges-custom.php';
require __DIR__ . '/parts/badges-certificates.php';
?>
</div>

<?php
Wenpai_Admin_UI::savebar(
	array(
		'message'      => __( '有未保存的证照徽章更改', 'wpicp' ),
		'submit_label' => __( '保存设置', 'wpicp' ),
	)
);
?>
</form>
<?php if ( ! $wpicp_is_network ) : ?>
<form id="wpicp-create-cert-page-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" hidden>
	<?php
	if ( class_exists( 'Wenpai_Admin_Action', false ) ) {
		Wenpai_Admin_Action::fields( 'wpicp_create_certificates_page' );
	}
	?>
</form>
<?php endif; ?>
<?php
Wenpai_Admin_Shell::close( $shell );
