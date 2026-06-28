<?php

namespace LaravelSecurityAudit\CircuitBreaker;

/**
 * A rough input-token estimate from the request body. The request carries no
 * usage numbers, so this is a heuristic (about four characters per token) used
 * only to detect a spend anomaly, never for billing.
 */
class TokenEstimator
{
    public function estimate(string $body): int
    {
        if ($body === '') {
            return 0;
        }

        return (int) ceil(mb_strlen($body) / 4);
    }
}
