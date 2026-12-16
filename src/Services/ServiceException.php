<?php
/**
 * Domain service exception.
 *
 * @package Nextgenware\WooCommerceAiBridge\Services
 */

declare(strict_types=1);

namespace Nextgenware\WooCommerceAiBridge\Services;

use RuntimeException;
use Throwable;

/**
 * Represents a structured business-logic or validation failure in shared services.
 */
final class ServiceException extends RuntimeException {
	private string $error_code;
	private int $status_code;

	/**
	 * Additional structured error context (non-sensitive).
	 *
	 * @var array<string, mixed>
	 */
	private array $context;

	/**
	 * Constructor.
	 *
	 * @param string               $error_code  Machine-readable error code.
	 * @param string               $message     Human-readable error message.
	 * @param int                  $status_code HTTP-compatible status code.
	 * @param array<string, mixed> $context     Optional non-sensitive context.
	 * @param Throwable|null       $previous    Previous exception.
	 */
	public function __construct(
		string $error_code,
		string $message,
		int $status_code = 400,
		array $context = array(),
		?Throwable $previous = null
	) {
		parent::__construct( $message, $status_code, $previous );
		$this->error_code  = $error_code;
		$this->status_code = $status_code;
		$this->context     = $context;
	}

	public function get_error_code(): string {
		return $this->error_code;
	}

	public function get_status_code(): int {
		return $this->status_code;
	}

	/**
	 * @return array<string, mixed>
	 */
	public function get_context(): array {
		return $this->context;
	}
}
