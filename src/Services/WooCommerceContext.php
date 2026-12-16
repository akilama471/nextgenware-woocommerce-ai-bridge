<?php
/**
 * Injectable WooCommerce runtime adapter.
 *
 * @package Nextgenware\WooCommerceAiBridge\Services
 */

declare(strict_types=1);

namespace Nextgenware\WooCommerceAiBridge\Services;

/**
 * Wraps global WooCommerce/WordPress functions so services remain testable and decoupled.
 */
class WooCommerceContext {
	/**
	 * Retrieve products using WooCommerce CRUD query.
	 *
	 * @param array<string, mixed> $args wc_get_products arguments.
	 * @return array<int, object>
	 */
	public function get_products( array $args ): array {
		return (array) wc_get_products( $args );
	}

	/**
	 * Retrieve a single product by ID.
	 */
	public function get_product( int $product_id ): mixed {
		return wc_get_product( $product_id );
	}

	/**
	 * Retrieve related product IDs.
	 *
	 * @return array<int, int>
	 */
	public function get_related_product_ids( int $product_id, int $limit = 5 ): array {
		return array_map( 'intval', (array) wc_get_related_products( $product_id, $limit ) );
	}

	/**
	 * Retrieve product category terms.
	 *
	 * @param array<string, mixed> $args get_terms arguments.
	 * @return array<int, object>|object
	 */
	public function get_product_categories( array $args ): mixed {
		return get_terms(
			array_merge(
				array( 'taxonomy' => 'product_cat' ),
				$args
			)
		);
	}

	/**
	 * Retrieve approved product reviews (comments).
	 *
	 * @param array<string, mixed> $args get_comments arguments.
	 * @return array<int, object>
	 */
	public function get_product_reviews( array $args ): array {
		return (array) get_comments( $args );
	}

	/**
	 * Ensure WooCommerce cart and session are initialized and return the cart instance.
	 */
	public function get_cart(): ?object {
		if ( ! function_exists( 'WC' ) ) {
			return null;
		}

		$wc = WC();
		if ( null === $wc ) {
			return null;
		}

		if ( null === $wc->cart && function_exists( 'wc_load_cart' ) ) {
			wc_load_cart();
		}

		return $wc->cart ?? null;
	}

	/**
	 * Return WooCommerce customer instance.
	 */
	public function get_customer(): ?object {
		if ( ! function_exists( 'WC' ) ) {
			return null;
		}

		$wc = WC();
		return $wc->customer ?? null;
	}

	/**
	 * Return WooCommerce shipping instance.
	 */
	public function get_shipping(): ?object {
		if ( ! function_exists( 'WC' ) ) {
			return null;
		}

		$wc = WC();
		return $wc->shipping() ?? null;
	}

	/**
	 * Return WooCommerce payment gateways instance.
	 */
	public function get_payment_gateways(): ?object {
		if ( ! function_exists( 'WC' ) ) {
			return null;
		}

		$wc = WC();
		return $wc->payment_gateways() ?? null;
	}

	/**
	 * Return WooCommerce checkout instance.
	 */
	public function get_checkout(): ?object {
		if ( ! function_exists( 'WC' ) ) {
			return null;
		}

		$wc = WC();
		return $wc->checkout() ?? null;
	}

	/**
	 * Return WooCommerce countries helper.
	 */
	public function get_countries(): ?object {
		if ( ! function_exists( 'WC' ) ) {
			return null;
		}

		$wc = WC();
		return $wc->countries ?? null;
	}

	/**
	 * Retrieve orders using WooCommerce CRUD query.
	 *
	 * @param array<string, mixed> $args wc_get_orders arguments.
	 * @return array<int, object>
	 */
	public function get_orders( array $args ): array {
		return (array) wc_get_orders( $args );
	}

	/**
	 * Retrieve a single order by ID.
	 */
	public function get_order( int $order_id ): mixed {
		return wc_get_order( $order_id );
	}

	/**
	 * Retrieve a WooCommerce option value.
	 */
	public function get_option( string $key, mixed $default_value = '' ): mixed {
		return get_option( $key, $default_value );
	}

	/**
	 * Retrieve a WooCommerce special page ID (e.g., 'terms', 'shop', 'cart', 'checkout').
	 */
	public function get_page_id( string $page ): int {
		return function_exists( 'wc_get_page_id' ) ? (int) wc_get_page_id( $page ) : 0;
	}

	/**
	 * Retrieve a WordPress post/page object by ID.
	 */
	public function get_post( int $post_id ): ?object {
		$post = get_post( $post_id );
		return is_object( $post ) ? $post : null;
	}

	/**
	 * Retrieve store currency code.
	 */
	public function get_currency(): string {
		return function_exists( 'get_woocommerce_currency' ) ? (string) get_woocommerce_currency() : 'USD';
	}

	/**
	 * Format a numeric price string with WooCommerce decimals.
	 */
	public function format_decimal( float|string $value ): string {
		return function_exists( 'wc_format_decimal' )
			? (string) wc_format_decimal( $value, wc_get_price_decimals() )
			: number_format( (float) $value, 2, '.', '' );
	}

	/**
	 * Retrieve current WordPress user ID.
	 */
	public function get_current_user_id(): int {
		return function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;
	}

	/**
	 * Retrieve WooCommerce notices of a given type and clear them.
	 *
	 * @return list<string>
	 */
	public function pull_error_notices(): array {
		if ( ! function_exists( 'wc_get_notices' ) ) {
			return array();
		}

		$notices = wc_get_notices( 'error' );
		if ( function_exists( 'wc_clear_notices' ) ) {
			wc_clear_notices();
		}

		$messages = array();
		foreach ( $notices as $notice ) {
			if ( is_array( $notice ) && isset( $notice['notice'] ) ) {
				$messages[] = wp_strip_all_tags( (string) $notice['notice'] );
			} elseif ( is_string( $notice ) ) {
				$messages[] = wp_strip_all_tags( $notice );
			}
		}

		return $messages;
	}
}
