<?php

namespace LaravelSecurityAudit\CircuitBreaker\Exceptions;

use RuntimeException;

/**
 * Thrown when the circuit is open and enforcement is on. Surfaces to the caller
 * as a failed AI request, which is the intended fail-closed behavior.
 */
class CircuitOpenException extends RuntimeException
{
    public function __construct(
        public readonly string $reason,
        public readonly string $principal,
    ) {
        parent::__construct("AI circuit open ({$reason}) for {$principal}.");
    }
}
