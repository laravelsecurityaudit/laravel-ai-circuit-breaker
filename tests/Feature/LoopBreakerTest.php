<?php

namespace LaravelSecurityAudit\CircuitBreaker\Tests\Feature;

use GuzzleHttp\Psr7\Request as Psr7Request;
use Illuminate\Support\Facades\Event;
use LaravelSecurityAudit\CircuitBreaker\Events\LoopDetected;
use LaravelSecurityAudit\CircuitBreaker\Exceptions\CircuitOpenException;
use LaravelSecurityAudit\CircuitBreaker\Interception\CircuitBreakerMiddleware;
use LaravelSecurityAudit\CircuitBreaker\Tests\TestCase;

class LoopBreakerTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('circuit-breaker.enforce', true);
        $app['config']->set('circuit-breaker.loop.max_calls_per_request', 10);
        $app['config']->set('circuit-breaker.loop.max_repeats', 2);
    }

    private function request(string $content = 'hello'): Psr7Request
    {
        return new Psr7Request(
            'POST',
            'https://api.openai.com/v1/chat/completions',
            ['Content-Type' => 'application/json'],
            (string) json_encode(['messages' => [['role' => 'user', 'content' => $content]]]),
        );
    }

    public function test_it_trips_when_the_same_call_repeats(): void
    {
        $middleware = app(CircuitBreakerMiddleware::class);
        $request = $this->request();

        $middleware->handle($request); // repeats 1
        $middleware->handle($request); // repeats 2

        $this->expectException(CircuitOpenException::class);

        $middleware->handle($request); // repeats 3 > max_repeats 2
    }

    public function test_it_allows_distinct_calls_under_the_threshold(): void
    {
        $middleware = app(CircuitBreakerMiddleware::class);

        $middleware->handle($this->request('first'));
        $returned = $middleware->handle($this->request('second'));

        $this->assertNotNull($returned);
    }

    public function test_observe_mode_emits_an_event_without_blocking(): void
    {
        config()->set('circuit-breaker.enforce', false);
        Event::fake([LoopDetected::class]);

        $middleware = app(CircuitBreakerMiddleware::class);
        $request = $this->request();

        $middleware->handle($request);
        $middleware->handle($request);
        $returned = $middleware->handle($request); // would trip, but observe-only

        $this->assertNotNull($returned);
        Event::assertDispatched(LoopDetected::class);
    }
}
