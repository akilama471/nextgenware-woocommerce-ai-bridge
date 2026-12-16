<?php
/**
 * WordPress Admin Dashboard controller.
 *
 * @package Nextgenware\WooCommerceAiBridge\Admin
 */

declare(strict_types=1);

namespace Nextgenware\WooCommerceAiBridge\Admin;

use Nextgenware\WooCommerceAiBridge\Abilities\AbilityRegistrar;
use Nextgenware\WooCommerceAiBridge\Abilities\ToolCatalog;
use Nextgenware\WooCommerceAiBridge\Core\Activator;
use Nextgenware\WooCommerceAiBridge\Core\Dependencies;
use Nextgenware\WooCommerceAiBridge\Logging\AuditLogger;
use Nextgenware\WooCommerceAiBridge\MCP\McpAuthenticator;
use Nextgenware\WooCommerceAiBridge\MCP\McpServerRegistrar;
use Nextgenware\WooCommerceAiBridge\REST\WebMcpController;
use Nextgenware\WooCommerceAiBridge\Security\PermissionPolicy;
use WP\MCP\Core\McpAdapter;

/**
 * Registers the WooCommerce -> AI Bridge admin page and handles authenticated form actions.
 */
final class AdminController {
	public const PARENT_SLUG = 'nextgenware';
	public const PAGE_SLUG   = 'ngw-wc-ai-bridge';
	public const AJAX_NONCE  = 'ngw_wc_ai_admin_ajax';

	private Dependencies $dependencies;
	private AuditLogger $audit_logger;
	private McpAuthenticator $mcp_auth;
	private SettingsSanitizer $sanitizer;
	private AdminViews $views;

	public function __construct(
		Dependencies $dependencies,
		AuditLogger $audit_logger,
		McpAuthenticator $mcp_auth,
		?SettingsSanitizer $sanitizer = null,
		?AdminViews $views = null
	) {
		$this->dependencies = $dependencies;
		$this->audit_logger = $audit_logger;
		$this->mcp_auth     = $mcp_auth;
		$this->sanitizer    = $sanitizer ?? new SettingsSanitizer();
		$this->views        = $views ?? new AdminViews();
	}

	/**
	 * Register WordPress admin menu, assets, AJAX handlers, and form post hooks.
	 */
	public function register_hooks(): void {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'wp_ajax_ngw_wc_ai_load_tab', array( $this, 'handle_ajax_load_tab' ) );
		add_action( 'wp_ajax_ngw_wc_ai_save_action', array( $this, 'handle_ajax_save_action' ) );
		add_action( 'admin_post_ngw_wc_ai_save_webmcp', array( $this, 'handle_save_webmcp' ) );
		add_action( 'admin_post_ngw_wc_ai_save_mcp', array( $this, 'handle_save_mcp' ) );
		add_action( 'admin_post_ngw_wc_ai_generate_mcp_token', array( $this, 'handle_generate_mcp_token' ) );
		add_action( 'admin_post_ngw_wc_ai_revoke_mcp_token', array( $this, 'handle_revoke_mcp_token' ) );
		add_action( 'admin_post_ngw_wc_ai_save_tools', array( $this, 'handle_save_tools' ) );
		add_action( 'admin_post_ngw_wc_ai_save_permissions', array( $this, 'handle_save_permissions' ) );

		if ( defined( 'NGW_WC_AI_BASENAME' ) ) {
			add_filter( 'plugin_action_links_' . NGW_WC_AI_BASENAME, array( $this, 'add_plugin_action_links' ) );
		}

		if ( is_admin() && ! defined( 'NEXTGENWARE_PLUGINS_TAB_REGISTERED' ) ) {
			define( 'NEXTGENWARE_PLUGINS_TAB_REGISTERED', true );
			add_filter( 'views_plugins', array( $this, 'add_nextgenware_plugins_tab' ) );
			add_action( 'pre_current_active_plugins', array( $this, 'filter_nextgenware_plugins_list' ) );
		}
	}

	/**
	 * Add "Nextgenware" custom tab to the Plugins screen using views_plugins.
	 *
	 * @param array<string, string> $views Existing plugin list views.
	 * @return array<string, string>
	 */
	public function add_nextgenware_plugins_tab( array $views ): array {
		if ( isset( $views['nextgenware'] ) ) {
			return $views;
		}

		$all_plugins = function_exists( 'get_plugins' ) ? get_plugins() : array();
		$count       = 0;

		foreach ( $all_plugins as $plugin_file => $plugin_data ) {
			if ( $this->is_nextgenware_plugin( $plugin_file, $plugin_data ) ) {
				++$count;
			}
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$current = isset( $_GET['plugin_status'] ) && 'nextgenware' === sanitize_key( wp_unslash( $_GET['plugin_status'] ) );
		$class   = $current ? ' class="current" aria-current="page"' : '';
		$url     = admin_url( 'plugins.php?plugin_status=nextgenware' );

		$views['nextgenware'] = sprintf(
			'<a href="%s"%s>%s <span class="count">(%d)</span></a>',
			esc_url( $url ),
			$class,
			esc_html__( 'Nextgenware', 'nextgenware-woocommerce-ai-bridge' ),
			$count
		);

		return $views;
	}

	/**
	 * Filter the Plugins list table when the "Nextgenware" tab is active.
	 */
	public function filter_nextgenware_plugins_list(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! isset( $_GET['plugin_status'] ) || 'nextgenware' !== sanitize_key( wp_unslash( $_GET['plugin_status'] ) ) ) {
			return;
		}

		global $wp_list_table;
		if ( ! is_object( $wp_list_table ) || empty( $wp_list_table->items ) || ! is_array( $wp_list_table->items ) ) {
			return;
		}

		$wp_list_table->items = array_filter(
			$wp_list_table->items,
			fn( array $plugin_data, string $plugin_file ): bool => $this->is_nextgenware_plugin( $plugin_file, $plugin_data ),
			ARRAY_FILTER_USE_BOTH
		);
	}

	/**
	 * Check whether a plugin belongs to Nextgenware / Akila Madhushanka.
	 *
	 * @param string               $plugin_file Plugin basename.
	 * @param array<string, mixed> $plugin_data Plugin header data.
	 */
	private function is_nextgenware_plugin( string $plugin_file, array $plugin_data ): bool {
		if ( defined( 'NGW_WC_AI_BASENAME' ) && NGW_WC_AI_BASENAME === $plugin_file ) {
			return true;
		}

		$haystack = strtolower(
			(string) ( $plugin_data['Author'] ?? '' ) . ' ' .
			(string) ( $plugin_data['AuthorURI'] ?? '' ) . ' ' .
			(string) ( $plugin_data['PluginURI'] ?? '' )
		);

		return str_contains( $haystack, 'nextgenware' ) || str_contains( $haystack, 'akilama471' );
	}

	/**
	 * Add Dashboard and social links to the Plugins list row.
	 *
	 * @param array<string, string> $links Existing plugin action links.
	 * @return array<string, string>
	 */
	public function add_plugin_action_links( array $links ): array {
		$dashboard_url  = admin_url( 'admin.php?page=' . self::PAGE_SLUG );
		$dashboard_link = '<a href="' . esc_url( $dashboard_url ) . '">' . esc_html__( 'Dashboard', 'nextgenware-woocommerce-ai-bridge' ) . '</a>';

		$icon_style   = 'display:inline-flex;align-items:center;vertical-align:middle;text-decoration:none;';
		$social_links = array(
			'ngw_web'    => '<a href="' . esc_url( 'https://akilama471.github.io' ) . '" target="_blank" rel="noopener noreferrer" title="' . esc_attr__( 'Website', 'nextgenware-woocommerce-ai-bridge' ) . '" aria-label="' . esc_attr__( 'Website', 'nextgenware-woocommerce-ai-bridge' ) . '" style="' . esc_attr( $icon_style ) . '"><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="2" y1="12" x2="22" y2="12"/><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"/></svg></a>',
			'ngw_github' => '<a href="' . esc_url( 'https://github.com/akilama471' ) . '" target="_blank" rel="noopener noreferrer" title="' . esc_attr__( 'GitHub', 'nextgenware-woocommerce-ai-bridge' ) . '" aria-label="' . esc_attr__( 'GitHub', 'nextgenware-woocommerce-ai-bridge' ) . '" style="' . esc_attr( $icon_style ) . '"><svg width="15" height="15" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 .297c-6.63 0-12 5.373-12 12 0 5.303 3.438 9.8 8.205 11.385.6.113.82-.258.82-.577 0-.285-.01-1.04-.015-2.04-3.338.724-4.042-1.61-4.042-1.61C4.422 18.07 3.633 17.7 3.633 17.7c-1.087-.744.084-.729.084-.729 1.205.084 1.838 1.236 1.838 1.236 1.07 1.835 2.809 1.305 3.495.998.108-.776.417-1.305.76-1.605-2.665-.3-5.466-1.332-5.466-5.93 0-1.31.465-2.38 1.235-3.22-.135-.303-.54-1.523.105-3.176 0 0 1.005-.322 3.3 1.23.96-.267 1.98-.399 3-.405 1.02.006 2.04.138 3 .405 2.28-1.552 3.285-1.23 3.285-1.23.645 1.653.24 2.873.12 3.176.765.84 1.23 1.91 1.23 3.22 0 4.61-2.805 5.625-5.475 5.92.42.36.81 1.096.81 2.22 0 1.606-.015 2.896-.015 3.286 0 .315.21.69.825.57C20.565 22.092 24 17.592 24 12.297c0-6.627-5.373-12-12-12"/></svg></a>',
		);

		return array_merge( array( 'dashboard' => $dashboard_link ), $links, $social_links );
	}

	/**
	 * Enqueue dashboard CSS and AJAX script on the plugin admin page only.
	 */
	public function enqueue_assets( string $hook_suffix ): void {
		if ( false === strpos( $hook_suffix, self::PAGE_SLUG ) ) {
			return;
		}

		if ( ! defined( 'NGW_WC_AI_URL' ) || ! defined( 'NGW_WC_AI_VERSION' ) ) {
			return;
		}

		wp_enqueue_style(
			'ngw-wc-ai-admin-dashboard',
			NGW_WC_AI_URL . 'assets/css/admin-dashboard.css',
			array(),
			NGW_WC_AI_VERSION
		);

		wp_enqueue_script(
			'ngw-wc-ai-admin-dashboard',
			NGW_WC_AI_URL . 'assets/js/admin-dashboard.js',
			array(),
			NGW_WC_AI_VERSION,
			true
		);

		wp_add_inline_script(
			'ngw-wc-ai-admin-dashboard',
			'window.ngwWcAiAdmin = ' . wp_json_encode(
				array(
					'ajaxUrl' => admin_url( 'admin-ajax.php' ),
					'nonce'   => wp_create_nonce( self::AJAX_NONCE ),
				)
			) . ';',
			'before'
		);
	}

	/**
	 * Register "Nextgenware" top-level menu (if missing) and add the "Ai Bridge" submenu under it.
	 */
	public function add_menu(): void {
		$parent_slug  = self::PARENT_SLUG;
		$created_menu = empty( menu_page_url( $parent_slug, false ) );

		if ( $created_menu ) {
			$svg_icon = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><path d="M4.5 16V4h2.6l5.8 8.1V4h2.6v12h-2.6L7.1 7.9V16H4.5z" fill="#2271b1"/></svg>';
			$icon_url = 'data:image/svg+xml;base64,' . base64_encode( $svg_icon ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode

			add_menu_page(
				__( 'Nextgenware', 'nextgenware-woocommerce-ai-bridge' ),
				__( 'Nextgenware', 'nextgenware-woocommerce-ai-bridge' ),
				'manage_options',
				$parent_slug,
				array( $this, 'render_page' ),
				$icon_url,
				58
			);
		}

		add_submenu_page(
			$parent_slug,
			__( 'Ai Bridge', 'nextgenware-woocommerce-ai-bridge' ),
			__( 'Ai Bridge', 'nextgenware-woocommerce-ai-bridge' ),
			'manage_options',
			self::PAGE_SLUG,
			array( $this, 'render_page' )
		);

		if ( $created_menu ) {
			remove_submenu_page( $parent_slug, $parent_slug );
		}
	}

	/**
	 * Render the active admin dashboard tab.
	 */
	public function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'nextgenware-woocommerce-ai-bridge' ) );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only tab navigation.
		$active_tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( (string) $_GET['tab'] ) ) : 'dashboard';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only status flag.
		$updated    = ! empty( $_GET['updated'] );

		$this->views->render( $active_tab, $this->build_view_data( $updated ) );
	}

	/**
	 * Handle AJAX tab switching.
	 */
	public function handle_ajax_load_tab(): void {
		$this->authorize_ajax();

		$tab = isset( $_POST['tab'] ) ? sanitize_key( wp_unslash( (string) $_POST['tab'] ) ) : 'dashboard';
		$tabs = AdminViews::get_tabs();
		if ( ! isset( $tabs[ $tab ] ) ) {
			$tab = 'dashboard';
		}

		wp_send_json_success(
			array(
				'tab'  => $tab,
				'html' => $this->render_tab_html( $tab, false ),
			)
		);
	}

	/**
	 * Handle AJAX form save/update actions.
	 */
	public function handle_ajax_save_action(): void {
		$this->authorize_ajax();

		$sub_action = isset( $_POST['sub_action'] ) ? sanitize_key( wp_unslash( (string) $_POST['sub_action'] ) ) : '';

		switch ( $sub_action ) {
			case 'ngw_wc_ai_save_webmcp':
				$this->save_webmcp_from_post();
				$tab     = 'webmcp';
				$message = __( 'WebMCP settings saved.', 'nextgenware-woocommerce-ai-bridge' );
				break;

			case 'ngw_wc_ai_save_mcp':
				$this->save_mcp_from_post();
				$tab     = 'mcp';
				$message = __( 'MCP settings saved.', 'nextgenware-woocommerce-ai-bridge' );
				break;

			case 'ngw_wc_ai_generate_mcp_token':
				$token = $this->mcp_auth->generate_token();
				set_transient( 'ngw_wc_ai_new_token_' . get_current_user_id(), $token, 60 );
				$tab     = 'mcp';
				$message = __( 'New MCP bearer token generated.', 'nextgenware-woocommerce-ai-bridge' );
				break;

			case 'ngw_wc_ai_revoke_mcp_token':
				$this->mcp_auth->revoke_token();
				$tab     = 'mcp';
				$message = __( 'MCP bearer token revoked.', 'nextgenware-woocommerce-ai-bridge' );
				break;

			case 'ngw_wc_ai_save_tools':
				$this->save_tools_from_post();
				$tab     = 'tools';
				$message = __( 'Tool availability updated.', 'nextgenware-woocommerce-ai-bridge' );
				break;

			case 'ngw_wc_ai_save_permissions':
				$this->save_permissions_from_post();
				$tab     = 'permissions';
				$message = __( 'Tool permissions updated.', 'nextgenware-woocommerce-ai-bridge' );
				break;

			default:
				wp_send_json_error( array( 'message' => __( 'Unknown action.', 'nextgenware-woocommerce-ai-bridge' ) ), 400 );
				return;
		}

		wp_send_json_success(
			array(
				'tab'     => $tab,
				'message' => $message,
				'html'    => $this->render_tab_html( $tab, false ),
			)
		);
	}

	/**
	 * Handle WebMCP settings submission (non-AJAX fallback).
	 */
	public function handle_save_webmcp(): void {
		$this->authorize_post( 'ngw_wc_ai_save_webmcp' );
		$this->save_webmcp_from_post();
		$this->redirect_to_tab( 'webmcp', true );
	}

	/**
	 * Handle MCP settings submission (non-AJAX fallback).
	 */
	public function handle_save_mcp(): void {
		$this->authorize_post( 'ngw_wc_ai_save_mcp' );
		$this->save_mcp_from_post();
		$this->redirect_to_tab( 'mcp', true );
	}

	/**
	 * Handle generating a new MCP bearer token (non-AJAX fallback).
	 */
	public function handle_generate_mcp_token(): void {
		$this->authorize_post( 'ngw_wc_ai_generate_mcp_token' );

		$token = $this->mcp_auth->generate_token();
		set_transient( 'ngw_wc_ai_new_token_' . get_current_user_id(), $token, 60 );

		$this->redirect_to_tab( 'mcp', true );
	}

	/**
	 * Handle revoking the active MCP bearer token (non-AJAX fallback).
	 */
	public function handle_revoke_mcp_token(): void {
		$this->authorize_post( 'ngw_wc_ai_revoke_mcp_token' );

		$this->mcp_auth->revoke_token();
		$this->redirect_to_tab( 'mcp', true );
	}

	/**
	 * Handle saving enabled/disabled tool toggles (non-AJAX fallback).
	 */
	public function handle_save_tools(): void {
		$this->authorize_post( 'ngw_wc_ai_save_tools' );
		$this->save_tools_from_post();
		$this->redirect_to_tab( 'tools', true );
	}

	/**
	 * Handle saving per-tool permission overrides (non-AJAX fallback).
	 */
	public function handle_save_permissions(): void {
		$this->authorize_post( 'ngw_wc_ai_save_permissions' );
		$this->save_permissions_from_post();
		$this->redirect_to_tab( 'permissions', true );
	}

	private function save_webmcp_from_post(): void {
		$existing = (array) get_option( Activator::OPTION_SETTINGS, Activator::get_default_settings() );
		$input    = array(
			'webmcp_enabled'        => ! empty( $_POST['webmcp_enabled'] ),
			'require_order_confirm' => ! empty( $_POST['require_order_confirm'] ),
			'audit_logging_enabled' => ! empty( $_POST['audit_logging_enabled'] ),
			'rate_limit_per_minute' => isset( $_POST['rate_limit_per_minute'] ) ? absint( wp_unslash( $_POST['rate_limit_per_minute'] ) ) : 60,
		);

		update_option( Activator::OPTION_SETTINGS, $this->sanitizer->sanitize_settings( $input, $existing ), false );
	}

	private function save_mcp_from_post(): void {
		$existing = (array) get_option( Activator::OPTION_SETTINGS, Activator::get_default_settings() );
		$input    = array(
			'mcp_enabled'              => ! empty( $_POST['mcp_enabled'] ),
			'mcp_allow_public_catalog' => ! empty( $_POST['mcp_allow_public_catalog'] ),
		);

		update_option( Activator::OPTION_SETTINGS, $this->sanitizer->sanitize_settings( $input, $existing ), false );

		$mcp_user_id = isset( $_POST['mcp_user_id'] ) ? absint( wp_unslash( $_POST['mcp_user_id'] ) ) : 0;
		update_option( McpAuthenticator::OPTION_MCP_USER_ID, $mcp_user_id, false );
	}

	private function save_tools_from_post(): void {
		$raw_enabled = isset( $_POST['enabled_tools'] ) && is_array( $_POST['enabled_tools'] )
			? array_map( 'sanitize_key', wp_unslash( $_POST['enabled_tools'] ) )
			: array();

		$disabled = $this->sanitizer->compute_disabled_tools( $raw_enabled );
		update_option( AbilityRegistrar::OPTION_DISABLED_TOOLS, $disabled, false );
	}

	private function save_permissions_from_post(): void {
		$raw_permissions = isset( $_POST['permissions'] ) && is_array( $_POST['permissions'] )
			? wp_unslash( $_POST['permissions'] )
			: array();

		$sanitized = $this->sanitizer->sanitize_tool_permissions( $raw_permissions );
		update_option( PermissionPolicy::OPTION_TOOL_PERMISSIONS, $sanitized, false );
	}

	/**
	 * Build view data array for rendering tabs.
	 *
	 * @return array<string, mixed>
	 */
	private function build_view_data( bool $updated = false ): array {
		$settings       = (array) get_option( Activator::OPTION_SETTINGS, Activator::get_default_settings() );
		$disabled_tools = (array) get_option( AbilityRegistrar::OPTION_DISABLED_TOOLS, array() );
		$permissions    = (array) get_option( PermissionPolicy::OPTION_TOOL_PERMISSIONS, array() );
		$total_tools    = count( ToolCatalog::all() );
		$user_id        = get_current_user_id();
		$token_key      = 'ngw_wc_ai_new_token_' . $user_id;
		$new_token      = get_transient( $token_key );

		if ( false !== $new_token ) {
			delete_transient( $token_key );
		}

		return array(
			'settings'              => $settings,
			'disabled_tools'        => $disabled_tools,
			'tool_permissions'      => $permissions,
			'total_tools_count'     => $total_tools,
			'enabled_tools_count'   => max( 0, $total_tools - count( $disabled_tools ) ),
			'recent_logs'           => $this->audit_logger->query_logs( 50 ),
			'system_status'         => $this->dependencies->get_status(),
			'mcp_adapter_available' => class_exists( McpAdapter::class ),
			'has_mcp_token'         => '' !== (string) get_option( McpAuthenticator::OPTION_TOKEN_HASH, '' ),
			'mcp_user_id'           => (int) get_option( McpAuthenticator::OPTION_MCP_USER_ID, 0 ),
			'generated_token'       => is_string( $new_token ) ? $new_token : '',
			'updated'               => $updated,
			'webmcp_rest_url'       => function_exists( 'rest_url' )
				? rest_url( WebMcpController::REST_NAMESPACE . '/' . WebMcpController::REST_BASE . '/tools' )
				: '',
			'mcp_endpoint'          => function_exists( 'rest_url' )
				? rest_url( McpServerRegistrar::SERVER_ROUTE_NAMESPACE . '/' . McpServerRegistrar::SERVER_ROUTE )
				: '',
		);
	}

	/**
	 * Capture HTML for a single tab.
	 */
	private function render_tab_html( string $tab, bool $updated ): string {
		ob_start();
		$this->views->render_tab_content( $tab, $this->build_view_data( $updated ) );
		return (string) ob_get_clean();
	}

	/**
	 * Enforce manage_options capability and AJAX nonce check.
	 */
	private function authorize_ajax(): void {
		check_ajax_referer( self::AJAX_NONCE, 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Unauthorized.', 'nextgenware-woocommerce-ai-bridge' ) ), 403 );
		}
	}

	/**
	 * Enforce manage_options capability and nonce check on admin-post actions.
	 */
	private function authorize_post( string $nonce_action ): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'nextgenware-woocommerce-ai-bridge' ), '', array( 'response' => 403 ) );
		}

		check_admin_referer( $nonce_action );
	}

	/**
	 * Redirect back to a specific admin tab.
	 */
	private function redirect_to_tab( string $tab, bool $updated = false ): void {
		$args = array(
			'page' => self::PAGE_SLUG,
			'tab'  => $tab,
		);
		if ( $updated ) {
			$args['updated'] = '1';
		}

		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
		exit;
	}
}
