<?php
/**
 * Per-client transient-backed rate limiter.
 *
 * @package Nextgenware\WooCommerceAiBridge\Security
 */

declare(strict_types=1);

namespace Nextgenware\WooCommerceAiBridge\Security;

use Nextgenware\WooCommerceAiBridge\Core\Activator;

/**
 * Enforces configurable per-minute request rate limits.
 */
final class RateLimiter {
	/**
	 * Check whether the caller is within the configured rate limit and increment counter.
	 */
	public function check_and_increment( string $identifier, string $bucket = 'tools' ): bool {
		$limit = $this->get_limit_per_minute();
		if ( $limit <= 0 ) {
			return true;
		}

		$key   = 'ngw_wc_ai_rl_' . md5( $bucket . '|' . $identifier );
		$state = function_exists( 'get_transient' ) ? get_transient( $key ) : false;
		$now   = time();

		if ( ! is_array( $state ) || (int) ( $state['expires_at'] ?? 0 ) <= $now ) {
			$new_state = array(
				'count'      => 1,
				'expires_at' => $now + 60,
			);
			if ( function_exists( 'set_transient' ) ) {
				set_transient( $key, $new_state, 60 );
			}
			return true;
		}

		$count = (int) ( $state['count'] ?? 0 );
		if ( $count >= $limit ) {
			return false;
		}

		$state['count'] = $count + 1;
		$ttl            = max( 1, (int) $state['expires_at'] - $now );
		if ( function_exists( 'set_transient' ) ) {
			set_transient( $key, $state, $ttl );
		}

		return true;
	}

	/**
	 * Build a privacy-safe rate limit identifier for the current caller.
	 */
	public function get_client_identifier( int $user_id = 0, string $ip = '' ): string {
		if ( $user_id > 0 ) {
			return 'user:' . $user_id;
		}

		$raw_ip = '' !== $ip ? $ip : (string) ( $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0' );
		return 'ip:' . hash( 'sha256', $raw_ip );
	}

	/**
	 * Return configured requests-per-minute limit.
	 */
	public function get_limit_per_minute(): int {
		$settings = function_exists( 'get_option' ) ? get_option( Activator::OPTION_SETTINGS, array() ) : array();
		if ( ! is_array( $settings ) || ! isset( $settings['rate_limit_per_minute'] ) ) {
			return 60;
		}
		return max( 0, (int) $settings['rate_limit_per_minute'] );
	}
}
