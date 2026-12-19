<?php

namespace Tests\Feature\Api\Concerns;

use AdAstra\Models\Role;
use AdAstra\Models\User;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;

/**
 * Shared actors for API feature tests.
 */
trait AuthenticatesApiUsers
{
    /**
     * Authenticate as a super admin, who passes every Gate check.
     */
    protected function actingAsSuperAdmin(): User
    {
        $role = Role::query()->firstOrCreate(['name' => 'super admin', 'guard_name' => 'web']);
        $user = User::factory()->create();
        $user->assignRole($role);

        Sanctum::actingAs($user, ['*']);

        return $user;
    }

    /**
     * Authenticate as a user holding none of the given permissions. The
     * permission rows are created (but not granted) so Gate checks resolve to
     * false rather than throwing PermissionDoesNotExist.
     *
     * @param list<string> $permissions
     */
    protected function actingAsUserWithout(array $permissions): User
    {
        foreach ($permissions as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }

        $user = User::factory()->create();

        Sanctum::actingAs($user, ['*']);

        return $user;
    }
}
