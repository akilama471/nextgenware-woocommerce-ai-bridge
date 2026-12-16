<?php
/**
 * Payment gateway and order payment status verifier.
 *
 * @package Nextgenware\WooCommerceAiBridge\Security
 */

declare(strict_types=1);

namespace Nextgenware\WooCommerceAiBridge\Security;

use Nextgenware\WooCommerceAiBridge\Services\ServiceException;
use Nextgenware\WooCommerceAiBridge\Services\WooCommerceContext;

/**
 * Verifies order payment status with WooCommerce and the active payment gateway without exposing secrets.
 */
final class PaymentVerifier {
	private WooCommerceContext $context;

	public function __construct( WooCommerceContext $context ) {
		$this->context = $context;
	}

	/**
	 * Verify payment status for an order.
	 *
	 * @return array<string, mixed>
	 */
	public function verify_order_payment( int $order_id, int $customer_id = 0 ): array {
		if ( $order_id <= 0 ) {
			throw new ServiceException( 'invalid_order_id', 'Order ID must be a positive integer.', 400 );
		}

		$order = $this->context->get_order( $order_id );
		if ( ! is_object( $order ) ) {
			throw new ServiceException( 'order_not_found', 'Order not found.', 404 );
		}

		if ( $customer_id > 0 && (int) $order->get_customer_id() !== $customer_id ) {
			throw new ServiceException( 'forbidden_order_access', 'You do not have permission to verify this order.', 403 );
		}

		$payment_method = method_exists( $order, 'get_payment_method' ) ? (string) $order->get_payment_method() : '';
		$transaction_id = method_exists( $order, 'get_transaction_id' ) ? (string) $order->get_transaction_id() : '';
		$is_paid        = method_exists( $order, 'is_paid' ) ? (bool) $order->is_paid() : false;
		$needs_payment  = method_exists( $order, 'needs_payment' ) ? (bool) $order->needs_payment() : ! $is_paid;

		$gateway_available = false;
		$gateways_manager  = $this->context->get_payment_gateways();
		if ( '' !== $payment_method && is_object( $gateways_manager ) && method_exists( $gateways_manager, 'get_available_payment_gateways' ) ) {
			$available         = (array) $gateways_manager->get_available_payment_gateways();
			$gateway_available = isset( $available[ $payment_method ] );
		}

		return array(
			'order_id'           => (int) $order->get_id(),
			'status'             => (string) $order->get_status(),
			'is_paid'            => $is_paid,
			'needs_payment'      => $needs_payment,
			'payment_method'     => $payment_method,
			'gateway_available'  => $gateway_available,
			'has_transaction_id' => '' !== $transaction_id,
		);
	}
}
