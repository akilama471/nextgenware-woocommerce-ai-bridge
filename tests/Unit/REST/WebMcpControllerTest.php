<?php
/**
 * Unit tests for WebMcpController.
 *
 * @package Nextgenware\WooCommerceAiBridge\Tests\Unit\REST
 */

declare(strict_types=1);

namespace Nextgenware\WooCommerceAiBridge\Tests\Unit\REST;

use Nextgenware\WooCommerceAiBridge\Abilities\AbilityRegistrar;
use Nextgenware\WooCommerceAiBridge\Core\Activator;
use Nextgenware\WooCommerceAiBridge\Core\Container;
use Nextgenware\WooCommerceAiBridge\REST\WebMcpController;
use Nextgenware\WooCommerceAiBridge\Security\PermissionPolicy;
use Nextgenware\WooCommerceAiBridge\Services\StoreService;
use Nextgenware\WooCommerceAiBridge\Services\WooCommerceContext;
use PHPUnit\Framework\TestCase;

final class WebMcpControllerTest extends TestCase {
	protected function setUp(): void {
		$GLOBALS['ngw_test_wp_state']['options'] = array(
			Activator::OPTION_SETTINGS => array(
				'webmcp_enabled' => true,
			),
		);
	}

	public function test_list_tools_returns_enabled_public_tools_only(): void {
		$context = $this->createMock( WooCommerceContext::class );
		$context->method( 'get_current_user_id' )->willReturn( 0 );

		$container = new Container();
		$container->instance( WooCommerceContext::class, $context );

		$controller = new WebMcpController( new AbilityRegistrar( $container ) );
		$response   = $controller->list_tools();

		$this->assertIsArray( $response );
		// 25 total minus 2 customer-only order tools (get_my_orders, get_order_details).
		$this->assertSame( 23, $response['count'] );
		$names = array_column( $response['tools'], 'name' );
		$this->assertContains( 'search_products', $names );
		$this->assertNotContains( 'get_my_orders', $names );
	}

	public function test_check_execute_permission_requires_nonce_for_mutations(): void {
		$context = $this->createMock( WooCommerceContext::class );
		$context->method( 'get_current_user_id' )->willReturn( 0 );

		$container = new Container();
		$container->instance( WooCommerceContext::class, $context );

		$controller = new WebMcpController( new AbilityRegistrar( $container ) );

		// Readonly public tool does not require wp_rest nonce.
		$readonly_req = $this->make_request( array( 'tool' => 'get_store_info' ) );
		$this->assertTrue( $controller->check_execute_permission( $readonly_req ) );

		// State-changing cart tool without nonce is rejected.
		$mutation_req = $this->make_request( array( 'tool' => 'add_to_cart' ) );
		$denied       = $controller->check_execute_permission( $mutation_req );
		$this->assertIsArray( $denied );
		$this->assertTrue( $denied['error'] );
		$this->assertSame( 'rest_forbidden', $denied['code'] );
	}

	public function test_check_execute_permission_enforces_nonce_when_overridden_to_customer(): void {
		$GLOBALS['ngw_test_wp_state']['options'][ PermissionPolicy::OPTION_TOOL_PERMISSIONS ] = array(
			'search_products' => PermissionPolicy::LEVEL_CUSTOMER,
		);

		$context = $this->createMock( WooCommerceContext::class );
		$context->method( 'get_current_user_id' )->willReturn( 5 );

		$container = new Container();
		$container->instance( WooCommerceContext::class, $context );

		$controller = new WebMcpController( new AbilityRegistrar( $container ), new PermissionPolicy() );
		$req        = $this->make_request( array( 'tool' => 'search_products' ) );
		$denied     = $controller->check_execute_permission( $req );

		$this->assertIsArray( $denied );
		$this->assertTrue( $denied['error'] );
		$this->assertSame( 'rest_forbidden', $denied['code'] );
	}

	public function test_execute_tool_dispatches_to_ability_registrar(): void {
		$context = $this->createMock( WooCommerceContext::class );
		$context->method( 'get_current_user_id' )->willReturn( 0 );
		$context->method( 'get_currency' )->willReturn( 'USD' );
		$context->method( 'get_option' )->willReturn( 'Test Shop' );

		$container = new Container();
		$container->instance( WooCommerceContext::class, $context );
		$container->singleton( StoreService::class, static fn( Container $c ): StoreService => new StoreService( $c->get( WooCommerceContext::class ) ) );

		$controller = new WebMcpController( new AbilityRegistrar( $container ) );
		$req        = $this->make_request( array( 'tool' => 'get_store_info', 'arguments' => array() ) );
		$result     = $controller->execute_tool( $req );

		$this->assertIsArray( $result );
		$this->assertSame( 'USD', $result['currency'] );
		$this->assertSame( 'Test Shop', $result['name'] );
	}

	/**
	 * @param array<string, mixed>  $params
	 * @param array<string, string> $headers
	 */
	private function make_request( array $params, array $headers = array() ): object {
		return new class( $params, $headers ) {
			/**
			 * @param array<string, mixed>  $params
			 * @param array<string, string> $headers
			 */
			public function __construct( private array $params, private array $headers ) {}

			public function get_param( string $key ): mixed {
				return $this->params[ $key ] ?? null;
			}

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
