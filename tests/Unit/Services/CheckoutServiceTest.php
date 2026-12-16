<?php
/**
 * Unit tests for CheckoutService.
 *
 * @package Nextgenware\WooCommerceAiBridge\Tests\Unit\Services
 */

declare(strict_types=1);

namespace Nextgenware\WooCommerceAiBridge\Tests\Unit\Services;

use Nextgenware\WooCommerceAiBridge\Services\CartService;
use Nextgenware\WooCommerceAiBridge\Services\CheckoutService;
use Nextgenware\WooCommerceAiBridge\Services\ServiceException;
use Nextgenware\WooCommerceAiBridge\Services\WooCommerceContext;
use PHPUnit\Framework\TestCase;

final class CheckoutServiceTest extends TestCase {
	public function test_validate_checkout_reports_missing_fields_and_invalid_gateway(): void {
		$context = $this->make_checkout_context( array( 'item_1' => array( 'product_id' => 1, 'quantity' => 1, 'line_subtotal' => 25, 'line_total' => 25 ) ) );
		$service = new CheckoutService( $context, new CartService( $context ) );

		$result = $service->validate_checkout(
			array(
				'billing'        => array( 'first_name' => 'Ada', 'email' => 'not-an-email' ),
				'payment_method' => 'unknown_gw',
			)
		);

		$this->assertFalse( $result['valid'] );
		$this->assertContains( 'Invalid billing email address.', $result['errors'] );
		$this->assertContains( 'Payment method "unknown_gw" is not available.', $result['errors'] );
	}

	public function test_create_checkout_requires_explicit_confirmation(): void {
		$context = $this->make_checkout_context( array( 'item_1' => array( 'product_id' => 1, 'quantity' => 1, 'line_subtotal' => 25, 'line_total' => 25 ) ) );
		$service = new CheckoutService( $context, new CartService( $context ) );

		$this->expectException( ServiceException::class );
		$this->expectExceptionMessage( 'Explicit customer confirmation' );
		$service->create_checkout( array( 'confirm_order' => false ) );
	}

	public function test_create_checkout_creates_order_with_idempotency_key(): void {
		$context = $this->make_checkout_context( array( 'item_1' => array( 'product_id' => 1, 'quantity' => 1, 'line_subtotal' => 25, 'line_total' => 25 ) ) );
		$service = new CheckoutService( $context, new CartService( $context ) );

		$order = $service->create_checkout(
			array(
				'confirm_order'   => true,
				'idempotency_key' => 'idem-123',
				'payment_method'  => 'cod',
				'billing'         => array(
					'first_name' => 'Ada',
					'last_name'  => 'Lovelace',
					'email'      => 'ada@example.com',
					'address_1'  => '123 Main St',
					'city'       => 'Colombo',
					'country'    => 'LK',
				),
			)
		);

		$this->assertSame( 777, $order['order_id'] );
		$this->assertSame( 'pending', $order['status'] );
		$this->assertSame( '25.00', $order['total'] );
		$this->assertFalse( $order['payment_processed'] );
		$this->assertTrue( $context->get_cart()->emptied );
	}

	public function test_create_checkout_blocks_payment_processing_fields(): void {
		$context = $this->make_checkout_context( array( 'item_1' => array( 'product_id' => 1, 'quantity' => 1, 'line_subtotal' => 25, 'line_total' => 25 ) ) );
		$service = new CheckoutService( $context, new CartService( $context ) );

		$this->expectException( ServiceException::class );
		$this->expectExceptionMessage( 'Direct payment processing is disabled' );
		$service->create_checkout(
			array(
				'confirm_order'   => true,
				'process_payment' => true,
			)
		);
	}

	private function make_checkout_context( array $cart_items ): WooCommerceContext {
		$cart = new class( $cart_items ) {
			public bool $emptied = false;
			public function __construct( private array $items ) {}
			public function get_cart(): array { return $this->items; }
			public function empty_cart(): void { $this->emptied = true; $this->items = array(); }
			public function needs_shipping(): bool { return false; }
			public function needs_payment(): bool { return true; }
			public function calculate_totals(): void {}
			public function get_cart_contents_count(): int { return count( $this->items ); }
			public function get_applied_coupons(): array { return array(); }
			public function get_totals(): array {
				return array( 'subtotal' => 25, 'discount_total' => 0, 'shipping_total' => 0, 'total_tax' => 0, 'total' => 25 );
			}
		};

		$gateways = new class() {
			public function get_available_payment_gateways(): array {
				return array(
					(object) array( 'id' => 'cod', 'title' => 'Cash on delivery', 'description' => 'Pay on delivery' ),
				);
			}
		};

		$checkout = new class() {
			public function create_order( array $data ): int {
				return 777;
			}
		};

		$order = new class() {
			public array $meta = array();
			public function get_id(): int { return 777; }
			public function get_order_number(): string { return '777'; }
			public function get_status(): string { return 'pending'; }
			public function get_total(): string { return '25.00'; }
			public function get_currency(): string { return 'USD'; }
			public function get_checkout_payment_url(): string { return 'https://example.com/checkout/order-pay/777/'; }
			public function update_meta_data( string $k, string $v ): void { $this->meta[ $k ] = $v; }
			public function save(): void {}
		};

		$context = $this->createMock( WooCommerceContext::class );
		$context->method( 'get_cart' )->willReturn( $cart );
		$context->method( 'get_payment_gateways' )->willReturn( $gateways );
		$context->method( 'get_checkout' )->willReturn( $checkout );
		$context->method( 'get_order' )->with( 777 )->willReturn( $order );
		$context->method( 'get_currency' )->willReturn( 'USD' );
		$context->method( 'format_decimal' )->willReturnCallback( static fn( $v ) => number_format( (float) $v, 2, '.', '' ) );

		return $context;
	}
}
