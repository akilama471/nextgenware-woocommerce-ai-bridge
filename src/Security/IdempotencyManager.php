<?php
/**
 * Checkout idempotency manager to prevent duplicate order creation.
 *
 * @package Nextgenware\WooCommerceAiBridge\Security
 */

declare(strict_types=1);

namespace Nextgenware\WooCommerceAiBridge\Security;

use Nextgenware\WooCommerceAiBridge\Services\WooCommerceContext;

/**
 * Prevents duplicate WooCommerce orders for repeated checkout requests with the same idempotency key.
 */
final class IdempotencyManager {
	private const TRANSIENT_PREFIX = 'ngw_wc_ai_idem_';
	private const TTL_SECONDS      = 86400; // 24 hours.

	private WooCommerceContext $context;

	public function __construct( WooCommerceContext $context ) {
		$this->context = $context;
	}

	/**
	 * Compute a caller-scoped idempotency hash to prevent cross-customer collisions.
	 */
	public function get_scoped_key( string $idempotency_key ): string {
		$key = sanitize_text_field( trim( $idempotency_key ) );
		if ( '' === $key ) {
			return '';
		}

		$user_id = $this->context->get_current_user_id();
		$scope   = $user_id > 0
			? 'user:' . $user_id
			: 'guest:' . hash( 'sha256', (string) ( $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0' ) );

		return hash( 'sha256', $scope . '|' . $key );
	}

	/**
	 * Look up an existing order summary for a caller-scoped idempotency key.
	 *
	 * @return array<string, mixed>|null
	 */
	public function find_existing_order( string $idempotency_key ): ?array {
		$scoped_key = $this->get_scoped_key( $idempotency_key );
		if ( '' === $scoped_key ) {
			return null;
		}

		$transient_key = self::TRANSIENT_PREFIX . $scoped_key;
		if ( function_exists( 'get_transient' ) ) {
			$cached = get_transient( $transient_key );
			if ( is_array( $cached ) && ! empty( $cached['order_id'] ) ) {
				return $cached;
			}
		}

		// Fallback to WooCommerce CRUD order meta query (HPOS-compatible).
		$orders = $this->context->get_orders(
			array(
				'limit'      => 1,
				'meta_key'   => '_ngw_wc_ai_idempotency_key',
				'meta_value' => $scoped_key,
			)
		);

		if ( empty( $orders ) || ! is_object( $orders[0] ) ) {
			return null;
		}

		$order = $orders[0];
		return array(
			'order_id'       => (int) $order->get_id(),
			'order_number'   => method_exists( $order, 'get_order_number' ) ? (string) $order->get_order_number() : (string) $order->get_id(),
			'status'         => (string) $order->get_status(),
			'total'          => $this->context->format_decimal( (string) $order->get_total() ),
			'currency'       => (string) $order->get_currency(),
			'payment_method' => method_exists( $order, 'get_payment_method' ) ? (string) $order->get_payment_method() : '',
			'payment_url'    => method_exists( $order, 'get_checkout_payment_url' ) ? (string) $order->get_checkout_payment_url() : '',
			'deduplicated'   => true,
		);
	}

	/**
	 * Cache a created order summary under its caller-scoped idempotency key.
	 *
	 * @param array<string, mixed> $order_summary Order summary returned by CheckoutService.
	 */
	public function record_order( string $idempotency_key, array $order_summary ): void {
		$scoped_key = $this->get_scoped_key( $idempotency_key );
		if ( '' === $scoped_key || empty( $order_summary['order_id'] ) ) {
			return;
		}

		if ( function_exists( 'set_transient' ) ) {
			set_transient(
				self::TRANSIENT_PREFIX . $scoped_key,
				array_merge( $order_summary, array( 'deduplicated' => true ) ),
				self::TTL_SECONDS
			);
		}
	}
}
