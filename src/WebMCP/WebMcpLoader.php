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
		add_action( 'wp_head', array( $this, 'print_discovery_links' ), 1 );
		add_filter( 'script_loader_tag', array( $this, 'mark_as_module' ), 999, 3 );
		add_filter( 'litespeed_optimize_js_excludes', array( $this, 'exclude_from_js_optimizer' ) );
		add_filter( 'rocket_exclude_js', array( $this, 'exclude_from_js_optimizer' ) );
		add_filter( 'rocket_exclude_defer_js', array( $this, 'exclude_from_js_optimizer' ) );
		add_filter( 'sgo_js_combine_exclude', array( $this, 'exclude_from_js_optimizer' ) );
		add_filter( 'sgo_javascript_combine_exclude', array( $this, 'exclude_from_js_optimizer' ) );
		add_filter( 'autoptimize_filter_js_exclude', array( $this, 'exclude_from_autoptimize' ) );
	}

	/**
	 * Print WebMCP discovery link tag in document head when enabled.
	 */
	public function print_discovery_links(): void {
		if ( ! $this->is_enabled() ) {
			return;
		}

		if ( function_exists( 'is_admin' ) && is_admin() ) {
			return;
		}

		$config = $this->get_client_config();
		echo '<link rel="webmcp-manifest" href="' . esc_url( $config['toolsUrl'] ) . '" />' . "\n";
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

		$script_path = defined( 'NGW_WC_AI_PATH' ) ? NGW_WC_AI_PATH . 'assets/js/webmcp-bridge.js' : '';
		$version     = ( '' !== $script_path && file_exists( $script_path ) )
			? NGW_WC_AI_VERSION . '.' . (string) filemtime( $script_path )
			: NGW_WC_AI_VERSION;

		wp_enqueue_script(
			self::SCRIPT_HANDLE,
			NGW_WC_AI_URL . 'assets/js/webmcp-bridge.js',
			array(),
			$version,
			true
		);

		wp_localize_script(
			self::SCRIPT_HANDLE,
			'ngwWcAiWebMcp',
			$this->get_client_config()
		);
	}

	/**
	 * Add type="module" and cache/optimizer exclusion attributes to the WebMCP script tag.
	 */
	public function mark_as_module( string $tag, string $handle, string $src ): string {
		if ( self::SCRIPT_HANDLE !== $handle ) {
			return $tag;
		}

		$config = $this->get_client_config();

		return sprintf(
			'<script type="module" data-no-optimize="1" data-no-defer="1" data-cfasync="false" data-tools-url="%s" data-execute-base-url="%s" data-nonce="%s" src="%s" id="%s-js"></script>' . "\n",
			esc_url( $config['toolsUrl'] ),
			esc_url( $config['executeBaseUrl'] ),
			esc_attr( $config['nonce'] ),
			esc_url( $src ),
			esc_attr( $handle )
		);
	}

	/**
	 * Exclude webmcp-bridge.js from array-based JS minification/deferral plugins.
	 *
	 * @param array<int, string>|mixed $excluded Existing excluded script patterns.
	 * @return array<int, string>
	 */
	public function exclude_from_js_optimizer( mixed $excluded ): array {
		$list   = is_array( $excluded ) ? $excluded : array();
		$list[] = 'webmcp-bridge.js';
		$list[] = self::SCRIPT_HANDLE;
		return array_values( array_unique( $list ) );
	}

	/**
	 * Exclude webmcp-bridge.js from Autoptimize comma-separated JS exclusions.
	 */
	public function exclude_from_autoptimize( mixed $excluded ): string {
		$str = is_string( $excluded ) ? trim( $excluded ) : '';
		if ( false !== strpos( $str, 'webmcp-bridge.js' ) ) {
			return $str;
		}
		return '' === $str ? 'webmcp-bridge.js' : $str . ', webmcp-bridge.js';
	}
}
