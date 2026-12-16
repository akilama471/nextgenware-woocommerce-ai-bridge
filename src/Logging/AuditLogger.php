<?php
/**
 * Structured audit logger with sensitive-data redaction.
 *
 * @package Nextgenware\WooCommerceAiBridge\Logging
 */

declare(strict_types=1);

namespace Nextgenware\WooCommerceAiBridge\Logging;

use Nextgenware\WooCommerceAiBridge\Core\Activator;

/**
 * Records AI tool executions to a dedicated database table without storing PII or payment secrets.
 */
class AuditLogger {
	public const TABLE_SUFFIX = 'ngw_wc_ai_audit_logs';

	private const SENSITIVE_KEYS = array(
		'email',
		'billing_email',
		'phone',
		'billing_phone',
		'address_1',
		'address_2',
		'postcode',
		'password',
		'token',
		'secret',
		'api_key',
		'authorization',
		'card_number',
		'cvv',
		'cvc',
		'order_key',
		'nonce',
		'x-wp-nonce',
		'x-ngw-mcp-token',
		'user_pass',
		'idempotency_key',
	);

	/**
	 * Install or upgrade the audit logs table using dbDelta.
	 */
	public static function install_table(): void {
		global $wpdb;
		if ( ! isset( $wpdb ) || ! is_object( $wpdb ) ) {
			return;
		}

		$table_name      = $wpdb->prefix . self::TABLE_SUFFIX;
		$charset_collate = method_exists( $wpdb, 'get_charset_collate' ) ? $wpdb->get_charset_collate() : '';

		$sql = "CREATE TABLE {$table_name} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			created_at datetime NOT NULL,
			channel varchar(32) NOT NULL DEFAULT 'ability',
			tool_name varchar(64) NOT NULL,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			ip_hash varchar(64) NOT NULL DEFAULT '',
			status varchar(20) NOT NULL DEFAULT 'success',
			error_code varchar(64) NOT NULL DEFAULT '',
			duration_ms int(11) unsigned NOT NULL DEFAULT 0,
			summary text NULL,
			PRIMARY KEY  (id),
			KEY tool_name (tool_name),
			KEY created_at (created_at),
			KEY status (status)
		) {$charset_collate};";

		if ( defined( 'ABSPATH' ) && file_exists( ABSPATH . 'wp-admin/includes/upgrade.php' ) ) {
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
			dbDelta( $sql );
		}
	}

	/**
	 * Check whether audit logging is enabled in plugin settings.
	 */
	public function is_enabled(): bool {
		$settings = function_exists( 'get_option' ) ? get_option( Activator::OPTION_SETTINGS, array() ) : array();
		if ( ! is_array( $settings ) || ! array_key_exists( 'audit_logging_enabled', $settings ) ) {
			return true;
		}
		return ! empty( $settings['audit_logging_enabled'] );
	}

	/**
	 * Record an execution event.
	 *
	 * @param array<string, mixed> $entry Event fields (channel, tool_name, user_id, ip, status, error_code, duration_ms, context).
	 */
	public function log( array $entry ): void {
		if ( ! $this->is_enabled() ) {
			return;
		}

		$context  = is_array( $entry['context'] ?? null ) ? $this->redact_sensitive_data( $entry['context'] ) : array();
		$encoded  = function_exists( 'wp_json_encode' ) ? (string) wp_json_encode( $context ) : (string) json_encode( $context );
		$ip       = (string) ( $entry['ip'] ?? '' );
		$ip_hash  = '' !== $ip ? hash( 'sha256', $ip ) : '';
		$record   = array(
			'created_at'  => gmdate( 'Y-m-d H:i:s' ),
			'channel'     => sanitize_key( (string) ( $entry['channel'] ?? 'ability' ) ),
			'tool_name'   => sanitize_key( (string) ( $entry['tool_name'] ?? 'unknown' ) ),
			'user_id'     => max( 0, (int) ( $entry['user_id'] ?? 0 ) ),
			'ip_hash'     => $ip_hash,
			'status'      => sanitize_key( (string) ( $entry['status'] ?? 'success' ) ),
			'error_code'  => sanitize_key( (string) ( $entry['error_code'] ?? '' ) ),
			'duration_ms' => max( 0, (int) ( $entry['duration_ms'] ?? 0 ) ),
			'summary'     => substr( $encoded, 0, 1000 ),
		);

		global $wpdb;
		if ( isset( $wpdb ) && is_object( $wpdb ) && method_exists( $wpdb, 'insert' ) ) {
			$wpdb->insert(
				$wpdb->prefix . self::TABLE_SUFFIX,
				$record,
				array( '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%d', '%s' )
			);
			return;
		}

		// Fallback in-memory buffer for isolated unit tests.
		$GLOBALS['ngw_test_audit_logs'][] = $record;
	}

	/**
	 * Query recent audit logs for the Admin Activity Logs view.
	 *
	 * @return list<array<string, mixed>>
	 */
	public function query_logs( int $limit = 50, int $offset = 0, string $tool_name = '' ): array {
		$limit  = min( 200, max( 1, $limit ) );
		$offset = max( 0, $offset );

		global $wpdb;
		if ( ! isset( $wpdb ) || ! is_object( $wpdb ) || ! method_exists( $wpdb, 'prepare' ) ) {
			$logs = $GLOBALS['ngw_test_audit_logs'] ?? array();
			if ( '' !== $tool_name ) {
				$logs = array_values( array_filter( $logs, static fn( array $row ): bool => ( $row['tool_name'] ?? '' ) === $tool_name ) );
			}
			return array_slice( array_reverse( $logs ), $offset, $limit );
		}

		$table = $wpdb->prefix . self::TABLE_SUFFIX;
		if ( '' !== $tool_name ) {
			$sql = $wpdb->prepare(
				"SELECT id, created_at, channel, tool_name, user_id, status, error_code, duration_ms, summary FROM {$table} WHERE tool_name = %s ORDER BY id DESC LIMIT %d OFFSET %d",
				sanitize_key( $tool_name ),
				$limit,
				$offset
			);
		} else {
			$sql = $wpdb->prepare(
				"SELECT id, created_at, channel, tool_name, user_id, status, error_code, duration_ms, summary FROM {$table} ORDER BY id DESC LIMIT %d OFFSET %d",
				$limit,
				$offset
			);
		}

		$rows = $wpdb->get_results( $sql, ARRAY_A );
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Delete audit log entries older than the given number of days.
	 */
	public function prune_old_logs( int $days = 30 ): int {
		$days = max( 1, $days );

		global $wpdb;
		if ( ! isset( $wpdb ) || ! is_object( $wpdb ) || ! method_exists( $wpdb, 'prepare' ) ) {
			return 0;
		}

		$table  = $wpdb->prefix . self::TABLE_SUFFIX;
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - ( $days * 86400 ) );
		$sql    = $wpdb->prepare( "DELETE FROM {$table} WHERE created_at < %s", $cutoff );
		$result = $wpdb->query( $sql );

		return is_int( $result ) ? $result : 0;
	}

	/**
	 * Recursively redact sensitive keys from log context arrays.
	 *
	 * @param array<string, mixed> $data Input context.
	 * @return array<string, mixed>
	 */
	public function redact_sensitive_data( array $data ): array {
		$clean = array();

		foreach ( $data as $key => $value ) {
			$normalized = strtolower( (string) $key );
			if ( in_array( $normalized, self::SENSITIVE_KEYS, true ) ) {
				$clean[ $key ] = '[REDACTED]';
				continue;
			}

			if ( is_array( $value ) ) {
				$clean[ $key ] = $this->redact_sensitive_data( $value );
			} elseif ( is_scalar( $value ) || null === $value ) {
				$clean[ $key ] = $value;
			} else {
				$clean[ $key ] = '[OBJECT]';
			}
		}

		return $clean;
	}
}
