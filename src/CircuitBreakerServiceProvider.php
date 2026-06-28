<?php

namespace LaravelSecurityAudit\CircuitBreaker;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\ServiceProvider;
use LaravelSecurityAudit\CircuitBreaker\Interception\CircuitBreakerMiddleware;
use LaravelSecurityAudit\CircuitBreaker\Interception\ProviderHostRegistry;
use Psr\Http\Message\RequestInterface;

class CircuitBreakerServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/circuit-breaker.php', 'circuit-breaker');

        $this->app->singleton(RequestTally::class);
        $this->app->singleton(TokenEstimator::class);
        $this->app->singleton(PrincipalResolver::class);

        $this->app->singleton(ProviderHostRegistry::class, fn (): ProviderHostRegistry => new ProviderHostRegistry(
            (array) config('circuit-breaker.providers', []),
        ));

        $this->app->singleton(SpendTracker::class, fn ($app): SpendTracker => new SpendTracker(
            $app['cache']->store(config('circuit-breaker.cache_store')),
        ));
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/circuit-breaker.php' => config_path('circuit-breaker.php'),
            ], 'circuit-breaker-config');
        }

        if ((bool) config('circuit-breaker.enabled')) {
            Http::globalRequestMiddleware(
                fn (RequestInterface $request): RequestInterface => $this->app->make(CircuitBreakerMiddleware::class)->handle($request),
            );
        }
    }
}
