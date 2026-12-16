<?php
/**
 * Role and capability-based tool permission policy.
 *
 * @package Nextgenware\WooCommerceAiBridge\Security
 */

declare(strict_types=1);

namespace Nextgenware\WooCommerceAiBridge\Security;

use Nextgenware\WooCommerceAiBridge\Abilities\ToolCatalog;

/**
 * Enforces separation between public, customer, manager, and administrator tool permissions.
 */
final class PermissionPolicy {
	public const OPTION_TOOL_PERMISSIONS = 'ngw_wc_ai_tool_permissions';

	public const LEVEL_PUBLIC        = 'public';
	public const LEVEL_CUSTOMER      = 'customer';
	public const LEVEL_MANAGER       = 'manager';
	public const LEVEL_ADMINISTRATOR = 'administrator';

	/**
	 * Determine the effective permission level for a tool.
	 */
	public function get_tool_level( string $tool_name ): string {
		$tools = ToolCatalog::all();
		if ( ! isset( $tools[ $tool_name ] ) ) {
			return self::LEVEL_ADMINISTRATOR;
		}

		$overrides = function_exists( 'get_option' ) ? get_option( self::OPTION_TOOL_PERMISSIONS, array() ) : array();
		if ( is_array( $overrides ) && isset( $overrides[ $tool_name ] ) ) {
			$level = (string) $overrides[ $tool_name ];
			if ( in_array( $level, array( self::LEVEL_PUBLIC, self::LEVEL_CUSTOMER, self::LEVEL_MANAGER, self::LEVEL_ADMINISTRATOR ), true ) ) {
				return $level;
			}
		}

		return (string) ( $tools[ $tool_name ]['access'] ?? self::LEVEL_PUBLIC );
	}

	/**
	 * Check whether the given user ID satisfies the tool's permission level.
	 */
	public function is_allowed( string $tool_name, int $user_id ): bool {
		$level = $this->get_tool_level( $tool_name );

		return match ( $level ) {
			self::LEVEL_PUBLIC        => true,
			self::LEVEL_CUSTOMER      => $user_id > 0,
			self::LEVEL_MANAGER       => $user_id > 0 && function_exists( 'current_user_can' ) && current_user_can( 'manage_woocommerce' ),
			self::LEVEL_ADMINISTRATOR => $user_id > 0 && function_exists( 'current_user_can' ) && current_user_can( 'manage_options' ),
			default                   => false,
		};
	}
}
