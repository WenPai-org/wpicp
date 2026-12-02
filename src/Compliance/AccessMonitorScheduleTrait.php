<?php
/**
 * AccessMonitor WordPress hooks, cron schedules, labels, and log/status readers.
 *
 * @package WenPai\ICP\Compliance
 */

namespace WenPai\ICP\Compliance;

use WenPai\ICP\Options\SettingsStore;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait AccessMonitorScheduleTrait {

	/**
	 * Register WP-Cron intervals, hooks, and scheduled events.
	 *
	 * @return void
	 */
	public static function register_hooks() {
		if ( ! function_exists( 'add_filter' ) || ! function_exists( 'add_action' ) ) {
			return;
		}
		add_filter( 'cron_schedules', array( __CLASS__, 'register_cron_schedules' ) );
		add_action( self::CRON_HOME_HOOK, array( __CLASS__, 'cron_run_home_check' ) );
		add_action( self::CRON_PROBE_HOOK, array( __CLASS__, 'cron_run_keepalive_probe' ) );
		add_action( 'update_option_' . SettingsStore::OPTION_SITE, array( __CLASS__, 'sync_schedules' ), 20, 0 );
		add_action( 'init', array( __CLASS__, 'ensure_schedules' ), 20 );
	}

	/**
	 * Register custom low-frequency day/week WP-Cron intervals.
	 *
	 * @param array<string, array<string, mixed>> $schedules Existing schedules.
	 * @return array<string, array<string, mixed>>
	 */
	public static function register_cron_schedules( $schedules ) {
		if ( ! is_array( $schedules ) ) {
			$schedules = array();
		}
		$schedules['wpicp_3d']  = array(
			'interval' => 3 * DAY_IN_SECONDS,
			'display'  => __( '每 3 天 1 次', 'wpicp' ),
		);
		$schedules['wpicp_7d']  = array(
			'interval' => 7 * DAY_IN_SECONDS,
			'display'  => __( '每周 1 次', 'wpicp' ),
		);
		$schedules['wpicp_14d'] = array(
			'interval' => 14 * DAY_IN_SECONDS,
			'display'  => __( '每 2 周 1 次', 'wpicp' ),
		);
		return $schedules;
	}

	/**
	 * Map setting interval key (`1d|3d|7d|14d`) to WP-Cron schedule slug.
	 *
	 * @param string $interval Setting interval key.
	 * @return string
	 */
	public static function cron_recurrence_for( $interval ) {
		switch ( (string) $interval ) {
			case '1d':
				return 'daily';
			case '7d':
				return 'wpicp_7d';
			case '14d':
				return 'wpicp_14d';
			case '3d':
			default:
				return 'wpicp_3d';
		}
	}

	/**
	 * Human-readable label for a keepalive interval.
	 *
	 * @param string $interval Interval key.
	 * @return string
	 */
	public static function interval_label( $interval ) {
		$map = array(
			'1d'  => __( '每天 1 次', 'wpicp' ),
			'3d'  => __( '每 3 天 1 次', 'wpicp' ),
			'7d'  => __( '每周 1 次', 'wpicp' ),
			'14d' => __( '每 2 周 1 次', 'wpicp' ),
		);
		return isset( $map[ $interval ] ) ? $map[ $interval ] : $map['3d'];
	}

	/**
	 * Human-readable label for a filing provider slug.
	 *
	 * @param string $provider Provider slug.
	 * @return string
	 */
	public static function provider_label( $provider ) {
		$map = self::provider_choices();
		return isset( $map[ $provider ] ) ? $map[ $provider ] : __( '境内接入商', 'wpicp' );
	}

	/**
	 * Supported Chinese mainland filing cloud provider choices.
	 *
	 * @return array<string, string>
	 */
	public static function provider_choices() {
		return array(
			'aliyun'  => __( '阿里云（Aliyun）', 'wpicp' ),
			'tencent' => __( '腾讯云（Tencent Cloud）', 'wpicp' ),
			'huawei'  => __( '华为云（Huawei Cloud）', 'wpicp' ),
			'baidu'   => __( '百度智能云', 'wpicp' ),
			'volc'    => __( '火山引擎', 'wpicp' ),
			'other'   => __( '其他境内接入商', 'wpicp' ),
		);
	}

	/**
	 * Ensure scheduled events exist when enabled (idempotent on `init`).
	 *
	 * @return void
	 */
	public static function ensure_schedules() {
		if ( ! function_exists( 'wp_next_scheduled' ) || ! function_exists( 'wp_schedule_event' ) ) {
			return;
		}
		$cfg = SettingsStore::effective();
		if ( ! SettingsStore::module_enabled( 'module_access', $cfg ) ) {
			if ( function_exists( 'wp_clear_scheduled_hook' ) ) {
				wp_clear_scheduled_hook( self::CRON_HOME_HOOK );
				wp_clear_scheduled_hook( self::CRON_PROBE_HOOK );
			}
			return;
		}
		if ( ! empty( $cfg['home_check_enabled'] ) && ! wp_next_scheduled( self::CRON_HOME_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOME_HOOK );
		}
		if ( ! empty( $cfg['keepalive_enabled'] ) && '' !== trim( (string) $cfg['keepalive_url'] ) && ! wp_next_scheduled( self::CRON_PROBE_HOOK ) ) {
			$rec = self::cron_recurrence_for( (string) $cfg['keepalive_interval'] );
			wp_schedule_event( time() + ( 2 * HOUR_IN_SECONDS ), $rec, self::CRON_PROBE_HOOK );
		}
	}

	/**
	 * Reconcile WP-Cron schedules immediately after settings are saved.
	 *
	 * @return void
	 */
	public static function sync_schedules() {
		if ( ! function_exists( 'wp_clear_scheduled_hook' ) || ! function_exists( 'wp_schedule_event' ) ) {
			return;
		}
		wp_clear_scheduled_hook( self::CRON_HOME_HOOK );
		wp_clear_scheduled_hook( self::CRON_PROBE_HOOK );
		$cfg = SettingsStore::effective();
		if ( ! SettingsStore::module_enabled( 'module_access', $cfg ) ) {
			return;
		}
		if ( ! empty( $cfg['home_check_enabled'] ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOME_HOOK );
		}
		if ( ! empty( $cfg['keepalive_enabled'] ) && '' !== trim( (string) $cfg['keepalive_url'] ) ) {
			$rec = self::cron_recurrence_for( (string) $cfg['keepalive_interval'] );
			wp_schedule_event( time() + ( 2 * HOUR_IN_SECONDS ), $rec, self::CRON_PROBE_HOOK );
		}
	}

	/**
	 * WP-Cron callback for daily homepage check.
	 *
	 * @return void
	 */
	public static function cron_run_home_check() {
		$cfg = SettingsStore::effective();
		if ( SettingsStore::module_enabled( 'module_access', $cfg ) && ! empty( $cfg['home_check_enabled'] ) ) {
			self::run_all_checks( $cfg, true, false );
		}
	}

	/**
	 * WP-Cron callback for low-frequency keepalive subdomain probe.
	 *
	 * @return void
	 */
	public static function cron_run_keepalive_probe() {
		$cfg = SettingsStore::effective();
		if ( SettingsStore::module_enabled( 'module_access', $cfg ) && ! empty( $cfg['keepalive_enabled'] ) && '' !== trim( (string) $cfg['keepalive_url'] ) ) {
			self::run_all_checks( $cfg, false, true );
		}
	}

	/**
	 * Read last saved status snapshot (safe empty defaults if never executed).
	 *
	 * @return array<string, mixed>
	 */
	public static function last_status() {
		$saved = function_exists( 'get_option' ) ? get_option( self::STATUS_OPTION, array() ) : array();
		return is_array( $saved ) ? $saved : array();
	}

	/**
	 * Read rolling keepalive probe log entries (most recent first, max 10).
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function recent_logs() {
		$logs = function_exists( 'get_option' ) ? get_option( self::LOGS_OPTION, array() ) : array();
		return is_array( $logs ) ? $logs : array();
	}
}
