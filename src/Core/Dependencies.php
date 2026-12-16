<?php
/**
 * Environment and dependency checker.
 *
 * @package Nextgenware\WooCommerceAiBridge\Core
 */

declare(strict_types=1);

namespace Nextgenware\WooCommerceAiBridge\Core;

/**
 * Verifies PHP, WordPress, WooCommerce, and Abilities API requirements.
 */
final class Dependencies {
	public const MIN_PHP_VERSION = '8.2.0';
	public const MIN_WP_VERSION  = '6.9.0';
	public const MIN_WC_VERSION  = '9.0.0';

	private string $php_version;
	private string $wp_version;
	private ?string $wc_version;
	private bool $wc_active;
	private bool $abilities_available;

	/**
	 * Constructor.
	 *
	 * @param string|null $php_version         PHP version override for testing.
	 * @param string|null $wp_version          WordPress version override for testing.
	 * @param bool|null   $wc_active           Whether WooCommerce is active.
	 * @param string|null $wc_version          WooCommerce version override for testing.
	 * @param bool|null   $abilities_available Whether WP Abilities API is available.
	 */
	public function __construct(
		?string $php_version = null,
		?string $wp_version = null,
		?bool $wc_active = null,
		?string $wc_version = null,
		?bool $abilities_available = null
	) {
		$this->php_version         = $php_version ?? PHP_VERSION;
		$this->wp_version          = $wp_version ?? ( function_exists( 'get_bloginfo' ) ? (string) get_bloginfo( 'version' ) : '0.0.0' );
		$this->wc_active           = $wc_active ?? ( class_exists( 'WooCommerce' ) || defined( 'WC_VERSION' ) );
		$this->wc_version          = $wc_version ?? ( defined( 'WC_VERSION' ) ? (string) WC_VERSION : null );
		$this->abilities_available = $abilities_available ?? function_exists( 'wp_register_ability' );
	}

	/**
	 * Check whether all required dependencies are satisfied.
	 */
	public function is_satisfied(): bool {
		return empty( $this->get_errors() );
	}

	/**
	 * Return a list of unmet dependency error messages.
	 *
	 * @return list<string>
	 */
	public function get_errors(): array {
		$errors = array();

		if ( version_compare( $this->php_version, self::MIN_PHP_VERSION, '<' ) ) {
			$errors[] = sprintf(
				/* translators: 1: Required PHP version, 2: Current PHP version. */
				__( 'Nextgenware WooCommerce AI Bridge requires PHP %1$s or higher. Current version: %2$s.', 'nextgenware-woocommerce-ai-bridge' ),
				self::MIN_PHP_VERSION,
				$this->php_version
			);
		}

		if ( version_compare( $this->wp_version, self::MIN_WP_VERSION, '<' ) ) {
			$errors[] = sprintf(
				/* translators: 1: Required WordPress version, 2: Current WordPress version. */
				__( 'Nextgenware WooCommerce AI Bridge requires WordPress %1$s or higher. Current version: %2$s.', 'nextgenware-woocommerce-ai-bridge' ),
				self::MIN_WP_VERSION,
				$this->wp_version
			);
		}

		if ( ! $this->wc_active ) {
			$errors[] = __( 'Nextgenware WooCommerce AI Bridge requires WooCommerce to be installed and active.', 'nextgenware-woocommerce-ai-bridge' );
		} elseif ( null === $this->wc_version || version_compare( $this->wc_version, self::MIN_WC_VERSION, '<' ) ) {
			$errors[] = sprintf(
				/* translators: 1: Required WooCommerce version, 2: Current WooCommerce version. */
				__( 'Nextgenware WooCommerce AI Bridge requires WooCommerce %1$s or higher. Current version: %2$s.', 'nextgenware-woocommerce-ai-bridge' ),
				self::MIN_WC_VERSION,
				$this->wc_version ?? 'unknown'
			);
		}

		if ( ! $this->abilities_available ) {
			$errors[] = __( 'Nextgenware WooCommerce AI Bridge requires the WordPress Abilities API (wp_register_ability).', 'nextgenware-woocommerce-ai-bridge' );
		}

		return $errors;
	}

	/**
	 * Return a structured status summary for diagnostics and System Status.
	 *
	 * @return array<string, mixed>
	 */
	public function get_status(): array {
		return array(
			'php'         => array(
				'current'  => $this->php_version,
				'required' => self::MIN_PHP_VERSION,
				'ok'       => version_compare( $this->php_version, self::MIN_PHP_VERSION, '>=' ),
			),
			'wordpress'   => array(
				'current'  => $this->wp_version,
				'required' => self::MIN_WP_VERSION,
				'ok'       => version_compare( $this->wp_version, self::MIN_WP_VERSION, '>=' ),
			),
			'woocommerce' => array(
				'active'   => $this->wc_active,
				'current'  => $this->wc_version,
				'required' => self::MIN_WC_VERSION,
				'ok'       => $this->wc_active && null !== $this->wc_version && version_compare( $this->wc_version, self::MIN_WC_VERSION, '>=' ),
			),
			'abilities'   => array(
				'available' => $this->abilities_available,
				'ok'        => $this->abilities_available,
			),
		);
	}

	/**
	 * Render admin notices for any unmet dependencies.
	 */
	public function render_admin_notices(): void {
		if ( ! function_exists( 'current_user_can' ) || ! current_user_can( 'activate_plugins' ) ) {
			return;
		}

		foreach ( $this->get_errors() as $error ) {
			printf(
				'<div class="notice notice-error"><p>%s</p></div>',
				esc_html( $error )
			);
		}
	}
}
