<?php
/**
 * Unit tests for Phase 6 security, rate limiting, idempotency, payment verification, and audit logging.
 *
 * @package Nextgenware\WooCommerceAiBridge\Tests\Unit\Security
 */

declare(strict_types=1);

namespace Nextgenware\WooCommerceAiBridge\Tests\Unit\Security;

use Nextgenware\WooCommerceAiBridge\Core\Activator;
use Nextgenware\WooCommerceAiBridge\Logging\AuditLogger;
use Nextgenware\WooCommerceAiBridge\Security\IdempotencyManager;
use Nextgenware\WooCommerceAiBridge\Security\PaymentVerifier;
use Nextgenware\WooCommerceAiBridge\Security\PermissionPolicy;
use Nextgenware\WooCommerceAiBridge\Security\RateLimiter;
use Nextgenware\WooCommerceAiBridge\Services\CartService;
use Nextgenware\WooCommerceAiBridge\Services\CheckoutService;
use Nextgenware\WooCommerceAiBridge\Services\ServiceException;
use Nextgenware\WooCommerceAiBridge\Services\WooCommerceContext;
use PHPUnit\Framework\TestCase;

final class SecurityHardeningTest extends TestCase {
	protected function setUp(): void {
		$GLOBALS['ngw_test_wp_state']['options']         = array();
		$GLOBALS['ngw_test_wp_state']['transient_store'] = array();
		$GLOBALS['ngw_test_audit_logs']                  = array();
	}

	public function test_rate_limiter_blocks_after_limit_exceeded(): void {
		$GLOBALS['ngw_test_wp_state']['options'][ Activator::OPTION_SETTINGS ] = array(
			'rate_limit_per_minute' => 2,
		);

		$limiter = new RateLimiter();
		$id      = $limiter->get_client_identifier( 0, '203.0.113.10' );

		$this->assertTrue( $limiter->check_and_increment( $id ) );
		$this->assertTrue( $limiter->check_and_increment( $id ) );
		$this->assertFalse( $limiter->check_and_increment( $id ) );
	}

	public function test_checkout_idempotency_prevents_duplicate_orders(): void {
		$cart = new class() {
			public function get_cart(): array {
				return array( 'k1' => array( 'product_id' => 1, 'quantity' => 1, 'line_subtotal' => 30, 'line_total' => 30 ) );
			}
			public function needs_payment(): bool { return true; }
			public function get_cart_contents_count(): int { return 1; }
			public function get_applied_coupons(): array { return array(); }
			public function get_totals(): array {
				return array( 'subtotal' => 30, 'discount_total' => 0, 'shipping_total' => 0, 'total_tax' => 0, 'total' => 30 );
			}
		};

		$gateways = new class() {
			public function get_available_payment_gateways(): array {
				return array( (object) array( 'id' => 'cod', 'title' => 'COD', 'description' => '' ) );
			}
		};

		$checkout = new class() {
			public int $calls = 0;
			public function create_order( array $data ): int {
				++$this->calls;
				return 888;
			}
		};

		$order = new class() {
			public function get_id(): int { return 888; }
			public function get_order_number(): string { return '888'; }
			public function get_status(): string { return 'pending'; }
			public function get_total(): string { return '30.00'; }
			public function get_currency(): string { return 'USD'; }
			public function get_checkout_payment_url(): string { return 'https://example.com/pay/888'; }
			public function update_meta_data( string $k, string $v ): void {}
			public function save(): void {}
		};

		$context = $this->createMock( WooCommerceContext::class );
		$context->method( 'get_cart' )->willReturn( $cart );
		$context->method( 'get_payment_gateways' )->willReturn( $gateways );
		$context->method( 'get_checkout' )->willReturn( $checkout );
		$context->method( 'get_order' )->with( 888 )->willReturn( $order );
		$context->method( 'get_currency' )->willReturn( 'USD' );
		$context->method( 'format_decimal' )->willReturnCallback( static fn( $v ) => number_format( (float) $v, 2, '.', '' ) );

		$service = new CheckoutService( $context, new CartService( $context ), new IdempotencyManager( $context ) );

		$payload = array(
			'confirm_order'   => true,
			'idempotency_key' => 'order-key-abc',
			'payment_method'  => 'cod',
			'billing'         => array(
				'first_name' => 'Ada',
				'last_name'  => 'Lovelace',
				'email'      => 'ada@example.com',
				'address_1'  => '1 Main St',
				'city'       => 'Colombo',
				'country'    => 'LK',
			),
		);

		$first  = $service->create_checkout( $payload );
		$second = $service->create_checkout( $payload );

		$this->assertSame( 888, $first['order_id'] );
		$this->assertSame( 888, $second['order_id'] );
		$this->assertTrue( $second['deduplicated'] );
		$this->assertSame( 1, $checkout->calls );
	}

	public function test_payment_verifier_checks_ownership_and_returns_safe_status(): void {
		$order = new class() {
			public function get_id(): int { return 55; }
			public function get_customer_id(): int { return 12; }
			public function get_status(): string { return 'processing'; }
			public function get_payment_method(): string { return 'onepay'; }
			public function get_transaction_id(): string { return 'tx_secret_999'; }
			public function is_paid(): bool { return true; }
			public function needs_payment(): bool { return false; }
		};

		$gateways = new class() {
			public function get_available_payment_gateways(): array {
				return array( 'onepay' => (object) array( 'id' => 'onepay' ) );
			}
		};

		$context = $this->createMock( WooCommerceContext::class );
		$context->method( 'get_order' )->with( 55 )->willReturn( $order );
		$context->method( 'get_payment_gateways' )->willReturn( $gateways );

		$verifier = new PaymentVerifier( $context );
		$status   = $verifier->verify_order_payment( 55, 12 );

		$this->assertTrue( $status['is_paid'] );
		$this->assertTrue( $status['gateway_available'] );
		$this->assertTrue( $status['has_transaction_id'] );
		$this->assertArrayNotHasKey( 'transaction_id', $status );

		$this->expectException( ServiceException::class );
		$this->expectExceptionCode( 403 );
		$verifier->verify_order_payment( 55, 99 );
	}

	public function test_permission_policy_respects_overrides(): void {
		$GLOBALS['ngw_test_wp_state']['options'][ PermissionPolicy::OPTION_TOOL_PERMISSIONS ] = array(
			'search_products' => PermissionPolicy::LEVEL_CUSTOMER,
		);

		$policy = new PermissionPolicy();
		$this->assertFalse( $policy->is_allowed( 'search_products', 0 ) );
		$this->assertTrue( $policy->is_allowed( 'search_products', 5 ) );
	}

	public function test_audit_logger_redacts_sensitive_fields(): void {
		$logger = new AuditLogger();
		$logger->log(
			array(
				'channel'   => 'webmcp',
				'tool_name' => 'create_checkout',
				'user_id'   => 7,
				'ip'        => '192.0.2.5',
				'status'    => 'success',
				'context'   => array(
					'payment_method' => 'cod',
					'billing'        => array(
						'first_name' => 'Ada',
						'email'      => 'ada@example.com',
						'phone'      => '+94771234567',
					),
					'token'           => 'secret-bearer-token',
					'nonce'           => 'wp-nonce-123',
					'idempotency_key' => 'idem-secret-xyz',
				),
			)
		);

		$logs = $logger->query_logs( 10 );
		$this->assertCount( 1, $logs );
		$this->assertStringNotContainsString( 'ada@example.com', $logs[0]['summary'] );
		$this->assertStringNotContainsString( '+94771234567', $logs[0]['summary'] );
		$this->assertStringNotContainsString( 'secret-bearer-token', $logs[0]['summary'] );
		$this->assertStringNotContainsString( 'wp-nonce-123', $logs[0]['summary'] );
		$this->assertStringNotContainsString( 'idem-secret-xyz', $logs[0]['summary'] );
		$this->assertStringContainsString( '[REDACTED]', $logs[0]['summary'] );
	}

	public function test_idempotency_keys_are_scoped_per_customer(): void {
		$ctx1 = $this->createMock( WooCommerceContext::class );
		$ctx1->method( 'get_current_user_id' )->willReturn( 10 );

		$ctx2 = $this->createMock( WooCommerceContext::class );
		$ctx2->method( 'get_current_user_id' )->willReturn( 20 );

		$mgr1 = new IdempotencyManager( $ctx1 );
		$mgr2 = new IdempotencyManager( $ctx2 );

		$mgr1->record_order( 'shared-key', array( 'order_id' => 101 ) );

		$this->assertNotNull( $mgr1->find_existing_order( 'shared-key' ) );
		$this->assertNull( $mgr2->find_existing_order( 'shared-key' ) );
	}
}
