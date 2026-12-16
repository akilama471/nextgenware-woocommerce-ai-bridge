<?php
/**
 * Plugin Name:       Nextgenware WooCommerce AI Bridge
 * Plugin URI:        https://nextgenware.io/
 * Description:       Production-ready WooCommerce AI Bridge supporting WebMCP, MCP, WordPress Abilities API, WooCommerce Store API, and WooCommerce CRUD API.
 * Version:           1.0.0
 * Requires at least: 6.9
 * Requires PHP:      8.2
 * Requires Plugins:  woocommerce
 * Author:            Nextgenware
 * Author URI:        https://nextgenware.io/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       nextgenware-woocommerce-ai-bridge
 * Domain Path:       /languages
 * WC requires at least: 9.0
 * WC tested up to:      11.3.2
 *
 * @package Nextgenware\WooCommerceAiBridge
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'NGW_WC_AI_VERSION', '1.0.0' );
define( 'NGW_WC_AI_FILE', __FILE__ );
define( 'NGW_WC_AI_PATH', plugin_dir_path( __FILE__ ) );
define( 'NGW_WC_AI_URL', plugin_dir_url( __FILE__ ) );
define( 'NGW_WC_AI_BASENAME', plugin_basename( __FILE__ ) );

$ngw_wc_ai_autoloader = NGW_WC_AI_PATH . 'vendor/autoload.php';

if ( ! is_readable( $ngw_wc_ai_autoloader ) ) {
	add_action(
		'admin_notices',
		static function (): void {
			if ( ! current_user_can( 'activate_plugins' ) ) {
				return;
			}
			printf(
				'<div class="notice notice-error"><p>%s</p></div>',
				esc_html__(
					'Nextgenware WooCommerce AI Bridge: Composer autoloader not found. Run "composer install" inside the plugin directory.',
					'nextgenware-woocommerce-ai-bridge'
				)
			);
		}
	);
	return;
}

require_once $ngw_wc_ai_autoloader;

use Nextgenware\WooCommerceAiBridge\Core\Activator;
use Nextgenware\WooCommerceAiBridge\Core\Deactivator;
use Nextgenware\WooCommerceAiBridge\Core\Plugin;

register_activation_hook( __FILE__, array( Activator::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( Deactivator::class, 'deactivate' ) );

add_action(
	'plugins_loaded',
	static function (): void {
		Plugin::instance()->boot();
	},
	20
);
