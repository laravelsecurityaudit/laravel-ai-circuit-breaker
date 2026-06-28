<?php

namespace LaravelSecurityAudit\CircuitBreaker\Tests\Unit;

use LaravelSecurityAudit\CircuitBreaker\TokenEstimator;
use PHPUnit\Framework\TestCase;

class TokenEstimatorTest extends TestCase
{
    public function test_it_estimates_about_four_characters_per_token(): void
    {
        $estimator = new TokenEstimator;

        $this->assertSame(0, $estimator->estimate(''));
        $this->assertSame(2, $estimator->estimate('eight ch')); // 8 chars
    }
}
