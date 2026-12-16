<?php
/**
 * WordPress MCP Adapter server registrar.
 *
 * @package Nextgenware\WooCommerceAiBridge\MCP
 */

declare(strict_types=1);

namespace Nextgenware\WooCommerceAiBridge\MCP;

use Nextgenware\WooCommerceAiBridge\Abilities\AbilityRegistrar;
use Nextgenware\WooCommerceAiBridge\Abilities\ToolCatalog;
use WP\MCP\Core\McpAdapter;
use WP\MCP\Infrastructure\ErrorHandling\ErrorLogMcpErrorHandler;
use WP\MCP\Infrastructure\Observability\NullMcpObservabilityHandler;
use WP\MCP\Transport\HttpTransport;

/**
 * Registers the dedicated Nextgenware WooCommerce MCP server with WordPress MCP Adapter.
 */
final class McpServerRegistrar {
	public const SERVER_ID              = 'nextgenware-wc-ai-bridge';
	public const SERVER_ROUTE_NAMESPACE = 'nextgenware-ai/v1';
	public const SERVER_ROUTE           = 'mcp';

	private McpAuthenticator $authenticator;
	private ?AbilityRegistrar $ability_registrar;

	public function __construct( McpAuthenticator $authenticator, ?AbilityRegistrar $ability_registrar = null ) {
		$this->authenticator     = $authenticator;
		$this->ability_registrar = $ability_registrar;
	}

	/**
	 * Initialize MCP Adapter integration and hook server registration.
	 */
	public function register_hooks(): void {
		if ( ! class_exists( McpAdapter::class ) ) {
			return;
		}

		// Prevent the adapter from exposing a default unauthenticated server bypassing McpAuthenticator.
		add_filter( 'mcp_adapter_create_default_server', '__return_false' );
		add_filter( 'mcp_adapter_tools_list', array( $this, 'filter_tools_list' ), 10, 2 );

		// Ensure the bundled MCP Adapter singleton is initialized on rest_api_init / WP-CLI.
		McpAdapter::instance();

		add_action( 'mcp_adapter_init', array( $this, 'register_server' ) );
	}

	/**
	 * Filter MCP tools/list output so unauthenticated/restricted callers only see permitted tools.
	 *
	 * @param array<int, mixed> $tools  Tool records from McpServer.
	 * @param object|null       $server McpServer instance.
	 * @return array<int, mixed>
	 */
	public function filter_tools_list( array $tools, ?object $server = null ): array {
		if ( null === $this->ability_registrar ) {
			return $tools;
		}

		if ( null !== $server && method_exists( $server, 'get_server_id' ) && self::SERVER_ID !== $server->get_server_id() ) {
			return $tools;
		}

		$filtered = array();
		foreach ( $tools as $tool ) {
			$raw_name = '';
			if ( is_object( $tool ) && method_exists( $tool, 'getName' ) ) {
				$raw_name = (string) $tool->getName();
			} elseif ( is_array( $tool ) && isset( $tool['name'] ) ) {
				$raw_name = (string) $tool['name'];
			}

			$normalized = str_replace(
				array( ToolCatalog::ABILITY_NAMESPACE . '/', ToolCatalog::ABILITY_NAMESPACE . '-', '-' ),
				array( '', '', '_' ),
				$raw_name
			);

			if ( '' !== $normalized && $this->ability_registrar->check_permission( $normalized ) ) {
				$filtered[] = $tool;
			}
		}

		return $filtered;
	}

	/**
	 * Register the WooCommerce AI Bridge MCP server on mcp_adapter_init.
	 *
	 * @param McpAdapter $adapter MCP Adapter instance.
	 */
	public function register_server( McpAdapter $adapter ): void {
		if ( ! $this->authenticator->is_mcp_enabled() ) {
			return;
		}

		$tools = $this->get_enabled_ability_names();
		if ( empty( $tools ) ) {
			return;
		}

		$config = $this->get_server_config( $tools );

		$adapter->create_server(
			$config['server_id'],
			$config['route_namespace'],
			$config['route'],
			$config['name'],
			$config['description'],
			$config['version'],
			$config['transports'],
			$config['error_handler'],
			$config['observability_handler'],
			$config['tools'],
			$config['resources'],
			$config['prompts'],
			$config['permission_callback']
		);
	}

	/**
	 * Return the MCP server configuration array.
	 *
	 * @param list<string>|null $tools Optional precomputed ability list.
	 * @return array<string, mixed>
	 */
	public function get_server_config( ?array $tools = null ): array {
		$version = defined( 'NGW_WC_AI_VERSION' ) ? (string) NGW_WC_AI_VERSION : '1.0.0';

		return array(
			'server_id'             => self::SERVER_ID,
			'route_namespace'       => self::SERVER_ROUTE_NAMESPACE,
			'route'                 => self::SERVER_ROUTE,
			'name'                  => __( 'Nextgenware WooCommerce AI Bridge', 'nextgenware-woocommerce-ai-bridge' ),
			'description'           => __( 'Least-privilege MCP server exposing WooCommerce catalog, inventory, cart, checkout, order, and store tools.', 'nextgenware-woocommerce-ai-bridge' ),
			'version'               => $version,
			'transports'            => array( HttpTransport::class ),
			'error_handler'         => ErrorLogMcpErrorHandler::class,
			'observability_handler' => NullMcpObservabilityHandler::class,
			'tools'                 => $tools ?? $this->get_enabled_ability_names(),
			'resources'             => array(),
			'prompts'               => array(),
			'permission_callback'   => array( $this->authenticator, 'authenticate_request' ),
		);
	}

	/**
	 * Return all enabled WordPress ability names from ToolCatalog.
	 *
	 * @return list<string>
	 */
	public function get_enabled_ability_names(): array {
		$disabled = function_exists( 'get_option' )
			? get_option( AbilityRegistrar::OPTION_DISABLED_TOOLS, array() )
			: array();

		if ( ! is_array( $disabled ) ) {
			$disabled = array();
		}

		$abilities = array();
		foreach ( array_keys( ToolCatalog::all() ) as $tool_name ) {
			if ( in_array( $tool_name, $disabled, true ) ) {
				continue;
			}
			$abilities[] = ToolCatalog::to_ability_name( $tool_name );
		}

		return $abilities;
	}
}
