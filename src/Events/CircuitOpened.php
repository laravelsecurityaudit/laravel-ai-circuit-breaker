<?php

namespace LaravelSecurityAudit\CircuitBreaker\Events;

class CircuitOpened
{
    /**
     * @param  array<string, int>  $totals
     */
    public function __construct(
        public readonly string $principal,
        public readonly string $provider,
        public readonly string $reason,
        public readonly array $totals,
    ) {}
}
