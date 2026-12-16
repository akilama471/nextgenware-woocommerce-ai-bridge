<?php
/**
 * Unit tests for McpAuthenticator and McpServerRegistrar.
 *
 * @package Nextgenware\WooCommerceAiBridge\Tests\Unit\MCP
 */

declare(strict_types=1);

namespace Nextgenware\WooCommerceAiBridge\Tests\Unit\MCP;

use Nextgenware\WooCommerceAiBridge\Abilities\AbilityRegistrar;
use Nextgenware\WooCommerceAiBridge\Core\Activator;
use Nextgenware\WooCommerceAiBridge\Core\Container;
use Nextgenware\WooCommerceAiBridge\MCP\McpAuthenticator;
use Nextgenware\WooCommerceAiBridge\MCP\McpServerRegistrar;
use Nextgenware\WooCommerceAiBridge\Services\WooCommerceContext;
use PHPUnit\Framework\TestCase;
use WP\MCP\Core\McpAdapter;
use WP\MCP\Infrastructure\ErrorHandling\ErrorLogMcpErrorHandler;
use WP\MCP\Transport\HttpTransport;

final class McpAuthAndServerTest extends TestCase {
	protected function setUp(): void {
		$GLOBALS['ngw_test_wp_state']['options'] = array(
			Activator::OPTION_SETTINGS => array(
				'mcp_enabled' => true,
			),
		);
	}

	public function test_generate_and_verify_bearer_token(): void {
		$auth  = new McpAuthenticator();
		$token = $auth->generate_token();

		$this->assertSame( 64, strlen( $token ) );
		$stored_hash = $GLOBALS['ngw_test_wp_state']['options'][ McpAuthenticator::OPTION_TOKEN_HASH ];
		$this->assertNotSame( $token, $stored_hash );
		$this->assertSame( hash( 'sha256', $token ), $stored_hash );

		$valid_request = $this->make_request( array( 'Authorization' => 'Bearer ' . $token ) );
		$this->assertTrue( $auth->authenticate_request( $valid_request ) );

		$custom_header_request = $this->make_request( array( 'X-NGW-MCP-Token' => $token ) );
		$this->assertTrue( $auth->authenticate_request( $custom_header_request ) );
	}

	public function test_rejects_invalid_or_missing_token(): void {
		$auth = new McpAuthenticator();
		$auth->generate_token();

		$invalid = $this->make_request( array( 'Authorization' => 'Bearer wrong-token' ) );
		$this->assertFalse( $auth->authenticate_request( $invalid ) );

		$missing = $this->make_request( array() );
		$this->assertFalse( $auth->authenticate_request( $missing ) );
	}

	public function test_rejects_when_mcp_disabled(): void {
		$GLOBALS['ngw_test_wp_state']['options'][ Activator::OPTION_SETTINGS ] = array( 'mcp_enabled' => false );

		$auth  = new McpAuthenticator();
		$token = $auth->generate_token();

		$request = $this->make_request( array( 'Authorization' => 'Bearer ' . $token ) );
		$this->assertFalse( $auth->authenticate_request( $request ) );
	}

	public function test_revoke_token_invalidates_access(): void {
		$auth  = new McpAuthenticator();
		$token = $auth->generate_token();
		$auth->revoke_token();

		$request = $this->make_request( array( 'Authorization' => 'Bearer ' . $token ) );
		$this->assertFalse( $auth->authenticate_request( $request ) );
	}

	public function test_server_registrar_creates_server_with_enabled_abilities(): void {
		$GLOBALS['ngw_test_wp_state']['options'][ AbilityRegistrar::OPTION_DISABLED_TOOLS ] = array( 'create_checkout' );

		$auth      = new McpAuthenticator();
		$registrar = new McpServerRegistrar( $auth );
		$abilities = $registrar->get_enabled_ability_names();

		$this->assertCount( 24, $abilities );
		$this->assertNotContains( 'nextgenware-woocommerce/create-checkout', $abilities );

		$config = $registrar->get_server_config();
		$this->assertSame( McpServerRegistrar::SERVER_ID, $config['server_id'] );
		$this->assertSame( McpServerRegistrar::SERVER_ROUTE_NAMESPACE, $config['route_namespace'] );
		$this->assertSame( McpServerRegistrar::SERVER_ROUTE, $config['route'] );
		$this->assertSame( array( HttpTransport::class ), $config['transports'] );
		$this->assertSame( ErrorLogMcpErrorHandler::class, $config['error_handler'] );
		$this->assertSame( $abilities, $config['tools'] );
		$this->assertSame( array( $auth, 'authenticate_request' ), $config['permission_callback'] );
	}

	public function test_public_catalog_mcp_allows_anonymous_catalog_tools_only(): void {
		$GLOBALS['ngw_test_wp_state']['options'][ Activator::OPTION_SETTINGS ] = array(
			'mcp_enabled'              => true,
			'mcp_allow_public_catalog' => true,
		);

		$auth = new McpAuthenticator();
		$auth->generate_token();

		// Invalid token is still rejected even when public catalog is enabled.
		$bad_token_req = $this->make_request( array( 'Authorization' => 'Bearer invalid' ) );
		$this->assertFalse( $auth->authenticate_request( $bad_token_req ) );

		// Anonymous request is accepted as an anonymous public session.
		$anon_req = $this->make_request( array() );
		$this->assertTrue( $auth->authenticate_request( $anon_req ) );
		$this->assertTrue( $auth->is_anonymous_public_session() );

		$context = $this->createMock( WooCommerceContext::class );
		$context->method( 'get_current_user_id' )->willReturn( 0 );

		$container = new Container();
		$container->instance( WooCommerceContext::class, $context );
		$container->instance( McpAuthenticator::class, $auth );

		$registrar = new AbilityRegistrar( $container );

		// Allowed public catalog/store tools.
		$this->assertTrue( $registrar->check_permission( 'check_stock' ) );
		$this->assertTrue( $registrar->check_permission( 'check_product_price' ) );
		$this->assertTrue( $registrar->check_permission( 'get_product_details' ) );
		$this->assertTrue( $registrar->check_permission( 'get_product_categories' ) );
		$this->assertTrue( $registrar->check_permission( 'search_products' ) );
		$this->assertTrue( $registrar->check_permission( 'get_store_info' ) );

		// Blocked cart/checkout/order tools.
		$this->assertFalse( $registrar->check_permission( 'add_to_cart' ) );
		$this->assertFalse( $registrar->check_permission( 'create_checkout' ) );
		$this->assertFalse( $registrar->check_permission( 'get_my_orders' ) );
		$this->assertFalse( $registrar->check_permission( 'track_order' ) );

		// SEC-01: tools/list filter hides restricted tools for anonymous MCP session.
		$mcp_registrar = new McpServerRegistrar( $auth, $registrar );
		$filtered      = $mcp_registrar->filter_tools_list(
			array(
				array( 'name' => 'nextgenware-woocommerce-check-stock' ),
				array( 'name' => 'nextgenware-woocommerce-add-to-cart' ),
				array( 'name' => 'nextgenware-woocommerce-create-checkout' ),
			)
		);
		$this->assertCount( 1, $filtered );
		$this->assertSame( 'nextgenware-woocommerce-check-stock', $filtered[0]['name'] );
	}

	/**
	 * @param array<string, string> $headers
	 */
	private function make_request( array $headers ): object {
		return new class( $headers ) {
			/** @param array<string, string> $headers */
			public function __construct( private array $headers ) {}

			public function get_header( string $key ): string {
				foreach ( $this->headers as $name => $value ) {
					if ( 0 === strcasecmp( $name, $key ) ) {
						return $value;
					}
				}
				return '';
			}
		};
	}
}
