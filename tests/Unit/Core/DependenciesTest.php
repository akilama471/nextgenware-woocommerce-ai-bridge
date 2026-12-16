<?php
/**
 * Unit tests for Dependencies checker.
 *
 * @package Nextgenware\WooCommerceAiBridge\Tests\Unit\Core
 */

declare(strict_types=1);

namespace Nextgenware\WooCommerceAiBridge\Tests\Unit\Core;

use Nextgenware\WooCommerceAiBridge\Core\Dependencies;
use PHPUnit\Framework\TestCase;

final class DependenciesTest extends TestCase {
	public function test_satisfied_when_all_requirements_met(): void {
		$deps = new Dependencies( '8.3.0', '7.1.4', true, '11.3.2', true );

		$this->assertTrue( $deps->is_satisfied() );
		$this->assertSame( array(), $deps->get_errors() );

		$status = $deps->get_status();
		$this->assertTrue( $status['php']['ok'] );
		$this->assertTrue( $status['wordpress']['ok'] );
		$this->assertTrue( $status['woocommerce']['ok'] );
		$this->assertTrue( $status['abilities']['ok'] );
	}

	public function test_fails_when_php_version_too_low(): void {
		$deps   = new Dependencies( '8.1.0', '7.1.4', true, '11.3.2', true );
		$errors = $deps->get_errors();

		$this->assertFalse( $deps->is_satisfied() );
		$this->assertCount( 1, $errors );
		$this->assertStringContainsString( 'PHP 8.2.0', $errors[0] );
	}

	public function test_fails_when_wp_version_too_low(): void {
		$deps   = new Dependencies( '8.3.0', '6.8.0', true, '11.3.2', true );
		$errors = $deps->get_errors();

		$this->assertFalse( $deps->is_satisfied() );
		$this->assertCount( 1, $errors );
		$this->assertStringContainsString( 'WordPress 6.9.0', $errors[0] );
	}

	public function test_fails_when_woocommerce_inactive(): void {
		$deps   = new Dependencies( '8.3.0', '7.1.4', false, null, true );
		$errors = $deps->get_errors();

		$this->assertFalse( $deps->is_satisfied() );
		$this->assertCount( 1, $errors );
		$this->assertStringContainsString( 'WooCommerce', $errors[0] );
	}

	public function test_fails_when_woocommerce_version_too_low(): void {
		$deps   = new Dependencies( '8.3.0', '7.1.4', true, '8.9.0', true );
		$errors = $deps->get_errors();

		$this->assertFalse( $deps->is_satisfied() );
		$this->assertCount( 1, $errors );
		$this->assertStringContainsString( 'WooCommerce 9.0.0', $errors[0] );
	}

	public function test_fails_when_abilities_api_unavailable(): void {
		$deps   = new Dependencies( '8.3.0', '7.1.4', true, '11.3.2', false );
		$errors = $deps->get_errors();

		$this->assertFalse( $deps->is_satisfied() );
		$this->assertCount( 1, $errors );
		$this->assertStringContainsString( 'Abilities API', $errors[0] );
	}
}
