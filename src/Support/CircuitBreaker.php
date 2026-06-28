<?php

namespace LaravelSecurityAudit\CircuitBreaker\Support;

use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use LaravelSecurityAudit\CircuitBreaker\Interception\CircuitBreakerMiddleware;
use Psr\Http\Message\RequestInterface;

/**
 * Attachable Guzzle handler for clients that do not use Laravel's Http facade
 * (for example openai-php). Prism and the Http facade are covered automatically
 * by the global hook.
 */
class CircuitBreaker
{
    public static function handler(): callable
    {
        return Middleware::mapRequest(
            static fn (RequestInterface $request): RequestInterface => app(CircuitBreakerMiddleware::class)->handle($request),
        );
    }

    public static function stack(): HandlerStack
    {
        $stack = HandlerStack::create();
        $stack->push(static::handler());

        return $stack;
    }

    /**
     * @return array{handler: HandlerStack}
     */
    public static function clientOptions(): array
    {
        return ['handler' => static::stack()];
    }
}
