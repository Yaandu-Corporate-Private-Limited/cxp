<?php

namespace App\Modules\Access;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class StaffAccess
{
    public function verified(User $user): bool
    {
        return $user->active && $user->hasEnabledTwoFactorAuthentication()
            && request()->hasSession()
            && hash_equals($user->mfaFingerprint(), (string) request()->session()->get('staff.mfa_fingerprint'));
    }

    public function canSubscribeToNotices(User $user): bool
    {
        return $this->verified($user) && ($user->is_administrator || $this->grantQuery([
            'ticket.view', 'ticket.view_assigned', 'sla.escalation.4', 'recognition.receive', 'report.schedule',
        ])->where('grant.user_id', $user->id)->exists());
    }

    public function allows(User $user, string $permission, ?int $branch = null, ?int $department = null): bool
    {
        if (! $this->verified($user)) {
            return false;
        }

        return $user->is_administrator || $this->grants($user, $permission)->contains(
            fn (object $grant): bool => ($grant->branch_id === null || (int) $grant->branch_id === $branch)
                && ($grant->department_id === null || (int) $grant->department_id === $department)
        );
    }

    public function scope(User $user, Builder $query, string $branchColumn, ?string $departmentColumn, string $permission): Builder
    {
        if (! $this->verified($user)) {
            return $query->whereRaw('1 = 0');
        }
        if ($user->is_administrator) {
            return $query;
        }
        $grants = $this->grants($user, $permission);
        if ($grants->contains(fn (object $grant): bool => $grant->branch_id === null)) {
            return $query;
        }

        return $query->where(function (Builder $where) use ($grants, $branchColumn, $departmentColumn): void {
            $where->whereRaw('1 = 0');
            foreach ($grants as $grant) {
                $where->orWhere(function (Builder $scope) use ($grant, $branchColumn, $departmentColumn): void {
                    $scope->where($branchColumn, $grant->branch_id);
                    if ($departmentColumn !== null && $grant->department_id !== null) {
                        $scope->where($departmentColumn, $grant->department_id);
                    }
                });
            }
        });
    }

    public function eligibleUsers(string|array $permission, int $branch, ?int $department = null, bool $includeAdministrator = true): Collection
    {
        $holders = $this->grantQuery($permission)
            ->where(fn (Builder $scope) => $scope->whereNull('grant.branch_id')->orWhere('grant.branch_id', $branch))
            ->where(fn (Builder $scope) => $scope->whereNull('grant.department_id')->orWhere('grant.department_id', $department))
            ->select('grant.user_id');

        return DB::table('users')->where('active', true)->where(function (Builder $query) use ($holders, $includeAdministrator): void {
            $query->whereIn('id', $holders);
            if ($includeAdministrator) {
                $query->orWhere('is_administrator', true);
            }
        })->orderBy('name')->orderBy('id')->get(['id', 'name']);
    }

    public function mayReceiveTicketNotice(int $userId, object $ticket, bool $executiveEscalation): bool
    {
        if (DB::table('users')->where('id', $userId)->where('active', true)->where('is_administrator', true)->exists()) {
            return true;
        }

        $permissions = $executiveEscalation ? ['ticket.view', 'sla.escalation.4'] : ['ticket.view'];
        if ((int) $ticket->assignee_id === $userId) {
            $permissions[] = 'ticket.view_assigned';
        }

        return $this->grantQuery($permissions)->where('grant.user_id', $userId)
            ->where(fn (Builder $scope) => $scope->whereNull('grant.branch_id')->orWhere('grant.branch_id', $ticket->branch_id))
            ->where(fn (Builder $scope) => $scope->whereNull('grant.department_id')->orWhere('grant.department_id', $ticket->department_id))
            ->exists();
    }

    public function rolesFor(User $user, string $permission): array
    {
        if (! $this->verified($user)) {
            return [];
        }

        return $this->grantQuery($permission)->where('grant.user_id', $user->id)->distinct()->pluck('grant.role')->all();
    }

    private function grants(User $user, string $permission): Collection
    {
        $request = request();
        $key = self::class.'.'.$user->id.'.'.$permission;
        $read = $request->isMethod('GET') && $request->route() !== null;
        if ($read && $request->attributes->has($key)) {
            return $request->attributes->get($key);
        }

        $grants = $this->grantQuery($permission)->where('grant.user_id', $user->id)->get(['grant.branch_id', 'grant.department_id']);
        if ($read) {
            $request->attributes->set($key, $grants);
        }

        return $grants;
    }

    private function grantQuery(string|array $permission): Builder
    {
        $roles = array_keys(array_filter(app(StaffRoleCatalogue::class)->definitions(), fn (array $role): bool => array_intersect((array) $permission, $role['permissions']) !== []));

        return DB::table('staff_grants as grant')
            ->join('users as grantee', 'grantee.id', '=', 'grant.user_id')
            ->leftJoin('staff_grants as source', 'source.id', '=', 'grant.delegated_from_id')
            ->leftJoin('users as delegator', 'delegator.id', '=', 'source.user_id')
            ->leftJoin('branches as branch', 'branch.id', '=', 'grant.branch_id')
            ->leftJoin('departments as department', 'department.id', '=', 'grant.department_id')
            ->where('grantee.active', true)->whereIn('grant.role', $roles)->whereNull('grant.revoked_at')
            ->where(fn (Builder $where) => $where->whereNull('grant.expires_at')->orWhere('grant.expires_at', '>', now()))
            ->where(fn (Builder $where) => $where->whereNull('grant.branch_id')->orWhere('branch.active', true))
            ->where(fn (Builder $where) => $where->whereNull('grant.department_id')->orWhere('department.active', true))
            ->where(fn (Builder $where) => $where->whereNull('grant.delegated_from_id')->orWhere(
                fn (Builder $delegation) => $delegation->whereNull('source.revoked_at')->where('delegator.active', true)
                    ->where(fn (Builder $valid) => $valid->whereNull('source.expires_at')->orWhere('source.expires_at', '>', now()))
            ));
    }
}
