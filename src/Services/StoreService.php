<?php
/**
 * Shared Store information and policy service.
 *
 * @package Nextgenware\WooCommerceAiBridge\Services
 */

declare(strict_types=1);

namespace Nextgenware\WooCommerceAiBridge\Services;

/**
 * Provides public store metadata, shipping policy, and return/refund policy.
 */
final class StoreService {
	private const CACHE_GROUP = 'ngw_wc_ai_store';
	private const CACHE_TTL   = 600;

	private WooCommerceContext $context;

	public function __construct( WooCommerceContext $context ) {
		$this->context = $context;
	}

	/**
	 * Return general store information (object-cached via Redis/Memcached when active).
	 *
	 * @return array<string, mixed>
	 */
	public function get_store_info(): array {
		$cached = $this->cache_get( 'store_info' );
		if ( null !== $cached ) {
			return $cached;
		}

		$data = array(
			'name'            => (string) $this->context->get_option( 'blogname', '' ),
			'description'     => (string) $this->context->get_option( 'blogdescription', '' ),
			'url'             => function_exists( 'home_url' ) ? (string) home_url( '/' ) : '',
			'currency'        => $this->context->get_currency(),
			'weight_unit'     => (string) $this->context->get_option( 'woocommerce_weight_unit', 'kg' ),
			'dimension_unit'  => (string) $this->context->get_option( 'woocommerce_dimension_unit', 'cm' ),
			'coupons_enabled' => 'yes' === $this->context->get_option( 'woocommerce_enable_coupons', 'yes' ),
			'taxes_enabled'   => 'yes' === $this->context->get_option( 'woocommerce_calc_taxes', 'no' ),
		);

		$this->cache_set( 'store_info', $data );
		return $data;
	}

	/**
	 * Invalidate cached store metadata and policies.
	 */
	public static function invalidate_cache(): void {
		if ( function_exists( 'wp_cache_delete' ) ) {
			wp_cache_delete( 'store_info', self::CACHE_GROUP );
			wp_cache_delete( 'shipping_policy', self::CACHE_GROUP );
			wp_cache_delete( 'return_policy', self::CACHE_GROUP );
		}
	}

	/**
	 * @return array<string, mixed>|null
	 */
	private function cache_get( string $key ): ?array {
		if ( ! function_exists( 'wp_cache_get' ) ) {
			return null;
		}
		$found = false;
		$value = wp_cache_get( $key, self::CACHE_GROUP, false, $found );
		return ( $found && is_array( $value ) ) ? $value : null;
	}

	/**
	 * @param array<string, mixed> $value
	 */
	private function cache_set( string $key, array $value ): void {
		if ( function_exists( 'wp_cache_set' ) ) {
			wp_cache_set( $key, $value, self::CACHE_GROUP, self::CACHE_TTL );
		}
	}

	/**
	 * Return store shipping policy and allowed shipping countries.
	 *
	 * @return array<string, mixed>
	 */
	public function get_shipping_policy(): array {
		$countries           = $this->context->get_countries();
		$shipping_countries  = array();
		if ( is_object( $countries ) && method_exists( $countries, 'get_shipping_countries' ) ) {
			$shipping_countries = array_values( (array) $countries->get_shipping_countries() );
		}

		$policy_page_id = (int) $this->context->get_option( 'ngw_wc_ai_shipping_policy_page_id', 0 );
		if ( $policy_page_id <= 0 ) {
			$policy_page_id = $this->context->get_page_id( 'terms' );
		}

		$policy_content = '';
		$policy_url     = '';
		if ( $policy_page_id > 0 ) {
			$post = $this->context->get_post( $policy_page_id );
			if ( is_object( $post ) ) {
				$policy_content = wp_strip_all_tags( (string) ( $post->post_content ?? '' ) );
				$policy_url     = function_exists( 'get_permalink' ) ? (string) get_permalink( $policy_page_id ) : '';
			}
		}

		return array(
			'shipping_countries' => $shipping_countries,
			'policy_url'         => $policy_url,
			'policy_content'     => $policy_content,
		);
	}

	/**
	 * Return store return and refund policy.
	 *
	 * @return array<string, mixed>
	 */
	public function get_return_policy(): array {
		$policy_page_id = (int) $this->context->get_option( 'ngw_wc_ai_return_policy_page_id', 0 );
		if ( $policy_page_id <= 0 ) {
			$policy_page_id = $this->context->get_page_id( 'terms' );
		}

		$policy_content = '';
		$policy_url     = '';
		if ( $policy_page_id > 0 ) {
			$post = $this->context->get_post( $policy_page_id );
			if ( is_object( $post ) ) {
				$policy_content = wp_strip_all_tags( (string) ( $post->post_content ?? '' ) );
				$policy_url     = function_exists( 'get_permalink' ) ? (string) get_permalink( $policy_page_id ) : '';
			}
		}

		return array(
			'policy_url'     => $policy_url,
			'policy_content' => $policy_content,
		);
	}
}
