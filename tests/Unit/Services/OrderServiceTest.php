<?php
/**
 * Unit tests for OrderService.
 *
 * @package Nextgenware\WooCommerceAiBridge\Tests\Unit\Services
 */

declare(strict_types=1);

namespace Nextgenware\WooCommerceAiBridge\Tests\Unit\Services;

use DateTimeImmutable;
use Nextgenware\WooCommerceAiBridge\Services\OrderService;
use Nextgenware\WooCommerceAiBridge\Services\ServiceException;
use Nextgenware\WooCommerceAiBridge\Services\WooCommerceContext;
use PHPUnit\Framework\TestCase;

final class OrderServiceTest extends TestCase {
	public function test_get_my_orders_requires_authenticated_customer(): void {
		$context = $this->createMock( WooCommerceContext::class );
		$service = new OrderService( $context );

		$this->expectException( ServiceException::class );
		$this->expectExceptionCode( 401 );
		$service->get_my_orders( 0 );
	}

	public function test_get_order_details_blocks_cross_customer_access(): void {
		$order   = $this->make_order( 101, 42, 'wc_order_secret' );
		$context = $this->createMock( WooCommerceContext::class );
		$context->method( 'get_order' )->with( 101 )->willReturn( $order );

		$service = new OrderService( $context );

		$this->expectException( ServiceException::class );
		$this->expectExceptionCode( 403 );
		$service->get_order_details( 101, 99 );
	}

	public function test_get_order_details_succeeds_for_owner(): void {
		$order   = $this->make_order( 101, 42, 'wc_order_secret' );
		$context = $this->createMock( WooCommerceContext::class );
		$context->method( 'get_order' )->with( 101 )->willReturn( $order );
		$context->method( 'format_decimal' )->willReturnCallback( static fn( $v ) => number_format( (float) $v, 2, '.', '' ) );

		$service = new OrderService( $context );
		$details = $service->get_order_details( 101, 42 );

		$this->assertSame( 101, $details['order_id'] );
		$this->assertSame( 'processing', $details['status'] );
		$this->assertSame( '99.00', $details['total'] );
	}

	public function test_track_order_allows_valid_order_key_or_owner(): void {
		$order   = $this->make_order( 101, 42, 'wc_order_secret' );
		$context = $this->createMock( WooCommerceContext::class );
		$context->method( 'get_order' )->with( 101 )->willReturn( $order );

		$service = new OrderService( $context );
		$tracked = $service->track_order( 101, 0, 'wc_order_secret' );

		$this->assertSame( 'processing', $tracked['status'] );
		$this->assertSame( 'Flat rate', $tracked['shipping_method'] );
	}

	public function test_track_order_rejects_invalid_order_key(): void {
		$order   = $this->make_order( 101, 42, 'wc_order_secret' );
		$context = $this->createMock( WooCommerceContext::class );
		$context->method( 'get_order' )->with( 101 )->willReturn( $order );

		$service = new OrderService( $context );

		$this->expectException( ServiceException::class );
		$this->expectExceptionCode( 403 );
		$service->track_order( 101, 0, 'wrong_key' );
	}

	private function make_order( int $id, int $customer_id, string $order_key ): object {
		return new class( $id, $customer_id, $order_key ) {
			public function __construct(
				private int $id,
				private int $customer_id,
				private string $order_key
			) {}
			public function get_id(): int { return $this->id; }
			public function get_order_number(): string { return (string) $this->id; }
			public function get_customer_id(): int { return $this->customer_id; }
			public function get_order_key(): string { return $this->order_key; }
			public function get_status(): string { return 'processing'; }
			public function get_total(): string { return '99.00'; }
			public function get_currency(): string { return 'USD'; }
			public function get_item_count(): int { return 1; }
			public function get_items(): array { return array(); }
			public function get_shipping_total(): string { return '5.00'; }
			public function get_discount_total(): string { return '0.00'; }
			public function get_total_tax(): string { return '0.00'; }
			public function get_payment_method_title(): string { return 'Card'; }
			public function get_shipping_method(): string { return 'Flat rate'; }
			public function get_date_created(): DateTimeImmutable { return new DateTimeImmutable( '2026-12-01T10:00:00+00:00' ); }
			public function get_date_paid(): ?DateTimeImmutable { return null; }
		};
	}
}
