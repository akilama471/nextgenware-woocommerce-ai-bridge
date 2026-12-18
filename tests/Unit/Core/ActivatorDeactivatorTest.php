<?php
/**
 * Unit tests for Activator and Deactivator.
 *
 * @package Nextgenware\WooCommerceAiBridge\Tests\Unit\Core
 */

declare(strict_types=1);

namespace Nextgenware\WooCommerceAiBridge\Tests\Unit\Core;

use Nextgenware\WooCommerceAiBridge\Core\Activator;
use Nextgenware\WooCommerceAiBridge\Core\Deactivator;
use Nextgenware\WooCommerceAiBridge\Core\Dependencies;
use PHPUnit\Framework\TestCase;

final class ActivatorDeactivatorTest extends TestCase {
	protected function setUp(): void {
		$GLOBALS['ngw_test_wp_state'] = array(
			'options'       => array(),
			'transients'    => array(),
			'cleared_hooks' => array(),
			'deactivated'   => array(),
			'died'          => null,
		);
	}

	public function test_activate_initializes_options_and_versions_when_satisfied(): void {
		$deps = new Dependencies( '8.3.0', '7.1.4', true, '11.3.2', true );
		Activator::activate( $deps );

		$options = $GLOBALS['ngw_test_wp_state']['options'];
		$this->assertSame( Activator::get_default_settings(), $options[ Activator::OPTION_SETTINGS ] );
		$this->assertSame( '1.0.2', $options[ Activator::OPTION_VERSION ] );
		$this->assertSame( Activator::SCHEMA_VERSION, $options[ Activator::OPTION_DB_VERSION ] );
		$this->assertNull( $GLOBALS['ngw_test_wp_state']['died'] );
	}

	public function test_activate_preserves_existing_settings(): void {
		$custom = array( 'webmcp_enabled' => true );
		$GLOBALS['ngw_test_wp_state']['options'][ Activator::OPTION_SETTINGS ] = $custom;

		$deps = new Dependencies( '8.3.0', '7.1.4', true, '11.3.2', true );
		Activator::activate( $deps );

		$this->assertSame( $custom, $GLOBALS['ngw_test_wp_state']['options'][ Activator::OPTION_SETTINGS ] );
	}

	public function test_activate_deactivates_and_dies_when_dependencies_unmet(): void {
		$deps = new Dependencies( '8.1.0', '7.1.4', false, null, false );
		Activator::activate( $deps );

		$this->assertNotEmpty( $GLOBALS['ngw_test_wp_state']['deactivated'] );
		$this->assertIsArray( $GLOBALS['ngw_test_wp_state']['died'] );
		$this->assertArrayNotHasKey( Activator::OPTION_SETTINGS, $GLOBALS['ngw_test_wp_state']['options'] );
	}

	public function test_activate_accepts_wordpress_network_wide_boolean(): void {
		$deps = new Dependencies( '8.3.0', '7.1.4', true, '11.3.2', true );
		Activator::activate( false, $deps );

		$this->assertSame( Activator::SCHEMA_VERSION, $GLOBALS['ngw_test_wp_state']['options'][ Activator::OPTION_DB_VERSION ] );
	}

	public function test_deactivate_clears_scheduled_hooks_and_transients(): void {
		Deactivator::deactivate();

		$this->assertContains( 'ngw_wc_ai_prune_logs', $GLOBALS['ngw_test_wp_state']['cleared_hooks'] );
		$this->assertContains( 'ngw_wc_ai_cleanup_rate_limits', $GLOBALS['ngw_test_wp_state']['cleared_hooks'] );
		$this->assertContains( 'ngw_wc_ai_system_status_cache', $GLOBALS['ngw_test_wp_state']['transients'] );
	}
}
