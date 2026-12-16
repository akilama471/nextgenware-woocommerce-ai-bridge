<?php
/**
 * Frontend WebMCP ES Module asset loader.
 *
 * @package Nextgenware\WooCommerceAiBridge\WebMCP
 */

declare(strict_types=1);

namespace Nextgenware\WooCommerceAiBridge\WebMCP;

use Nextgenware\WooCommerceAiBridge\Core\Activator;
use Nextgenware\WooCommerceAiBridge\REST\WebMcpController;

/**
 * Enqueues the WebMCP ES module on storefront pages when WebMCP is enabled.
 */
final class WebMcpLoader {
	public const SCRIPT_HANDLE = 'ngw-wc-ai-webmcp-bridge';

	/**
	 * Register WordPress asset hooks.
	 */
	public function register_hooks(): void {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_filter( 'script_loader_tag', array( $this, 'mark_as_module' ), 999, 3 );
	}

	/**
	 * Check whether WebMCP is enabled in plugin settings.
	 */
	public function is_enabled(): bool {
		$settings = function_exists( 'get_option' ) ? get_option( Activator::OPTION_SETTINGS, array() ) : array();
		return is_array( $settings ) && ! empty( $settings['webmcp_enabled'] );
	}

	/**
	 * Build public-safe, same-origin frontend configuration (never includes secrets).
	 *
	 * @return array<string, string>
	 */
	public function get_client_config(): array {
		$rest_base = function_exists( 'rest_url' )
			? (string) rest_url( WebMcpController::REST_NAMESPACE . '/' . WebMcpController::REST_BASE . '/tools' )
			: '/wp-json/' . WebMcpController::REST_NAMESPACE . '/' . WebMcpController::REST_BASE . '/tools';

		return array(
			'toolsUrl'       => $rest_base,
			'executeBaseUrl' => $rest_base,
			'nonce'          => function_exists( 'wp_create_nonce' ) ? (string) wp_create_nonce( 'wp_rest' ) : '',
		);
	}

	/**
	 * Enqueue the WebMCP ES module script and localized same-origin config.
	 */
	public function enqueue_assets(): void {
		if ( ! $this->is_enabled() ) {
			return;
		}

		if ( function_exists( 'is_admin' ) && is_admin() ) {
			return;
		}

		if ( ! defined( 'NGW_WC_AI_URL' ) || ! defined( 'NGW_WC_AI_VERSION' ) ) {
			return;
		}

		wp_enqueue_script(
			self::SCRIPT_HANDLE,
			NGW_WC_AI_URL . 'assets/js/webmcp-bridge.js',
			array(),
			NGW_WC_AI_VERSION,
			true
		);

		wp_add_inline_script(
			self::SCRIPT_HANDLE,
			'window.ngwWcAiWebMcp = ' . wp_json_encode( $this->get_client_config() ) . ';',
			'before'
		);
	}

	/**
	 * Add type="module" to the WebMCP script tag.
	 */
	public function mark_as_module( string $tag, string $handle, string $src ): string {
		if ( self::SCRIPT_HANDLE !== $handle ) {
			return $tag;
		}

		return sprintf(
			'<script type="module" src="%s" id="%s-js"></script>' . "\n",
			esc_url( $src ),
			esc_attr( $handle )
		);
	}
}
