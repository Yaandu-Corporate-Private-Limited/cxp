<?php

namespace App\Modules\Access;

use Illuminate\Support\Facades\DB;

class StaffRoleCatalogue
{
    public function definitions(): array
    {
        $definitions = config('staff_roles');
        foreach (DB::table('custom_staff_roles')->orderBy('name')->get() as $role) {
            if ($role->retired_at !== null) {
                unset($definitions[$role->key]);

                continue;
            }
            $definitions[$role->key] = [
                'scope' => $role->scope,
                'permissions' => json_decode($role->permissions, true, flags: JSON_THROW_ON_ERROR),
                'name' => $role->name,
            ];
        }

        return $definitions;
    }

    public function editablePermissions(string $role, string $scope): array
    {
        $original = config('staff_roles')[$role]['permissions'] ?? [];

        return array_values(array_unique([...$this->assignablePermissions($scope), ...$original]));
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
