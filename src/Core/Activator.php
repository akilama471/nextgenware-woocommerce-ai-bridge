<?php
/**
 * Plugin activation handler.
 *
 * @package Nextgenware\WooCommerceAiBridge\Core
 */

declare(strict_types=1);

namespace Nextgenware\WooCommerceAiBridge\Core;

use Nextgenware\WooCommerceAiBridge\Logging\AuditLogger;

/**
 * Handles plugin activation checks and initial option setup.
 */
final class Activator {
	public const OPTION_SETTINGS   = 'ngw_wc_ai_settings';
	public const OPTION_VERSION    = 'ngw_wc_ai_version';
	public const OPTION_DB_VERSION = 'ngw_wc_ai_db_version';
	public const SCHEMA_VERSION    = '1.0.0';

	/**
	 * Run activation tasks.
	 *
	 * WordPress passes boolean $network_wide to activation callbacks, so this
	 * accepts either $network_wide or a Dependencies instance for unit testing.
	 *
	 * @param bool|Dependencies|null $network_wide_or_deps WordPress $network_wide flag or Dependencies override.
	 * @param Dependencies|null      $dependencies         Optional dependency checker for testing.
	 */
	public static function activate( bool|Dependencies|null $network_wide_or_deps = null, ?Dependencies $dependencies = null ): void {
		$deps = $network_wide_or_deps instanceof Dependencies
			? $network_wide_or_deps
			: ( $dependencies ?? new Dependencies() );

		if ( ! $deps->is_satisfied() ) {
			$errors = implode( ' ', $deps->get_errors() );

			if ( function_exists( 'deactivate_plugins' ) && defined( 'NGW_WC_AI_BASENAME' ) ) {
				deactivate_plugins( NGW_WC_AI_BASENAME );
			}

			if ( function_exists( 'wp_die' ) ) {
				wp_die(
					esc_html( $errors ),
					esc_html__( 'Plugin Activation Error', 'nextgenware-woocommerce-ai-bridge' ),
					array( 'back_link' => true )
				);
			}

			return;
		}

		self::initialize_options();
		AuditLogger::install_table();

		if ( defined( 'NGW_WC_AI_VERSION' ) ) {
			update_option( self::OPTION_VERSION, NGW_WC_AI_VERSION, false );
		}

		update_option( self::OPTION_DB_VERSION, self::SCHEMA_VERSION, false );

		if ( function_exists( 'wp_next_scheduled' ) && function_exists( 'wp_schedule_event' ) ) {
			if ( ! wp_next_scheduled( 'ngw_wc_ai_prune_logs' ) ) {
				wp_schedule_event( time() + 3600, 'daily', 'ngw_wc_ai_prune_logs' );
			}
		}
	}

	/**
	 * Initialize default plugin settings if not already stored.
	 */
	public static function initialize_options(): void {
		if ( false === get_option( self::OPTION_SETTINGS, false ) ) {
			add_option( self::OPTION_SETTINGS, self::get_default_settings(), '', false );
		}
	}

	/**
	 * Return default plugin configuration.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_default_settings(): array {
		return array(
			'webmcp_enabled'           => false,
			'mcp_enabled'              => false,
			'mcp_allow_public_catalog' => false,
			'rate_limit_per_minute'    => 60,
			'audit_logging_enabled'    => true,
			'require_order_confirm'    => true,
			'delete_data_uninstall'    => false,
		);
	}
}
