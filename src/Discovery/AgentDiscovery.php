<?php
/**
 * Agent Discovery: RFC 8288 Link headers, /.well-known/mcp/server-card.json, /.well-known/api-catalog, and robots.txt directives.
 *
 * @package Nextgenware\WooCommerceAiBridge\Discovery
 */

declare(strict_types=1);

namespace Nextgenware\WooCommerceAiBridge\Discovery;

use Nextgenware\WooCommerceAiBridge\Abilities\AbilityRegistrar;
use Nextgenware\WooCommerceAiBridge\Abilities\ToolCatalog;
use Nextgenware\WooCommerceAiBridge\Core\Activator;
use Nextgenware\WooCommerceAiBridge\MCP\McpServerRegistrar;
use Nextgenware\WooCommerceAiBridge\REST\WebMcpController;

/**
 * Exposes machine-readable MCP & WebMCP discovery metadata for external AI agents and crawlers.
 */
final class AgentDiscovery {
	private AbilityRegistrar $ability_registrar;

	public function __construct( AbilityRegistrar $ability_registrar ) {
		$this->ability_registrar = $ability_registrar;
	}

	/**
	 * Register WordPress discovery hooks.
	 */
	public function register_hooks(): void {
		add_action( 'template_redirect', array( $this, 'serve_well_known' ), 0 );
		add_action( 'wp_head', array( $this, 'print_discovery_tags' ), 1 );
		add_filter( 'wp_headers', array( $this, 'add_link_headers' ) );
		add_filter( 'robots_txt', array( $this, 'add_robots_directives' ), 10, 2 );
	}

	/**
	 * Check whether either WebMCP or MCP Server is enabled.
	 */
	public function is_any_bridge_enabled(): bool {
		$settings = $this->get_settings();
		return ! empty( $settings['webmcp_enabled'] ) || ! empty( $settings['mcp_enabled'] );
	}

	/**
	 * Print <link> discovery tags in <head> for HTML crawlers and browser agents.
	 */
	public function print_discovery_tags(): void {
		if ( ! $this->is_any_bridge_enabled() ) {
			return;
		}

		if ( function_exists( 'is_admin' ) && is_admin() ) {
			return;
		}

		$settings = $this->get_settings();
		$urls     = $this->get_discovery_urls();

		echo "\n<!-- Nextgenware WooCommerce AI Bridge: Agent Discovery -->\n";
		echo '<link rel="api-catalog" href="' . esc_url( $urls['api_catalog'] ) . '" type="application/linkset+json" />' . "\n";
		echo '<link rel="service-desc" href="' . esc_url( $urls['webmcp_manifest'] ) . '" type="application/json" />' . "\n";

		if ( ! empty( $settings['webmcp_enabled'] ) ) {
			echo '<link rel="webmcp-manifest" href="' . esc_url( $urls['webmcp_manifest'] ) . '" />' . "\n";
		}

		if ( ! empty( $settings['mcp_enabled'] ) ) {
			echo '<link rel="mcp-server-card" href="' . esc_url( $urls['mcp_server_card'] ) . '" type="application/json" />' . "\n";
		}

		echo '<link rel="mcp-manifest" href="' . esc_url( $urls['mcp_json'] ) . '" type="application/json" />' . "\n";

		echo "<!-- /Nextgenware WooCommerce AI Bridge -->\n\n";
	}

	/**
	 * Add RFC 8288 Link HTTP response headers for API & MCP discovery.
	 *
	 * @param array<string, string> $headers Existing HTTP response headers.
	 * @return array<string, string>
	 */
	public function add_link_headers( array $headers ): array {
		if ( ! $this->is_any_bridge_enabled() ) {
			return $headers;
		}

		$settings = $this->get_settings();
		$urls     = $this->get_discovery_urls();

		$links = array(
			'<' . $this->escape_url_raw( $urls['api_catalog'] ) . '>; rel="api-catalog"; type="application/linkset+json"',
			'<' . $this->escape_url_raw( $urls['webmcp_manifest'] ) . '>; rel="service-desc"; type="application/json"',
		);

		if ( ! empty( $settings['webmcp_enabled'] ) ) {
			$links[] = '<' . $this->escape_url_raw( $urls['webmcp_manifest'] ) . '>; rel="webmcp-manifest"';
		}

		if ( ! empty( $settings['mcp_enabled'] ) ) {
			$links[] = '<' . $this->escape_url_raw( $urls['mcp_server_card'] ) . '>; rel="mcp-server-card"';
		}

		$links[] = '<' . $this->escape_url_raw( $urls['mcp_json'] ) . '>; rel="mcp-manifest"';

		$link_header = implode( ', ', $links );

		if ( isset( $headers['Link'] ) && '' !== $headers['Link'] ) {
			$headers['Link'] .= ', ' . $link_header;
		} else {
			$headers['Link'] = $link_header;
		}

		return $headers;
	}

	/**
	 * Append AI agent allow rules and Content-Signal directives to virtual robots.txt.
	 *
	 * @param string $output Existing robots.txt content.
	 * @param bool   $public Whether the site is marked search-engine visible.
	 */
	public function add_robots_directives( string $output, mixed $public ): string {
		if ( ! $public || ! $this->is_any_bridge_enabled() ) {
			return $output;
		}

		$urls = $this->get_discovery_urls();

		$lines = array(
			'',
			'# Nextgenware WooCommerce AI Bridge',
			'Allow: /.well-known/',
			'Allow: /wp-json/' . WebMcpController::REST_NAMESPACE . '/',
			'Content-Signal: search=yes, ai-input=yes, ai-train=no',
			'# MCP Server Card: ' . $this->escape_url_raw( $urls['mcp_server_card'] ),
			'# WebMCP Manifest: ' . $this->escape_url_raw( $urls['webmcp_manifest'] ),
		);

		return rtrim( $output ) . "\n" . implode( "\n", $lines ) . "\n";
	}

	/**
	 * Serve /.well-known/mcp/server-card.json and /.well-known/api-catalog endpoints.
	 */
	public function serve_well_known(): void {
		if ( ! $this->is_any_bridge_enabled() ) {
			return;
		}

		$request_uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['REQUEST_URI'] ) ) : '';
		$path        = (string) wp_parse_url( $request_uri, PHP_URL_PATH );
		$path        = '/' . ltrim( $path, '/' );

		// Support subdirectory WordPress installs by matching the /.well-known/ suffix.
		if ( preg_match( '#/\.well-known/mcp\.json$#', $path ) ) {
			$this->send_json_response( $this->build_mcp_manifest(), 'application/json; charset=utf-8' );
		}

		if ( preg_match( '#/\.well-known/mcp/server-card\.json$#', $path ) ) {
			$this->send_json_response( $this->build_mcp_server_card(), 'application/json; charset=utf-8' );
		}

		if ( preg_match( '#/\.well-known/api-catalog$#', $path ) ) {
			$this->send_json_response( $this->build_api_catalog(), 'application/linkset+json; charset=utf-8' );
		}
	}

	/**
	 * Build formal /.well-known/mcp.json capabilities manifest with tool schemas and execution endpoints.
	 *
	 * @return array<string, mixed>
	 */
	public function build_mcp_manifest(): array {
		$settings       = $this->get_settings();
		$urls           = $this->get_discovery_urls();
		$version        = defined( 'NGW_WC_AI_VERSION' ) ? (string) NGW_WC_AI_VERSION : '1.0.2';
		$site_name      = function_exists( 'get_bloginfo' ) ? (string) get_bloginfo( 'name' ) : 'WooCommerce Store';
		$disabled_tools = function_exists( 'get_option' )
			? (array) get_option( AbilityRegistrar::OPTION_DISABLED_TOOLS, array() )
			: array();

		$tools = array();
		foreach ( ToolCatalog::all() as $tool_name => $definition ) {
			if ( in_array( $tool_name, $disabled_tools, true ) ) {
				continue;
			}

			$execute_path = WebMcpController::REST_NAMESPACE . '/' . WebMcpController::REST_BASE . '/tools/' . $tool_name . '/execute';
			$execute_url  = function_exists( 'rest_url' )
				? (string) rest_url( $execute_path )
				: '/wp-json/' . $execute_path;

			$tools[] = array(
				'name'        => $tool_name,
				'description' => (string) $definition['description'],
				'inputSchema' => $definition['input_schema'],
				'annotations' => $definition['annotations'],
				'endpoint'    => $execute_url,
				'method'      => 'POST',
			);
		}

		return array(
			'schema_version' => '1.0',
			'name'           => McpServerRegistrar::SERVER_ID,
			'title'          => $site_name . ' — WooCommerce AI Bridge',
			'version'        => $version,
			'capabilities'   => array(
				'mcp'    => array(
					'enabled'         => ! empty( $settings['mcp_enabled'] ),
					'protocolVersion' => '2025-06-18',
					'transport'       => 'streamable-http',
					'endpoint'        => $urls['mcp_endpoint'],
					'serverCard'      => $urls['mcp_server_card'],
					'authentication'  => array(
						'required' => empty( $settings['mcp_allow_public_catalog'] ),
						'schemes'  => array( 'bearer' ),
					),
				),
				'webmcp' => array(
					'enabled'      => ! empty( $settings['webmcp_enabled'] ),
					'manifest'     => $urls['webmcp_manifest'],
					'toolsCount'   => count( $tools ),
				),
			),
			'tools'          => $tools,
		);
	}

	/**
	 * Build SEP-1649 MCP Server Card payload.
	 *
	 * @return array<string, mixed>
	 */
	public function build_mcp_server_card(): array {
		$settings       = $this->get_settings();
		$urls           = $this->get_discovery_urls();
		$version        = defined( 'NGW_WC_AI_VERSION' ) ? (string) NGW_WC_AI_VERSION : '1.0.1';
		$site_name      = function_exists( 'get_bloginfo' ) ? (string) get_bloginfo( 'name' ) : 'WooCommerce Store';
		$disabled_tools = function_exists( 'get_option' )
			? (array) get_option( AbilityRegistrar::OPTION_DISABLED_TOOLS, array() )
			: array();

		$tools = array();
		foreach ( ToolCatalog::all() as $tool_name => $definition ) {
			if ( in_array( $tool_name, $disabled_tools, true ) ) {
				continue;
			}
			$tools[] = array(
				'name'        => $tool_name,
				'description' => (string) $definition['description'],
				'inputSchema' => $definition['input_schema'],
				'annotations' => $definition['annotations'],
			);
		}

		return array(
			'$schema'         => 'https://static.modelcontextprotocol.io/schemas/mcp-server-card/v1.json',
			'serverInfo'      => array(
				'name'    => McpServerRegistrar::SERVER_ID,
				'title'   => $site_name . ' — WooCommerce AI Bridge',
				'version' => $version,
			),
			'protocolVersion' => '2025-06-18',
			'transport'       => array(
				'type'     => 'streamable-http',
				'endpoint' => $urls['mcp_endpoint'],
			),
			'authentication'  => array(
				'required' => empty( $settings['mcp_allow_public_catalog'] ),
				'schemes'  => array( 'bearer' ),
			),
			'capabilities'    => array(
				'tools' => array(
					'listChanged' => false,
				),
			),
			'tools'           => $tools,
		);
	}

	/**
	 * Build RFC 9727 API Catalog linkset+json payload.
	 *
	 * @return array<string, mixed>
	 */
	public function build_api_catalog(): array {
		$urls = $this->get_discovery_urls();
		$home = function_exists( 'home_url' ) ? (string) home_url( '/' ) : '/';

		return array(
			'linkset' => array(
				array(
					'anchor'          => $home,
					'service-desc'    => array(
						array(
							'href' => $urls['webmcp_manifest'],
							'type' => 'application/json',
						),
					),
					'webmcp-manifest' => array(
						array(
							'href' => $urls['webmcp_manifest'],
							'type' => 'application/json',
						),
					),
					'mcp-server-card' => array(
						array(
							'href' => $urls['mcp_server_card'],
							'type' => 'application/json',
						),
					),
				),
			),
		);
	}

	/**
	 * @return array<string, string>
	 */
	private function get_discovery_urls(): array {
		$webmcp_manifest = function_exists( 'rest_url' )
			? (string) rest_url( WebMcpController::REST_NAMESPACE . '/' . WebMcpController::REST_BASE . '/tools' )
			: '/wp-json/' . WebMcpController::REST_NAMESPACE . '/' . WebMcpController::REST_BASE . '/tools';

		$mcp_endpoint = function_exists( 'rest_url' )
			? (string) rest_url( McpServerRegistrar::SERVER_ROUTE_NAMESPACE . '/' . McpServerRegistrar::SERVER_ROUTE )
			: '/wp-json/' . McpServerRegistrar::SERVER_ROUTE_NAMESPACE . '/' . McpServerRegistrar::SERVER_ROUTE;

		$api_catalog     = function_exists( 'home_url' ) ? (string) home_url( '/.well-known/api-catalog' ) : '/.well-known/api-catalog';
		$mcp_server_card = function_exists( 'home_url' ) ? (string) home_url( '/.well-known/mcp/server-card.json' ) : '/.well-known/mcp/server-card.json';
		$mcp_json        = function_exists( 'home_url' ) ? (string) home_url( '/.well-known/mcp.json' ) : '/.well-known/mcp.json';

		return array(
			'webmcp_manifest' => $webmcp_manifest,
			'mcp_endpoint'    => $mcp_endpoint,
			'api_catalog'     => $api_catalog,
			'mcp_server_card' => $mcp_server_card,
			'mcp_json'        => $mcp_json,
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	private function get_settings(): array {
		$settings = function_exists( 'get_option' ) ? get_option( Activator::OPTION_SETTINGS, array() ) : array();
		return is_array( $settings ) ? $settings : array();
	}

	private function escape_url_raw( string $url ): string {
		if ( function_exists( 'esc_url_raw' ) ) {
			return (string) esc_url_raw( $url );
		}
		return function_exists( 'esc_url' ) ? (string) esc_url( $url ) : $url;
	}

	/**
	 * Output JSON with CORS & cache headers and terminate.
	 *
	 * @param array<string, mixed> $payload Response data.
	 */
	private function send_json_response( array $payload, string $content_type ): void {
		if ( function_exists( 'status_header' ) ) {
			status_header( 200 );
		}
		if ( ! headers_sent() ) {
			header( 'Content-Type: ' . $content_type );
			header( 'Access-Control-Allow-Origin: *' );
			header( 'Cache-Control: public, max-age=300' );
		}
		echo function_exists( 'wp_json_encode' ) ? (string) wp_json_encode( $payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) : (string) json_encode( $payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
		exit;
	}
}
