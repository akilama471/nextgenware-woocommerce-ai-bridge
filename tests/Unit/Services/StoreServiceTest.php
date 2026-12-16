<?php
/**
 * Unit tests for StoreService.
 *
 * @package Nextgenware\WooCommerceAiBridge\Tests\Unit\Services
 */

declare(strict_types=1);

namespace Nextgenware\WooCommerceAiBridge\Tests\Unit\Services;

use Nextgenware\WooCommerceAiBridge\Services\StoreService;
use Nextgenware\WooCommerceAiBridge\Services\WooCommerceContext;
use PHPUnit\Framework\TestCase;

final class StoreServiceTest extends TestCase {
	public function test_get_store_info_returns_store_metadata(): void {
		$context = $this->createMock( WooCommerceContext::class );
		$context->method( 'get_currency' )->willReturn( 'LKR' );
		$context->method( 'get_option' )->willReturnMap(
			array(
				array( 'blogname', '', 'Nextgenware Store' ),
				array( 'blogdescription', '', 'Tech & Gear' ),
				array( 'woocommerce_weight_unit', 'kg', 'kg' ),
				array( 'woocommerce_dimension_unit', 'cm', 'cm' ),
				array( 'woocommerce_enable_coupons', 'yes', 'yes' ),
				array( 'woocommerce_calc_taxes', 'no', 'yes' ),
			)
		);

		$service = new StoreService( $context );
		$info    = $service->get_store_info();

		$this->assertSame( 'Nextgenware Store', $info['name'] );
		$this->assertSame( 'LKR', $info['currency'] );
		$this->assertTrue( $info['coupons_enabled'] );
		$this->assertTrue( $info['taxes_enabled'] );
	}

	public function test_get_shipping_and_return_policies_strip_html(): void {
		$countries = new class() {
			public function get_shipping_countries(): array {
				return array( 'LK' => 'Sri Lanka', 'US' => 'United States' );
			}
		};

		$context = $this->createMock( WooCommerceContext::class );
		$context->method( 'get_countries' )->willReturn( $countries );
		$context->method( 'get_option' )->willReturn( 12 );
		$context->method( 'get_post' )->with( 12 )->willReturn(
			(object) array( 'post_content' => '<p>Ships within 2 business days.</p>' )
		);

		$service  = new StoreService( $context );
		$shipping = $service->get_shipping_policy();
		$returns  = $service->get_return_policy();

		$this->assertSame( array( 'Sri Lanka', 'United States' ), $shipping['shipping_countries'] );
		$this->assertSame( 'Ships within 2 business days.', $shipping['policy_content'] );
		$this->assertSame( 'Ships within 2 business days.', $returns['policy_content'] );
	}
}
