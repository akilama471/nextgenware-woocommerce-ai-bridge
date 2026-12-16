<?php
/**
 * Unit tests for CartService.
 *
 * @package Nextgenware\WooCommerceAiBridge\Tests\Unit\Services
 */

declare(strict_types=1);

namespace Nextgenware\WooCommerceAiBridge\Tests\Unit\Services;

use Nextgenware\WooCommerceAiBridge\Services\CartService;
use Nextgenware\WooCommerceAiBridge\Services\ServiceException;
use Nextgenware\WooCommerceAiBridge\Services\WooCommerceContext;
use PHPUnit\Framework\TestCase;

final class CartServiceTest extends TestCase {
	public function test_add_to_cart_and_apply_coupon_updates_totals(): void {
		$cart = $this->make_fake_cart();

		$context = $this->createMock( WooCommerceContext::class );
		$context->method( 'get_cart' )->willReturn( $cart );
		$context->method( 'get_currency' )->willReturn( 'USD' );
		$context->method( 'format_decimal' )->willReturnCallback( static fn( $v ) => number_format( (float) $v, 2, '.', '' ) );

		$service = new CartService( $context );
		$added   = $service->add_to_cart( 10, 2 );

		$this->assertSame( 'item_10', $added['added_item_key'] );
		$this->assertSame( 2, $added['item_count'] );

		$couponed = $service->apply_coupon( 'SAVE10' );
		$this->assertSame( 'SAVE10', $couponed['applied_coupon'] );
		$this->assertContains( 'SAVE10', $couponed['applied_coupons'] );
	}

	public function test_update_cart_item_throws_404_when_key_missing(): void {
		$cart    = $this->make_fake_cart();
		$context = $this->createMock( WooCommerceContext::class );
		$context->method( 'get_cart' )->willReturn( $cart );

		$service = new CartService( $context );

		$this->expectException( ServiceException::class );
		$this->expectExceptionCode( 404 );
		$service->update_cart_item( 'nonexistent_key', 2 );
	}

	public function test_apply_coupon_throws_when_coupon_invalid(): void {
		$cart    = $this->make_fake_cart( false );
		$context = $this->createMock( WooCommerceContext::class );
		$context->method( 'get_cart' )->willReturn( $cart );
		$context->method( 'pull_error_notices' )->willReturn( array( 'Coupon "INVALID" does not exist!' ) );

		$service = new CartService( $context );

		$this->expectException( ServiceException::class );
		$this->expectExceptionMessage( 'Coupon "INVALID" does not exist!' );
		$service->apply_coupon( 'INVALID' );
	}

	private function make_fake_cart( bool $coupon_succeeds = true ): object {
		return new class( $coupon_succeeds ) {
			private array $items = array();
			private array $coupons = array();

			public function __construct( private bool $coupon_succeeds ) {}

			public function get_cart(): array { return $this->items; }

			public function add_to_cart( int $product_id, int $quantity ): string {
				$key = 'item_' . $product_id;
				$this->items[ $key ] = array(
					'product_id'    => $product_id,
					'variation_id'  => 0,
					'quantity'      => $quantity,
					'line_subtotal' => 50 * $quantity,
					'line_total'    => 50 * $quantity,
					'data'          => new class() {
						public function get_name(): string { return 'Test Product'; }
					},
				);
				return $key;
			}

			public function set_quantity( string $key, int $quantity ): bool {
				if ( ! isset( $this->items[ $key ] ) ) {
					return false;
				}
				$this->items[ $key ]['quantity'] = $quantity;
				return true;
			}

			public function remove_cart_item( string $key ): bool {
				unset( $this->items[ $key ] );
				return true;
			}

			public function apply_coupon( string $code ): bool {
				if ( ! $this->coupon_succeeds ) {
					return false;
				}
				$this->coupons[] = $code;
				return true;
			}

			public function calculate_totals(): void {}

			public function get_cart_contents_count(): int {
				return array_sum( array_column( $this->items, 'quantity' ) );
			}

			public function get_applied_coupons(): array {
				return $this->coupons;
			}

			public function get_totals(): array {
				$subtotal = array_sum( array_column( $this->items, 'line_total' ) );
				return array(
					'subtotal'       => $subtotal,
					'discount_total' => 0,
					'shipping_total' => 0,
					'total_tax'      => 0,
					'total'          => $subtotal,
				);
			}
		};
	}
}
