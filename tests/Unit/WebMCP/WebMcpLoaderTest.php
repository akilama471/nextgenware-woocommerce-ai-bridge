<?php
/**
 * Unit tests for WebMcpLoader.
 *
 * @package Nextgenware\WooCommerceAiBridge\Tests\Unit\WebMCP
 */

declare(strict_types=1);

namespace Nextgenware\WooCommerceAiBridge\Tests\Unit\WebMCP;

use Nextgenware\WooCommerceAiBridge\Core\Activator;
use Nextgenware\WooCommerceAiBridge\WebMCP\WebMcpLoader;
use PHPUnit\Framework\TestCase;

final class WebMcpLoaderTest extends TestCase {
	public function test_client_config_contains_no_secrets_and_uses_same_origin_routes(): void {
		$loader = new WebMcpLoader();
		$config = $loader->get_client_config();

		$this->assertArrayHasKey( 'toolsUrl', $config );
		$this->assertArrayHasKey( 'executeBaseUrl', $config );
		$this->assertArrayHasKey( 'nonce', $config );
		$this->assertStringContainsString( 'nextgenware-ai/v1/webmcp/tools', $config['toolsUrl'] );
		$this->assertArrayNotHasKey( 'mcpToken', $config );
		$this->assertArrayNotHasKey( 'token', $config );
	}

	public function test_is_enabled_reflects_settings(): void {
		$GLOBALS['ngw_test_wp_state']['options'][ Activator::OPTION_SETTINGS ] = array( 'webmcp_enabled' => false );
		$loader = new WebMcpLoader();
		$this->assertFalse( $loader->is_enabled() );

		$GLOBALS['ngw_test_wp_state']['options'][ Activator::OPTION_SETTINGS ] = array( 'webmcp_enabled' => true );
		$this->assertTrue( $loader->is_enabled() );
	}

	public function test_mark_as_module_adds_type_module_for_plugin_handle_only(): void {
		$loader = new WebMcpLoader();

		$tagged = $loader->mark_as_module( '<script src="x.js"></script>', WebMcpLoader::SCRIPT_HANDLE, 'https://example.com/webmcp-bridge.js' );
		$this->assertStringContainsString( 'type="module"', $tagged );
		$this->assertStringContainsString( 'data-no-optimize="1"', $tagged );
		$this->assertStringContainsString( 'data-cfasync="false"', $tagged );

		$untouched = $loader->mark_as_module( '<script src="other.js"></script>', 'other-handle', 'https://example.com/other.js' );
		$this->assertSame( '<script src="other.js"></script>', $untouched );
	}

	public function test_print_discovery_links_outputs_manifest_when_enabled(): void {
		$GLOBALS['ngw_test_wp_state']['options'][ Activator::OPTION_SETTINGS ] = array( 'webmcp_enabled' => true );
		$loader = new WebMcpLoader();

		ob_start();
		$loader->print_discovery_links();
		$output = (string) ob_get_clean();

		$this->assertStringContainsString( 'rel="webmcp-manifest"', $output );
		$this->assertStringContainsString( 'nextgenware-ai/v1/webmcp/tools', $output );
	}
}
