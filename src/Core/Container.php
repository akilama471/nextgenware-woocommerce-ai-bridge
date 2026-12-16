<?php
/**
 * Dependency Injection Service Container.
 *
 * @package Nextgenware\WooCommerceAiBridge\Core
 */

declare(strict_types=1);

namespace Nextgenware\WooCommerceAiBridge\Core;

use InvalidArgumentException;
use RuntimeException;

/**
 * Lightweight service container supporting singleton and factory bindings.
 */
final class Container {
	/**
	 * Registered service definitions.
	 *
	 * @var array<string, array{concrete: callable|object|string, shared: bool}>
	 */
	private array $bindings = array();

	/**
	 * Resolved singleton instances.
	 *
	 * @var array<string, object>
	 */
	private array $instances = array();

	/**
	 * Services currently being resolved (for circular dependency detection).
	 *
	 * @var array<string, bool>
	 */
	private array $resolving = array();

	/**
	 * Register a shared (singleton) service binding.
	 *
	 * @param string          $id       Service identifier.
	 * @param callable|object $concrete Factory callable or pre-built instance.
	 */
	public function singleton( string $id, callable|object $concrete ): void {
		if ( is_object( $concrete ) && ! is_callable( $concrete ) ) {
			$this->instances[ $id ] = $concrete;
			$this->bindings[ $id ]  = array(
				'concrete' => $concrete,
				'shared'   => true,
			);
			return;
		}

		unset( $this->instances[ $id ] );
		$this->bindings[ $id ] = array(
			'concrete' => $concrete,
			'shared'   => true,
		);
	}

	/**
	 * Register a non-shared (factory) service binding.
	 *
	 * @param string   $id       Service identifier.
	 * @param callable $concrete Factory callable receiving the container.
	 */
	public function bind( string $id, callable $concrete ): void {
		unset( $this->instances[ $id ] );
		$this->bindings[ $id ] = array(
			'concrete' => $concrete,
			'shared'   => false,
		);
	}

	/**
	 * Register an already-instantiated object as a singleton.
	 *
	 * @param string $id       Service identifier.
	 * @param object $instance Service instance.
	 */
	public function instance( string $id, object $instance ): void {
		$this->instances[ $id ] = $instance;
		$this->bindings[ $id ]  = array(
			'concrete' => $instance,
			'shared'   => true,
		);
	}

	/**
	 * Check whether a service is registered in the container.
	 *
	 * @param string $id Service identifier.
	 */
	public function has( string $id ): bool {
		return isset( $this->bindings[ $id ] ) || isset( $this->instances[ $id ] );
	}

	/**
	 * Resolve and return a service from the container.
	 *
	 * @param string $id Service identifier.
	 * @return mixed
	 *
	 * @throws InvalidArgumentException When the service is not registered.
	 * @throws RuntimeException         When a circular dependency is detected.
	 */
	public function get( string $id ): mixed {
		if ( isset( $this->instances[ $id ] ) ) {
			return $this->instances[ $id ];
		}

		if ( ! isset( $this->bindings[ $id ] ) ) {
			throw new InvalidArgumentException(
				sprintf( 'Service "%s" is not registered in the container.', $id )
			);
		}

		if ( isset( $this->resolving[ $id ] ) ) {
			throw new RuntimeException(
				sprintf( 'Circular dependency detected while resolving service "%s".', $id )
			);
		}

		$this->resolving[ $id ] = true;

		try {
			$binding  = $this->bindings[ $id ];
			$concrete = $binding['concrete'];
			$resolved = is_callable( $concrete ) ? $concrete( $this ) : $concrete;

			if ( $binding['shared'] && is_object( $resolved ) ) {
				$this->instances[ $id ] = $resolved;
			}

			return $resolved;
		} finally {
			unset( $this->resolving[ $id ] );
		}
	}

	/**
	 * Return all registered service identifiers.
	 *
	 * @return list<string>
	 */
	public function keys(): array {
		return array_keys( $this->bindings );
	}
}
