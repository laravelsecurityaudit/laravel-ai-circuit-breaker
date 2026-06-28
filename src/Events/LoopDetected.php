<?php

namespace LaravelSecurityAudit\CircuitBreaker\Events;

class LoopDetected
{
    public function __construct(
        public readonly string $principal,
        public readonly string $provider,
        public readonly string $fingerprint,
        public readonly int $total,
        public readonly int $repeats,
    ) {}
}
