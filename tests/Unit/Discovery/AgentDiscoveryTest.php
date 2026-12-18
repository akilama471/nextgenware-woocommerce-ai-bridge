<?php
/**
 * Unit tests for AgentDiscovery.
 *
 * @package Nextgenware\WooCommerceAiBridge\Tests\Unit\Discovery
 */

declare(strict_types=1);

namespace Nextgenware\WooCommerceAiBridge\Tests\Unit\Discovery;

use Nextgenware\WooCommerceAiBridge\Abilities\AbilityRegistrar;
use Nextgenware\WooCommerceAiBridge\Core\Activator;
use Nextgenware\WooCommerceAiBridge\Core\Container;
use Nextgenware\WooCommerceAiBridge\Discovery\AgentDiscovery;
use PHPUnit\Framework\TestCase;

final class AgentDiscoveryTest extends TestCase {
	private AgentDiscovery $discovery;

	protected function setUp(): void {
		parent::setUp();
		$GLOBALS['ngw_test_wp_state']['options'][ Activator::OPTION_SETTINGS ] = array(
			'webmcp_enabled'           => true,
			'mcp_enabled'              => true,
			'mcp_allow_public_catalog' => true,
		);
		$GLOBALS['ngw_test_wp_state']['options'][ AbilityRegistrar::OPTION_DISABLED_TOOLS ] = array();
		$this->discovery = new AgentDiscovery( new AbilityRegistrar( new Container() ) );
	}

	public function test_print_discovery_tags_outputs_all_discovery_links(): void {
		ob_start();
		$this->discovery->print_discovery_tags();
		$output = (string) ob_get_clean();

		$this->assertStringContainsString( 'rel="api-catalog"', $output );
		$this->assertStringContainsString( 'rel="service-desc"', $output );
		$this->assertStringContainsString( 'rel="webmcp-manifest"', $output );
		$this->assertStringContainsString( 'rel="mcp-server-card"', $output );
	}

	public function test_add_link_headers_appends_rfc8288_links(): void {
		$headers = $this->discovery->add_link_headers( array() );

		$this->assertArrayHasKey( 'Link', $headers );
		$this->assertStringContainsString( 'rel="api-catalog"', $headers['Link'] );
		$this->assertStringContainsString( 'rel="webmcp-manifest"', $headers['Link'] );
		$this->assertStringContainsString( 'rel="mcp-server-card"', $headers['Link'] );
	}

	public function test_add_robots_directives_appends_allow_and_content_signal(): void {
		$robots = $this->discovery->add_robots_directives( "User-agent: *\nDisallow: /wp-admin/\n", true );

		$this->assertStringContainsString( 'Allow: /.well-known/', $robots );
		$this->assertStringContainsString( 'Allow: /wp-json/nextgenware-ai/', $robots );
		$this->assertStringContainsString( 'Content-Signal:', $robots );
	}

	public function test_build_mcp_server_card_contains_transport_and_tools(): void {
		$card = $this->discovery->build_mcp_server_card();

		$this->assertSame( 'streamable-http', $card['transport']['type'] );
		$this->assertStringContainsString( 'nextgenware-ai/v1/mcp', $card['transport']['endpoint'] );
		$this->assertFalse( $card['authentication']['required'] );
		$this->assertNotEmpty( $card['tools'] );
	}

	public function test_build_api_catalog_returns_linkset(): void {
		$catalog = $this->discovery->build_api_catalog();

		$this->assertArrayHasKey( 'linkset', $catalog );
		$this->assertArrayHasKey( 'webmcp-manifest', $catalog['linkset'][0] );
		$this->assertArrayHasKey( 'mcp-server-card', $catalog['linkset'][0] );
	}

	public function test_build_mcp_manifest_includes_tools_with_schemas_and_endpoints(): void {
		$manifest = $this->discovery->build_mcp_manifest();

		$this->assertSame( '1.0', $manifest['schema_version'] );
		$this->assertArrayHasKey( 'capabilities', $manifest );
		$this->assertTrue( $manifest['capabilities']['mcp']['enabled'] );
		$this->assertTrue( $manifest['capabilities']['webmcp']['enabled'] );

		$by_name = array();
		foreach ( $manifest['tools'] as $tool ) {
			$by_name[ $tool['name'] ] = $tool;
		}

		foreach ( array( 'search_products', 'get_product_categories', 'add_to_cart', 'create_checkout' ) as $required_tool ) {
			$this->assertArrayHasKey( $required_tool, $by_name );
			$this->assertArrayHasKey( 'inputSchema', $by_name[ $required_tool ] );
			$this->assertStringContainsString( "/webmcp/tools/{$required_tool}/execute", $by_name[ $required_tool ]['endpoint'] );
			$this->assertSame( 'POST', $by_name[ $required_tool ]['method'] );
		}
	}
}
