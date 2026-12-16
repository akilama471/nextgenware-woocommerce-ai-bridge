<?php
/**
 * Unit tests for InventoryService.
 *
 * @package Nextgenware\WooCommerceAiBridge\Tests\Unit\Services
 */

declare(strict_types=1);

namespace Nextgenware\WooCommerceAiBridge\Tests\Unit\Services;

use Nextgenware\WooCommerceAiBridge\Services\InventoryService;
use Nextgenware\WooCommerceAiBridge\Services\ServiceException;
use Nextgenware\WooCommerceAiBridge\Services\WooCommerceContext;
use PHPUnit\Framework\TestCase;

final class InventoryServiceTest extends TestCase {
	public function test_check_stock_returns_product_stock(): void {
		$product = $this->make_inventory_product( 50, 0, 'publish', true, 14 );

		$context = $this->createMock( WooCommerceContext::class );
		$context->method( 'get_product' )->with( 50 )->willReturn( $product );

		$service = new InventoryService( $context );
		$stock   = $service->check_stock( 50 );

		$this->assertTrue( $stock['in_stock'] );
		$this->assertSame( 14, $stock['stock_quantity'] );
		$this->assertSame( 'instock', $stock['stock_status'] );
	}

	public function test_check_stock_rejects_mismatched_variation(): void {
		$parent    = $this->make_inventory_product( 50, 0, 'publish', true, 10 );
		$variation = $this->make_inventory_product( 51, 999, 'publish', true, 5 );

		$context = $this->createMock( WooCommerceContext::class );
		$context->method( 'get_product' )->willReturnMap(
			array(
				array( 50, $parent ),
				array( 51, $variation ),
			)
		);

		$service = new InventoryService( $context );

		$this->expectException( ServiceException::class );
		$this->expectExceptionCode( 404 );
		$service->check_stock( 50, 51 );
	}

	public function test_check_product_availability_checks_quantity(): void {
		$product = $this->make_inventory_product( 50, 0, 'publish', true, 3 );

		$context = $this->createMock( WooCommerceContext::class );
		$context->method( 'get_product' )->with( 50 )->willReturn( $product );

		$service = new InventoryService( $context );

		$ok = $service->check_product_availability( 50, 2 );
		$this->assertTrue( $ok['available'] );

		$too_many = $service->check_product_availability( 50, 5 );
		$this->assertFalse( $too_many['available'] );
		$this->assertFalse( $too_many['has_enough_stock'] );
	}

	public function test_check_product_price_returns_sale_breakdown(): void {
		$product = $this->make_inventory_product( 50, 0, 'publish', true, 5, '80', '100', '80' );

		$context = $this->createMock( WooCommerceContext::class );
		$context->method( 'get_product' )->with( 50 )->willReturn( $product );
		$context->method( 'get_currency' )->willReturn( 'USD' );
		$context->method( 'format_decimal' )->willReturnCallback( static fn( $v ) => number_format( (float) $v, 2, '.', '' ) );

		$service = new InventoryService( $context );
		$price   = $service->check_product_price( 50 );

		$this->assertSame( '80.00', $price['price'] );
		$this->assertSame( '100.00', $price['regular_price'] );
		$this->assertSame( '80.00', $price['sale_price'] );
		$this->assertTrue( $price['on_sale'] );
	}

	private function make_inventory_product(
		int $id,
		int $parent_id,
		string $status,
		bool $in_stock,
		int $qty,
		string $price = '50',
		string $regular_price = '50',
		string $sale_price = ''
	): object {
		return new class( $id, $parent_id, $status, $in_stock, $qty, $price, $regular_price, $sale_price ) {
			public function __construct(
				private int $id,
				private int $parent_id,
				private string $status,
				private bool $in_stock,
				private int $qty,
				private string $price,
				private string $regular_price,
				private string $sale_price
			) {}
			public function get_id(): int { return $this->id; }
			public function get_parent_id(): int { return $this->parent_id; }
			public function get_status(): string { return $this->status; }
			public function get_sku(): string { return 'SKU-' . $this->id; }
			public function is_in_stock(): bool { return $this->in_stock; }
			public function get_stock_status(): string { return $this->in_stock ? 'instock' : 'outofstock'; }
			public function get_manage_stock(): bool { return true; }
			public function get_stock_quantity(): int { return $this->qty; }
			public function backorders_allowed(): bool { return false; }
			public function is_purchasable(): bool { return true; }
			public function has_enough_stock( int $qty ): bool { return $qty <= $this->qty; }
			public function is_sold_individually(): bool { return false; }
			public function get_price(): string { return $this->price; }
			public function get_regular_price(): string { return $this->regular_price; }
			public function get_sale_price(): string { return $this->sale_price; }
			public function is_on_sale(): bool { return '' !== $this->sale_price; }
		};
	}
}
