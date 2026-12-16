<?php
/**
 * Shared Checkout business logic service.
 *
 * @package Nextgenware\WooCommerceAiBridge\Services
 */

declare(strict_types=1);

namespace Nextgenware\WooCommerceAiBridge\Services;

use Nextgenware\WooCommerceAiBridge\Security\IdempotencyManager;

/**
 * Provides checkout inspection, validation, shipping calculation, and order creation.
 */
final class CheckoutService {
	public const ALLOW_PAYMENT_PROCESSING = false;

	private const BLOCKED_PAYMENT_FIELDS = array(
		'card_number',
		'cvv',
		'cvc',
		'expiry',
		'payment_token',
		'process_payment',
	);

	private const REQUIRED_BILLING_FIELDS = array(
		'first_name',
		'last_name',
		'email',
		'address_1',
		'city',
		'country',
	);

	private WooCommerceContext $context;
	private CartService $cart_service;
	private IdempotencyManager $idempotency;

	public function __construct(
		WooCommerceContext $context,
		CartService $cart_service,
		?IdempotencyManager $idempotency = null
	) {
		$this->context      = $context;
		$this->cart_service = $cart_service;
		$this->idempotency  = $idempotency ?? new IdempotencyManager( $context );
	}

	/**
	 * Return current checkout state, available payment gateways, and shipping options.
	 *
	 * @return array<string, mixed>
	 */
	public function get_checkout_details(): array {
		$cart = $this->context->get_cart();
		if ( null === $cart ) {
			throw new ServiceException( 'cart_unavailable', 'WooCommerce cart is not available in this context.', 503 );
		}

		$cart_data        = $this->cart_service->get_cart();
		$needs_shipping   = method_exists( $cart, 'needs_shipping' ) ? (bool) $cart->needs_shipping() : false;
		$needs_payment    = method_exists( $cart, 'needs_payment' ) ? (bool) $cart->needs_payment() : true;
		$payment_gateways = $this->get_available_payment_gateways();
		$shipping_methods = $needs_shipping ? $this->get_shipping_methods() : array( 'methods' => array() );

		return array(
			'cart'             => $cart_data,
			'needs_shipping'   => $needs_shipping,
			'needs_payment'    => $needs_payment,
			'payment_methods'  => $payment_gateways,
			'shipping_methods' => $shipping_methods['methods'] ?? array(),
			'currency'         => $this->context->get_currency(),
		);
	}

	/**
	 * Validate checkout payload without creating an order.
	 *
	 * @param array<string, mixed> $data Checkout payload (billing, shipping, payment_method).
	 * @return array<string, mixed>
	 */
	public function validate_checkout( array $data ): array {
		$cart = $this->context->get_cart();
		if ( null === $cart ) {
			throw new ServiceException( 'cart_unavailable', 'WooCommerce cart is not available in this context.', 503 );
		}

		$cart_data = $this->cart_service->get_cart();
		$errors    = array();

		if ( empty( $cart_data['items'] ) ) {
			$errors[] = 'Cart is empty.';
		}

		$billing = is_array( $data['billing'] ?? null ) ? $data['billing'] : array();
		foreach ( self::REQUIRED_BILLING_FIELDS as $field ) {
			$value = sanitize_text_field( (string) ( $billing[ $field ] ?? '' ) );
			if ( '' === $value ) {
				$errors[] = sprintf( 'Missing required billing field: %s.', $field );
			}
		}

		$email = (string) ( $billing['email'] ?? '' );
		if ( '' !== $email && ! is_email( $email ) ) {
			$errors[] = 'Invalid billing email address.';
		}

		$needs_payment  = method_exists( $cart, 'needs_payment' ) ? (bool) $cart->needs_payment() : true;
		$payment_method = sanitize_key( (string) ( $data['payment_method'] ?? '' ) );

		if ( $needs_payment ) {
			if ( '' === $payment_method ) {
				$errors[] = 'Payment method is required.';
			} else {
				$gateways = $this->get_available_payment_gateways();
				$ids      = array_column( $gateways, 'id' );
				if ( ! in_array( $payment_method, $ids, true ) ) {
					$errors[] = sprintf( 'Payment method "%s" is not available.', $payment_method );
				}
			}
		}

		return array(
			'valid'  => empty( $errors ),
			'errors' => $errors,
			'totals' => $cart_data['totals'],
		);
	}

	/**
	 * Calculate available shipping methods for the current cart and optional destination.
	 *
	 * @param array<string, mixed> $destination Optional shipping destination (country, state, postcode, city).
	 * @return array<string, mixed>
	 */
	public function get_shipping_methods( array $destination = array() ): array {
		$cart = $this->context->get_cart();
		if ( null === $cart ) {
			throw new ServiceException( 'cart_unavailable', 'WooCommerce cart is not available in this context.', 503 );
		}

		$customer = $this->context->get_customer();
		if ( is_object( $customer ) ) {
			if ( ! empty( $destination['country'] ) && method_exists( $customer, 'set_shipping_country' ) ) {
				$customer->set_shipping_country( sanitize_text_field( (string) $destination['country'] ) );
			}
			if ( ! empty( $destination['state'] ) && method_exists( $customer, 'set_shipping_state' ) ) {
				$customer->set_shipping_state( sanitize_text_field( (string) $destination['state'] ) );
			}
			if ( ! empty( $destination['postcode'] ) && method_exists( $customer, 'set_shipping_postcode' ) ) {
				$customer->set_shipping_postcode( sanitize_text_field( (string) $destination['postcode'] ) );
			}
			if ( ! empty( $destination['city'] ) && method_exists( $customer, 'set_shipping_city' ) ) {
				$customer->set_shipping_city( sanitize_text_field( (string) $destination['city'] ) );
			}
		}

		$cart->calculate_totals();
		$shipping = $this->context->get_shipping();
		$packages = is_object( $shipping ) && method_exists( $shipping, 'get_packages' )
			? (array) $shipping->get_packages()
			: array();

		$methods = array();
		foreach ( $packages as $package_index => $package ) {
			$rates = is_array( $package['rates'] ?? null ) ? $package['rates'] : array();
			foreach ( $rates as $rate ) {
				if ( ! is_object( $rate ) ) {
					continue;
				}
				$methods[] = array(
					'package_index' => (int) $package_index,
					'id'            => method_exists( $rate, 'get_id' ) ? (string) $rate->get_id() : '',
					'method_id'     => method_exists( $rate, 'get_method_id' ) ? (string) $rate->get_method_id() : '',
					'label'         => method_exists( $rate, 'get_label' ) ? (string) $rate->get_label() : '',
					'cost'          => $this->context->format_decimal(
						method_exists( $rate, 'get_cost' ) ? (string) $rate->get_cost() : '0'
					),
				);
			}
		}

		return array(
			'currency' => $this->context->get_currency(),
			'methods'  => $methods,
		);
	}

	/**
	 * Create a WooCommerce order from the current cart after explicit confirmation.
	 *
	 * @param array<string, mixed> $data Checkout payload including confirm_order=true.
	 * @return array<string, mixed>
	 */
	public function create_checkout( array $data ): array {
		foreach ( self::BLOCKED_PAYMENT_FIELDS as $blocked_field ) {
			if ( ! empty( $data[ $blocked_field ] ) ) {
				throw new ServiceException(
					'payment_processing_disabled',
					'Direct payment processing is disabled. Only order creation is allowed; complete payment via payment_url.',
					400
				);
			}
		}

		$confirmed = filter_var( $data['confirm_order'] ?? false, FILTER_VALIDATE_BOOLEAN );
		if ( ! $confirmed ) {
			throw new ServiceException(
				'order_confirmation_required',
				'Explicit customer confirmation (confirm_order=true) is required before creating an order.',
				400
			);
		}

		$idempotency_key = sanitize_text_field( trim( (string) ( $data['idempotency_key'] ?? '' ) ) );
		if ( '' !== $idempotency_key ) {
			$existing = $this->idempotency->find_existing_order( $idempotency_key );
			if ( null !== $existing ) {
				return $existing;
			}
		}

		$validation = $this->validate_checkout( $data );
		if ( ! $validation['valid'] ) {
			throw new ServiceException(
				'checkout_validation_failed',
				implode( ' ', $validation['errors'] ),
				422,
				array( 'errors' => $validation['errors'] )
			);
		}

		$checkout = $this->context->get_checkout();
		if ( null === $checkout || ! method_exists( $checkout, 'create_order' ) ) {
			throw new ServiceException( 'checkout_unavailable', 'WooCommerce checkout is not available.', 503 );
		}

		$billing        = is_array( $data['billing'] ?? null ) ? $data['billing'] : array();
		$shipping       = is_array( $data['shipping'] ?? null ) ? $data['shipping'] : $billing;
		$payment_method = sanitize_key( (string) ( $data['payment_method'] ?? '' ) );

		$checkout_data = array(
			'billing_first_name'  => sanitize_text_field( (string) ( $billing['first_name'] ?? '' ) ),
			'billing_last_name'   => sanitize_text_field( (string) ( $billing['last_name'] ?? '' ) ),
			'billing_email'       => sanitize_email( (string) ( $billing['email'] ?? '' ) ),
			'billing_phone'       => sanitize_text_field( (string) ( $billing['phone'] ?? '' ) ),
			'billing_address_1'   => sanitize_text_field( (string) ( $billing['address_1'] ?? '' ) ),
			'billing_address_2'   => sanitize_text_field( (string) ( $billing['address_2'] ?? '' ) ),
			'billing_city'        => sanitize_text_field( (string) ( $billing['city'] ?? '' ) ),
			'billing_state'       => sanitize_text_field( (string) ( $billing['state'] ?? '' ) ),
			'billing_postcode'    => sanitize_text_field( (string) ( $billing['postcode'] ?? '' ) ),
			'billing_country'     => sanitize_text_field( (string) ( $billing['country'] ?? '' ) ),
			'shipping_first_name' => sanitize_text_field( (string) ( $shipping['first_name'] ?? '' ) ),
			'shipping_last_name'  => sanitize_text_field( (string) ( $shipping['last_name'] ?? '' ) ),
			'shipping_address_1'  => sanitize_text_field( (string) ( $shipping['address_1'] ?? '' ) ),
			'shipping_address_2'  => sanitize_text_field( (string) ( $shipping['address_2'] ?? '' ) ),
			'shipping_city'       => sanitize_text_field( (string) ( $shipping['city'] ?? '' ) ),
			'shipping_state'      => sanitize_text_field( (string) ( $shipping['state'] ?? '' ) ),
			'shipping_postcode'   => sanitize_text_field( (string) ( $shipping['postcode'] ?? '' ) ),
			'shipping_country'    => sanitize_text_field( (string) ( $shipping['country'] ?? '' ) ),
			'payment_method'      => $payment_method,
			'order_comments'      => sanitize_textarea_field( (string) ( $data['customer_note'] ?? '' ) ),
		);

		$order_id = $checkout->create_order( $checkout_data );
		if ( is_wp_error( $order_id ) ) {
			throw new ServiceException( 'order_creation_failed', $order_id->get_error_message(), 422 );
		}

		$order = $this->context->get_order( (int) $order_id );
		if ( ! is_object( $order ) ) {
			throw new ServiceException( 'order_creation_failed', 'Order could not be loaded after creation.', 500 );
		}

		if ( '' !== $idempotency_key && method_exists( $order, 'update_meta_data' ) ) {
			$order->update_meta_data( '_ngw_wc_ai_idempotency_key', $this->idempotency->get_scoped_key( $idempotency_key ) );
			$order->save();
		}

		$result = array(
			'order_id'          => (int) $order->get_id(),
			'order_number'      => method_exists( $order, 'get_order_number' ) ? (string) $order->get_order_number() : (string) $order->get_id(),
			'status'            => (string) $order->get_status(),
			'total'             => $this->context->format_decimal( (string) $order->get_total() ),
			'currency'          => (string) $order->get_currency(),
			'payment_method'    => $payment_method,
			'payment_processed' => false,
			'payment_url'       => method_exists( $order, 'get_checkout_payment_url' ) ? (string) $order->get_checkout_payment_url() : '',
		);

		if ( '' !== $idempotency_key ) {
			$this->idempotency->record_order( $idempotency_key, $result );
		}

		// Empty the cart after order creation so repeated cart reads don't show already-ordered items.
		$cart = $this->context->get_cart();
		if ( is_object( $cart ) && method_exists( $cart, 'empty_cart' ) ) {
			$cart->empty_cart();
		}

		return $result;
	}

	/**
	 * Return public-safe metadata for enabled payment gateways.
	 *
	 * @return list<array<string, string>>
	 */
	private function get_available_payment_gateways(): array {
		$gateways_manager = $this->context->get_payment_gateways();
		if ( null === $gateways_manager || ! method_exists( $gateways_manager, 'get_available_payment_gateways' ) ) {
			return array();
		}

		$available = array();
		foreach ( (array) $gateways_manager->get_available_payment_gateways() as $gateway ) {
			if ( ! is_object( $gateway ) ) {
				continue;
			}
			$available[] = array(
				'id'          => (string) $gateway->id,
				'title'       => wp_strip_all_tags( (string) ( $gateway->title ?? $gateway->id ) ),
				'description' => wp_strip_all_tags( (string) ( $gateway->description ?? '' ) ),
			);
		}

		return $available;
	}
}
