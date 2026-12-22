<?php
/**
 * Multisite M1 UI helpers for WPICP (MULTISITE-STD-2026-20).
 *
 * Renders wenpai-admin-ui v0.16.2 scope banners, field provenance badges, and inline lock toggles.
 *
 * @package WenPai\ICP
 */

namespace WenPai\ICP\Admin;

use WenPai\ICP\Options\MultisiteStore;
use WenPai\ICP\Options\SettingsStore;
use Wenpai_Admin_Settings;
use Wenpai_Admin_UI;

if ( ! defined( 'ABSPATH' ) && ! defined( 'WENPAI_CORE_UNIT_TEST' ) ) {
	exit;
}

final class MultisiteUI {

	/**
	 * Resolve field provenance source on subsite screens.
	 *
	 * @param string $key Field key.
	 * @return string 'constant'|'network_locked'|'site_override'|'network_default'
	 */
	public static function field_provenance( string $key ): string {
		$consts = MultisiteStore::constant_map();
		if ( isset( $consts[ $key ] ) && defined( $consts[ $key ] ) ) {
			return 'constant';
		}
		if ( MultisiteStore::is_key_locked( $key ) ) {
			return 'network_locked';
		}

		$site_raw = function_exists( 'get_option' ) ? get_option( SettingsStore::OPTION_SITE, null ) : null;
		if ( ! is_array( $site_raw ) || ! array_key_exists( $key, $site_raw ) ) {
			return 'network_default';
		}

		$net_raw  = function_exists( 'get_site_option' ) ? get_site_option( SettingsStore::OPTION_NETWORK, null ) : null;
		$net_norm = is_array( $net_raw ) ? SettingsStore::normalize( $net_raw ) : SettingsStore::defaults();
		if ( $site_raw[ $key ] !== ( $net_norm[ $key ] ?? null ) ) {
			return 'site_override';
		}
		return 'network_default';
	}

	/**
	 * Summarize locked, inherited, and overridden counts for a set of keys.
	 *
	 * @param array<int, string> $keys Field keys.
	 * @return array{locked: int, inherited: int, overridden: int}
	 */
	public static function provenance_summary( array $keys = array() ): array {
		$target = array() !== $keys ? $keys : MultisiteStore::lockable_keys();
		$counts = array(
			'locked'     => 0,
			'inherited'  => 0,
			'overridden' => 0,
		);
		foreach ( $target as $key ) {
			$src = self::field_provenance( (string) $key );
			if ( 'constant' === $src || 'network_locked' === $src ) {
				++$counts['locked'];
			} elseif ( 'site_override' === $src ) {
				++$counts['overridden'];
			} else {
				++$counts['inherited'];
			}
		}
		return $counts;
	}

	/**
	 * Render multisite_scope_banner when running in a multisite network.
	 *
	 * @param bool               $is_network True when rendering Network Admin.
	 * @param array<int, string> $keys       Optional keys in current section.
	 * @param string             $section    Active settings section.
	 * @return void
	 */
	public static function render_scope_banner( bool $is_network, array $keys = array(), string $section = 'filing' ): void {
		if ( ! ( function_exists( 'is_multisite' ) && is_multisite() ) ) {
			return;
		}
		if ( ! class_exists( 'Wenpai_Admin_UI', false ) || ! method_exists( 'Wenpai_Admin_UI', 'multisite_scope_banner' ) ) {
			return;
		}

		if ( $is_network ) {
			Wenpai_Admin_UI::multisite_scope_banner(
				array(
					'scope' => 'network',
				)
			);
			return;
		}

		$summary = self::provenance_summary( $keys );
		$net_url = AdminPage::tab_url( 'settings', true, array( 'section' => $section ) );
		Wenpai_Admin_UI::multisite_scope_banner(
			array(
				'scope'           => 'site',
				'locked_count'    => $summary['locked'],
				'inherited_count' => $summary['inherited'],
				'network_url'     => $net_url,
			)
		);
	}

	/**
	 * Render field provenance badge pill HTML for subsite rows.
	 *
	 * @param string $key Field key.
	 * @return string
	 */
	public static function provenance_badge_html( string $key ): string {
		if ( '' === $key || ! ( function_exists( 'is_multisite' ) && is_multisite() ) ) {
			return '';
		}
		if ( function_exists( 'is_network_admin' ) && is_network_admin() ) {
			return '';
		}
		if ( ! class_exists( 'Wenpai_Admin_UI', false ) || ! method_exists( 'Wenpai_Admin_UI', 'field_provenance_badge_html' ) ) {
			return '';
		}

		$source = self::field_provenance( $key );
		$labels = array(
			'constant'        => __( '由 wp-config.php 锁定', 'wpicp' ),
			'network_locked'  => __( '全网锁定', 'wpicp' ),
			'network_default' => __( '继承全网', 'wpicp' ),
			'site_override'   => __( '子站自定义', 'wpicp' ),
		);
		return Wenpai_Admin_UI::field_provenance_badge_html(
			$source,
			array(
				'label'     => isset( $labels[ $source ] ) ? $labels[ $source ] : '',
				'field_key' => $key,
			)
		);
	}

	/**
	 * Render inline network lock toggle HTML for Network Admin rows.
	 *
	 * @param string $key      Field key.
	 * @param bool   $disabled Whether disabled.
	 * @return string
	 */
	public static function network_lock_toggle_html( string $key, bool $disabled = false ): string {
		if ( '' === $key || ! in_array( $key, MultisiteStore::lockable_keys(), true ) ) {
			return '';
		}
		if ( ! class_exists( 'Wenpai_Admin_UI', false ) || ! method_exists( 'Wenpai_Admin_UI', 'network_lock_toggle_html' ) ) {
			return '';
		}
		$locked = in_array( $key, MultisiteStore::get_locked_keys(), true );
		return Wenpai_Admin_UI::network_lock_toggle_html(
			$key,
			$locked,
			'_wenpai_locked_keys[]',
			array( 'disabled' => $disabled )
		);
	}

	/**
	 * Render a Wenpai_Admin_Settings field enriched with Network Admin lock toggles or subsite provenance badges.
	 *
	 * @param Wenpai_Admin_Settings $settings   Settings framework instance.
	 * @param string                $key        Field key.
	 * @param bool                  $is_network Whether rendering Network Admin.
	 * @return void
	 */
	public static function render_field( Wenpai_Admin_Settings $settings, string $key, bool $is_network ): void {
		$is_ms = function_exists( 'is_multisite' ) && is_multisite();
		if ( ! $is_ms ) {
			$settings->render_field( $key );
			return;
		}

		$html = $settings->field_html( $key );
		if ( '' === $html ) {
			return;
		}

		if ( $is_network ) {
			$toggle = self::network_lock_toggle_html( $key );
			if ( '' !== $toggle && '</div></div>' === substr( $html, -12 ) ) {
				$html = substr( $html, 0, -12 ) . ' ' . $toggle . '</div></div>';
			}
		} else {
			$badge = self::provenance_badge_html( $key );
			if ( '' !== $badge ) {
				$pos = strpos( $html, '</div><div class="field-ctl">' );
				if ( false !== $pos ) {
					$html = substr( $html, 0, $pos ) . ' ' . $badge . substr( $html, $pos );
				}
			}
			if ( MultisiteStore::is_key_locked( $key ) ) {
				$html = preg_replace( '/<(input|select|textarea)\b(?![^>]*\bdisabled=)/i', '<$1 disabled="disabled"', $html ) ?? $html;
			}
		}

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside Wenpai_Admin_Settings and Wenpai_Admin_UI helpers.
		echo $html;
	}
}
