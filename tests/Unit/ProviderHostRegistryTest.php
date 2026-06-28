<?php

namespace LaravelSecurityAudit\CircuitBreaker\Tests\Unit;

use LaravelSecurityAudit\CircuitBreaker\Interception\ProviderHostRegistry;
use PHPUnit\Framework\TestCase;

class ProviderHostRegistryTest extends TestCase
{
    public function test_it_matches_a_known_host_and_subdomain(): void
    {
        $registry = new ProviderHostRegistry(['api.openai.com' => 'openai']);

        $this->assertSame('openai', $registry->match('api.openai.com'));
        $this->assertSame('openai', $registry->match('eu.api.openai.com'));
    }

    public function test_it_returns_null_for_an_unknown_host(): void
    {
        $registry = new ProviderHostRegistry(['api.openai.com' => 'openai']);

        $this->assertNull($registry->match('example.com'));
    }
}
