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
use Nextgenware\WooCommerceAiBridge\MCP\McpAuthenticator;
use Nextgenware\WooCommerceAiBridge\MCP\McpServerRegistrar;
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
