<?php
/**
 * Admin Dashboard HTML views for all 7 sections.
 *
 * @package Nextgenware\WooCommerceAiBridge\Admin
 */

declare(strict_types=1);

namespace Nextgenware\WooCommerceAiBridge\Admin;

use Nextgenware\WooCommerceAiBridge\Abilities\ToolCatalog;
use Nextgenware\WooCommerceAiBridge\Security\PermissionPolicy;

/**
 * Renders the 7-tab Admin Dashboard with modern card UI and AJAX partial support.
 */
final class AdminViews {
	/**
	 * Return ordered tab definitions.
	 *
	 * @return array<string, string>
	 */
	public static function get_tabs(): array {
		return array(
			'dashboard'   => __( 'Dashboard', 'nextgenware-woocommerce-ai-bridge' ),
			'webmcp'      => __( 'WebMCP Settings', 'nextgenware-woocommerce-ai-bridge' ),
			'mcp'         => __( 'MCP Settings', 'nextgenware-woocommerce-ai-bridge' ),
			'tools'       => __( 'Tool Management', 'nextgenware-woocommerce-ai-bridge' ),
			'permissions' => __( 'Permissions', 'nextgenware-woocommerce-ai-bridge' ),
			'logs'        => __( 'Activity Logs', 'nextgenware-woocommerce-ai-bridge' ),
			'status'      => __( 'System Status', 'nextgenware-woocommerce-ai-bridge' ),
			'about'       => __( 'About', 'nextgenware-woocommerce-ai-bridge' ),
		);
	}

	/**
	 * Render the full admin page shell and active tab.
	 *
	 * @param string               $active_tab Active tab slug.
	 * @param array<string, mixed> $view_data  Prepared view data.
	 */
	public function render( string $active_tab, array $view_data ): void {
		$tabs = self::get_tabs();
		if ( ! isset( $tabs[ $active_tab ] ) ) {
			$active_tab = 'dashboard';
		}

		$base_url = admin_url( 'admin.php?page=' . AdminController::PAGE_SLUG );
		$version  = defined( 'NGW_WC_AI_VERSION' ) ? (string) NGW_WC_AI_VERSION : '1.0.0';
		?>
		<div id="ngw-ai-dashboard-root" class="wrap ngw-ai-wrap">
			<div id="ngw-ai-toast-stack" class="ngw-ai-toast-stack" aria-live="polite"></div>

			<div class="ngw-ai-header">
				<div>
					<h1><?php esc_html_e( 'Nextgenware WooCommerce AI Bridge', 'nextgenware-woocommerce-ai-bridge' ); ?></h1>
					<p class="ngw-ai-subtitle"><?php esc_html_e( 'Manage WebMCP, WordPress MCP Adapter, 25 AI tools, permissions, and audit logs.', 'nextgenware-woocommerce-ai-bridge' ); ?></p>
				</div>
				<div style="display:flex; align-items:center; gap:12px;">
					<span id="ngw-ai-global-processing" class="ngw-ai-processing">
						<span class="ngw-ai-spinner" aria-hidden="true"></span>
						<span><?php esc_html_e( 'Processing...', 'nextgenware-woocommerce-ai-bridge' ); ?></span>
					</span>
					<span class="ngw-ai-version-pill"><?php echo esc_html( 'v' . $version ); ?></span>
				</div>
			</div>

			<nav class="ngw-ai-tabs" role="tablist">
				<?php foreach ( $tabs as $slug => $label ) : ?>
					<?php
					$url     = add_query_arg( 'tab', $slug, $base_url );
					$classes = 'ngw-ai-tab' . ( $slug === $active_tab ? ' is-active' : '' );
					?>
					<a href="<?php echo esc_url( $url ); ?>"
					   class="<?php echo esc_attr( $classes ); ?>"
					   data-tab="<?php echo esc_attr( $slug ); ?>"
					   role="tab">
						<?php echo esc_html( $label ); ?>
					</a>
				<?php endforeach; ?>
			</nav>

			<div id="ngw-ai-panel-container" class="ngw-ai-panel-container">
				<?php $this->render_tab_content( $active_tab, $view_data ); ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Render only the active tab content (used for both initial load and AJAX responses).
	 *
	 * @param string               $active_tab Active tab slug.
	 * @param array<string, mixed> $view_data  Prepared view data.
	 */
	public function render_tab_content( string $active_tab, array $view_data ): void {
		$this->render_notices( $view_data );

		match ( $active_tab ) {
			'webmcp'      => $this->render_webmcp( $view_data ),
			'mcp'         => $this->render_mcp( $view_data ),
			'tools'       => $this->render_tools( $view_data ),
			'permissions' => $this->render_permissions( $view_data ),
			'logs'        => $this->render_logs( $view_data ),
			'status'      => $this->render_status( $view_data ),
			'about'       => $this->render_about(),
			default       => $this->render_dashboard( $view_data ),
		};
	}

	/**
	 * @param array<string, mixed> $view_data
	 */
	private function render_notices( array $view_data ): void {
		if ( ! empty( $view_data['updated'] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Settings saved.', 'nextgenware-woocommerce-ai-bridge' ) . '</p></div>';
		}

		if ( ! empty( $view_data['generated_token'] ) ) {
			echo '<div class="notice notice-warning"><p><strong>'
				. esc_html__( 'New MCP Bearer Token (copy now, it will not be shown again):', 'nextgenware-woocommerce-ai-bridge' )
				. '</strong> <code>' . esc_html( (string) $view_data['generated_token'] ) . '</code></p></div>';
		}
	}

	/**
	 * @param array<string, mixed> $view_data
	 */
	private function render_dashboard( array $view_data ): void {
		$settings      = (array) ( $view_data['settings'] ?? array() );
		$enabled_count = (int) ( $view_data['enabled_tools_count'] ?? 0 );
		$total_count   = (int) ( $view_data['total_tools_count'] ?? 25 );
		$logs_count    = count( (array) ( $view_data['recent_logs'] ?? array() ) );
		$webmcp_on     = ! empty( $settings['webmcp_enabled'] );
		$mcp_on        = ! empty( $settings['mcp_enabled'] );
		?>
		<div class="ngw-ai-grid">
			<div class="ngw-ai-card">
				<div class="ngw-ai-card-label"><?php esc_html_e( 'WebMCP Browser Bridge', 'nextgenware-woocommerce-ai-bridge' ); ?></div>
				<div class="ngw-ai-card-value">
					<span class="ngw-ai-badge <?php echo esc_attr( $webmcp_on ? 'ngw-ai-badge--ok' : 'ngw-ai-badge--off' ); ?>">
						<?php echo $webmcp_on ? esc_html__( 'Enabled', 'nextgenware-woocommerce-ai-bridge' ) : esc_html__( 'Disabled', 'nextgenware-woocommerce-ai-bridge' ); ?>
					</span>
				</div>
			</div>
			<div class="ngw-ai-card">
				<div class="ngw-ai-card-label"><?php esc_html_e( 'MCP Server', 'nextgenware-woocommerce-ai-bridge' ); ?></div>
				<div class="ngw-ai-card-value">
					<span class="ngw-ai-badge <?php echo esc_attr( $mcp_on ? 'ngw-ai-badge--ok' : 'ngw-ai-badge--off' ); ?>">
						<?php echo $mcp_on ? esc_html__( 'Enabled', 'nextgenware-woocommerce-ai-bridge' ) : esc_html__( 'Disabled', 'nextgenware-woocommerce-ai-bridge' ); ?>
					</span>
				</div>
			</div>
			<div class="ngw-ai-card">
				<div class="ngw-ai-card-label"><?php esc_html_e( 'Active AI Tools', 'nextgenware-woocommerce-ai-bridge' ); ?></div>
				<div class="ngw-ai-card-value"><?php echo esc_html( $enabled_count . ' / ' . $total_count ); ?></div>
			</div>
			<div class="ngw-ai-card">
				<div class="ngw-ai-card-label"><?php esc_html_e( 'Rate Limit', 'nextgenware-woocommerce-ai-bridge' ); ?></div>
				<div class="ngw-ai-card-value"><?php echo esc_html( (int) ( $settings['rate_limit_per_minute'] ?? 60 ) . ' req/min' ); ?></div>
			</div>
			<div class="ngw-ai-card">
				<div class="ngw-ai-card-label"><?php esc_html_e( 'Payment Processing', 'nextgenware-woocommerce-ai-bridge' ); ?></div>
				<div class="ngw-ai-card-value">
					<span class="ngw-ai-badge ngw-ai-badge--warn"><?php esc_html_e( 'Order Creation Only', 'nextgenware-woocommerce-ai-bridge' ); ?></span>
				</div>
			</div>
			<div class="ngw-ai-card">
				<div class="ngw-ai-card-label"><?php esc_html_e( 'Recent Audit Events', 'nextgenware-woocommerce-ai-bridge' ); ?></div>
				<div class="ngw-ai-card-value"><?php echo esc_html( (string) $logs_count ); ?></div>
			</div>
		</div>
		<?php
	}

	/**
	 * @param array<string, mixed> $view_data
	 */
	private function render_webmcp( array $view_data ): void {
		$settings = (array) ( $view_data['settings'] ?? array() );
		?>
		<div class="ngw-ai-card">
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ngw-ai-ajax-form">
				<input type="hidden" name="action" value="ngw_wc_ai_save_webmcp" />
				<?php wp_nonce_field( 'ngw_wc_ai_save_webmcp' ); ?>
				<table class="form-table">
					<tr>
						<th scope="row"><?php esc_html_e( 'Enable WebMCP', 'nextgenware-woocommerce-ai-bridge' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="webmcp_enabled" value="1" <?php checked( ! empty( $settings['webmcp_enabled'] ) ); ?> />
								<?php esc_html_e( 'Register WebMCP tools on storefront pages when supported by the browser.', 'nextgenware-woocommerce-ai-bridge' ); ?>
							</label>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Require Explicit Order Confirmation', 'nextgenware-woocommerce-ai-bridge' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="require_order_confirm" value="1" <?php checked( ! empty( $settings['require_order_confirm'] ) ); ?> />
								<?php esc_html_e( 'Require confirm_order=true before creating orders.', 'nextgenware-woocommerce-ai-bridge' ); ?>
							</label>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Enable Audit Logging', 'nextgenware-woocommerce-ai-bridge' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="audit_logging_enabled" value="1" <?php checked( ! empty( $settings['audit_logging_enabled'] ) ); ?> />
								<?php esc_html_e( 'Record redacted AI tool execution events.', 'nextgenware-woocommerce-ai-bridge' ); ?>
							</label>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="ngw_rate_limit"><?php esc_html_e( 'Rate Limit (requests/minute)', 'nextgenware-woocommerce-ai-bridge' ); ?></label></th>
						<td>
							<input id="ngw_rate_limit" type="number" min="0" max="1000" name="rate_limit_per_minute" value="<?php echo esc_attr( (string) ( $settings['rate_limit_per_minute'] ?? 60 ) ); ?>" />
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'WebMCP REST Endpoint', 'nextgenware-woocommerce-ai-bridge' ); ?></th>
						<td><code><?php echo esc_html( (string) ( $view_data['webmcp_rest_url'] ?? '' ) ); ?></code></td>
					</tr>
				</table>
				<?php submit_button( __( 'Save WebMCP Settings', 'nextgenware-woocommerce-ai-bridge' ) ); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * @param array<string, mixed> $view_data
	 */
	private function render_mcp( array $view_data ): void {
		$settings    = (array) ( $view_data['settings'] ?? array() );
		$has_token   = ! empty( $view_data['has_mcp_token'] );
		$mcp_user_id = (int) ( $view_data['mcp_user_id'] ?? 0 );
		?>
		<div class="ngw-ai-card">
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ngw-ai-ajax-form">
				<input type="hidden" name="action" value="ngw_wc_ai_save_mcp" />
				<?php wp_nonce_field( 'ngw_wc_ai_save_mcp' ); ?>
				<table class="form-table">
					<tr>
						<th scope="row"><?php esc_html_e( 'Enable MCP Server', 'nextgenware-woocommerce-ai-bridge' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="mcp_enabled" value="1" <?php checked( ! empty( $settings['mcp_enabled'] ) ); ?> />
								<?php esc_html_e( 'Expose enabled abilities over the WordPress MCP Adapter HTTP transport.', 'nextgenware-woocommerce-ai-bridge' ); ?>
							</label>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Allow Public Unauthenticated Access', 'nextgenware-woocommerce-ai-bridge' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="mcp_allow_public_catalog" value="1" <?php checked( ! empty( $settings['mcp_allow_public_catalog'] ) ); ?> />
								<?php esc_html_e( 'Allow external AI bots (ChatGPT/Gemini) to connect without a bearer token for read-only catalog, stock, price, category, and store tools.', 'nextgenware-woocommerce-ai-bridge' ); ?>
							</label>
							<p class="description"><?php esc_html_e( 'Cart, checkout, and customer order tools remain blocked for unauthenticated MCP requests.', 'nextgenware-woocommerce-ai-bridge' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'MCP Endpoint', 'nextgenware-woocommerce-ai-bridge' ); ?></th>
						<td><code><?php echo esc_html( (string) ( $view_data['mcp_endpoint'] ?? '' ) ); ?></code></td>
					</tr>
					<tr>
						<th scope="row"><label for="ngw_mcp_user_id"><?php esc_html_e( 'Service Account User ID', 'nextgenware-woocommerce-ai-bridge' ); ?></label></th>
						<td>
							<input id="ngw_mcp_user_id" type="number" min="0" name="mcp_user_id" value="<?php echo esc_attr( (string) $mcp_user_id ); ?>" />
							<p class="description"><?php esc_html_e( 'Optional least-privilege WordPress user ID for bearer-token requests (0 = guest/public scope).', 'nextgenware-woocommerce-ai-bridge' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Bearer Token Status', 'nextgenware-woocommerce-ai-bridge' ); ?></th>
						<td>
							<span class="ngw-ai-badge <?php echo esc_attr( $has_token ? 'ngw-ai-badge--ok' : 'ngw-ai-badge--off' ); ?>">
								<?php echo $has_token ? esc_html__( 'Configured (SHA-256 hash stored)', 'nextgenware-woocommerce-ai-bridge' ) : esc_html__( 'Not configured', 'nextgenware-woocommerce-ai-bridge' ); ?>
							</span>
						</td>
					</tr>
				</table>
				<?php submit_button( __( 'Save MCP Settings', 'nextgenware-woocommerce-ai-bridge' ) ); ?>
			</form>

			<div class="ngw-ai-actions-row">
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ngw-ai-ajax-form">
					<input type="hidden" name="action" value="ngw_wc_ai_generate_mcp_token" />
					<?php wp_nonce_field( 'ngw_wc_ai_generate_mcp_token' ); ?>
					<?php submit_button( __( 'Generate New MCP Token', 'nextgenware-woocommerce-ai-bridge' ), 'secondary', 'submit', false ); ?>
				</form>

				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ngw-ai-ajax-form">
					<input type="hidden" name="action" value="ngw_wc_ai_revoke_mcp_token" />
					<?php wp_nonce_field( 'ngw_wc_ai_revoke_mcp_token' ); ?>
					<?php submit_button( __( 'Revoke MCP Token', 'nextgenware-woocommerce-ai-bridge' ), 'delete', 'submit', false ); ?>
				</form>
			</div>
		</div>
		<?php
	}

	/**
	 * @param array<string, mixed> $view_data
	 */
	private function render_tools( array $view_data ): void {
		$disabled = (array) ( $view_data['disabled_tools'] ?? array() );
		?>
		<div class="ngw-ai-card">
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ngw-ai-ajax-form">
				<input type="hidden" name="action" value="ngw_wc_ai_save_tools" />
				<?php wp_nonce_field( 'ngw_wc_ai_save_tools' ); ?>
				<table class="widefat striped">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Enabled', 'nextgenware-woocommerce-ai-bridge' ); ?></th>
							<th><?php esc_html_e( 'Tool Name', 'nextgenware-woocommerce-ai-bridge' ); ?></th>
							<th><?php esc_html_e( 'WP Ability', 'nextgenware-woocommerce-ai-bridge' ); ?></th>
							<th><?php esc_html_e( 'Description', 'nextgenware-woocommerce-ai-bridge' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( ToolCatalog::all() as $tool_name => $def ) : ?>
							<tr>
								<td>
									<input type="checkbox" name="enabled_tools[]" value="<?php echo esc_attr( $tool_name ); ?>" <?php checked( ! in_array( $tool_name, $disabled, true ) ); ?> />
								</td>
								<td><code><?php echo esc_html( $tool_name ); ?></code></td>
								<td><code><?php echo esc_html( ToolCatalog::to_ability_name( $tool_name ) ); ?></code></td>
								<td><?php echo esc_html( (string) $def['description'] ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
				<?php submit_button( __( 'Save Tool Availability', 'nextgenware-woocommerce-ai-bridge' ) ); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * @param array<string, mixed> $view_data
	 */
	private function render_permissions( array $view_data ): void {
		$overrides = (array) ( $view_data['tool_permissions'] ?? array() );
		$levels    = array(
			PermissionPolicy::LEVEL_PUBLIC        => __( 'Public (Anyone)', 'nextgenware-woocommerce-ai-bridge' ),
			PermissionPolicy::LEVEL_CUSTOMER      => __( 'Customer (Logged-in)', 'nextgenware-woocommerce-ai-bridge' ),
			PermissionPolicy::LEVEL_MANAGER       => __( 'Shop Manager (manage_woocommerce)', 'nextgenware-woocommerce-ai-bridge' ),
			PermissionPolicy::LEVEL_ADMINISTRATOR => __( 'Administrator (manage_options)', 'nextgenware-woocommerce-ai-bridge' ),
		);
		?>
		<div class="ngw-ai-card">
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ngw-ai-ajax-form">
				<input type="hidden" name="action" value="ngw_wc_ai_save_permissions" />
				<?php wp_nonce_field( 'ngw_wc_ai_save_permissions' ); ?>
				<table class="widefat striped">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Tool Name', 'nextgenware-woocommerce-ai-bridge' ); ?></th>
							<th><?php esc_html_e( 'Default Level', 'nextgenware-woocommerce-ai-bridge' ); ?></th>
							<th><?php esc_html_e( 'Configured Level', 'nextgenware-woocommerce-ai-bridge' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( ToolCatalog::all() as $tool_name => $def ) : ?>
							<?php $current = (string) ( $overrides[ $tool_name ] ?? $def['access'] ); ?>
							<tr>
								<td><code><?php echo esc_html( $tool_name ); ?></code></td>
								<td><?php echo esc_html( (string) $def['access'] ); ?></td>
								<td>
									<select name="permissions[<?php echo esc_attr( $tool_name ); ?>]">
										<?php foreach ( $levels as $level_key => $level_label ) : ?>
											<option value="<?php echo esc_attr( $level_key ); ?>" <?php selected( $current, $level_key ); ?>>
												<?php echo esc_html( $level_label ); ?>
											</option>
										<?php endforeach; ?>
									</select>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
				<?php submit_button( __( 'Save Permissions', 'nextgenware-woocommerce-ai-bridge' ) ); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * @param array<string, mixed> $view_data
	 */
	private function render_logs( array $view_data ): void {
		$logs = (array) ( $view_data['recent_logs'] ?? array() );
		?>
		<div class="ngw-ai-card">
			<table class="widefat striped">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Time (UTC)', 'nextgenware-woocommerce-ai-bridge' ); ?></th>
						<th><?php esc_html_e( 'Channel', 'nextgenware-woocommerce-ai-bridge' ); ?></th>
						<th><?php esc_html_e( 'Tool', 'nextgenware-woocommerce-ai-bridge' ); ?></th>
						<th><?php esc_html_e( 'User ID', 'nextgenware-woocommerce-ai-bridge' ); ?></th>
						<th><?php esc_html_e( 'Status', 'nextgenware-woocommerce-ai-bridge' ); ?></th>
						<th><?php esc_html_e( 'Duration', 'nextgenware-woocommerce-ai-bridge' ); ?></th>
						<th><?php esc_html_e( 'Redacted Summary', 'nextgenware-woocommerce-ai-bridge' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $logs ) ) : ?>
						<tr><td colspan="7"><?php esc_html_e( 'No audit log entries recorded yet.', 'nextgenware-woocommerce-ai-bridge' ); ?></td></tr>
					<?php else : ?>
						<?php foreach ( $logs as $row ) : ?>
							<tr>
								<td><?php echo esc_html( (string) ( $row['created_at'] ?? '' ) ); ?></td>
								<td><?php echo esc_html( (string) ( $row['channel'] ?? '' ) ); ?></td>
								<td><code><?php echo esc_html( (string) ( $row['tool_name'] ?? '' ) ); ?></code></td>
								<td><?php echo esc_html( (string) ( $row['user_id'] ?? 0 ) ); ?></td>
								<td><?php echo esc_html( (string) ( $row['status'] ?? '' ) ); ?></td>
								<td><?php echo esc_html( (string) ( $row['duration_ms'] ?? 0 ) . ' ms' ); ?></td>
								<td><code><?php echo esc_html( (string) ( $row['summary'] ?? '' ) ); ?></code></td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>
		</div>
		<?php
	}

	/**
	 * @param array<string, mixed> $view_data
	 */
	private function render_status( array $view_data ): void {
		$status        = (array) ( $view_data['system_status'] ?? array() );
		$object_cache  = function_exists( 'wp_using_ext_object_cache' ) && wp_using_ext_object_cache();
		?>
		<div class="ngw-ai-card">
			<table class="widefat striped">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Check', 'nextgenware-woocommerce-ai-bridge' ); ?></th>
						<th><?php esc_html_e( 'Details', 'nextgenware-woocommerce-ai-bridge' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<tr>
						<td><?php esc_html_e( 'PHP Version', 'nextgenware-woocommerce-ai-bridge' ); ?></td>
						<td><?php echo esc_html( (string) ( $status['php']['current'] ?? '' ) . ' (required ' . (string) ( $status['php']['required'] ?? '' ) . ')' ); ?></td>
					</tr>
					<tr>
						<td><?php esc_html_e( 'WordPress Version', 'nextgenware-woocommerce-ai-bridge' ); ?></td>
						<td><?php echo esc_html( (string) ( $status['wordpress']['current'] ?? '' ) . ' (required ' . (string) ( $status['wordpress']['required'] ?? '' ) . ')' ); ?></td>
					</tr>
					<tr>
						<td><?php esc_html_e( 'WooCommerce Version', 'nextgenware-woocommerce-ai-bridge' ); ?></td>
						<td><?php echo esc_html( (string) ( $status['woocommerce']['current'] ?? 'N/A' ) . ' (required ' . (string) ( $status['woocommerce']['required'] ?? '' ) . ')' ); ?></td>
					</tr>
					<tr>
						<td><?php esc_html_e( 'WordPress Abilities API', 'nextgenware-woocommerce-ai-bridge' ); ?></td>
						<td>
							<span class="ngw-ai-badge <?php echo esc_attr( ! empty( $status['abilities']['ok'] ) ? 'ngw-ai-badge--ok' : 'ngw-ai-badge--err' ); ?>">
								<?php echo ! empty( $status['abilities']['ok'] ) ? esc_html__( 'Available', 'nextgenware-woocommerce-ai-bridge' ) : esc_html__( 'Unavailable', 'nextgenware-woocommerce-ai-bridge' ); ?>
							</span>
						</td>
					</tr>
					<tr>
						<td><?php esc_html_e( 'WordPress MCP Adapter', 'nextgenware-woocommerce-ai-bridge' ); ?></td>
						<td>
							<span class="ngw-ai-badge <?php echo esc_attr( ! empty( $view_data['mcp_adapter_available'] ) ? 'ngw-ai-badge--ok' : 'ngw-ai-badge--err' ); ?>">
								<?php echo ! empty( $view_data['mcp_adapter_available'] ) ? esc_html__( 'Loaded', 'nextgenware-woocommerce-ai-bridge' ) : esc_html__( 'Not loaded', 'nextgenware-woocommerce-ai-bridge' ); ?>
							</span>
						</td>
					</tr>
					<tr>
						<td><?php esc_html_e( 'Persistent Object Cache (Redis / Memcached)', 'nextgenware-woocommerce-ai-bridge' ); ?></td>
						<td>
							<span class="ngw-ai-badge <?php echo esc_attr( $object_cache ? 'ngw-ai-badge--ok' : 'ngw-ai-badge--off' ); ?>">
								<?php echo $object_cache ? esc_html__( 'Active', 'nextgenware-woocommerce-ai-bridge' ) : esc_html__( 'Not active', 'nextgenware-woocommerce-ai-bridge' ); ?>
							</span>
						</td>
					</tr>
				</tbody>
			</table>
		</div>
		<?php
	}

	private function render_about(): void {
		$version = defined( 'NGW_WC_AI_VERSION' ) ? (string) NGW_WC_AI_VERSION : '1.0.0';
		?>
		<div class="ngw-ai-card" style="max-width:720px;">
			<h2><?php echo esc_html( sprintf( 'Nextgenware WooCommerce AI Bridge v%s', $version ) ); ?></h2>
			<p class="description"><?php esc_html_e( 'Free & Open-Source WooCommerce AI Bridge for WebMCP & WordPress MCP Adapter.', 'nextgenware-woocommerce-ai-bridge' ); ?></p>

			<table class="widefat striped" style="margin:16px 0;">
				<tbody>
					<tr><th><?php esc_html_e( 'Plugin Name', 'nextgenware-woocommerce-ai-bridge' ); ?></th><td>Nextgenware WooCommerce AI Bridge</td></tr>
					<tr><th><?php esc_html_e( 'Version', 'nextgenware-woocommerce-ai-bridge' ); ?></th><td><?php echo esc_html( $version ); ?></td></tr>
					<tr><th><?php esc_html_e( 'Developer', 'nextgenware-woocommerce-ai-bridge' ); ?></th><td>H.G Akila Madhushanka</td></tr>
					<tr><th><?php esc_html_e( 'Portfolio', 'nextgenware-woocommerce-ai-bridge' ); ?></th><td><a href="https://akilama471.github.io" target="_blank" rel="noopener noreferrer">akilama471.github.io</a></td></tr>
					<tr><th><?php esc_html_e( 'GitHub', 'nextgenware-woocommerce-ai-bridge' ); ?></th><td><a href="https://github.com/akilama471" target="_blank" rel="noopener noreferrer">https://github.com/akilama471</a></td></tr>
					<tr><th><?php esc_html_e( 'Email', 'nextgenware-woocommerce-ai-bridge' ); ?></th><td><a href="mailto:developer.akila5@gmail.com">developer.akila5@gmail.com</a></td></tr>
					<tr><th><?php esc_html_e( 'Organization', 'nextgenware-woocommerce-ai-bridge' ); ?></th><td>Nextgenware</td></tr>
					<tr><th><?php esc_html_e( 'Organization Website', 'nextgenware-woocommerce-ai-bridge' ); ?></th><td><a href="https://nextgenware.lk" target="_blank" rel="noopener noreferrer">https://nextgenware.lk</a></td></tr>
					<tr><th><?php esc_html_e( 'License', 'nextgenware-woocommerce-ai-bridge' ); ?></th><td>GNU GPLv3</td></tr>
				</tbody>
			</table>

			<h3><?php esc_html_e( 'Why This Plugin Was Created', 'nextgenware-woocommerce-ai-bridge' ); ?></h3>
			<p><?php esc_html_e( 'I wanted to create a 100% free and open-source plugin that gives WooCommerce stores modern WebMCP and MCP AI capabilities—without paywalls, bloat, or performance compromises.', 'nextgenware-woocommerce-ai-bridge' ); ?></p>
		</div>
		<?php
	}
}
