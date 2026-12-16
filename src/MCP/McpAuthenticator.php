<?php
/**
 * Least-privilege authentication for the MCP HTTP transport.
 *
 * @package Nextgenware\WooCommerceAiBridge\MCP
 */

declare(strict_types=1);

namespace Nextgenware\WooCommerceAiBridge\MCP;

use Nextgenware\WooCommerceAiBridge\Core\Activator;
use Nextgenware\WooCommerceAiBridge\Security\RateLimiter;
use WP_Error;

/**
 * Validates MCP transport requests using a dedicated bearer token or WordPress user authentication.
 */
final class McpAuthenticator {
	public const OPTION_TOKEN_HASH  = 'ngw_wc_ai_mcp_token_hash';
	public const OPTION_MCP_USER_ID = 'ngw_wc_ai_mcp_user_id';

	private bool $anonymous_public_session = false;
	private bool $mcp_request_active       = false;
	private RateLimiter $rate_limiter;

	public function __construct( ?RateLimiter $rate_limiter = null ) {
		$this->rate_limiter = $rate_limiter ?? new RateLimiter();
	}

	/**
	 * Generate and store a new hashed MCP bearer token, returning the plaintext token once.
	 */
	public function generate_token(): string {
		$token = bin2hex( random_bytes( 32 ) );
		$hash  = hash( 'sha256', $token );

		update_option( self::OPTION_TOKEN_HASH, $hash, false );

		return $token;
	}

	/**
	 * Revoke the active MCP bearer token.
	 */
	public function revoke_token(): void {
		update_option( self::OPTION_TOKEN_HASH, '', false );
	}

	/**
	 * Check whether MCP is enabled in plugin settings.
	 */
	public function is_mcp_enabled(): bool {
		$settings = function_exists( 'get_option' ) ? get_option( Activator::OPTION_SETTINGS, array() ) : array();
		return is_array( $settings ) && ! empty( $settings['mcp_enabled'] );
	}

	/**
	 * Check whether unauthenticated public catalog access is enabled for MCP.
	 */
	public function is_public_catalog_allowed(): bool {
		$settings = function_exists( 'get_option' ) ? get_option( Activator::OPTION_SETTINGS, array() ) : array();
		return is_array( $settings ) && ! empty( $settings['mcp_allow_public_catalog'] );
	}

	/**
	 * Return true when the current request was authorized as an anonymous public MCP session.
	 */
	public function is_anonymous_public_session(): bool {
		return $this->anonymous_public_session;
	}

	/**
	 * Return true when the current request was authorized through MCP transport.
	 */
	public function is_mcp_request(): bool {
		return $this->mcp_request_active;
	}

	/**
	 * Permission callback for WP MCP Adapter HttpTransport.
	 *
	 * @param object $request WP_REST_Request instance.
	 * @return bool|WP_Error
	 */
	public function authenticate_request( object $request ): bool|WP_Error {
		$this->anonymous_public_session = false;
		$this->mcp_request_active       = true;

		if ( ! $this->is_mcp_enabled() ) {
			return $this->deny( 'mcp_disabled', 'MCP server is disabled in plugin settings.', 403 );
		}

		$user_id   = function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;
		$client_id = $this->rate_limiter->get_client_identifier( $user_id );
		if ( ! $this->rate_limiter->check_and_increment( $client_id, 'mcp_transport' ) ) {
			return $this->deny( 'rate_limit_exceeded', 'Too many MCP requests. Please try again shortly.', 429 );
		}

		// 1. Check dedicated MCP bearer token (Authorization: Bearer <token> or X-NGW-MCP-Token).
		$token = $this->extract_bearer_token( $request );
		if ( '' !== $token ) {
			$stored_hash = (string) get_option( self::OPTION_TOKEN_HASH, '' );
			if ( '' !== $stored_hash && hash_equals( $stored_hash, hash( 'sha256', $token ) ) ) {
				$this->apply_service_user_context();
				return true;
			}

			return $this->deny( 'mcp_invalid_token', 'Invalid MCP bearer token.', 401 );
		}

		// 2. Fallback: authenticated WordPress user (e.g., Application Password) with at least 'read' capability.
		if ( function_exists( 'is_user_logged_in' ) && is_user_logged_in() ) {
			if ( function_exists( 'current_user_can' ) && current_user_can( 'read' ) ) {
				return true;
			}
			return $this->deny( 'mcp_insufficient_capability', 'Authenticated user lacks required capability.', 403 );
		}

		// 3. Opt-in: allow unauthenticated external AI bots for read-only public catalog/store tools only.
		if ( $this->is_public_catalog_allowed() ) {
			$this->anonymous_public_session = true;
			return true;
		}

		return $this->deny( 'mcp_auth_required', 'Authentication required for MCP access.', 401 );
	}

	/**
	 * Extract bearer token from request headers.
	 */
	private function extract_bearer_token( object $request ): string {
		if ( ! method_exists( $request, 'get_header' ) ) {
			return '';
		}

		$custom = (string) $request->get_header( 'X-NGW-MCP-Token' );
		if ( '' !== trim( $custom ) ) {
			return trim( $custom );
		}

		$auth = (string) $request->get_header( 'Authorization' );
		if ( preg_match( '/^\s*Bearer\s+(.+)$/i', $auth, $matches ) ) {
			return trim( $matches[1] );
		}

		return '';
	}

	/**
	 * Switch current user to the configured least-privilege MCP service account if set.
	 */
	private function apply_service_user_context(): void {
		$user_id = (int) get_option( self::OPTION_MCP_USER_ID, 0 );
		if ( $user_id > 0 && function_exists( 'wp_set_current_user' ) ) {
			wp_set_current_user( $user_id );
		}
	}

	/**
	 * Return a WP_Error denial response (or false if WP_Error is unavailable).
	 */
	private function deny( string $code, string $message, int $status ): bool|WP_Error {
		if ( class_exists( 'WP_Error' ) ) {
			return new WP_Error( $code, $message, array( 'status' => $status ) );
		}
		return false;
	}
}
