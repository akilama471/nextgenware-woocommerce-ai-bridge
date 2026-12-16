<?php
/**
 * Unit tests for ProductService.
 *
 * @package Nextgenware\WooCommerceAiBridge\Tests\Unit\Services
 */

declare(strict_types=1);

namespace Nextgenware\WooCommerceAiBridge\Tests\Unit\Services;

use Nextgenware\WooCommerceAiBridge\Services\ProductService;
use Nextgenware\WooCommerceAiBridge\Services\ServiceException;
use Nextgenware\WooCommerceAiBridge\Services\WooCommerceContext;
use PHPUnit\Framework\TestCase;

final class ProductServiceTest extends TestCase {
	public function test_search_products_filters_and_paginates(): void {
		$product1 = $this->make_product( 10, 'Gaming Mouse', '49.99' );
		$product2 = $this->make_product( 11, 'Mechanical Keyboard', '129.99' );

		$context = $this->createMock( WooCommerceContext::class );
		$context->method( 'get_currency' )->willReturn( 'USD' );
		$context->method( 'format_decimal' )->willReturnCallback( static fn( $v ) => number_format( (float) $v, 2, '.', '' ) );
		$context->method( 'get_products' )->willReturn(
			array(
				'products'      => array( $product1, $product2 ),
				'total'         => 2,
				'max_num_pages' => 1,
			)
		);

		$service = new ProductService( $context );
		$result  = $service->search_products( array( 'min_price' => 40, 'max_price' => 100 ) );

		$this->assertSame( 'USD', $result['currency'] );
		$this->assertCount( 1, $result['items'] );
		$this->assertSame( 10, $result['items'][0]['id'] );
		$this->assertSame( 'Gaming Mouse', $result['items'][0]['name'] );
		$this->assertSame( 1, $result['total'] );
		$this->assertSame( 1, $result['total_pages'] );
	}

	public function test_search_products_rejects_invalid_price_range(): void {
		$context = $this->createMock( WooCommerceContext::class );
		$service = new ProductService( $context );

		$this->expectException( ServiceException::class );
		$this->expectExceptionMessage( 'min_price cannot exceed max_price.' );
		$service->search_products( array( 'min_price' => 200, 'max_price' => 50 ) );
	}

	public function test_get_product_details_throws_404_for_missing_or_unpublished(): void {
		$draft = $this->make_product( 99, 'Draft Item', '10.00', 'draft' );

		$context = $this->createMock( WooCommerceContext::class );
		$context->method( 'get_product' )->willReturn( $draft );

		$service = new ProductService( $context );

		$this->expectException( ServiceException::class );
		$this->expectExceptionCode( 404 );
		$service->get_product_details( 99 );
	}

	public function test_get_product_details_returns_formatted_payload(): void {
		$product = $this->make_product( 25, 'USB-C Hub', '39.50' );

		$context = $this->createMock( WooCommerceContext::class );
		$context->method( 'get_product' )->willReturn( $product );
		$context->method( 'format_decimal' )->willReturnCallback( static fn( $v ) => number_format( (float) $v, 2, '.', '' ) );

		$service = new ProductService( $context );
		$details = $service->get_product_details( 25 );

		$this->assertSame( 25, $details['id'] );
		$this->assertSame( 'USB-C Hub', $details['name'] );
		$this->assertSame( '39.50', $details['price'] );
		$this->assertSame( 4.5, $details['average_rating'] );
		$this->assertSame( 12, $details['review_count'] );
	}

	public function test_get_product_categories_maps_terms(): void {
		$term = (object) array(
			'term_id'     => 7,
			'name'        => 'Peripherals',
			'slug'        => 'peripherals',
			'parent'      => 0,
			'count'       => 15,
			'description' => '<p>Mice and keyboards</p>',
		);

		$context = $this->createMock( WooCommerceContext::class );
		$context->method( 'get_product_categories' )->willReturn( array( $term ) );

		$service    = new ProductService( $context );
		$categories = $service->get_product_categories();

		$this->assertCount( 1, $categories['items'] );
		$this->assertSame( 'Peripherals', $categories['items'][0]['name'] );
		$this->assertSame( 'Mice and keyboards', $categories['items'][0]['description'] );
	}

	private function make_product( int $id, string $name, string $price, string $status = 'publish' ): object {
		return new class( $id, $name, $price, $status ) {
			public function __construct(
				private int $id,
				private string $name,
				private string $price,
				private string $status
			) {}
			public function get_id(): int { return $this->id; }
			public function get_name(): string { return $this->name; }
			public function get_slug(): string { return sanitize_title( $this->name ); }
			public function get_sku(): string { return 'SKU-' . $this->id; }
			public function get_type(): string { return 'simple'; }
			public function get_status(): string { return $this->status; }
			public function get_price(): string { return $this->price; }
			public function get_regular_price(): string { return $this->price; }
			public function get_sale_price(): string { return ''; }
			public function is_on_sale(): bool { return false; }
			public function is_in_stock(): bool { return true; }
			public function get_stock_status(): string { return 'instock'; }
			public function get_permalink(): string { return 'https://example.com/product/' . $this->id; }
			public function get_image_id(): int { return 0; }
			public function get_attributes(): array { return array(); }
			public function get_description(): string { return '<p>Full description</p>'; }
			public function get_short_description(): string { return 'Short desc'; }
			public function get_average_rating(): float { return 4.5; }
			public function get_review_count(): int { return 12; }
			public function is_purchasable(): bool { return true; }
			public function get_manage_stock(): bool { return true; }
			public function get_stock_quantity(): int { return 8; }
		};
	}
}
