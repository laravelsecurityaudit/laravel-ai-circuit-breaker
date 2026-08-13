# Laravel AI Circuit Breaker

<p>
    <a href="https://github.com/laravelsecurityaudit/laravel-ai-circuit-breaker/actions"><img src="https://github.com/laravelsecurityaudit/laravel-ai-circuit-breaker/actions/workflows/tests.yml/badge.svg" alt="Tests"></a>
    <a href="https://packagist.org/packages/laravelsecurityaudit/laravel-ai-circuit-breaker"><img src="https://img.shields.io/packagist/v/laravelsecurityaudit/laravel-ai-circuit-breaker?style=flat-square" alt="Latest version on Packagist"></a>
    <a href="https://packagist.org/packages/laravelsecurityaudit/laravel-ai-circuit-breaker"><img src="https://img.shields.io/packagist/php-v/laravelsecurityaudit/laravel-ai-circuit-breaker?style=flat-square" alt="PHP version"></a>
    <a href="LICENSE"><img src="https://img.shields.io/packagist/l/laravelsecurityaudit/laravel-ai-circuit-breaker?style=flat-square" alt="License"></a>
</p>

An abuse firewall for AI endpoints. It stops the failure mode rate limiting does not model: a runaway agent that calls itself in a loop, or a single tenant whose spend suddenly spikes, draining the API budget before anyone notices.

It runs at the HTTP client layer, so it governs every outbound AI call regardless of which SDK made it.

> This is an independent open source package. It is not affiliated with, endorsed by, or sponsored by Laravel, Laravel LLC, or any AI provider.

## Contents

- [Why this exists](#why-this-exists)
- [This is not a rate limiter](#this-is-not-a-rate-limiter)
- [Requirements](#requirements)
- [Installation](#installation)
- [Observe first, enforce when ready](#observe-first-enforce-when-ready)
- [How it works](#how-it-works)
- [Coverage: Prism, the Http facade, and other SDKs](#coverage-prism-the-http-facade-and-other-sdks)
- [Providers](#providers)
- [The loop breaker](#the-loop-breaker)
- [The spend breaker](#the-spend-breaker)
- [Principals and multi-tenancy](#principals-and-multi-tenancy)
- [Enforcement](#enforcement)
- [Events](#events)
- [Configuration](#configuration)
- [Tuning and rollout](#tuning-and-rollout)
- [What this package does not do](#what-this-package-does-not-do)
- [Testing](#testing)
- [The Laravel Security Audit family](#the-laravel-security-audit-family)

## Why this exists

An agent decides what to do next based on what a model just told it. That is a loop with a condition nobody wrote down. When the condition fails to terminate, the loop does not crash, it bills.

```php
// Nothing here is wrong. Nothing here terminates, either.
while (! $done) {
    $reply = $this->ask($conversation);
    $conversation[] = $reply;
    $done = $this->looksFinished($reply);
}
```

At three in the morning `looksFinished()` returns false on a response shape you did not anticipate, and the loop runs until the provider rate limits you or the card declines. Your rate limiter did not fire, because from its point of view one user made one request. Your cost dashboard noticed the next day.

The same shape appears without agents: a retry wrapper around a flaky call, a queued job that re-dispatches itself, a tenant hammering an endpoint you priced for humans.

This package governs the one place all of those become visible: the outbound HTTP call.

## This is not a rate limiter

| | Rate limiter | Cost dashboard | Circuit breaker |
| --- | --- | --- | --- |
| Counts inbound requests | yes | no | no |
| Counts outbound AI calls | no | after the fact | yes, live |
| Sees a loop inside one request | no | no | yes |
| Per tenant spend anomaly | no | next day | yes, in the window |
| Stops the call | yes | no | yes, when enforcing |

A rate limiter models "how often may this user knock on my door". This models "how much may my own app spend on this user's behalf before something is clearly wrong".

## Requirements

- PHP 8.2, 8.3 or 8.4
- Laravel 12 or 13

No database. Loop counters live in the request lifecycle, spend counters live in your cache.

## Installation

```bash
composer require laravelsecurityaudit/laravel-ai-circuit-breaker
```

The service provider is auto discovered and registers a global HTTP client middleware. There is nothing else to wire up.

## Observe first, enforce when ready

By default the breaker observes. It counts, fires events and logs, but never blocks, so it cannot break a legitimate workload on a threshold you have not tuned yet.

A trip in observe mode leaves this in your log and lets the call through:

```
[2026-08-12 03:14:07] production.WARNING: circuit-breaker tripped
{"reason":"loop","provider":"openai","principal":"tenant:42:user:7"}
```

When you trust the numbers, turn on enforcement:

```dotenv
CIRCUIT_BREAKER_ENFORCE=true
```

Now the same trip opens the circuit for that principal and throws:

```
LaravelSecurityAudit\CircuitBreaker\Exceptions\CircuitOpenException:
AI circuit open (loop) for tenant:42:user:7.
```

The exception carries `$reason` (`loop` or `spend`) and `$principal` as public readonly properties, so a handler can tell the two apart without parsing the message.

> Enforcement requires `enabled` to be true. `CIRCUIT_BREAKER_ENABLED=false` unhooks the middleware entirely, which turns off enforcement with it.

## How it works

On every outbound request the middleware runs four steps in order, and stops at the first one that trips.

1. **Host match.** `ProviderHostRegistry` checks the request host against `circuit-breaker.providers`. A host matches exactly or as a subdomain. Anything else returns immediately, so a call to your own API costs nothing.
2. **Already open?** If this principal's circuit is open (the cooldown has not expired), the request trips straight away with reason `spend`. No counting, no events, just the log line and, when enforcing, the exception.
3. **Loop check.** The request is fingerprinted and tallied. If total calls or repeats of the same fingerprint exceed the limits, `LoopDetected` fires.
4. **Spend check.** Estimated input tokens and a call count are added to the principal's rolling window. If either crosses its ceiling, `CircuitOpened` fires.

Everything after step 1 runs inside a try block. On an internal error, `fail_open` (true by default) lets the real AI call through rather than taking down your feature over a bug in the breaker. A deliberate trip is never swallowed by fail open.

## Coverage: Prism, the Http facade, and other SDKs

The global hook covers every request made through Laravel's `Http` client, which includes the `Http` facade, **Prism** and the official `laravel/ai` SDK.

A client with its own Guzzle stack, for example `openai-php`, is not seen by the global hook. Attach the breaker directly:

```php
use LaravelSecurityAudit\CircuitBreaker\Support\CircuitBreaker;

$client = new \GuzzleHttp\Client(['handler' => CircuitBreaker::stack()]);
```

Or push it onto a stack you already have:

```php
$stack = \GuzzleHttp\HandlerStack::create();
$stack->push(CircuitBreaker::handler());
```

For a client that takes Guzzle options, such as Prism's `withClientOptions()`:

```php
// ...->withClientOptions(CircuitBreaker::clientOptions())
```

## Providers

These hosts are governed out of the box.

| Host | Label |
| --- | --- |
| `api.openai.com` | `openai` |
| `api.anthropic.com` | `anthropic` |
| `generativelanguage.googleapis.com` | `gemini` |
| `api.mistral.ai` | `mistral` |
| `api.groq.com` | `groq` |
| `api.cohere.ai` | `cohere` |
| `api.deepseek.com` | `deepseek` |
| `api.x.ai` | `xai` |

Add your own, including a self hosted gateway:

```php
'providers' => [
    // ...
    'llm.internal.example.com' => 'internal-gateway',
],
```

## The loop breaker

This is the part that catches a runaway agent, and it works within a single request or job lifecycle rather than over a time window. That matters: a loop that fires 400 calls in nine seconds never trips a per minute limit, but it trips this immediately.

Two counters, both in memory:

| Setting | Default | Trips when |
| --- | --- | --- |
| `loop.max_calls_per_request` | 25 | more than 25 AI calls happen in one lifecycle |
| `loop.max_repeats` | 5 | the same call is repeated more than 5 times |

A call is fingerprinted as `sha1(method + host + path + sha1(body))`. Identical bodies produce identical fingerprints, which is exactly what a self recursing agent produces when it stops making progress. `max_repeats` catches that before `max_calls_per_request` does, because a stuck agent repeats before it accumulates.

An agent that legitimately makes many *different* calls in one request only trips the higher total limit. Raise `max_calls_per_request` for a genuinely long chain, and leave `max_repeats` low.

```dotenv
CIRCUIT_BREAKER_MAX_CALLS=25
CIRCUIT_BREAKER_MAX_REPEATS=5
```

The counters live in `RequestTally`, a container singleton. In a long running process (Octane, a queue worker) a singleton outlives one job, so counts can carry over between jobs in the same worker. Call `reset()` between units of work if that matters for your workload:

```php
app(\LaravelSecurityAudit\CircuitBreaker\RequestTally::class)->reset();
```

## The spend breaker

This is the per tenant one. Two counters per principal, kept in your cache with a TTL equal to the window:

| Setting | Default | Trips when |
| --- | --- | --- |
| `spend.max_estimated_tokens` | 200000 | estimated input tokens in the window exceed this |
| `spend.max_calls` | 120 | AI calls in the window exceed this |
| `spend.window_seconds` | 60 | (the window itself) |
| `spend.cooldown_seconds` | 300 | (how long the circuit stays open once tripped) |

```dotenv
CIRCUIT_BREAKER_WINDOW=60
CIRCUIT_BREAKER_MAX_TOKENS=200000
CIRCUIT_BREAKER_MAX_WINDOW_CALLS=120
CIRCUIT_BREAKER_COOLDOWN=300
```

Tokens are estimated from the request body at roughly four characters per token. The outbound request carries no usage numbers, so nothing more precise is available at this point in the lifecycle. This is an anomaly brake, not billing, and the thresholds should be set well above your normal traffic rather than tuned to the cent.

Once tripped and enforcing, the principal's circuit stays open for `cooldown_seconds`. Every call during the cooldown fails fast at step 2, without touching the counters.

Cache keys are `circuit-breaker:{tok|calls|open}:{sha1(principal)}`, so the principal string itself is never stored. Point the breaker at a dedicated store if you do not want it sharing a cache with your application data:

```dotenv
CIRCUIT_BREAKER_CACHE=redis
```

Use a shared store (Redis, Memcached, DynamoDB) in production. On the `array` driver each process counts alone, and on `file` the counters are per server.

## Principals and multi-tenancy

Every call is accounted to a principal string, resolved in this order:

1. The authenticated user, tenant aware: `tenant:{tenant}:user:{id}`
2. The authenticated user with no tenant: `user:{id}`
3. No auth context: `ip:{address}`, or `ip:unknown`

The tenant key is read from the first of these your user model exposes: a `getTenantKey()` method, a `tenantId()` method, a `tenant_id()` method, or a `tenant_id` property.

If your tenancy does not live on the user model, bind your own resolver:

```php
use LaravelSecurityAudit\CircuitBreaker\PrincipalResolver;

$this->app->bind(PrincipalResolver::class, function () {
    return new class extends PrincipalResolver {
        public function resolve(): string
        {
            return 'workspace:'.(Workspace::current()?->id ?? 'none');
        }
    };
});
```

Choosing the principal is the single most important decision here. Account by workspace and one abusive workspace cannot starve the others. Account by user and a workspace can still burn its budget across many users.

## Enforcement

```dotenv
CIRCUIT_BREAKER_ENFORCE=true
```

Restrict where it applies:

```php
'environments' => ['production'],  // null = everywhere
```

Decide what an internal error should do:

```dotenv
CIRCUIT_BREAKER_FAIL_OPEN=true
```

`fail_open` covers errors *inside the breaker*, not trips. A trip is a decision, and it is always honoured. Set it to `false` only if you would rather lose an AI feature than let a call through unmetered.

Handle the exception where you can degrade gracefully:

```php
use LaravelSecurityAudit\CircuitBreaker\Exceptions\CircuitOpenException;

try {
    return $this->summarise($ticket);
} catch (CircuitOpenException $e) {
    report($e);

    return $e->reason === 'loop'
        ? response()->json(['error' => 'This request needed too many steps.'], 422)
        : response()->json(['error' => 'AI temporarily unavailable, try again shortly.'], 429);
}
```

## Events

Both events fire in observe mode and in enforce mode, so a single listener works throughout the rollout.

| Event | Fires when | Carries |
| --- | --- | --- |
| `LoopDetected` | loop limits exceeded | `principal`, `provider`, `fingerprint`, `total`, `repeats` |
| `CircuitOpened` | spend limits exceeded | `principal`, `provider`, `reason`, `totals` (`tokens`, `calls`) |

`totals` is the state of the window at the moment it tripped, which is what you want in an alert: not "a tenant went over" but "a tenant reached 340k tokens across 190 calls in sixty seconds".

```php
use LaravelSecurityAudit\CircuitBreaker\Events\CircuitOpened;
use LaravelSecurityAudit\CircuitBreaker\Events\LoopDetected;

Event::listen(function (LoopDetected $event) {
    Slack::to('#ai-alerts')->send(
        "Loop: {$event->principal} on {$event->provider}, ".
        "{$event->total} calls, {$event->repeats} identical."
    );
});

Event::listen(function (CircuitOpened $event) {
    Slack::to('#ai-alerts')->send(
        "Spend anomaly: {$event->principal} hit {$event->totals['tokens']} ".
        "estimated tokens across {$event->totals['calls']} calls."
    );
});
```

One deliberate gap: a call rejected because the circuit is *already* open fires no event, only the log line. Events mark the transition, not every rejection, so a tenant in a five minute cooldown does not produce five minutes of alerts.

## Configuration

```bash
php artisan vendor:publish --tag=circuit-breaker-config
```

Every environment variable, all optional:

```dotenv
# Observation and events. Also the master switch: false unhooks the middleware.
CIRCUIT_BREAKER_ENABLED=true

# Actually block when a limit trips.
CIRCUIT_BREAKER_ENFORCE=false

# On an internal error inside the breaker, allow the call.
CIRCUIT_BREAKER_FAIL_OPEN=true

# Cache store for the spend window and the open-circuit flag. Empty = default.
CIRCUIT_BREAKER_CACHE=redis

# Loop breaker, within one request or job lifecycle
CIRCUIT_BREAKER_MAX_CALLS=25
CIRCUIT_BREAKER_MAX_REPEATS=5

# Spend breaker, per principal per rolling window
CIRCUIT_BREAKER_WINDOW=60
CIRCUIT_BREAKER_MAX_TOKENS=200000
CIRCUIT_BREAKER_MAX_WINDOW_CALLS=120
CIRCUIT_BREAKER_COOLDOWN=300
```

`environments` and `providers` have no environment variable and are set in the published config file.

## Tuning and rollout

A rollout that does not page anyone:

1. Install and leave enforcement off. The defaults are already conservative.
2. Listen for `LoopDetected` and `CircuitOpened` and route them somewhere you will actually read.
3. Run for a week. Every event in that week is either a real problem you did not know about, or a threshold set too low for your workload.
4. Raise the limits that produced noise. Do not raise `max_repeats`: a legitimate workload rarely sends the identical body six times.
5. Turn on `CIRCUIT_BREAKER_ENFORCE` in production.

Rough starting points if the defaults do not fit:

| Workload | `max_calls_per_request` | `max_repeats` | `max_estimated_tokens` |
| --- | --- | --- | --- |
| One AI call per user action | 5 | 3 | 50000 |
| Multi step agent | 25 (default) | 5 (default) | 200000 (default) |
| Long research chains | 100 | 5 | 1000000 |

## What this package does not do

- **It does not read responses.** Real token usage arrives in the response body; this breaker decides before the call goes out. Estimates are input side only, and output tokens (usually the expensive half) are not counted at all.
- **The window is a fixed TTL, not a true sliding window.** Counters expire as a group when the key does, so a burst spanning a boundary is counted across two windows. This is intentional: a sliding window costs more to keep than the precision is worth for an anomaly brake.
- **The token estimate is a heuristic.** Four characters per token is close enough for English prose and wrong for code, CJK text and base64. Set thresholds with headroom.
- **It does not know what a call is worth.** A cheap model and an expensive one count the same. If your pricing varies wildly by model, account for that in the threshold or split traffic across principals.
- **It cannot see a call made outside your app.** A request sent from your frontend straight to a provider never reaches this middleware.
- **It is not a substitute for a provider side budget.** Set a hard spend cap in your provider dashboard too. This is the fast local brake, not the last line.

## Testing

```bash
composer test      # phpunit
composer analyse   # phpstan / larastan
composer format    # pint
```

The suite runs against PHP 8.2, 8.3 and 8.4 on Laravel 12 and 13.

## Security

Found a vulnerability in this package? See [SECURITY.md](SECURITY.md). Please do not open a public issue.

## The Laravel Security Audit family

One detection engine, guarding every place data leaves your app.

| Package | What it guards |
| --- | --- |
| [laravel-secret-scanner](https://packagist.org/packages/laravelsecurityaudit/laravel-secret-scanner) | Shared secret and PII detection engine (the core) |
| [laravel-mail-guard](https://packagist.org/packages/laravelsecurityaudit/laravel-mail-guard) | Outgoing Laravel mail |
| [laravel-ai-egress-guard](https://packagist.org/packages/laravelsecurityaudit/laravel-ai-egress-guard) | Outbound AI provider traffic |
| [laravel-ai-lint](https://packagist.org/packages/laravelsecurityaudit/laravel-ai-lint) | Static analysis: leaked AI keys and unsafe AI wiring |
| **laravel-ai-circuit-breaker** (this package) | Runaway AI loops and spend |
| [laravel-ai-ledger](https://packagist.org/packages/laravelsecurityaudit/laravel-ai-ledger) | GDPR Article 30 processing ledger for AI traffic |

## License

The MIT License (MIT). See [LICENSE](LICENSE).
