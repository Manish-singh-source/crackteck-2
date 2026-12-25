<?php

namespace App\Services\Accounts;

use App\Support\PanelPermission;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Which branch's accounts the logged-in staff member may see. */
class AccountsAccess
{
    public static function isSuper(): bool
    {
        return PanelPermission::isSuperAdmin(auth('staff_web')->user());
    }

    /** id => name of the active branches. */
    public static function branches(): Collection
    {
        return DB::table('branches')->where('status', 'active')->orderBy('id')->pluck('name', 'id');
    }

    /** Branch of records that have no other branch: the default warehouse's branch. */
    public static function defaultBranchId(): ?int
    {
        $id = DB::table('warehouses')->join('branches', 'branches.id', '=', 'warehouses.branch_id')
            ->where('warehouses.default_warehouse', 'yes')->value('branches.id') ?? DB::table('branches')->min('id');

        return $id ? (int) $id : null;
    }

    /** The only branch this person may see. null = every branch (Super Admin); 0 = no branch given yet. */
    public static function lockedBranch(): ?int
    {
        if (self::isSuper()) {
            return null;
        }
        if ($own = auth('staff_web')->user()?->branch_id) {
            return (int) $own;
        }
        $branches = self::branches();

        // With a single branch there is nothing to separate.
        return $branches->count() === 1 ? (int) $branches->keys()->first() : 0;
    }

    /** Branch for a new record: the person's own branch, or the one a Super Admin picked. */
    public static function branchForNew(mixed $chosen): ?int
    {
        $locked = self::lockedBranch();
        abort_if($locked === 0, 403, 'Your account has no branch yet. Ask the Super Admin to set it in Accounts > Branch setup.');

        return $locked ?? ($chosen ? (int) $chosen : self::defaultBranchId());
    }
}
