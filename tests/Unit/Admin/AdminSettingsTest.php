<?php
/**
 * Unit tests for Admin Dashboard views and settings sanitization.
 *
 * @package Nextgenware\WooCommerceAiBridge\Tests\Unit\Admin
 */

declare(strict_types=1);

namespace Nextgenware\WooCommerceAiBridge\Tests\Unit\Admin;

use Nextgenware\WooCommerceAiBridge\Admin\AdminViews;
use Nextgenware\WooCommerceAiBridge\Admin\SettingsSanitizer;
use Nextgenware\WooCommerceAiBridge\Security\PermissionPolicy;
use PHPUnit\Framework\TestCase;

final class AdminSettingsTest extends TestCase {
	public function test_admin_views_defines_all_7_required_sections(): void {
		$tabs = AdminViews::get_tabs();

		$this->assertCount( 7, $tabs );
		$this->assertSame(
			array( 'dashboard', 'webmcp', 'mcp', 'tools', 'permissions', 'logs', 'status' ),
			array_keys( $tabs )
		);
	}

	public function test_sanitize_settings_preserves_other_tabs_and_bounds_rate_limit(): void {
		$sanitizer = new SettingsSanitizer();
		$existing  = array(
			'webmcp_enabled'        => true,
			'mcp_enabled'           => true,
			'rate_limit_per_minute' => 60,
		);

		$updated = $sanitizer->sanitize_settings(
			array(
				'webmcp_enabled'        => false,
				'rate_limit_per_minute' => 5000,
			),
			$existing
		);

		$this->assertFalse( $updated['webmcp_enabled'] );
		$this->assertTrue( $updated['mcp_enabled'] );
		$this->assertSame( 1000, $updated['rate_limit_per_minute'] );
	}

	public function test_compute_disabled_tools_returns_unchecked_tools(): void {
		$sanitizer = new SettingsSanitizer();
		$disabled  = $sanitizer->compute_disabled_tools( array( 'search_products', 'get_store_info' ) );

		$this->assertCount( 23, $disabled );
		$this->assertNotContains( 'search_products', $disabled );
		$this->assertNotContains( 'get_store_info', $disabled );
		$this->assertContains( 'create_checkout', $disabled );
	}

	public function test_sanitize_tool_permissions_filters_invalid_tools_and_levels(): void {
		$sanitizer = new SettingsSanitizer();
		$clean     = $sanitizer->sanitize_tool_permissions(
			array(
				'search_products' => PermissionPolicy::LEVEL_CUSTOMER,
				'create_checkout' => PermissionPolicy::LEVEL_MANAGER,
				'invalid_tool'    => PermissionPolicy::LEVEL_PUBLIC,
				'get_store_info'  => 'super_admin_invalid',
			)
		);

		$this->assertSame(
			array(
				'search_products' => PermissionPolicy::LEVEL_CUSTOMER,
				'create_checkout' => PermissionPolicy::LEVEL_MANAGER,
			),
			$clean
		);
	}
}
