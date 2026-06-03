<?php

namespace App\Support;

/**
 * Holds the active tenant (provider) for the current request/console context.
 *
 * Bound as a container singleton in AppServiceProvider. The ResolveProvider
 * middleware populates it from the authenticated user's provider_id. The
 * BelongsToProvider global scope reads id() to filter tenant-owned queries.
 *
 * A null id means "no current provider" — i.e. a platform super-admin (or a
 * console/queue context). In that case the global scope is NOT applied, so
 * super-admins and background jobs can see across all tenants.
 */
class CurrentProvider
{
    protected ?int $id = null;

    /**
     * The active provider id, or null for super-admin / console context.
     */
    public function id(): ?int
    {
        return $this->id;
    }

    /**
     * Set the active provider id. Pass null to clear (super-admin context).
     */
    public function set(?int $id): static
    {
        $this->id = $id;

        return $this;
    }

    /**
     * True when there is no bound provider (platform super-admin / console),
     * meaning tenant scoping is bypassed.
     */
    public function isSuperAdmin(): bool
    {
        return $this->id === null;
    }

    /**
     * True when a concrete provider is bound (a tenant request).
     */
    public function isResolved(): bool
    {
        return $this->id !== null;
    }
}
