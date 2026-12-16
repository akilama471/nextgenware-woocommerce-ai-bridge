<?php
/**
 * Plugin deactivation handler.
 *
 * @package Nextgenware\WooCommerceAiBridge\Core
 */

declare(strict_types=1);

namespace Nextgenware\WooCommerceAiBridge\Core;

/**
 * Handles plugin deactivation cleanup without removing user settings.
 */
final class Deactivator {
	/**
	 * Scheduled hook names to clear on deactivation.
	 */
	private const SCHEDULED_HOOKS = array(
		'ngw_wc_ai_prune_logs',
		'ngw_wc_ai_cleanup_rate_limits',
	);

	/**
	 * Run deactivation tasks.
	 *
	 * @param bool $network_wide Whether deactivation is network-wide.
	 */
	public static function deactivate( bool $network_wide = false ): void {
		if ( function_exists( 'wp_clear_scheduled_hook' ) ) {
			foreach ( self::SCHEDULED_HOOKS as $hook ) {
				wp_clear_scheduled_hook( $hook );
			}
		}

		if ( function_exists( 'delete_transient' ) ) {
			delete_transient( 'ngw_wc_ai_system_status_cache' );
		}
	}
}
