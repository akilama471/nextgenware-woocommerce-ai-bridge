<?php
/**
 * Main Plugin Orchestrator.
 *
 * @package Nextgenware\WooCommerceAiBridge\Core
 */

declare(strict_types=1);

namespace Nextgenware\WooCommerceAiBridge\Core;

use Nextgenware\WooCommerceAiBridge\Abilities\AbilityRegistrar;
use Nextgenware\WooCommerceAiBridge\Admin\AdminController;
use Nextgenware\WooCommerceAiBridge\Discovery\AgentDiscovery;
use Nextgenware\WooCommerceAiBridge\Logging\AuditLogger;
use Nextgenware\WooCommerceAiBridge\MCP\McpAuthenticator;
use Nextgenware\WooCommerceAiBridge\MCP\McpServerRegistrar;
use Nextgenware\WooCommerceAiBridge\REST\WebMcpController;
use Nextgenware\WooCommerceAiBridge\Security\IdempotencyManager;
use Nextgenware\WooCommerceAiBridge\Security\PaymentVerifier;
use Nextgenware\WooCommerceAiBridge\Security\PermissionPolicy;
use Nextgenware\WooCommerceAiBridge\Security\RateLimiter;
use Nextgenware\WooCommerceAiBridge\Services\CartService;
use Nextgenware\WooCommerceAiBridge\Services\CheckoutService;
use Nextgenware\WooCommerceAiBridge\Services\InventoryService;
use Nextgenware\WooCommerceAiBridge\Services\OrderService;
use Nextgenware\WooCommerceAiBridge\Services\ProductService;
use Nextgenware\WooCommerceAiBridge\Services\StoreService;
use Nextgenware\WooCommerceAiBridge\Services\WooCommerceContext;
use Nextgenware\WooCommerceAiBridge\WebMCP\WebMcpLoader;

/**
 * Coordinates service container registration and plugin lifecycle hooks.
 */
final class Plugin {
	private static ?self $instance = null;

	private Container $container;
	private bool $booted = false;

	/**
	 * Private constructor; use instance().
	 *
	 * @param Container|null $container Optional container instance.
	 */
	private function __construct( ?Container $container = null ) {
		$this->container = $container ?? new Container();
		$this->register_core_services();
	}

	/**
	 * Return the singleton Plugin instance.
	 */
	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Return the dependency injection container.
	 */
	public function container(): Container {
		return $this->container;
	}

	/**
	 * Register WordPress hooks and boot plugin modules if dependencies are met.
	 */
	public function boot(): void {
		if ( $this->booted ) {
			return;
		}

		add_action( 'before_woocommerce_init', array( $this, 'declare_woocommerce_compatibility' ) );
		add_action( 'init', array( $this, 'load_textdomain' ) );

		/** @var Dependencies $dependencies */
		$dependencies = $this->container->get( Dependencies::class );

		if ( ! $dependencies->is_satisfied() ) {
			add_action( 'admin_notices', array( $dependencies, 'render_admin_notices' ) );
			return;
		}

		$this->booted = true;

		/** @var AbilityRegistrar $ability_registrar */
		$ability_registrar = $this->container->get( AbilityRegistrar::class );
		$ability_registrar->register_hooks();

		/** @var McpServerRegistrar $mcp_registrar */
		$mcp_registrar = $this->container->get( McpServerRegistrar::class );
		$mcp_registrar->register_hooks();

		/** @var WebMcpController $webmcp_controller */
		$webmcp_controller = $this->container->get( WebMcpController::class );
		$webmcp_controller->register_hooks();

		/** @var WebMcpLoader $webmcp_loader */
		$webmcp_loader = $this->container->get( WebMcpLoader::class );
		$webmcp_loader->register_hooks();

		/** @var AgentDiscovery $agent_discovery */
		$agent_discovery = $this->container->get( AgentDiscovery::class );
		$agent_discovery->register_hooks();

		add_action(
			'ngw_wc_ai_prune_logs',
			function (): void {
				$this->container->get( AuditLogger::class )->prune_old_logs( 30 );
			}
		);
		add_action( 'update_option_blogname', array( StoreService::class, 'invalidate_cache' ) );
		add_action( 'update_option_woocommerce_currency', array( StoreService::class, 'invalidate_cache' ) );
		add_action( 'save_post_page', array( StoreService::class, 'invalidate_cache' ) );

		if ( function_exists( 'is_admin' ) && is_admin() ) {
			/** @var AdminController $admin_controller */
			$admin_controller = $this->container->get( AdminController::class );
			$admin_controller->register_hooks();
		}

		/**
		 * Fires once Nextgenware WooCommerce AI Bridge core has booted.
		 *
		 * @param Container $container Plugin service container.
		 */
		do_action( 'ngw_wc_ai_loaded', $this->container );
	}

	/**
	 * Declare compatibility with WooCommerce features such as HPOS.
	 */
	public function declare_woocommerce_compatibility(): void {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) && defined( 'NGW_WC_AI_FILE' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
				'custom_order_tables',
				NGW_WC_AI_FILE,
				true
			);
		}
	}

	/**
	 * Load plugin translation files.
	 */
	public function load_textdomain(): void {
		if ( function_exists( 'load_plugin_textdomain' ) && defined( 'NGW_WC_AI_BASENAME' ) ) {
			load_plugin_textdomain(
				'nextgenware-woocommerce-ai-bridge',
				false,
				dirname( NGW_WC_AI_BASENAME ) . '/languages'
			);
		}
	}

	/**
	 * Register core services into the DI container.
	 */
	private function register_core_services(): void {
		$this->container->instance( Container::class, $this->container );
		$this->container->singleton(
			Dependencies::class,
			static fn(): Dependencies => new Dependencies()
		);

		$this->container->singleton(
			WooCommerceContext::class,
			static fn(): WooCommerceContext => new WooCommerceContext()
		);
		$this->container->singleton(
			ProductService::class,
			static fn( Container $c ): ProductService => new ProductService( $c->get( WooCommerceContext::class ) )
		);
		$this->container->singleton(
			InventoryService::class,
			static fn( Container $c ): InventoryService => new InventoryService( $c->get( WooCommerceContext::class ) )
		);
		$this->container->singleton(
			CartService::class,
			static fn( Container $c ): CartService => new CartService( $c->get( WooCommerceContext::class ) )
		);
		$this->container->singleton(
			AuditLogger::class,
			static fn(): AuditLogger => new AuditLogger()
		);
		$this->container->singleton(
			RateLimiter::class,
			static fn(): RateLimiter => new RateLimiter()
		);
		$this->container->singleton(
			PermissionPolicy::class,
			static fn(): PermissionPolicy => new PermissionPolicy()
		);
		$this->container->singleton(
			IdempotencyManager::class,
			static fn( Container $c ): IdempotencyManager => new IdempotencyManager( $c->get( WooCommerceContext::class ) )
		);
		$this->container->singleton(
			PaymentVerifier::class,
			static fn( Container $c ): PaymentVerifier => new PaymentVerifier( $c->get( WooCommerceContext::class ) )
		);
		$this->container->singleton(
			CheckoutService::class,
			static fn( Container $c ): CheckoutService => new CheckoutService(
				$c->get( WooCommerceContext::class ),
				$c->get( CartService::class ),
				$c->get( IdempotencyManager::class )
			)
		);
		$this->container->singleton(
			OrderService::class,
			static fn( Container $c ): OrderService => new OrderService( $c->get( WooCommerceContext::class ) )
		);
		$this->container->singleton(
			StoreService::class,
			static fn( Container $c ): StoreService => new StoreService( $c->get( WooCommerceContext::class ) )
		);
		$this->container->singleton(
			AbilityRegistrar::class,
			static fn( Container $c ): AbilityRegistrar => new AbilityRegistrar( $c )
		);
		$this->container->singleton(
			McpAuthenticator::class,
			static fn( Container $c ): McpAuthenticator => new McpAuthenticator( $c->get( RateLimiter::class ) )
		);
		$this->container->singleton(
			McpServerRegistrar::class,
			static fn( Container $c ): McpServerRegistrar => new McpServerRegistrar(
				$c->get( McpAuthenticator::class ),
				$c->get( AbilityRegistrar::class )
			)
		);
		$this->container->singleton(
			WebMcpController::class,
			static fn( Container $c ): WebMcpController => new WebMcpController(
				$c->get( AbilityRegistrar::class ),
				$c->get( PermissionPolicy::class ),
				$c->get( RateLimiter::class )
			)
		);
		$this->container->singleton(
			WebMcpLoader::class,
			static fn(): WebMcpLoader => new WebMcpLoader()
		);
		$this->container->singleton(
			AgentDiscovery::class,
			static fn( Container $c ): AgentDiscovery => new AgentDiscovery( $c->get( AbilityRegistrar::class ) )
		);
		$this->container->singleton(
			AdminController::class,
			static fn( Container $c ): AdminController => new AdminController(
				$c->get( Dependencies::class ),
				$c->get( AuditLogger::class ),
				$c->get( McpAuthenticator::class )
			)
		);
	}
}
