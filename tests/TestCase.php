<?php

namespace LaravelSecurityAudit\CircuitBreaker\Tests;

use LaravelSecurityAudit\CircuitBreaker\CircuitBreakerServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    protected function getPackageProviders($app): array
    {
        return [
            CircuitBreakerServiceProvider::class,
        ];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('cache.default', 'array');
        $app['config']->set('circuit-breaker.enabled', true);
        $app['config']->set('circuit-breaker.enforce', false);
    }
}
