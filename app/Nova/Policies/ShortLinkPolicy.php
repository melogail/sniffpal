<?php

namespace App\Nova\Policies;

use App\Models\Admin;
use App\Nova\ShortLink as ShortLinkResource;

/**
 * Authorization for the ShortLink resource, on the `admin` guard.
 *
 * Nova's built-in delete is off (`delete` returns false), so a link that was
 * tapped or brought members cannot go in one click or through the bulk bar. Only
 * App\Nova\Actions\DeleteShortLink may delete one, behind its own check; see
 * .ai/rules/nova-policies.md.
 */
class ShortLinkPolicy
{
    public function viewAny(Admin $admin): bool
    {
        return true;
    }

    public function view(Admin $admin, ShortLinkResource $resource): bool
    {
        return true;
    }

    public function create(Admin $admin): bool
    {
        return true;
    }

    public function update(Admin $admin, ShortLinkResource $resource): bool
    {
        return true;
    }

    public function delete(Admin $admin, ShortLinkResource $resource): bool
    {
        return false;
    }

    /**
     * True, which is what lets DeleteShortLink past the `delete` refusal.
     */
    public function runDestructiveAction(Admin $admin, ShortLinkResource $resource): bool
    {
        return true;
    }

    public function restore(Admin $admin, ShortLinkResource $resource): bool
    {
        return false;
    }

    public function forceDelete(Admin $admin, ShortLinkResource $resource): bool
    {
        return false;
    }
}
