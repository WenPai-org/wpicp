<?php
/**
 * WordPress 6.9+ Core Abilities API registration and WPBee external-tools bridge.
 *
 * Exposes 4 dual-channel `wpicp/*` tools directly via `wp_register_ability()`
 * and mirrors the normalized definitions onto `wpbee_connect_external_tools`.
 *
 * @package WenPai\ICP\Abilities
 */

namespace WenPai\ICP\Abilities;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/AbilitiesDefinitionsTrait.php';
require_once __DIR__ . '/AbilitiesReadExecutorsTrait.php';
require_once __DIR__ . '/AbilitiesFilingExecutorsTrait.php';

/**
 * Registers the `wpicp` ability category and 4 `wpicp/*` compliance tools.
 */
final class AbilitiesRegistrar {

	use AbilitiesDefinitionsTrait;
	use AbilitiesReadExecutorsTrait;
	use AbilitiesFilingExecutorsTrait;

	const CATEGORY_SLUG = 'wpicp';
	const FILTER_WPBEE  = 'wpbee_connect_external_tools';

	/**
	 * Whitelisted filing fields modifiable through `wpicp/filing-update`.
	 *
	 * @var string[]
	 */
	const FILING_WHITELIST = array(
		'icp_number',
		'police_number',
		'company_name',
		'show_footer',
	);

	/**
	 * Whether WordPress hooks have been attached.
	 *
	 * @var bool
	 */
	private static $hooked = false;

	/**
	 * Attach Core Abilities API and WPBee Connect filter hooks.
	 *
	 * @return void
	 */
	public static function register_hooks() {
		if ( self::$hooked ) {
			return;
		}
		self::$hooked = true;

		if ( function_exists( 'add_action' ) ) {
			add_action( 'wp_abilities_api_categories_init', array( __CLASS__, 'register_category' ) );
			add_action( 'wp_abilities_api_init', array( __CLASS__, 'register_abilities' ) );
		}

		if ( function_exists( 'add_filter' ) ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Shared WenPai WPBee Connect external tools contract.
			add_filter( self::FILTER_WPBEE, array( __CLASS__, 'filter_wpbee_external_tools' ) );
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress 6.9+ Core Abilities API filter.
			add_filter( 'wp_ability_validate_input', array( __CLASS__, 'allow_missing_optional_input' ), 10, 3 );
		}
	}

	/**
	 * Reset hook registration guard for isolated unit test suites.
	 *
	 * @return void
	 */
	public static function reset_hooks_for_tests() {
		self::$hooked = false;
	}

	/**
	 * Register the `wpicp` ability category on WordPress 6.9+.
	 *
	 * @return void
	 */
	public static function register_category() {
		if ( ! function_exists( 'wp_register_ability_category' ) ) {
			return;
		}
		if ( function_exists( 'wp_has_ability_category' ) && wp_has_ability_category( self::CATEGORY_SLUG ) ) {
			return;
		}

		wp_register_ability_category(
			self::CATEGORY_SLUG,
			array(
				'label'       => __( '文派备案', 'wpicp' ),
				'description' => __( '中国站点 ICP 备案与公安联网备案公示、配置读取更新及离线《广告法》极限词合规巡检工具。', 'wpicp' ),
			)
		);
	}

	/**
	 * Register all 4 `wpicp/*` abilities with WordPress 6.9+ Core Abilities API.
	 *
	 * @return void
	 */
	public static function register_abilities() {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}

		foreach ( self::get_tool_definitions() as $name => $tool ) {
			if ( function_exists( 'wp_has_ability' ) && wp_has_ability( $name ) ) {
				continue;
			}

			wp_register_ability(
				$name,
				array(
					'label'               => $tool['label'],
					'description'         => $tool['description'],
					'category'            => self::CATEGORY_SLUG,
					'input_schema'        => $tool['input_schema'],
					'output_schema'       => $tool['output_schema'],
					'permission_callback' => $tool['permission_callback'],
					'execute_callback'    => $tool['execute_callback'],
					'meta'                => array(
						'annotations'  => $tool['annotations'],
						'public'       => true,
						'show_in_rest' => true,
						'mcp'          => array( 'public' => true ),
					),
				)
			);
		}
	}

	/**
	 * Register all 4 `wpicp/*` tools keyed by name on `wpbee_connect_external_tools`.
	 *
	 * @param mixed $tools Existing external tools map.
	 * @return array<string, array<string, mixed>>
	 */
	public static function filter_wpbee_external_tools( $tools ) {
		if ( ! is_array( $tools ) ) {
			$tools = array();
		}

		$existing = array();
		foreach ( $tools as $key => $entry ) {
			if ( is_string( $key ) && '' !== $key ) {
				$existing[ $key ] = true;
			}
			if ( is_array( $entry ) && ! empty( $entry['name'] ) ) {
				$existing[ (string) $entry['name'] ] = true;
			}
		}

		foreach ( self::get_tool_definitions() as $name => $tool ) {
			if ( isset( $existing[ $name ] ) ) {
				continue;
			}
			$tools[ $name ] = $tool;
		}

		return $tools;
	}

	/**
	 * Treat null input as valid on Core Abilities whose input fields are all optional.
	 *
	 * @param true|\WP_Error $validity Core validation result.
	 * @param mixed          $input    Ability input value.
	 * @param string         $name     Ability name.
	 * @return true|\WP_Error
	 */
	public static function allow_missing_optional_input( $validity, $input, $name ) {
		if ( true === $validity || null !== $input ) {
			return $validity;
		}
		$defs = self::get_tool_definitions();
		$key  = (string) $name;
		if ( ! isset( $defs[ $key ] ) ) {
			return $validity;
		}
		if ( empty( $defs[ $key ]['input_schema']['required'] ) ) {
			return true;
		}
		return $validity;
	}

	/**
	 * Strict boolean capability check for `manage_options` tools.
	 *
	 * @param mixed $input Optional tool input.
	 * @return bool
	 */
	public static function permission_manage_options( $input = array() ) {
		unset( $input );
		return function_exists( 'current_user_can' ) && true === (bool) current_user_can( 'manage_options' );
	}

	/**
	 * Strict boolean capability check for `edit_posts` tools.
	 *
	 * @param mixed $input Optional tool input.
	 * @return bool
	 */
	public static function permission_edit_posts( $input = array() ) {
		unset( $input );
		return function_exists( 'current_user_can' ) && true === (bool) current_user_can( 'edit_posts' );
	}
}
