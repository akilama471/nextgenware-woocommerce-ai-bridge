<?php
/**
 * Shared Cart business logic service.
 *
 * @package Nextgenware\WooCommerceAiBridge\Services
 */

declare(strict_types=1);

namespace Nextgenware\WooCommerceAiBridge\Services;

/**
 * Provides cart inspection, item mutation, coupon application, and totals calculation.
 */
final class CartService {
	private WooCommerceContext $context;

	public function __construct( WooCommerceContext $context ) {
		$this->context = $context;
	}

	/**
	 * Return the current WooCommerce cart state.
	 *
	 * @return array<string, mixed>
	 */
	public function get_cart(): array {
		$cart = $this->require_cart();
		return $this->format_cart( $cart );
	}

	/**
	 * Add a product or variation to the cart.
	 *
	 * @param array<string, string> $variation Variation attributes when adding a variable product.
	 * @return array<string, mixed>
	 */
	public function add_to_cart(
		int $product_id,
		int $quantity = 1,
		int $variation_id = 0,
		array $variation = array()
	): array {
		if ( $product_id <= 0 ) {
			throw new ServiceException( 'invalid_product_id', 'Product ID must be a positive integer.', 400 );
		}

		if ( $quantity <= 0 ) {
			throw new ServiceException( 'invalid_quantity', 'Quantity must be at least 1.', 400 );
		}

		$cart = $this->require_cart();

		$sanitized_variation = array();
		foreach ( $variation as $key => $value ) {
			$sanitized_variation[ sanitize_key( (string) $key ) ] = sanitize_text_field( (string) $value );
		}

		$cart_item_key = $cart->add_to_cart( $product_id, $quantity, $variation_id, $sanitized_variation );
		if ( ! $cart_item_key ) {
			$notices = $this->context->pull_error_notices();
			$message = ! empty( $notices ) ? implode( ' ', $notices ) : 'Unable to add item to cart.';
			throw new ServiceException( 'add_to_cart_failed', $message, 422 );
		}

		$cart->calculate_totals();

		return array_merge(
			array( 'added_item_key' => (string) $cart_item_key ),
			$this->format_cart( $cart )
		);
	}

	/**
	 * Update the quantity of an existing cart item.
	 *
	 * @return array<string, mixed>
	 */
	public function update_cart_item( string $cart_item_key, int $quantity ): array {
		$cart_item_key = sanitize_text_field( $cart_item_key );
		if ( '' === $cart_item_key ) {
			throw new ServiceException( 'invalid_cart_item_key', 'Cart item key is required.', 400 );
		}

		if ( $quantity < 0 ) {
			throw new ServiceException( 'invalid_quantity', 'Quantity cannot be negative.', 400 );
		}

		$cart     = $this->require_cart();
		$contents = (array) $cart->get_cart();
		if ( ! isset( $contents[ $cart_item_key ] ) ) {
			throw new ServiceException( 'cart_item_not_found', 'Cart item not found.', 404 );
		}

		$updated = $cart->set_quantity( $cart_item_key, $quantity, true );
		if ( false === $updated ) {
			$notices = $this->context->pull_error_notices();
			$message = ! empty( $notices ) ? implode( ' ', $notices ) : 'Unable to update cart item.';
			throw new ServiceException( 'update_cart_failed', $message, 422 );
		}

		return $this->format_cart( $cart );
	}

	/**
	 * Remove an item from the cart.
	 *
	 * @return array<string, mixed>
	 */
	public function remove_cart_item( string $cart_item_key ): array {
		$cart_item_key = sanitize_text_field( $cart_item_key );
		if ( '' === $cart_item_key ) {
			throw new ServiceException( 'invalid_cart_item_key', 'Cart item key is required.', 400 );
		}

		$cart     = $this->require_cart();
		$contents = (array) $cart->get_cart();
		if ( ! isset( $contents[ $cart_item_key ] ) ) {
			throw new ServiceException( 'cart_item_not_found', 'Cart item not found.', 404 );
		}

		$removed = $cart->remove_cart_item( $cart_item_key );
		if ( ! $removed ) {
			throw new ServiceException( 'remove_cart_item_failed', 'Unable to remove cart item.', 422 );
		}

		$cart->calculate_totals();

		return $this->format_cart( $cart );
	}

	/**
	 * Apply a coupon code to the cart.
	 *
	 * @return array<string, mixed>
	 */
	public function apply_coupon( string $coupon_code ): array {
		$coupon_code = sanitize_text_field( trim( $coupon_code ) );
		if ( '' === $coupon_code ) {
			throw new ServiceException( 'invalid_coupon_code', 'Coupon code is required.', 400 );
		}

		$cart    = $this->require_cart();
		$applied = $cart->apply_coupon( $coupon_code );
		if ( ! $applied ) {
			$notices = $this->context->pull_error_notices();
			$message = ! empty( $notices ) ? implode( ' ', $notices ) : 'Coupon could not be applied.';
			throw new ServiceException( 'coupon_apply_failed', $message, 422 );
		}

		$cart->calculate_totals();

		return array_merge(
			array( 'applied_coupon' => $coupon_code ),
			$this->format_cart( $cart )
		);
	}

	/**
	 * Recalculate and return cart totals.
	 *
	 * @return array<string, mixed>
	 */
	public function calculate_cart_totals(): array {
		$cart = $this->require_cart();
		$cart->calculate_totals();
		return $this->format_cart( $cart );
	}

	/**
	 * Ensure WooCommerce cart instance is available.
	 */
	private function require_cart(): object {
		$cart = $this->context->get_cart();
		if ( null === $cart ) {
			throw new ServiceException( 'cart_unavailable', 'WooCommerce cart is not available in this context.', 503 );
		}

		return $cart;
	}

	/**
	 * Format cart items, coupons, and totals into a consistent array.
	 *
	 * @return array<string, mixed>
	 */
	private function format_cart( object $cart ): array {
		$items = array();
		foreach ( (array) $cart->get_cart() as $key => $item ) {
			$product = $item['data'] ?? null;
			$items[] = array(
				'key'          => (string) $key,
				'product_id'   => (int) ( $item['product_id'] ?? 0 ),
				'variation_id' => (int) ( $item['variation_id'] ?? 0 ),
				'name'         => is_object( $product ) && method_exists( $product, 'get_name' )
					? (string) $product->get_name()
					: '',
				'quantity'     => (int) ( $item['quantity'] ?? 0 ),
				'line_subtotal' => $this->context->format_decimal( (string) ( $item['line_subtotal'] ?? 0 ) ),
				'line_total'   => $this->context->format_decimal( (string) ( $item['line_total'] ?? 0 ) ),
			);
		}

		$totals = method_exists( $cart, 'get_totals' ) ? (array) $cart->get_totals() : array();

		return array(
			'items'           => $items,
			'item_count'      => method_exists( $cart, 'get_cart_contents_count' )
				? (int) $cart->get_cart_contents_count()
				: count( $items ),
			'applied_coupons' => method_exists( $cart, 'get_applied_coupons' )
				? array_values( (array) $cart->get_applied_coupons() )
				: array(),
			'currency'        => $this->context->get_currency(),
			'totals'          => array(
				'subtotal'       => $this->context->format_decimal( (string) ( $totals['subtotal'] ?? 0 ) ),
				'discount_total' => $this->context->format_decimal( (string) ( $totals['discount_total'] ?? 0 ) ),
				'shipping_total' => $this->context->format_decimal( (string) ( $totals['shipping_total'] ?? 0 ) ),
				'tax_total'      => $this->context->format_decimal( (string) ( $totals['total_tax'] ?? 0 ) ),
				'total'          => $this->context->format_decimal( (string) ( $totals['total'] ?? 0 ) ),
			),
		);
	}
}
