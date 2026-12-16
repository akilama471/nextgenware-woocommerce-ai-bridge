<?php
/**
 * Unit tests for ToolCatalog and AbilityRegistrar.
 *
 * @package Nextgenware\WooCommerceAiBridge\Tests\Unit\Abilities
 */

declare(strict_types=1);

namespace Nextgenware\WooCommerceAiBridge\Tests\Unit\Abilities;

use Nextgenware\WooCommerceAiBridge\Abilities\AbilityRegistrar;
use Nextgenware\WooCommerceAiBridge\Abilities\ToolCatalog;
use Nextgenware\WooCommerceAiBridge\Core\Container;
use Nextgenware\WooCommerceAiBridge\Services\StoreService;
use Nextgenware\WooCommerceAiBridge\Services\WooCommerceContext;
use PHPUnit\Framework\TestCase;

final class ToolCatalogAndRegistrarTest extends TestCase {
	protected function setUp(): void {
		$GLOBALS['ngw_test_wp_state']['options']            = array();
		$GLOBALS['ngw_test_wp_state']['ability_categories'] = array();
		$GLOBALS['ngw_test_wp_state']['abilities']          = array();
	}

	public function test_catalog_contains_all_25_tools_with_valid_schemas_and_names(): void {
		$tools = ToolCatalog::all();

		$this->assertCount( 25, $tools );

		foreach ( $tools as $tool_name => $def ) {
			$ability_name = ToolCatalog::to_ability_name( $tool_name );
			$this->assertMatchesRegularExpression( '/^[a-z0-9-]+\/[a-z0-9-]+$/', $ability_name );
			$this->assertNotEmpty( $def['label'] );
			$this->assertNotEmpty( $def['description'] );
			$this->assertSame( 'object', $def['input_schema']['type'] );
			$this->assertFalse( $def['input_schema']['additionalProperties'] );
			$this->assertSame( 'object', $def['output_schema']['type'] );
			$this->assertArrayHasKey( 'readonly', $def['annotations'] );
			$this->assertArrayHasKey( 'destructive', $def['annotations'] );
			$this->assertArrayHasKey( 'idempotent', $def['annotations'] );
		}
	}

	public function test_registrar_registers_category_and_respects_disabled_tools(): void {
		$GLOBALS['ngw_test_wp_state']['options'][ AbilityRegistrar::OPTION_DISABLED_TOOLS ] = array( 'create_checkout' );

		$container = new Container();
		$registrar = new AbilityRegistrar( $container );

		$registrar->register_category();
		$registrar->register_abilities();

		$this->assertArrayHasKey( ToolCatalog::CATEGORY_SLUG, $GLOBALS['ngw_test_wp_state']['ability_categories'] );
		$this->assertCount( 24, $GLOBALS['ngw_test_wp_state']['abilities'] );
		$this->assertArrayNotHasKey( 'nextgenware-woocommerce/create-checkout', $GLOBALS['ngw_test_wp_state']['abilities'] );
		$this->assertArrayHasKey( 'nextgenware-woocommerce/search-products', $GLOBALS['ngw_test_wp_state']['abilities'] );
	}

	public function test_check_permission_enforces_customer_login_for_order_tools(): void {
		$context = $this->createMock( WooCommerceContext::class );
		$context->method( 'get_current_user_id' )->willReturn( 0 );

		$container = new Container();
		$container->instance( WooCommerceContext::class, $context );

		$registrar = new AbilityRegistrar( $container );

		$this->assertTrue( $registrar->check_permission( 'search_products' ) );
		$this->assertFalse( $registrar->check_permission( 'get_my_orders' ) );
		$this->assertFalse( $registrar->check_permission( 'get_order_details' ) );
	}

	public function test_execute_tool_dispatches_to_service_and_handles_errors(): void {
		$context = $this->createMock( WooCommerceContext::class );
		$context->method( 'get_current_user_id' )->willReturn( 0 );
		$context->method( 'get_currency' )->willReturn( 'USD' );
		$context->method( 'get_option' )->willReturn( 'Demo Store' );

		$container = new Container();
		$container->instance( WooCommerceContext::class, $context );
		$container->singleton( StoreService::class, static fn( Container $c ): StoreService => new StoreService( $c->get( WooCommerceContext::class ) ) );

		$registrar = new AbilityRegistrar( $container );

		$store_info = $registrar->execute_tool( 'get_store_info' );
		$this->assertIsArray( $store_info );
		$this->assertSame( 'USD', $store_info['currency'] );

		$denied = $registrar->execute_tool( 'get_my_orders' );
		$this->assertIsArray( $denied );
		$this->assertTrue( $denied['error'] );
		$this->assertSame( 'forbidden', $denied['code'] );
	}
}
