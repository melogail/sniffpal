<?php

namespace App\Nova\Policies;

use App\Models\Admin;
use App\Nova\Campaign as CampaignResource;

/**
 * Authorization for the Campaign resource, on the `admin` guard.
 *
 * Nova's built-in delete is off (`delete` returns false), so a campaign that
 * still has short links cannot go in one click or through the bulk bar. Only
 * App\Nova\Actions\DeleteCampaign may delete one, behind its own check; see
 * .ai/rules/nova-policies.md.
 */
class CampaignPolicy
{
    public function viewAny(Admin $admin): bool
    {
        return true;
    }

    public function view(Admin $admin, CampaignResource $resource): bool
    {
        return true;
    }

    public function create(Admin $admin): bool
    {
        return true;
    }

    public function update(Admin $admin, CampaignResource $resource): bool
    {
        return true;
    }

    public function delete(Admin $admin, CampaignResource $resource): bool
    {
        return false;
    }

    /**
     * True, which is what lets DeleteCampaign past the `delete` refusal.
     */
    public function runDestructiveAction(Admin $admin, CampaignResource $resource): bool
    {
        return true;
    }

    public function restore(Admin $admin, CampaignResource $resource): bool
    {
        return false;
    }

    public function forceDelete(Admin $admin, CampaignResource $resource): bool
    {
        return false;
    }
}
