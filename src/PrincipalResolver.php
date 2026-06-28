<?php

namespace LaravelSecurityAudit\CircuitBreaker;

use Throwable;

/**
 * Resolves the principal an AI call is accounted to: the authenticated user
 * (tenant-aware when the model exposes a tenant key), otherwise the client IP.
 * Bind your own implementation to customise multi-tenant fingerprinting.
 */
class PrincipalResolver
{
    public function resolve(): string
    {
        try {
            $user = auth()->user();

            if ($user !== null) {
                $tenant = $this->tenantOf($user);
                $id = $user->getAuthIdentifier();

                return ($tenant !== null ? 'tenant:'.$tenant.':' : '').'user:'.(is_scalar($id) ? (string) $id : 'unknown');
            }
        } catch (Throwable) {
            // No auth context; fall through to IP.
        }

        try {
            $ip = request()->ip();
        } catch (Throwable) {
            $ip = null;
        }

        return 'ip:'.($ip ?? 'unknown');
    }

    private function tenantOf(object $user): ?string
    {
        foreach (['getTenantKey', 'tenantId', 'tenant_id'] as $accessor) {
            if (method_exists($user, $accessor)) {
                $value = $user->{$accessor}();

                return is_scalar($value) ? (string) $value : null;
            }
        }

        if (isset($user->tenant_id) && is_scalar($user->tenant_id)) {
            return (string) $user->tenant_id;
        }

        return null;
    }
}
