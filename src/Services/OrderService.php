<?php
/**
 * Shared Order business logic service.
 *
 * @package Nextgenware\WooCommerceAiBridge\Services
 */

declare(strict_types=1);

namespace Nextgenware\WooCommerceAiBridge\Services;

/**
 * Provides customer-scoped order listing, detail inspection, and tracking.
 */
final class OrderService {
	private WooCommerceContext $context;

	public function __construct( WooCommerceContext $context ) {
		$this->context = $context;
	}

	/**
	 * List orders belonging to the authenticated customer.
	 *
	 * @param array<string, mixed> $params Pagination and status filters.
	 * @return array<string, mixed>
	 */
	public function get_my_orders( int $customer_id, array $params = array() ): array {
		if ( $customer_id <= 0 ) {
			throw new ServiceException( 'authentication_required', 'Customer authentication is required to view orders.', 401 );
		}

		$page     = max( 1, (int) ( $params['page'] ?? 1 ) );
		$per_page = min( 50, max( 1, (int) ( $params['per_page'] ?? 10 ) ) );

		$args = array(
			'customer_id' => $customer_id,
			'limit'       => $per_page,
			'page'        => $page,
			'orderby'     => 'date',
			'order'       => 'DESC',
		);

		if ( ! empty( $params['status'] ) ) {
			$args['status'] = sanitize_key( (string) $params['status'] );
		}

		$orders = $this->context->get_orders( $args );
		$items  = array();

		foreach ( $orders as $order ) {
			if ( ! is_object( $order ) ) {
				continue;
			}
			// Defense-in-depth ownership check.
			if ( (int) $order->get_customer_id() !== $customer_id ) {
				continue;
			}
			$items[] = $this->format_order_summary( $order );
		}

		return array(
			'items'    => $items,
			'page'     => $page,
			'per_page' => $per_page,
		);
	}

	/**
	 * Retrieve full details for an order owned by the authenticated customer.
	 *
	 * @return array<string, mixed>
	 */
	public function get_order_details( int $order_id, int $customer_id ): array {
		if ( $customer_id <= 0 ) {
			throw new ServiceException( 'authentication_required', 'Customer authentication is required.', 401 );
		}

		$order = $this->require_order( $order_id );
		if ( (int) $order->get_customer_id() !== $customer_id ) {
			throw new ServiceException( 'forbidden_order_access', 'You do not have permission to view this order.', 403 );
		}

		$items = array();
		foreach ( (array) $order->get_items() as $item ) {
			if ( ! is_object( $item ) ) {
				continue;
			}
			$items[] = array(
				'product_id'   => method_exists( $item, 'get_product_id' ) ? (int) $item->get_product_id() : 0,
				'variation_id' => method_exists( $item, 'get_variation_id' ) ? (int) $item->get_variation_id() : 0,
				'name'         => method_exists( $item, 'get_name' ) ? (string) $item->get_name() : '',
				'quantity'     => method_exists( $item, 'get_quantity' ) ? (int) $item->get_quantity() : 0,
				'total'        => $this->context->format_decimal(
					method_exists( $item, 'get_total' ) ? (string) $item->get_total() : '0'
				),
			);
		}

		return array_merge(
			$this->format_order_summary( $order ),
			array(
				'items'                => $items,
				'shipping_total'       => $this->context->format_decimal( (string) $order->get_shipping_total() ),
				'discount_total'       => $this->context->format_decimal( (string) $order->get_discount_total() ),
				'tax_total'            => $this->context->format_decimal( (string) $order->get_total_tax() ),
				'payment_method_title' => (string) $order->get_payment_method_title(),
				'shipping_method'      => method_exists( $order, 'get_shipping_method' ) ? (string) $order->get_shipping_method() : '',
			)
		);
	}

	/**
	 * Track an order's fulfillment status after verifying customer ownership or order_key.
	 *
	 * @return array<string, mixed>
	 */
	public function track_order( int $order_id, int $customer_id, string $order_key = '' ): array {
		$order = $this->require_order( $order_id );

		$is_owner = $customer_id > 0 && (int) $order->get_customer_id() === $customer_id;
		$has_key  = '' !== $order_key
			&& method_exists( $order, 'get_order_key' )
			&& hash_equals( (string) $order->get_order_key(), sanitize_text_field( $order_key ) );

		if ( ! $is_owner && ! $has_key ) {
			throw new ServiceException( 'forbidden_order_access', 'Order ownership or valid order key could not be verified.', 403 );
		}

		$date_created = $order->get_date_created();
		$date_paid    = method_exists( $order, 'get_date_paid' ) ? $order->get_date_paid() : null;

		return array(
			'order_id'        => (int) $order->get_id(),
			'order_number'    => method_exists( $order, 'get_order_number' ) ? (string) $order->get_order_number() : (string) $order->get_id(),
			'status'          => (string) $order->get_status(),
			'shipping_method' => method_exists( $order, 'get_shipping_method' ) ? (string) $order->get_shipping_method() : '',
			'date_created'    => is_object( $date_created ) && method_exists( $date_created, 'date' ) ? $date_created->date( 'c' ) : null,
			'date_paid'       => is_object( $date_paid ) && method_exists( $date_paid, 'date' ) ? $date_paid->date( 'c' ) : null,
		);
	}

	/**
	 * Load an order and ensure it exists.
	 */
	private function require_order( int $order_id ): object {
		if ( $order_id <= 0 ) {
			throw new ServiceException( 'invalid_order_id', 'Order ID must be a positive integer.', 400 );
		}

		$order = $this->context->get_order( $order_id );
		if ( ! is_object( $order ) ) {
			throw new ServiceException( 'order_not_found', 'Order not found.', 404 );
		}

		return $order;
	}

	/**
	 * Format an order object into a non-sensitive summary array.
	 *
	 * @return array<string, mixed>
	 */
	private function format_order_summary( object $order ): array {
		$date_created = $order->get_date_created();

		return array(
			'order_id'     => (int) $order->get_id(),
			'order_number' => method_exists( $order, 'get_order_number' ) ? (string) $order->get_order_number() : (string) $order->get_id(),
			'status'       => (string) $order->get_status(),
			'total'        => $this->context->format_decimal( (string) $order->get_total() ),
			'currency'     => (string) $order->get_currency(),
			'item_count'   => method_exists( $order, 'get_item_count' ) ? (int) $order->get_item_count() : 0,
			'date_created' => is_object( $date_created ) && method_exists( $date_created, 'date' ) ? $date_created->date( 'c' ) : null,
		);
	}
}
