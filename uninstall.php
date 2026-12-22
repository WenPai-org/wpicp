<?php
/**
 * Uninstall handler for WPICP.
 *
 * Unconditionally clears all scheduled WP-Cron hooks, temporary transients, and
 * runtime demo/telemetry state, while strictly preserving user filing data unless
 * `clean_on_uninstall` was explicitly enabled.
 * WordPress Core `zh_cn_l10n_icp_num` and media library attachments are never deleted.
 *
 * @package WenPai\ICP
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$wpicp_cron_hooks = array(
	'wpicp_daily_home_check',
	'wpicp_keepalive_probe',
	'wpicp_wordyeah_sync',
	'wpicp_daily_status_check',
	'wpicp_weekly_compliance_check',
	'wenpai_core_usage_beacon_wpicp',
);

$wpicp_site_transients = array(
	'wpicp_access_alert_sent',
	'wpicp_sensitive_words',
);

if ( function_exists( 'delete_site_transient' ) ) {
	$wpicp_plugin_key = 'wpicp/wpicp.php';
	$wpicp_lat_key    = 'wenpai_upd_int_lat_' . substr( md5( $wpicp_plugin_key ), 0, 16 );
	if ( function_exists( 'get_site_transient' ) ) {
		$wpicp_latest = get_site_transient( $wpicp_lat_key );
		if ( is_array( $wpicp_latest ) && ! empty( $wpicp_latest['package'] ) ) {
			delete_site_transient( 'wenpai_upd_int_' . substr( hash( 'sha256', $wpicp_plugin_key . '|' . (string) $wpicp_latest['package'] ), 0, 20 ) );
		}
	}
	delete_site_transient( $wpicp_lat_key );
	delete_site_transient( 'wenpai_upd_neg_' . md5( $wpicp_plugin_key ) );
	delete_site_transient( 'wenpai_upd_inf_' . md5( $wpicp_plugin_key ) );
	foreach ( $wpicp_site_transients as $wpicp_transient ) {
		delete_site_transient( $wpicp_transient );
	}
}

$wpicp_clean_site = static function () use ( $wpicp_cron_hooks, $wpicp_site_transients ) {
	if ( function_exists( 'wp_clear_scheduled_hook' ) ) {
		foreach ( $wpicp_cron_hooks as $wpicp_hook ) {
			wp_clear_scheduled_hook( $wpicp_hook );
		}
	}
	if ( function_exists( 'delete_transient' ) ) {
		foreach ( $wpicp_site_transients as $wpicp_transient ) {
			delete_transient( $wpicp_transient );
		}
	}

	delete_option( 'wpicp_telemetry_opt_in' );
	delete_option( '_wpicp_demo_backup' );
	delete_option( '_wpicp_demo_state' );
	delete_option( '_wpicp_demo_stats' );

	$settings = get_option( 'wpicp_settings', array() );
	if ( ! is_array( $settings ) || empty( $settings['clean_on_uninstall'] ) ) {
		return;
	}
	delete_option( 'wpicp_settings' );
	delete_option( 'wpicp_ms_store' );
	delete_option( 'wpicp_audit_summary' );
	delete_option( 'wpicp_migrated_at' );
	delete_option( 'wpicp_legacy_takeover_notice' );
	delete_option( 'wpicp_wordyeah_rules' );
	delete_option( 'wpicp_access_status' );
	delete_option( 'wpicp_access_logs' );
	delete_option( 'wpicp_access_fail_count' );
};

if ( is_multisite() ) {
	$wpicp_net = get_site_option( 'wpicp_network_settings', array() );
	if ( is_array( $wpicp_net ) && ! empty( $wpicp_net['clean_on_uninstall'] ) ) {
		delete_site_option( 'wpicp_network_settings' );
		delete_site_option( 'wpicp_ms_store' );
		delete_site_option( 'wenpai_core_hide_subsite_menu_wpicp' );
		delete_site_option( 'wpicp_legacy_takeover_notice' );
	}

	$wpicp_site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $wpicp_site_ids as $wpicp_site_id ) {
		switch_to_blog( (int) $wpicp_site_id );
		$wpicp_clean_site();
		restore_current_blog();
	}
} else {
	$wpicp_clean_site();
}
