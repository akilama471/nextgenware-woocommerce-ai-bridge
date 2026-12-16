<?php
/**
 * Unit tests for the DI Container.
 *
 * @package Nextgenware\WooCommerceAiBridge\Tests\Unit\Core
 */

declare(strict_types=1);

namespace Nextgenware\WooCommerceAiBridge\Tests\Unit\Core;

use InvalidArgumentException;
use Nextgenware\WooCommerceAiBridge\Core\Container;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use stdClass;

final class ContainerTest extends TestCase {
	public function test_singleton_returns_same_instance(): void {
		$container = new Container();
		$container->singleton( 'sample', static fn(): stdClass => new stdClass() );

		$first  = $container->get( 'sample' );
		$second = $container->get( 'sample' );

		$this->assertInstanceOf( stdClass::class, $first );
		$this->assertSame( $first, $second );
	}

	public function test_bind_returns_new_instance_each_time(): void {
		$container = new Container();
		$container->bind( 'factory', static fn(): stdClass => new stdClass() );

		$first  = $container->get( 'factory' );
		$second = $container->get( 'factory' );

		$this->assertInstanceOf( stdClass::class, $first );
		$this->assertNotSame( $first, $second );
	}

	public function test_instance_registers_existing_object(): void {
		$container = new Container();
		$obj       = new stdClass();
		$obj->name = 'bridge';

		$container->instance( stdClass::class, $obj );

		$this->assertTrue( $container->has( stdClass::class ) );
		$this->assertSame( $obj, $container->get( stdClass::class ) );
	}

	public function test_get_throws_when_service_missing(): void {
		$container = new Container();

		$this->expectException( InvalidArgumentException::class );
		$container->get( 'missing.service' );
	}

	public function test_circular_dependency_throws_runtime_exception(): void {
		$container = new Container();
		$container->singleton( 'a', static fn( Container $c ) => $c->get( 'b' ) );
		$container->singleton( 'b', static fn( Container $c ) => $c->get( 'a' ) );

		$this->expectException( RuntimeException::class );
		$this->expectExceptionMessage( 'Circular dependency' );
		$container->get( 'a' );
	}

	public function test_keys_lists_registered_services(): void {
		$container = new Container();
		$container->singleton( 'one', static fn(): stdClass => new stdClass() );
		$container->bind( 'two', static fn(): stdClass => new stdClass() );

		$this->assertSame( array( 'one', 'two' ), $container->keys() );
	}
}
