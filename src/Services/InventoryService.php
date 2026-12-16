<?php
/**
 * Shared Inventory business logic service.
 *
 * @package Nextgenware\WooCommerceAiBridge\Services
 */

declare(strict_types=1);

namespace Nextgenware\WooCommerceAiBridge\Services;

/**
 * Provides stock, pricing, and quantity availability checks via WooCommerce CRUD.
 */
final class InventoryService {
	private WooCommerceContext $context;

	public function __construct( WooCommerceContext $context ) {
		$this->context = $context;
	}

	/**
	 * Check stock status and quantity for a product or variation.
	 *
	 * @return array<string, mixed>
	 */
	public function check_stock( int $product_id, ?int $variation_id = null ): array {
		$target = $this->resolve_target_product( $product_id, $variation_id );

		return array(
			'product_id'         => $product_id,
			'variation_id'       => $variation_id,
			'sku'                => (string) $target->get_sku(),
			'in_stock'           => (bool) $target->is_in_stock(),
			'stock_status'       => (string) $target->get_stock_status(),
			'manage_stock'       => (bool) $target->get_manage_stock(),
			'stock_quantity'     => $target->get_stock_quantity(),
			'backorders_allowed' => (bool) $target->backorders_allowed(),
		);
	}

	/**
	 * Check current pricing for a product or variation.
	 *
	 * @return array<string, mixed>
	 */
	public function check_product_price( int $product_id, ?int $variation_id = null ): array {
		$target = $this->resolve_target_product( $product_id, $variation_id );

		return array(
			'product_id'    => $product_id,
			'variation_id'  => $variation_id,
			'currency'      => $this->context->get_currency(),
			'price'         => $this->context->format_decimal( (string) $target->get_price() ),
			'regular_price' => $this->context->format_decimal( (string) $target->get_regular_price() ),
			'sale_price'    => '' !== (string) $target->get_sale_price()
				? $this->context->format_decimal( (string) $target->get_sale_price() )
				: null,
			'on_sale'       => (bool) $target->is_on_sale(),
		);
	}

	/**
	 * Check whether a requested quantity of a product or variation can be purchased.
	 *
	 * @return array<string, mixed>
	 */
	public function check_product_availability( int $product_id, int $quantity = 1, ?int $variation_id = null ): array {
		if ( $quantity <= 0 ) {
			throw new ServiceException( 'invalid_quantity', 'Quantity must be at least 1.', 400 );
		}

		$target         = $this->resolve_target_product( $product_id, $variation_id );
		$purchasable    = (bool) $target->is_purchasable();
		$in_stock       = (bool) $target->is_in_stock();
		$has_stock      = method_exists( $target, 'has_enough_stock' )
			? (bool) $target->has_enough_stock( $quantity )
			: $in_stock;
		$sold_indiv     = method_exists( $target, 'is_sold_individually' )
			? (bool) $target->is_sold_individually()
			: false;
		$quantity_valid = ! $sold_indiv || 1 === $quantity;

		$available = $purchasable && $in_stock && $has_stock && $quantity_valid;

		return array(
			'product_id'         => $product_id,
			'variation_id'       => $variation_id,
			'requested_quantity' => $quantity,
			'available'          => $available,
			'purchasable'        => $purchasable,
			'in_stock'           => $in_stock,
			'has_enough_stock'   => $has_stock,
			'sold_individually'  => $sold_indiv,
			'stock_quantity'     => $target->get_stock_quantity(),
			'backorders_allowed' => (bool) $target->backorders_allowed(),
		);
	}

	/**
	 * Resolve a published product or its matching variation.
	 */
	private function resolve_target_product( int $product_id, ?int $variation_id ): object {
		if ( $product_id <= 0 ) {
			throw new ServiceException( 'invalid_product_id', 'Product ID must be a positive integer.', 400 );
		}

		$product = $this->context->get_product( $product_id );
		if ( ! is_object( $product ) || 'publish' !== $product->get_status() ) {
			throw new ServiceException( 'product_not_found', 'Product not found.', 404 );
		}

		if ( null === $variation_id || $variation_id <= 0 ) {
			return $product;
		}

		$variation = $this->context->get_product( $variation_id );
		if ( ! is_object( $variation ) || (int) $variation->get_parent_id() !== $product_id ) {
			throw new ServiceException( 'variation_not_found', 'Product variation not found for this product.', 404 );
		}

		return $variation;
	}
}
