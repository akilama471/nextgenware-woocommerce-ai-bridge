<?php
/**
 * Canonical catalog of all 25 WooCommerce AI Bridge tools.
 *
 * @package Nextgenware\WooCommerceAiBridge\Abilities
 */

declare(strict_types=1);

namespace Nextgenware\WooCommerceAiBridge\Abilities;

/**
 * Defines metadata, schemas, access levels, and annotations for all 25 AI tools.
 */
final class ToolCatalog {
	public const ABILITY_NAMESPACE = 'nextgenware-woocommerce';
	public const CATEGORY_SLUG     = 'nextgenware-woocommerce';

	/**
	 * Return all 25 tool definitions keyed by canonical snake_case tool name.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function all(): array {
		return array_merge(
			self::product_tools(),
			self::inventory_tools(),
			self::cart_tools(),
			self::checkout_tools(),
			self::order_tools(),
			self::store_tools()
		);
	}

	/**
	 * Convert a snake_case tool name to a valid WP Ability name.
	 */
	public static function to_ability_name( string $tool_name ): string {
		return self::ABILITY_NAMESPACE . '/' . str_replace( '_', '-', $tool_name );
	}

	/**
	 * @return array<string, array<string, mixed>>
	 */
	private static function product_tools(): array {
		return array(
			'search_products'        => array(
				'label'         => 'Search Products',
				'description'   => 'Search published WooCommerce products by keyword, category slug, price range, stock status, and sort order.',
				'access'        => 'public',
				'annotations'   => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ),
				'input_schema'  => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'properties'           => array(
						'query'     => array( 'type' => 'string', 'description' => 'Keyword search term.' ),
						'category'  => array( 'type' => 'string', 'description' => 'Product category slug.' ),
						'min_price' => array( 'type' => 'number', 'minimum' => 0 ),
						'max_price' => array( 'type' => 'number', 'minimum' => 0 ),
						'in_stock'  => array( 'type' => 'boolean' ),
						'orderby'   => array( 'type' => 'string', 'enum' => array( 'date', 'id', 'title', 'price', 'popularity', 'rating', 'menu_order' ) ),
						'order'     => array( 'type' => 'string', 'enum' => array( 'ASC', 'DESC' ) ),
						'page'      => array( 'type' => 'integer', 'minimum' => 1, 'default' => 1 ),
						'per_page'  => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 50, 'default' => 10 ),
					),
				),
				'output_schema' => array(
					'type'       => 'object',
					'required'   => array( 'items', 'page', 'per_page', 'total', 'total_pages', 'currency' ),
					'properties' => array(
						'items'       => array( 'type' => 'array' ),
						'page'        => array( 'type' => 'integer' ),
						'per_page'    => array( 'type' => 'integer' ),
						'total'       => array( 'type' => 'integer' ),
						'total_pages' => array( 'type' => 'integer' ),
						'currency'    => array( 'type' => 'string' ),
					),
				),
			),
			'get_product_details'    => array(
				'label'         => 'Get Product Details',
				'description'   => 'Retrieve full details, pricing, categories, attributes, and ratings for a published product.',
				'access'        => 'public',
				'annotations'   => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ),
				'input_schema'  => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => array( 'product_id' ),
					'properties'           => array(
						'product_id' => array( 'type' => 'integer', 'minimum' => 1 ),
					),
				),
				'output_schema' => array(
					'type'     => 'object',
					'required' => array( 'id', 'name', 'price', 'in_stock' ),
				),
			),
			'get_product_variations' => array(
				'label'         => 'Get Product Variations',
				'description'   => 'List all variations with SKUs, prices, stock, and attributes for a variable product.',
				'access'        => 'public',
				'annotations'   => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ),
				'input_schema'  => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => array( 'product_id' ),
					'properties'           => array(
						'product_id' => array( 'type' => 'integer', 'minimum' => 1 ),
					),
				),
				'output_schema' => array(
					'type'     => 'object',
					'required' => array( 'product_id', 'type', 'variations' ),
				),
			),
			'get_product_categories' => array(
				'label'         => 'Get Product Categories',
				'description'   => 'List WooCommerce product categories with optional parent, search, and pagination filters.',
				'access'        => 'public',
				'annotations'   => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ),
				'input_schema'  => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'properties'           => array(
						'parent'     => array( 'type' => 'integer', 'minimum' => 0 ),
						'hide_empty' => array( 'type' => 'boolean', 'default' => true ),
						'search'     => array( 'type' => 'string' ),
						'page'       => array( 'type' => 'integer', 'minimum' => 1, 'default' => 1 ),
						'per_page'   => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'default' => 20 ),
					),
				),
				'output_schema' => array(
					'type'     => 'object',
					'required' => array( 'items', 'page', 'per_page' ),
				),
			),
			'get_related_products'   => array(
				'label'         => 'Get Related Products',
				'description'   => 'Retrieve published products related to a given product ID.',
				'access'        => 'public',
				'annotations'   => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ),
				'input_schema'  => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => array( 'product_id' ),
					'properties'           => array(
						'product_id' => array( 'type' => 'integer', 'minimum' => 1 ),
						'limit'      => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 20, 'default' => 5 ),
					),
				),
				'output_schema' => array(
					'type'     => 'object',
					'required' => array( 'product_id', 'items', 'currency' ),
				),
			),
			'get_product_reviews'    => array(
				'label'         => 'Get Product Reviews',
				'description'   => 'Retrieve approved customer reviews and ratings for a product.',
				'access'        => 'public',
				'annotations'   => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ),
				'input_schema'  => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => array( 'product_id' ),
					'properties'           => array(
						'product_id' => array( 'type' => 'integer', 'minimum' => 1 ),
						'page'       => array( 'type' => 'integer', 'minimum' => 1, 'default' => 1 ),
						'per_page'   => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 50, 'default' => 10 ),
					),
				),
				'output_schema' => array(
					'type'     => 'object',
					'required' => array( 'product_id', 'average_rating', 'review_count', 'reviews' ),
				),
			),
		);
	}

	/**
	 * @return array<string, array<string, mixed>>
	 */
	private static function inventory_tools(): array {
		return array(
			'check_stock'                => array(
				'label'         => 'Check Stock',
				'description'   => 'Check current stock status, quantity, and backorder settings for a product or variation.',
				'access'        => 'public',
				'annotations'   => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ),
				'input_schema'  => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => array( 'product_id' ),
					'properties'           => array(
						'product_id'   => array( 'type' => 'integer', 'minimum' => 1 ),
						'variation_id' => array( 'type' => 'integer', 'minimum' => 1 ),
					),
				),
				'output_schema' => array(
					'type'     => 'object',
					'required' => array( 'product_id', 'in_stock', 'stock_status' ),
				),
			),
			'check_product_price'        => array(
				'label'         => 'Check Product Price',
				'description'   => 'Check current regular, sale, and active price for a product or variation.',
				'access'        => 'public',
				'annotations'   => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ),
				'input_schema'  => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => array( 'product_id' ),
					'properties'           => array(
						'product_id'   => array( 'type' => 'integer', 'minimum' => 1 ),
						'variation_id' => array( 'type' => 'integer', 'minimum' => 1 ),
					),
				),
				'output_schema' => array(
					'type'     => 'object',
					'required' => array( 'product_id', 'currency', 'price', 'regular_price', 'on_sale' ),
				),
			),
			'check_product_availability' => array(
				'label'         => 'Check Product Availability',
				'description'   => 'Check whether a requested quantity of a product or variation is currently purchasable.',
				'access'        => 'public',
				'annotations'   => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ),
				'input_schema'  => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => array( 'product_id' ),
					'properties'           => array(
						'product_id'   => array( 'type' => 'integer', 'minimum' => 1 ),
						'quantity'     => array( 'type' => 'integer', 'minimum' => 1, 'default' => 1 ),
						'variation_id' => array( 'type' => 'integer', 'minimum' => 1 ),
					),
				),
				'output_schema' => array(
					'type'     => 'object',
					'required' => array( 'product_id', 'requested_quantity', 'available' ),
				),
			),
		);
	}

	/**
	 * @return array<string, array<string, mixed>>
	 */
	private static function cart_tools(): array {
		return array(
			'get_cart'              => array(
				'label'         => 'Get Cart',
				'description'   => 'Retrieve the current customer shopping cart items, coupons, and totals.',
				'access'        => 'public',
				'annotations'   => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ),
				'input_schema'  => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'properties'           => new \stdClass(),
				),
				'output_schema' => array(
					'type'     => 'object',
					'required' => array( 'items', 'item_count', 'totals' ),
				),
			),
			'add_to_cart'           => array(
				'label'         => 'Add to Cart',
				'description'   => 'Add a product or variation to the current customer shopping cart.',
				'access'        => 'public',
				'annotations'   => array( 'readonly' => false, 'destructive' => false, 'idempotent' => false ),
				'input_schema'  => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => array( 'product_id' ),
					'properties'           => array(
						'product_id'   => array( 'type' => 'integer', 'minimum' => 1 ),
						'quantity'     => array( 'type' => 'integer', 'minimum' => 1, 'default' => 1 ),
						'variation_id' => array( 'type' => 'integer', 'minimum' => 0, 'default' => 0 ),
						'variation'    => array( 'type' => 'object' ),
					),
				),
				'output_schema' => array(
					'type'     => 'object',
					'required' => array( 'added_item_key', 'items', 'totals' ),
				),
			),
			'update_cart_item'      => array(
				'label'         => 'Update Cart Item',
				'description'   => 'Update the quantity of an item in the shopping cart (0 removes the item).',
				'access'        => 'public',
				'annotations'   => array( 'readonly' => false, 'destructive' => true, 'idempotent' => true ),
				'input_schema'  => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => array( 'cart_item_key', 'quantity' ),
					'properties'           => array(
						'cart_item_key' => array( 'type' => 'string', 'minLength' => 1 ),
						'quantity'      => array( 'type' => 'integer', 'minimum' => 0 ),
					),
				),
				'output_schema' => array(
					'type'     => 'object',
					'required' => array( 'items', 'item_count', 'totals' ),
				),
			),
			'remove_cart_item'      => array(
				'label'         => 'Remove Cart Item',
				'description'   => 'Remove an item from the shopping cart by its cart item key.',
				'access'        => 'public',
				'annotations'   => array( 'readonly' => false, 'destructive' => true, 'idempotent' => true ),
				'input_schema'  => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => array( 'cart_item_key' ),
					'properties'           => array(
						'cart_item_key' => array( 'type' => 'string', 'minLength' => 1 ),
					),
				),
				'output_schema' => array(
					'type'     => 'object',
					'required' => array( 'items', 'item_count', 'totals' ),
				),
			),
			'apply_coupon'          => array(
				'label'         => 'Apply Coupon',
				'description'   => 'Validate and apply a WooCommerce coupon code to the current cart.',
				'access'        => 'public',
				'annotations'   => array( 'readonly' => false, 'destructive' => false, 'idempotent' => true ),
				'input_schema'  => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => array( 'coupon_code' ),
					'properties'           => array(
						'coupon_code' => array( 'type' => 'string', 'minLength' => 1 ),
					),
				),
				'output_schema' => array(
					'type'     => 'object',
					'required' => array( 'applied_coupon', 'applied_coupons', 'totals' ),
				),
			),
			'calculate_cart_totals' => array(
				'label'         => 'Calculate Cart Totals',
				'description'   => 'Recalculate shipping, discounts, taxes, and totals for the current cart.',
				'access'        => 'public',
				'annotations'   => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ),
				'input_schema'  => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'properties'           => new \stdClass(),
				),
				'output_schema' => array(
					'type'     => 'object',
					'required' => array( 'items', 'totals' ),
				),
			),
		);
	}

	/**
	 * @return array<string, array<string, mixed>>
	 */
	private static function checkout_tools(): array {
		$address_schema = array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'properties'           => array(
				'first_name' => array( 'type' => 'string' ),
				'last_name'  => array( 'type' => 'string' ),
				'email'      => array( 'type' => 'string', 'format' => 'email' ),
				'phone'      => array( 'type' => 'string' ),
				'address_1'  => array( 'type' => 'string' ),
				'address_2'  => array( 'type' => 'string' ),
				'city'       => array( 'type' => 'string' ),
				'state'      => array( 'type' => 'string' ),
				'postcode'   => array( 'type' => 'string' ),
				'country'    => array( 'type' => 'string' ),
			),
		);

		return array(
			'get_checkout_details' => array(
				'label'         => 'Get Checkout Details',
				'description'   => 'Retrieve current checkout state, cart totals, shipping methods, and available payment gateways.',
				'access'        => 'public',
				'annotations'   => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ),
				'input_schema'  => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'properties'           => new \stdClass(),
				),
				'output_schema' => array(
					'type'     => 'object',
					'required' => array( 'cart', 'needs_shipping', 'needs_payment', 'payment_methods' ),
				),
			),
			'validate_checkout'    => array(
				'label'         => 'Validate Checkout',
				'description'   => 'Validate billing, shipping, and payment method fields without creating an order.',
				'access'        => 'public',
				'annotations'   => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ),
				'input_schema'  => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => array( 'billing' ),
					'properties'           => array(
						'billing'        => $address_schema,
						'shipping'       => $address_schema,
						'payment_method' => array( 'type' => 'string' ),
					),
				),
				'output_schema' => array(
					'type'     => 'object',
					'required' => array( 'valid', 'errors', 'totals' ),
				),
			),
			'get_shipping_methods' => array(
				'label'         => 'Get Shipping Methods',
				'description'   => 'Calculate available shipping methods and rates for the current cart and destination.',
				'access'        => 'public',
				'annotations'   => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ),
				'input_schema'  => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'properties'           => array(
						'country'  => array( 'type' => 'string' ),
						'state'    => array( 'type' => 'string' ),
						'postcode' => array( 'type' => 'string' ),
						'city'     => array( 'type' => 'string' ),
					),
				),
				'output_schema' => array(
					'type'     => 'object',
					'required' => array( 'currency', 'methods' ),
				),
			),
			'create_checkout'      => array(
				'label'         => 'Create Checkout Order',
				'description'   => 'Create a pending WooCommerce order from the current cart without processing payment. Requires confirm_order=true; customer completes payment via payment_url.',
				'access'        => 'public',
				'annotations'   => array( 'readonly' => false, 'destructive' => false, 'idempotent' => true ),
				'input_schema'  => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => array( 'confirm_order', 'billing', 'payment_method' ),
					'properties'           => array(
						'confirm_order'   => array( 'type' => 'boolean' ),
						'idempotency_key' => array( 'type' => 'string' ),
						'billing'         => $address_schema,
						'shipping'        => $address_schema,
						'payment_method'  => array( 'type' => 'string' ),
						'customer_note'   => array( 'type' => 'string' ),
					),
				),
				'output_schema' => array(
					'type'     => 'object',
					'required' => array( 'order_id', 'order_number', 'status', 'total', 'currency' ),
				),
			),
		);
	}

	/**
	 * @return array<string, array<string, mixed>>
	 */
	private static function order_tools(): array {
		return array(
			'get_my_orders'     => array(
				'label'         => 'Get My Orders',
				'description'   => 'List orders belonging to the currently authenticated customer.',
				'access'        => 'customer',
				'annotations'   => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ),
				'input_schema'  => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'properties'           => array(
						'status'   => array( 'type' => 'string' ),
						'page'     => array( 'type' => 'integer', 'minimum' => 1, 'default' => 1 ),
						'per_page' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 50, 'default' => 10 ),
					),
				),
				'output_schema' => array(
					'type'     => 'object',
					'required' => array( 'items', 'page', 'per_page' ),
				),
			),
			'get_order_details' => array(
				'label'         => 'Get Order Details',
				'description'   => 'Retrieve full line items and totals for an order owned by the authenticated customer.',
				'access'        => 'customer',
				'annotations'   => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ),
				'input_schema'  => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => array( 'order_id' ),
					'properties'           => array(
						'order_id' => array( 'type' => 'integer', 'minimum' => 1 ),
					),
				),
				'output_schema' => array(
					'type'     => 'object',
					'required' => array( 'order_id', 'status', 'total', 'items' ),
				),
			),
			'track_order'       => array(
				'label'         => 'Track Order',
				'description'   => 'Track an order status and shipping method for the owning customer or with a valid order key.',
				'access'        => 'public',
				'annotations'   => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ),
				'input_schema'  => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'required'             => array( 'order_id' ),
					'properties'           => array(
						'order_id'  => array( 'type' => 'integer', 'minimum' => 1 ),
						'order_key' => array( 'type' => 'string' ),
					),
				),
				'output_schema' => array(
					'type'     => 'object',
					'required' => array( 'order_id', 'order_number', 'status' ),
				),
			),
		);
	}

	/**
	 * @return array<string, array<string, mixed>>
	 */
	private static function store_tools(): array {
		return array(
			'get_store_info'      => array(
				'label'         => 'Get Store Info',
				'description'   => 'Retrieve public store metadata including name, URL, currency, units, and coupon/tax flags.',
				'access'        => 'public',
				'annotations'   => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ),
				'input_schema'  => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'properties'           => new \stdClass(),
				),
				'output_schema' => array(
					'type'     => 'object',
					'required' => array( 'name', 'currency' ),
				),
			),
			'get_shipping_policy' => array(
				'label'         => 'Get Shipping Policy',
				'description'   => 'Retrieve store shipping countries and published shipping policy content.',
				'access'        => 'public',
				'annotations'   => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ),
				'input_schema'  => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'properties'           => new \stdClass(),
				),
				'output_schema' => array(
					'type'     => 'object',
					'required' => array( 'shipping_countries', 'policy_url', 'policy_content' ),
				),
			),
			'get_return_policy'   => array(
				'label'         => 'Get Return Policy',
				'description'   => 'Retrieve published store return and refund policy content.',
				'access'        => 'public',
				'annotations'   => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ),
				'input_schema'  => array(
					'type'                 => 'object',
					'additionalProperties' => false,
					'properties'           => new \stdClass(),
				),
				'output_schema' => array(
					'type'     => 'object',
					'required' => array( 'policy_url', 'policy_content' ),
				),
			),
		);
	}
}
