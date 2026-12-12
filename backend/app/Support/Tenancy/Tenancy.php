<?php

namespace App\Support\Tenancy;

use RuntimeException;

/**
 * Knows the organisation every request and command works in. With the in-between form (ADR 0011) that is
 * always the single row in `tenants`; the id is read once per application instance.
 */
final class Tenancy
{
    private ?string $tenantId = null;

    public function id(): string
    {
        if ($this->tenantId !== null) {
            return $this->tenantId;
        }

        $id = Tenant::query()->orderBy('created_at')->value('id');
        if (! is_string($id)) {
            throw new RuntimeException('No organisation found: run the migrations first.');
        }

        return $this->tenantId = $id;
    }

    /** Forgets the cached id (tests that rebuild the database). */
    public function forget(): void
    {
        $this->tenantId = null;
    }
}
