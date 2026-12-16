<?php
/**
 * Uninstall handler for Nextgenware WooCommerce AI Bridge.
 *
 * @package Nextgenware\WooCommerceAiBridge
 */

declare(strict_types=1);

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$ngw_wc_ai_settings = get_option( 'ngw_wc_ai_settings', array() );

delete_transient( 'ngw_wc_ai_system_status_cache' );

if ( is_array( $ngw_wc_ai_settings ) && ! empty( $ngw_wc_ai_settings['delete_data_uninstall'] ) ) {
	delete_option( 'ngw_wc_ai_settings' );
	delete_option( 'ngw_wc_ai_version' );
	delete_option( 'ngw_wc_ai_db_version' );
}
