<?php
/**
 * WordPress Abilities API registrar for all 25 WooCommerce AI Bridge tools.
 *
 * @package Nextgenware\WooCommerceAiBridge\Abilities
 */

declare(strict_types=1);

namespace Nextgenware\WooCommerceAiBridge\Abilities;

use Nextgenware\WooCommerceAiBridge\Core\Container;
use Nextgenware\WooCommerceAiBridge\Logging\AuditLogger;
use Nextgenware\WooCommerceAiBridge\MCP\McpAuthenticator;
use Nextgenware\WooCommerceAiBridge\Security\PermissionPolicy;
use Nextgenware\WooCommerceAiBridge\Security\RateLimiter;
use Nextgenware\WooCommerceAiBridge\Services\CartService;
use Nextgenware\WooCommerceAiBridge\Services\CheckoutService;
use Nextgenware\WooCommerceAiBridge\Services\InventoryService;
use Nextgenware\WooCommerceAiBridge\Services\OrderService;
use Nextgenware\WooCommerceAiBridge\Services\ProductService;
use Nextgenware\WooCommerceAiBridge\Services\ServiceException;
use Nextgenware\WooCommerceAiBridge\Services\StoreService;
use Nextgenware\WooCommerceAiBridge\Services\WooCommerceContext;
use WP_Error;

/**
 * Registers the plugin's ability category and 25 abilities with WordPress.
 */
final class AbilityRegistrar {
	public const OPTION_DISABLED_TOOLS = 'ngw_wc_ai_disabled_tools';

	/**
	 * Tools permitted for unauthenticated external MCP bots when mcp_allow_public_catalog is enabled.
	 */
	private const PUBLIC_CATALOG_MCP_TOOLS = array(
		'search_products',
		'get_product_details',
		'get_product_variations',
		'get_product_categories',
		'get_related_products',
		'get_product_reviews',
		'check_stock',
		'check_product_price',
		'check_product_availability',
		'get_store_info',
		'get_shipping_policy',
		'get_return_policy',
	);

	private Container $container;

	public function __construct( Container $container ) {
		$this->container = $container;
	}

	/**
	 * Hook into WordPress Abilities API initialization actions.
	 */
	public function register_hooks(): void {
		add_action( 'wp_abilities_api_categories_init', array( $this, 'register_category' ) );
		add_action( 'wp_abilities_api_init', array( $this, 'register_abilities' ) );
	}

	/**
	 * Register the Nextgenware WooCommerce ability category.
	 */
	public function register_category(): void {
		if ( ! function_exists( 'wp_register_ability_category' ) ) {
			return;
		}

		wp_register_ability_category(
			ToolCatalog::CATEGORY_SLUG,
			array(
				'label'       => __( 'WooCommerce AI Bridge', 'nextgenware-woocommerce-ai-bridge' ),
				'description' => __( 'WooCommerce catalog, cart, checkout, order, and store capabilities.', 'nextgenware-woocommerce-ai-bridge' ),
			)
		);
	}

	/**
	 * Register all enabled tools from ToolCatalog as WordPress abilities.
	 */
	public function register_abilities(): void {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}

		$disabled = $this->get_disabled_tools();

		foreach ( ToolCatalog::all() as $tool_name => $definition ) {
			if ( in_array( $tool_name, $disabled, true ) ) {
				continue;
			}

			$ability_name = ToolCatalog::to_ability_name( $tool_name );

			wp_register_ability(
				$ability_name,
				array(
					'label'               => $definition['label'],
					'description'         => $definition['description'],
					'category'            => ToolCatalog::CATEGORY_SLUG,
					'input_schema'        => $definition['input_schema'],
					'output_schema'       => $definition['output_schema'],
					'execute_callback'    => fn( mixed $input = array() ): mixed => $this->execute_tool(
						$tool_name,
						is_array( $input ) ? $input : array()
					),
					'permission_callback' => fn(): bool => $this->check_permission( $tool_name ),
					'meta'                => array(
						'annotations'  => $definition['annotations'],
						'show_in_rest' => true,
						'mcp'          => array(
							'public' => true,
						),
					),
				)
			);
		}
	}

	/**
	 * Check whether the current caller has permission to invoke a tool.
	 */
	public function check_permission( string $tool_name ): bool {
		$tools = ToolCatalog::all();
		if ( ! isset( $tools[ $tool_name ] ) ) {
			return false;
		}

		if ( in_array( $tool_name, $this->get_disabled_tools(), true ) ) {
			return false;
		}

		// Restrict anonymous public MCP sessions to read-only public catalog/inventory/store tools.
		if ( $this->container->has( McpAuthenticator::class ) ) {
			/** @var McpAuthenticator $mcp_auth */
			$mcp_auth = $this->container->get( McpAuthenticator::class );
			if ( $mcp_auth->is_anonymous_public_session() && ! in_array( $tool_name, self::PUBLIC_CATALOG_MCP_TOOLS, true ) ) {
				return false;
			}
		}

		/** @var WooCommerceContext $context */
		$context     = $this->container->get( WooCommerceContext::class );
		$customer_id = $context->get_current_user_id();

		$policy = $this->container->has( PermissionPolicy::class )
			? $this->container->get( PermissionPolicy::class )
			: new PermissionPolicy();

		return $policy->is_allowed( $tool_name, $customer_id );
	}

	/**
	 * Execute a tool by its canonical snake_case name.
	 *
	 * @param array<string, mixed> $input   Validated input arguments.
	 * @param string               $channel Optional execution channel ('webmcp', 'mcp', 'ability').
	 * @return array<string, mixed>|WP_Error
	 */
	public function execute_tool( string $tool_name, array $input = array(), string $channel = '' ): mixed {
		$started_at = microtime( true );

		/** @var WooCommerceContext $context */
		$context     = $this->container->get( WooCommerceContext::class );
		$customer_id = $context->get_current_user_id();
		$client_ip   = sanitize_text_field( (string) ( $_SERVER['REMOTE_ADDR'] ?? '' ) );

		if ( '' === $channel ) {
			if ( $this->container->has( McpAuthenticator::class ) && $this->container->get( McpAuthenticator::class )->is_mcp_request() ) {
				$channel = 'mcp';
			} else {
				$channel = 'ability';
			}
		}

		$logger = $this->container->has( AuditLogger::class )
			? $this->container->get( AuditLogger::class )
			: new AuditLogger();

		if ( ! $this->check_permission( $tool_name ) ) {
			$logger->log(
				array(
					'channel'    => $channel,
					'tool_name'  => $tool_name,
					'user_id'    => $customer_id,
					'ip'         => $client_ip,
					'status'     => 'denied',
					'error_code' => 'forbidden',
				)
			);
			return $this->make_wp_error( 'forbidden', 'You do not have permission to execute this tool.', 403 );
		}

		$rate_limiter = $this->container->has( RateLimiter::class )
			? $this->container->get( RateLimiter::class )
			: new RateLimiter();

		$client_id = $rate_limiter->get_client_identifier( $customer_id, $client_ip );
		if ( ! $rate_limiter->check_and_increment( $client_id, 'tools' ) ) {
			$logger->log(
				array(
					'channel'    => $channel,
					'tool_name'  => $tool_name,
					'user_id'    => $customer_id,
					'ip'         => $client_ip,
					'status'     => 'rate_limited',
					'error_code' => 'rate_limit_exceeded',
				)
			);
			return $this->make_wp_error( 'rate_limit_exceeded', 'Too many requests. Please try again shortly.', 429 );
		}

		try {
			$result   = $this->dispatch( $tool_name, $input );
			$duration = (int) round( ( microtime( true ) - $started_at ) * 1000 );
			$logger->log(
				array(
					'channel'     => $channel,
					'tool_name'   => $tool_name,
					'user_id'     => $customer_id,
					'ip'          => $client_ip,
					'status'      => 'success',
					'duration_ms' => $duration,
					'context'     => $input,
				)
			);
			return $result;
		} catch ( ServiceException $e ) {
			$duration = (int) round( ( microtime( true ) - $started_at ) * 1000 );
			$logger->log(
				array(
					'channel'     => $channel,
					'tool_name'   => $tool_name,
					'user_id'     => $customer_id,
					'ip'          => $client_ip,
					'status'      => 'error',
					'error_code'  => $e->get_error_code(),
					'duration_ms' => $duration,
					'context'     => $input,
				)
			);
			return $this->make_wp_error( $e->get_error_code(), $e->getMessage(), $e->get_status_code(), $e->get_context() );
		}
	}

	/**
	 * Dispatch execution to the appropriate shared service.
	 *
	 * @param array<string, mixed> $input Input parameters.
	 * @return array<string, mixed>
	 */
	private function dispatch( string $tool_name, array $input ): array {
		/** @var WooCommerceContext $context */
		$context     = $this->container->get( WooCommerceContext::class );
		$customer_id = $context->get_current_user_id();

		return match ( $tool_name ) {
			// Products.
			'search_products'            => $this->container->get( ProductService::class )->search_products( $input ),
			'get_product_details'        => $this->container->get( ProductService::class )->get_product_details( (int) ( $input['product_id'] ?? 0 ) ),
			'get_product_variations'     => $this->container->get( ProductService::class )->get_product_variations( (int) ( $input['product_id'] ?? 0 ) ),
			'get_product_categories'     => $this->container->get( ProductService::class )->get_product_categories( $input ),
			'get_related_products'       => $this->container->get( ProductService::class )->get_related_products(
				(int) ( $input['product_id'] ?? 0 ),
				(int) ( $input['limit'] ?? 5 )
			),
			'get_product_reviews'        => $this->container->get( ProductService::class )->get_product_reviews(
				(int) ( $input['product_id'] ?? 0 ),
				(int) ( $input['page'] ?? 1 ),
				(int) ( $input['per_page'] ?? 10 )
			),

			// Inventory.
			'check_stock'                => $this->container->get( InventoryService::class )->check_stock(
				(int) ( $input['product_id'] ?? 0 ),
				isset( $input['variation_id'] ) ? (int) $input['variation_id'] : null
			),
			'check_product_price'        => $this->container->get( InventoryService::class )->check_product_price(
				(int) ( $input['product_id'] ?? 0 ),
				isset( $input['variation_id'] ) ? (int) $input['variation_id'] : null
			),
			'check_product_availability' => $this->container->get( InventoryService::class )->check_product_availability(
				(int) ( $input['product_id'] ?? 0 ),
				(int) ( $input['quantity'] ?? 1 ),
				isset( $input['variation_id'] ) ? (int) $input['variation_id'] : null
			),

			// Cart.
			'get_cart'                   => $this->container->get( CartService::class )->get_cart(),
			'add_to_cart'                => $this->container->get( CartService::class )->add_to_cart(
				(int) ( $input['product_id'] ?? 0 ),
				(int) ( $input['quantity'] ?? 1 ),
				(int) ( $input['variation_id'] ?? 0 ),
				is_array( $input['variation'] ?? null ) ? $input['variation'] : array()
			),
			'update_cart_item'           => $this->container->get( CartService::class )->update_cart_item(
				(string) ( $input['cart_item_key'] ?? '' ),
				(int) ( $input['quantity'] ?? 0 )
			),
			'remove_cart_item'           => $this->container->get( CartService::class )->remove_cart_item(
				(string) ( $input['cart_item_key'] ?? '' )
			),
			'apply_coupon'               => $this->container->get( CartService::class )->apply_coupon(
				(string) ( $input['coupon_code'] ?? '' )
			),
			'calculate_cart_totals'      => $this->container->get( CartService::class )->calculate_cart_totals(),

			// Checkout.
			'get_checkout_details'       => $this->container->get( CheckoutService::class )->get_checkout_details(),
			'validate_checkout'          => $this->container->get( CheckoutService::class )->validate_checkout( $input ),
			'get_shipping_methods'       => $this->container->get( CheckoutService::class )->get_shipping_methods( $input ),
			'create_checkout'            => $this->container->get( CheckoutService::class )->create_checkout( $input ),

			// Orders.
			'get_my_orders'              => $this->container->get( OrderService::class )->get_my_orders( $customer_id, $input ),
			'get_order_details'          => $this->container->get( OrderService::class )->get_order_details(
				(int) ( $input['order_id'] ?? 0 ),
				$customer_id
			),
			'track_order'                => $this->container->get( OrderService::class )->track_order(
				(int) ( $input['order_id'] ?? 0 ),
				$customer_id,
				(string) ( $input['order_key'] ?? '' )
			),

			// Store.
			'get_store_info'             => $this->container->get( StoreService::class )->get_store_info(),
			'get_shipping_policy'        => $this->container->get( StoreService::class )->get_shipping_policy(),
			'get_return_policy'          => $this->container->get( StoreService::class )->get_return_policy(),

			default                      => throw new ServiceException( 'unknown_tool', 'Unknown tool requested.', 404 ),
		};
	}

	/**
	 * Return list of disabled tool names from WordPress options.
	 *
	 * @return list<string>
	 */
	private function get_disabled_tools(): array {
		$disabled = function_exists( 'get_option' ) ? get_option( self::OPTION_DISABLED_TOOLS, array() ) : array();
		if ( ! is_array( $disabled ) ) {
			return array();
		}
		return array_values( array_map( 'strval', $disabled ) );
	}

	/**
	 * Build a WP_Error (or fallback error array in minimal test environments).
	 *
	 * @param array<string, mixed> $context Additional error context.
	 */
	private function make_wp_error( string $code, string $message, int $status, array $context = array() ): mixed {
		$data = array_merge( array( 'status' => $status ), $context );
		if ( class_exists( 'WP_Error' ) ) {
			return new WP_Error( $code, $message, $data );
		}
		return array(
			'error'   => true,
			'code'    => $code,
			'message' => $message,
			'data'    => $data,
		);
	}
}
