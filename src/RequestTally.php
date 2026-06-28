<?php

namespace LaravelSecurityAudit\CircuitBreaker;

/**
 * Request-scoped counters for loop detection. Registered as a singleton, so it
 * accumulates across all AI calls made within one request or job lifecycle.
 */
class RequestTally
{
    /** @var array<string, int> */
    private array $counts = [];

    private int $total = 0;

    public function record(string $fingerprint): void
    {
        $this->counts[$fingerprint] = ($this->counts[$fingerprint] ?? 0) + 1;
        $this->total++;
    }

    public function total(): int
    {
        return $this->total;
    }

    public function repeats(string $fingerprint): int
    {
        return $this->counts[$fingerprint] ?? 0;
    }

    public function reset(): void
    {
        $this->counts = [];
        $this->total = 0;
    }
}
