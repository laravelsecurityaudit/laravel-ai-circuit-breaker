# Changelog

All notable changes to `laravel-ai-circuit-breaker` are documented here.

## 0.1.0 - unreleased

- Loop breaker: detects a runaway agent within one request lifecycle (total AI calls and repeated identical calls).
- Spend-anomaly circuit breaker: per-principal estimated-token and call accounting over a rolling window, with a cooldown once the circuit opens.
- Multi-tenant principal resolution (authenticated user and tenant, falling back to client IP).
- Observe by default, opt-in enforcement; fail-open on internal error; domain events for SIEM.
- Attachable Guzzle handler for clients with their own stack (openai-php).
