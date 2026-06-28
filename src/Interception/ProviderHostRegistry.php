<?php

namespace LaravelSecurityAudit\CircuitBreaker\Interception;

/**
 * Decides whether an outbound request is headed to a governed AI provider.
 */
class ProviderHostRegistry
{
    /**
     * @param  array<string, string>  $providers  host => label
     */
    public function __construct(private readonly array $providers = []) {}

    public function match(string $host): ?string
    {
        $host = strtolower($host);

        foreach ($this->providers as $configured => $label) {
            $configured = strtolower((string) $configured);

            if ($configured === '') {
                continue;
            }

            if ($host === $configured || str_ends_with($host, '.'.$configured)) {
                return (string) $label;
            }
        }

        return null;
    }
}
