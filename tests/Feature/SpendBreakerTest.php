<?php

namespace LaravelSecurityAudit\CircuitBreaker\Tests\Feature;

use GuzzleHttp\Psr7\Request as Psr7Request;
use LaravelSecurityAudit\CircuitBreaker\Exceptions\CircuitOpenException;
use LaravelSecurityAudit\CircuitBreaker\Interception\CircuitBreakerMiddleware;
use LaravelSecurityAudit\CircuitBreaker\Tests\TestCase;

class SpendBreakerTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('circuit-breaker.enforce', true);
        $app['config']->set('circuit-breaker.spend.max_estimated_tokens', 5);
        $app['config']->set('circuit-breaker.spend.cooldown_seconds', 300);
    }

    private function request(string $content): Psr7Request
    {
        return new Psr7Request(
            'POST',
            'https://api.openai.com/v1/chat/completions',
            ['Content-Type' => 'application/json'],
            (string) json_encode(['messages' => [['role' => 'user', 'content' => $content]]]),
        );
    }

    public function test_it_opens_the_circuit_over_the_token_budget(): void
    {
        $middleware = app(CircuitBreakerMiddleware::class);

        $this->expectException(CircuitOpenException::class);

        // A long body estimates well over 5 tokens, tripping on the first call.
        $middleware->handle($this->request(str_repeat('word ', 50)));
    }

    public function test_a_non_provider_host_is_ignored(): void
    {
        $middleware = app(CircuitBreakerMiddleware::class);

        $request = new Psr7Request(
            'POST',
            'https://example.com/webhook',
            ['Content-Type' => 'application/json'],
            (string) json_encode(['x' => str_repeat('word ', 50)]),
        );

        $this->assertNotNull($middleware->handle($request));
    }
}
