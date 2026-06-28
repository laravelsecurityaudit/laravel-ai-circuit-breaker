<?php

namespace LaravelSecurityAudit\CircuitBreaker\Interception;

use LaravelSecurityAudit\CircuitBreaker\Events\CircuitOpened;
use LaravelSecurityAudit\CircuitBreaker\Events\LoopDetected;
use LaravelSecurityAudit\CircuitBreaker\Exceptions\CircuitOpenException;
use LaravelSecurityAudit\CircuitBreaker\PrincipalResolver;
use LaravelSecurityAudit\CircuitBreaker\RequestTally;
use LaravelSecurityAudit\CircuitBreaker\SpendTracker;
use LaravelSecurityAudit\CircuitBreaker\TokenEstimator;
use Psr\Http\Message\RequestInterface;
use Throwable;

/**
 * Runs on every outbound AI request. Detects a runaway agent loop within a
 * request and opens a per-principal circuit on a spend anomaly. Observes and
 * emits events by default; blocks only when enforcement is on.
 */
class CircuitBreakerMiddleware
{
    public function __construct(
        private readonly ProviderHostRegistry $registry,
        private readonly RequestTally $tally,
        private readonly SpendTracker $spend,
        private readonly TokenEstimator $estimator,
        private readonly PrincipalResolver $principals,
    ) {}

    public function handle(RequestInterface $request): RequestInterface
    {
        $provider = $this->registry->match($request->getUri()->getHost());

        if ($provider === null || ! (bool) config('circuit-breaker.enabled') || ! $this->appliesToEnvironment()) {
            return $request;
        }

        try {
            $principal = $this->principals->resolve();

            if ($this->spend->isOpen($principal)) {
                return $this->trip('spend', $principal, $provider, $request);
            }

            $body = $this->bodyOf($request);

            if ($this->detectsLoop($request, $body, $principal, $provider)) {
                return $this->trip('loop', $principal, $provider, $request);
            }

            if ($this->detectsSpendAnomaly($body, $principal, $provider)) {
                return $this->trip('spend', $principal, $provider, $request);
            }

            return $request;
        } catch (CircuitOpenException $e) {
            throw $e;
        } catch (Throwable $e) {
            report($e);

            if (! (bool) config('circuit-breaker.fail_open', true)) {
                throw $e;
            }

            return $request;
        }
    }

    private function detectsLoop(RequestInterface $request, string $body, string $principal, string $provider): bool
    {
        $fingerprint = $this->fingerprint($request, $body);
        $this->tally->record($fingerprint);

        $total = $this->tally->total();
        $repeats = $this->tally->repeats($fingerprint);

        $tripped = $total > (int) config('circuit-breaker.loop.max_calls_per_request', 25)
            || $repeats > (int) config('circuit-breaker.loop.max_repeats', 5);

        if ($tripped) {
            event(new LoopDetected($principal, $provider, $fingerprint, $total, $repeats));
        }

        return $tripped;
    }

    private function detectsSpendAnomaly(string $body, string $principal, string $provider): bool
    {
        $totals = $this->spend->add(
            $principal,
            $this->estimator->estimate($body),
            (int) config('circuit-breaker.spend.window_seconds', 60),
        );

        $tripped = $totals['tokens'] > (int) config('circuit-breaker.spend.max_estimated_tokens', 200000)
            || $totals['calls'] > (int) config('circuit-breaker.spend.max_calls', 120);

        if ($tripped) {
            event(new CircuitOpened($principal, $provider, 'spend', $totals));
        }

        return $tripped;
    }

    private function trip(string $reason, string $principal, string $provider, RequestInterface $request): RequestInterface
    {
        logger()->warning('circuit-breaker tripped', [
            'reason' => $reason,
            'provider' => $provider,
            'principal' => $principal,
        ]);

        if ((bool) config('circuit-breaker.enforce', false)) {
            $this->spend->open($principal, (int) config('circuit-breaker.spend.cooldown_seconds', 300));

            throw new CircuitOpenException($reason, $principal);
        }

        return $request; // observe mode: events and log emitted, call allowed
    }

    private function appliesToEnvironment(): bool
    {
        $environments = config('circuit-breaker.environments');

        if ($environments === null) {
            return true;
        }

        return app()->environment((array) $environments);
    }

    private function fingerprint(RequestInterface $request, string $body): string
    {
        return sha1(implode('|', [
            $request->getMethod(),
            $request->getUri()->getHost(),
            $request->getUri()->getPath(),
            sha1($body),
        ]));
    }

    private function bodyOf(RequestInterface $request): string
    {
        $stream = $request->getBody();

        if ($stream->isSeekable()) {
            $stream->rewind();
        }

        $body = (string) $stream;

        if ($stream->isSeekable()) {
            $stream->rewind();
        }

        return $body;
    }
}
