<?php

namespace LaravelSecurityAudit\CircuitBreaker;

use Illuminate\Contracts\Cache\Repository as Cache;

/**
 * Per-principal spend accounting over a rolling window, plus the open-circuit
 * flag. Estimates are approximate (the request carries no token usage), so this
 * is an anomaly brake, not exact billing.
 */
class SpendTracker
{
    public function __construct(private readonly Cache $cache) {}

    /**
     * Add a call and its estimated input tokens to the window.
     *
     * @return array{tokens: int, calls: int}
     */
    public function add(string $principal, int $tokens, int $windowSeconds): array
    {
        $tokenTotal = (int) $this->cache->get($this->key('tok', $principal), 0) + max(0, $tokens);
        $callTotal = (int) $this->cache->get($this->key('calls', $principal), 0) + 1;

        $this->cache->put($this->key('tok', $principal), $tokenTotal, $windowSeconds);
        $this->cache->put($this->key('calls', $principal), $callTotal, $windowSeconds);

        return ['tokens' => $tokenTotal, 'calls' => $callTotal];
    }

    public function open(string $principal, int $cooldownSeconds): void
    {
        $this->cache->put($this->key('open', $principal), true, $cooldownSeconds);
    }

    public function isOpen(string $principal): bool
    {
        return (bool) $this->cache->get($this->key('open', $principal), false);
    }

    private function key(string $kind, string $principal): string
    {
        return 'circuit-breaker:'.$kind.':'.sha1($principal);
    }
}
