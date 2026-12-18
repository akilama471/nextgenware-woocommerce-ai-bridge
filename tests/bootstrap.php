<?php
/**
 * PHPUnit bootstrap with lightweight WordPress function stubs for isolated unit tests.
 *
 * @package Nextgenware\WooCommerceAiBridge\Tests
 */

declare(strict_types=1);

require_once dirname( __DIR__ ) . '/vendor/autoload.php';

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', dirname( __DIR__ ) . '/' );
}

if ( ! defined( 'NGW_WC_AI_VERSION' ) ) {
	define( 'NGW_WC_AI_VERSION', '1.0.2' );
}

if ( ! defined( 'NGW_WC_AI_BASENAME' ) ) {
	define( 'NGW_WC_AI_BASENAME', 'nextgenware-woocommerce-ai-bridge/nextgenware-woocommerce-ai-bridge.php' );
}

$GLOBALS['ngw_test_wp_state'] = array(
	'options'       => array(),
	'transients'    => array(),
	'cleared_hooks' => array(),
	'deactivated'   => array(),
	'died'          => null,
);

if ( ! function_exists( '__' ) ) {
	function __( string $text, string $domain = 'default' ): string {
		return $text;
	}
}

if ( ! function_exists( 'esc_html' ) ) {
	function esc_html( string $text ): string {
		return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' );
	}
}

if ( ! function_exists( 'esc_html__' ) ) {
	function esc_html__( string $text, string $domain = 'default' ): string {
		return esc_html( $text );
	}
}

if ( ! function_exists( 'esc_attr' ) ) {
	function esc_attr( string $text ): string {
		return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' );
	}
}

if ( ! function_exists( 'esc_url' ) ) {
	function esc_url( string $url ): string {
		return filter_var( $url, FILTER_SANITIZE_URL ) ?: '';
	}
}

if ( ! function_exists( 'get_option' ) ) {
	function get_option( string $option, mixed $default_value = false ): mixed {
		return $GLOBALS['ngw_test_wp_state']['options'][ $option ] ?? $default_value;
	}
}

if ( ! function_exists( 'add_option' ) ) {
	function add_option( string $option, mixed $value = '', string $deprecated = '', string|bool $autoload = 'yes' ): bool {
		if ( array_key_exists( $option, $GLOBALS['ngw_test_wp_state']['options'] ) ) {
			return false;
		}
		$GLOBALS['ngw_test_wp_state']['options'][ $option ] = $value;
		return true;
	}
}

if ( ! function_exists( 'update_option' ) ) {
	function update_option( string $option, mixed $value, string|bool|null $autoload = null ): bool {
		$GLOBALS['ngw_test_wp_state']['options'][ $option ] = $value;
		return true;
	}
}

if ( ! function_exists( 'delete_transient' ) ) {
	function delete_transient( string $transient ): bool {
		$GLOBALS['ngw_test_wp_state']['transients'][] = $transient;
		unset( $GLOBALS['ngw_test_wp_state']['transient_store'][ $transient ] );
		return true;
	}
}

if ( ! function_exists( 'get_transient' ) ) {
	function get_transient( string $transient ): mixed {
		return $GLOBALS['ngw_test_wp_state']['transient_store'][ $transient ] ?? false;
	}
}

if ( ! function_exists( 'set_transient' ) ) {
	function set_transient( string $transient, mixed $value, int $expiration = 0 ): bool {
		$GLOBALS['ngw_test_wp_state']['transient_store'][ $transient ] = $value;
		return true;
	}
}

if ( ! function_exists( 'wp_clear_scheduled_hook' ) ) {
	function wp_clear_scheduled_hook( string $hook, array $args = array() ): int|false {
		$GLOBALS['ngw_test_wp_state']['cleared_hooks'][] = $hook;
		return 1;
	}
}

if ( ! function_exists( 'deactivate_plugins' ) ) {
	function deactivate_plugins( string|array $plugins, bool $silent = false, ?bool $network_wide = null ): void {
		$GLOBALS['ngw_test_wp_state']['deactivated'][] = $plugins;
	}
}

if ( ! function_exists( 'wp_die' ) ) {
	function wp_die( string $message = '', string $title = '', array|int $args = array() ): void {
		$GLOBALS['ngw_test_wp_state']['died'] = array(
			'message' => $message,
			'title'   => $title,
		);
	}
}

if ( ! function_exists( 'sanitize_text_field' ) ) {
	function sanitize_text_field( string $str ): string {
		return trim( strip_tags( $str ) );
	}
}

if ( ! function_exists( 'sanitize_textarea_field' ) ) {
	function sanitize_textarea_field( string $str ): string {
		return trim( strip_tags( $str ) );
	}
}

if ( ! function_exists( 'sanitize_key' ) ) {
	function sanitize_key( string $key ): string {
		return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $key ) ) ?? '';
	}
}

if ( ! function_exists( 'sanitize_title' ) ) {
	function sanitize_title( string $title ): string {
		return trim( preg_replace( '/[^a-z0-9\-]+/', '-', strtolower( $title ) ) ?? '', '-' );
	}
}

if ( ! function_exists( 'sanitize_email' ) ) {
	function sanitize_email( string $email ): string {
		return filter_var( trim( $email ), FILTER_SANITIZE_EMAIL ) ?: '';
	}
}

if ( ! function_exists( 'is_email' ) ) {
	function is_email( string $email ): bool {
		return false !== filter_var( $email, FILTER_VALIDATE_EMAIL );
	}
}

if ( ! function_exists( 'wp_strip_all_tags' ) ) {
	function wp_strip_all_tags( string $text, bool $remove_breaks = false ): string {
		$text = strip_tags( $text );
		return $remove_breaks ? trim( preg_replace( '/[\r\n\t ]+/', ' ', $text ) ?? '' ) : trim( $text );
	}
}

if ( ! function_exists( 'is_wp_error' ) ) {
	function is_wp_error( mixed $thing ): bool {
		return is_object( $thing ) && method_exists( $thing, 'get_error_message' );
	}
}

if ( ! function_exists( 'wp_register_ability_category' ) ) {
	function wp_register_ability_category( string $slug, array $args ): ?object {
		$GLOBALS['ngw_test_wp_state']['ability_categories'][ $slug ] = $args;
		return (object) $args;
	}
}

if ( ! function_exists( 'wp_register_ability' ) ) {
	function wp_register_ability( string $name, array $args ): ?object {
		$GLOBALS['ngw_test_wp_state']['abilities'][ $name ] = $args;
		return (object) $args;
	}
}
