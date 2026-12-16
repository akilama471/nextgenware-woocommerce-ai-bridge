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
wp_clear_scheduled_hook( 'ngw_wc_ai_prune_logs' );

if ( is_array( $ngw_wc_ai_settings ) && ! empty( $ngw_wc_ai_settings['delete_data_uninstall'] ) ) {
	$ngw_wc_ai_options = array(
		'ngw_wc_ai_settings',
		'ngw_wc_ai_version',
		'ngw_wc_ai_db_version',
		'ngw_wc_ai_disabled_tools',
		'ngw_wc_ai_tool_permissions',
		'ngw_wc_ai_mcp_token_hash',
		'ngw_wc_ai_mcp_user_id',
	);

	foreach ( $ngw_wc_ai_options as $ngw_wc_ai_option ) {
		delete_option( $ngw_wc_ai_option );
	}

	global $wpdb;
	if ( isset( $wpdb ) && is_object( $wpdb ) ) {
		$ngw_wc_ai_table = $wpdb->prefix . 'ngw_wc_ai_audit_logs';
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name derived from trusted $wpdb->prefix.
		$wpdb->query( "DROP TABLE IF EXISTS {$ngw_wc_ai_table}" );
	}
}
