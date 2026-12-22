<?php
/**
 * Homepage ICP filing self-check, cloud provider DNS/IP compliance check,
 * daily/weekly keepalive subdomain probe, and standalone keepalive HTML exporter.
 *
 * @package WenPai\ICP
 */

namespace WenPai\ICP\Compliance;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Monitors homepage compliance and cloud filing provider access consistency.
 */

require_once __DIR__ . '/AccessMonitorScheduleTrait.php';
require_once __DIR__ . '/AccessMonitorProbeTrait.php';
require_once __DIR__ . '/AccessMonitorNetworkTrait.php';

class AccessMonitor {

	use AccessMonitorScheduleTrait;
	use AccessMonitorProbeTrait;
	use AccessMonitorNetworkTrait;

	const STATUS_OPTION     = 'wpicp_access_status';
	const LOGS_OPTION       = 'wpicp_access_logs';
	const FAIL_COUNT_OPTION = 'wpicp_access_fail_count';
	const CRON_HOME_HOOK    = 'wpicp_daily_home_check';
	const CRON_PROBE_HOOK   = 'wpicp_keepalive_probe';

	/**
	 * Block page phrases that must never count as a healthy keepalive response.
	 *
	 * @var string[]
	 */
	const BLOCK_PHRASES = array(
		'未备案',
		'取消接入',
		'阻断访问',
		'接入阻断',
		'网站暂时无法访问',
		'not filed',
	);
}
