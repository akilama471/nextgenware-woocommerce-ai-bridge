<?php
/**
 * Same-origin REST API controller for WebMCP tool discovery and execution.
 *
 * @package Nextgenware\WooCommerceAiBridge\REST
 */

declare(strict_types=1);

namespace Nextgenware\WooCommerceAiBridge\REST;

use Nextgenware\WooCommerceAiBridge\Abilities\AbilityRegistrar;
use Nextgenware\WooCommerceAiBridge\Abilities\ToolCatalog;
use Nextgenware\WooCommerceAiBridge\Core\Activator;
use Nextgenware\WooCommerceAiBridge\Security\PermissionPolicy;
use Nextgenware\WooCommerceAiBridge\Security\RateLimiter;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Exposes same-origin REST endpoints consumed by the browser WebMCP ES module.
 */
final class WebMcpController {
	public const REST_NAMESPACE = 'nextgenware-ai/v1';
	public const REST_BASE      = 'webmcp';

	private AbilityRegistrar $ability_registrar;
	private PermissionPolicy $permission_policy;
	private RateLimiter $rate_limiter;

	public function __construct(
		AbilityRegistrar $ability_registrar,
		?PermissionPolicy $permission_policy = null,
		?RateLimiter $rate_limiter = null
	) {
		$this->ability_registrar = $ability_registrar;
		$this->permission_policy = $permission_policy ?? new PermissionPolicy();
		$this->rate_limiter      = $rate_limiter ?? new RateLimiter();
	}

	/**
	 * Hook into WordPress REST API initialization.
	 */
	public function register_hooks(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Register WebMCP discovery and execution REST routes.
	 */
	public function register_routes(): void {
		if ( ! function_exists( 'register_rest_route' ) ) {
			return;
		}

		register_rest_route(
			self::REST_NAMESPACE,
			'/' . self::REST_BASE . '/tools',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'list_tools' ),
				'permission_callback' => array( $this, 'check_list_permission' ),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/' . self::REST_BASE . '/tools/(?P<tool>[a-z0-9_]+)/execute',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'execute_tool' ),
				'permission_callback' => array( $this, 'check_execute_permission' ),
				'args'                => array(
					'tool'      => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_key',
					),
					'arguments' => array(
						'type'     => 'object',
						'required' => false,
						'default'  => array(),
					),
				),
			)
		);
	}

	/**
	 * Check whether WebMCP is enabled for listing tools.
	 */
	public function check_list_permission(): mixed {
		if ( ! $this->is_webmcp_enabled() ) {
			return $this->make_error( 'webmcp_disabled', 'WebMCP is disabled in plugin settings.', 403 );
		}

		$user_id   = function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;
		$client_id = $this->rate_limiter->get_client_identifier( $user_id );
		if ( ! $this->rate_limiter->check_and_increment( $client_id, 'webmcp_list' ) ) {
			return $this->make_error( 'rate_limit_exceeded', 'Too many requests. Please try again shortly.', 429 );
		}

		return true;
	}

	/**
	 * Validate WebMCP availability, tool permission, and CSRF nonce for mutations/customer tools.
	 *
	 * @param object $request WP_REST_Request instance.
	 * @return mixed
	 */
	public function check_execute_permission( object $request ): mixed {
		if ( ! $this->is_webmcp_enabled() ) {
			return $this->make_error( 'webmcp_disabled', 'WebMCP is disabled in plugin settings.', 403 );
		}

		$tool_name = method_exists( $request, 'get_param' ) ? sanitize_key( (string) $request->get_param( 'tool' ) ) : '';
		$tools     = ToolCatalog::all();

		if ( ! isset( $tools[ $tool_name ] ) ) {
			return $this->make_error( 'unknown_tool', 'Requested tool does not exist.', 404 );
		}

		if ( ! $this->ability_registrar->check_permission( $tool_name ) ) {
			return $this->make_error( 'forbidden', 'You do not have permission to execute this tool.', 403 );
		}

		$definition      = $tools[ $tool_name ];
		$is_readonly     = (bool) ( $definition['annotations']['readonly'] ?? true );
		$effective_level = $this->permission_policy->get_tool_level( $tool_name );

		// Enforce WP REST nonce on state-changing or non-public browser requests (including admin overrides).
		if ( ! $is_readonly || PermissionPolicy::LEVEL_PUBLIC !== $effective_level ) {
			$nonce = method_exists( $request, 'get_header' ) ? (string) $request->get_header( 'X-WP-Nonce' ) : '';
			if ( '' === $nonce || ! function_exists( 'wp_verify_nonce' ) || ! wp_verify_nonce( $nonce, 'wp_rest' ) ) {
				return $this->make_error( 'rest_forbidden', 'Valid X-WP-Nonce header is required.', 403 );
			}
		}

		return true;
	}

	/**
	 * Return enabled WebMCP tool definitions for the current user session.
	 *
	 * @return WP_REST_Response|array<string, mixed>
	 */
	public function list_tools(): mixed {
		$items = array();
		foreach ( ToolCatalog::all() as $tool_name => $definition ) {
			if ( ! $this->ability_registrar->check_permission( $tool_name ) ) {
				continue;
			}

			$execute_path = self::REST_NAMESPACE . '/' . self::REST_BASE . '/tools/' . $tool_name . '/execute';
			$execute_url  = function_exists( 'rest_url' )
				? (string) rest_url( $execute_path )
				: '/wp-json/' . $execute_path;

			$items[] = array(
				'name'        => $tool_name,
				'description' => $definition['description'],
				'inputSchema' => $definition['input_schema'],
				'annotations' => $definition['annotations'],
				'endpoint'    => $execute_url,
				'method'      => 'POST',
			);
		}

		$payload = array(
			'tools' => $items,
			'count' => count( $items ),
		);

		return function_exists( 'rest_ensure_response' ) ? rest_ensure_response( $payload ) : $payload;
	}

	/**
	 * Validate arguments against the tool schema and execute via AbilityRegistrar.
	 *
	 * @param object $request WP_REST_Request instance.
	 * @return mixed
	 */
	public function execute_tool( object $request ): mixed {
		$tool_name = method_exists( $request, 'get_param' ) ? sanitize_key( (string) $request->get_param( 'tool' ) ) : '';
		$tools     = ToolCatalog::all();

		if ( ! isset( $tools[ $tool_name ] ) ) {
			return $this->make_error( 'unknown_tool', 'Requested tool does not exist.', 404 );
		}

		$arguments = method_exists( $request, 'get_param' ) ? $request->get_param( 'arguments' ) : array();
		if ( null === $arguments ) {
			$arguments = array();
		}
		if ( ! is_array( $arguments ) ) {
			return $this->make_error( 'invalid_arguments', 'Tool arguments must be a JSON object.', 400 );
		}

		$schema = $tools[ $tool_name ]['input_schema'];
		if ( function_exists( 'rest_validate_value_from_schema' ) ) {
			$valid = rest_validate_value_from_schema( $arguments, $schema, 'arguments' );
			if ( is_wp_error( $valid ) ) {
				return $valid;
			}
		}

		if ( function_exists( 'rest_sanitize_value_from_schema' ) ) {
			$arguments = rest_sanitize_value_from_schema( $arguments, $schema, 'arguments' );
		}

		$result = $this->ability_registrar->execute_tool( $tool_name, is_array( $arguments ) ? $arguments : array(), 'webmcp' );
		if ( is_wp_error( $result ) || ( is_array( $result ) && ! empty( $result['error'] ) ) ) {
			return $result;
		}

		return function_exists( 'rest_ensure_response' ) ? rest_ensure_response( $result ) : $result;
	}

	/**
	 * Check whether WebMCP is enabled in plugin settings.
	 */
	public function is_webmcp_enabled(): bool {
		$settings = function_exists( 'get_option' ) ? get_option( Activator::OPTION_SETTINGS, array() ) : array();
		return is_array( $settings ) && ! empty( $settings['webmcp_enabled'] );
	}

	/**
	 * Build a WP_Error or fallback error array.
	 */
	private function make_error( string $code, string $message, int $status ): mixed {
		if ( class_exists( 'WP_Error' ) ) {
			return new WP_Error( $code, $message, array( 'status' => $status ) );
		}
		return array(
			'error'   => true,
			'code'    => $code,
			'message' => $message,
			'data'    => array( 'status' => $status ),
		);
	}
}
