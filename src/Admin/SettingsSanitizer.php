<?php
/**
 * Admin settings sanitizer and validator.
 *
 * @package Nextgenware\WooCommerceAiBridge\Admin
 */

declare(strict_types=1);

namespace Nextgenware\WooCommerceAiBridge\Admin;

use Nextgenware\WooCommerceAiBridge\Abilities\ToolCatalog;
use Nextgenware\WooCommerceAiBridge\Core\Activator;
use Nextgenware\WooCommerceAiBridge\Security\PermissionPolicy;

/**
 * Sanitizes plugin settings, tool toggles, and per-tool permission overrides.
 */
final class SettingsSanitizer {
	/**
	 * Sanitize general, WebMCP, and MCP settings.
	 *
	 * @param array<string, mixed> $input    Raw submitted form fields.
	 * @param array<string, mixed> $existing Existing stored settings.
	 * @return array<string, mixed>
	 */
	public function sanitize_settings( array $input, array $existing = array() ): array {
		$defaults = Activator::get_default_settings();
		$merged   = array_merge( $defaults, $existing );

		if ( array_key_exists( 'webmcp_enabled', $input ) ) {
			$merged['webmcp_enabled'] = ! empty( $input['webmcp_enabled'] );
		}
		if ( array_key_exists( 'mcp_enabled', $input ) ) {
			$merged['mcp_enabled'] = ! empty( $input['mcp_enabled'] );
		}
		if ( array_key_exists( 'mcp_allow_public_catalog', $input ) ) {
			$merged['mcp_allow_public_catalog'] = ! empty( $input['mcp_allow_public_catalog'] );
		}
		if ( array_key_exists( 'audit_logging_enabled', $input ) ) {
			$merged['audit_logging_enabled'] = ! empty( $input['audit_logging_enabled'] );
		}
		if ( array_key_exists( 'require_order_confirm', $input ) ) {
			$merged['require_order_confirm'] = ! empty( $input['require_order_confirm'] );
		}
		if ( array_key_exists( 'delete_data_uninstall', $input ) ) {
			$merged['delete_data_uninstall'] = ! empty( $input['delete_data_uninstall'] );
		}
		if ( array_key_exists( 'rate_limit_per_minute', $input ) ) {
			$merged['rate_limit_per_minute'] = min( 1000, max( 0, (int) $input['rate_limit_per_minute'] ) );
		}

		return $merged;
	}

	/**
	 * Compute disabled tools list from submitted enabled tool checkboxes.
	 *
	 * @param array<int, string> $enabled_tools Tool names checked as enabled.
	 * @return list<string>
	 */
	public function compute_disabled_tools( array $enabled_tools ): array {
		$enabled_clean = array_map( 'sanitize_key', $enabled_tools );
		$disabled      = array();

		foreach ( array_keys( ToolCatalog::all() ) as $tool_name ) {
			if ( ! in_array( $tool_name, $enabled_clean, true ) ) {
				$disabled[] = $tool_name;
			}
		}

		return $disabled;
	}

	/**
	 * Sanitize per-tool permission level overrides.
	 *
	 * @param array<string, mixed> $input Map of tool_name => permission level.
	 * @return array<string, string>
	 */
	public function sanitize_tool_permissions( array $input ): array {
		$allowed_levels = array(
			PermissionPolicy::LEVEL_PUBLIC,
			PermissionPolicy::LEVEL_CUSTOMER,
			PermissionPolicy::LEVEL_MANAGER,
			PermissionPolicy::LEVEL_ADMINISTRATOR,
		);

		$tools     = ToolCatalog::all();
		$sanitized = array();

		foreach ( $input as $tool_name => $level ) {
			$clean_tool  = sanitize_key( (string) $tool_name );
			$clean_level = sanitize_key( (string) $level );

			if ( isset( $tools[ $clean_tool ] ) && in_array( $clean_level, $allowed_levels, true ) ) {
				$sanitized[ $clean_tool ] = $clean_level;
			}
		}

		return $sanitized;
	}
}
