<?php

namespace App\Modules\Access;

use Illuminate\Support\Facades\DB;

class StaffRoleCatalogue
{
    public function definitions(): array
    {
        $custom = DB::table('custom_staff_roles')->orderBy('name')->get()->mapWithKeys(fn (object $role): array => [
            $role->key => [
                'scope' => $role->scope,
                'permissions' => json_decode($role->permissions, true, flags: JSON_THROW_ON_ERROR),
                'name' => $role->name,
            ],
        ])->all();

        return config('staff_roles') + $custom;
    }

    public function assignablePermissions(string $scope): array
    {
        $permissions = collect(config('staff_roles'))
            ->filter(fn (array $role): bool => match ($scope) {
                'installation' => true,
                'branch' => $role['scope'] !== 'installation',
                default => $role['scope'] === 'department',
            })
            ->pluck('permissions')->flatten()->unique()
            ->reject(fn (string $permission): bool => $permission === 'organisation.manage');

        return $permissions->sort()->values()->all();
    }
}
