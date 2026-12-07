<?php

namespace App\Modules\Access;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class StaffController
{
    public function index(Request $request, StaffRoleCatalogue $catalogue): JsonResponse
    {
        $roles = collect($catalogue->definitions());

        return response()->json([
            'data' => User::query()->select(['id', 'name', 'email', 'active', 'is_administrator'])
                ->selectRaw('exists (select 1 from staff_invitations where staff_invitations.user_id = users.id) as invitation_pending')
                ->withCasts(['invitation_pending' => 'boolean'])->orderBy('name')->get(),
            'roles' => $roles->map(fn (array $role) => $role['scope']),
            'permissions' => $roles->map(fn (array $role) => $role['permissions']),
            'custom_roles' => $roles->filter(fn (array $role): bool => isset($role['name'])),
            'assignable_permissions' => $request->user()->is_administrator
                ? collect(['installation', 'branch', 'department'])->mapWithKeys(fn (string $scope): array => [$scope => $catalogue->assignablePermissions($scope)])
                : [],
            'grants' => DB::table('staff_grants')->whereNull('revoked_at')->orderBy('id')->get(),
        ]);
    }

    public function invite(Request $request): JsonResponse
    {
        abort_if(config('mail.mailers.'.config('mail.default').'.transport') === 'log', 503, 'Configure email delivery before inviting staff.');
        if (is_string($request->input('email'))) {
            $request->merge(['email' => Str::lower($request->input('email'))]);
        }
        $values = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
        ]);

        [$user, $token] = DB::transaction(function () use ($request, $values): array {
            DB::table('organisation_settings')->where('id', 1)->lockForUpdate()->firstOrFail();
            $user = User::query()->where('email', $values['email'])->first();
            if ($user !== null && ! DB::table('staff_invitations')->where('user_id', $user->id)->exists()) {
                throw ValidationException::withMessages(['email' => 'This email already belongs to a staff account.']);
            }
            if ($user === null) {
                $user = new User([...$values, 'password' => Str::random(64)]);
                $user->forceFill(['active' => false])->save();
            }

            $token = Str::random(64);
            DB::table('staff_invitations')->updateOrInsert(['user_id' => $user->id], [
                'token_hash' => hash('sha256', $token), 'expires_at' => now()->addDay(),
            ]);
            $this->audit($request, 'staff.invited', $user->id);

            return [$user, $token];
        });

        $url = rtrim(config('app.url'), '/').'/accept-invitation#'.$token;
        try {
            Mail::raw("You were invited to Yaandu CX. This link expires in 24 hours.\n\n".$url,
                fn ($message) => $message->to($user->email)->subject('Yaandu CX staff invitation'));
        } catch (TransportExceptionInterface) {
            return response()->json(['message' => 'Email delivery failed. Retry the invitation after checking mail settings.'], 503);
        }

        return response()->json(['message' => 'Invitation sent.', 'id' => $user->id], 201);
    }

    public function accept(Request $request): JsonResponse
    {
        $values = $request->validate([
            'token' => ['required', 'string', 'size:64'],
            'password' => ['required', 'confirmed', Password::min(12)],
        ]);

        DB::transaction(function () use ($values): void {
            $invitation = DB::table('staff_invitations')->where('token_hash', hash('sha256', $values['token']))
                ->where('expires_at', '>', now())->lockForUpdate()->first();
            if ($invitation === null) {
                throw ValidationException::withMessages(['token' => 'This invitation is invalid or has expired.']);
            }

            $user = User::query()->findOrFail($invitation->user_id);
            $user->forceFill(['active' => true, 'email_verified_at' => now(), 'password' => $values['password']])->save();
            DB::table('staff_invitations')->where('id', $invitation->id)->delete();
        });

        return response()->json(['message' => 'Invitation accepted.']);
    }

    public function status(Request $request, int $user): JsonResponse
    {
        $values = $request->validate(['active' => ['required', 'boolean']]);
        DB::transaction(function () use ($request, $user, $values): void {
            $staff = User::query()->lockForUpdate()->findOrFail($user);
            abort_if($staff->is_administrator || $request->user()->id === $staff->id, 403);
            abort_if(DB::table('staff_invitations')->where('user_id', $user)->exists(), 409, 'This staff member has a pending invitation.');
            $staff->forceFill($values)->save();
            if (! $values['active']) {
                DB::table('sessions')->where('user_id', $user)->delete();
            }
            $this->audit($request, $values['active'] ? 'staff.activated' : 'staff.deactivated', $user);
        });

        return response()->json(['message' => 'Staff status saved.']);
    }

    public function saveRole(Request $request, StaffRoleCatalogue $catalogue, ?string $role = null): JsonResponse
    {
        abort_unless($request->user()->is_administrator, 403);

        return DB::transaction(function () use ($request, $catalogue, $role): JsonResponse {
            $existing = $role === null ? null : DB::table('custom_staff_roles')->where('key', $role)->lockForUpdate()->first();
            abort_if($role !== null && $existing === null, 404);
            $scope = $existing?->scope ?? $request->input('scope');
            $values = $request->validate([
                'name' => ['required', 'string', 'max:80'],
                'scope' => $existing === null ? ['required', Rule::in(['installation', 'branch', 'department'])] : ['prohibited'],
                'permissions' => ['required', 'array', 'min:1', 'max:60'],
                'permissions.*' => ['required', 'string', 'distinct', Rule::in($catalogue->assignablePermissions(is_string($scope) ? $scope : ''))],
            ]);

            $fields = [
                'name' => $values['name'],
                'permissions' => json_encode(array_values($values['permissions']), JSON_THROW_ON_ERROR),
                'updated_at' => now(),
            ];
            if ($existing === null) {
                $key = 'custom_'.strtolower((string) Str::ulid());
                $id = DB::table('custom_staff_roles')->insertGetId([
                    ...$fields, 'key' => $key, 'scope' => $values['scope'], 'created_at' => now(),
                ]);
            } else {
                $key = $existing->key;
                $id = $existing->id;
                DB::table('custom_staff_roles')->where('id', $id)->update($fields);
            }
            $this->audit($request, $existing === null ? 'staff.role.created' : 'staff.role.updated', $id);

            return response()->json(['key' => $key], $existing === null ? 201 : 200);
        });
    }

    public function grant(Request $request, StaffRoleCatalogue $catalogue, int $user): JsonResponse
    {
        $roles = $catalogue->definitions();
        $values = $request->validate([
            'role' => ['required', Rule::in(array_keys($roles))],
            'branch_id' => ['nullable', 'integer', Rule::exists('branches', 'id')],
            'department_id' => ['nullable', 'integer', Rule::exists('departments', 'id')->where('branch_id', (int) $request->input('branch_id'))],
            'expires_at' => ['nullable', 'date', 'after:now', 'before:1 year'],
        ]);
        $branch = $values['branch_id'] ?? null;
        $department = $values['department_id'] ?? null;
        $scope = $roles[$values['role']]['scope'];
        if (match ($scope) {
            'installation' => $branch !== null || $department !== null,
            'branch' => $branch === null || $department !== null,
            default => $branch === null || $department === null,
        }) {
            throw ValidationException::withMessages(['role' => 'Select the branch and department scope required by this role.']);
        }

        DB::transaction(function () use ($request, $user, $values, $branch, $department): void {
            User::query()->lockForUpdate()->findOrFail($user);
            $match = DB::table('staff_grants')->where('user_id', $user)->where('role', $values['role'])
                ->where('branch_id', $branch)->where('department_id', $department)->whereNull('revoked_at')
                ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()));
            if ($match->exists()) {
                throw ValidationException::withMessages(['role' => 'This staff member already has an active matching role grant.']);
            }
            $id = DB::table('staff_grants')->insertGetId([
                'user_id' => $user, 'role' => $values['role'], 'branch_id' => $branch, 'department_id' => $department,
                'expires_at' => isset($values['expires_at']) ? Carbon::parse($values['expires_at'])->utc() : null,
            ]);
            $this->audit($request, 'staff.grant.created', $id);
        });

        return response()->json(['message' => 'Role granted.'], 201);
    }

    public function delegate(Request $request, int $grant): JsonResponse
    {
        $values = $request->validate([
            'user_id' => ['required', 'integer', Rule::exists('users', 'id')->where('active', true)],
            'expires_at' => ['required', 'date', 'after:now', 'before:30 days'],
        ]);

        DB::transaction(function () use ($request, $grant, $values): void {
            $source = DB::table('staff_grants')->where('id', $grant)->whereNull('revoked_at')
                ->whereNull('delegated_from_id')->lockForUpdate()->firstOrFail();
            $expiry = Carbon::parse($values['expires_at'])->utc();
            if ($source->branch_id === null || (int) $source->user_id === (int) $values['user_id']
                || ($source->expires_at !== null && $expiry->gt(Carbon::parse($source->expires_at)))) {
                throw ValidationException::withMessages(['expires_at' => 'Choose a different staff member and a date within the active scoped grant.']);
            }
            $id = DB::table('staff_grants')->insertGetId([
                'user_id' => $values['user_id'], 'role' => $source->role,
                'branch_id' => $source->branch_id, 'department_id' => $source->department_id,
                'delegated_from_id' => $source->id, 'expires_at' => $expiry,
            ]);
            $this->audit($request, 'staff.grant.delegated', $id);
        });

        return response()->json(['message' => 'Temporary delegation granted.'], 201);
    }

    public function revoke(Request $request, int $grant): JsonResponse
    {
        DB::transaction(function () use ($request, $grant): void {
            abort_unless(DB::table('staff_grants')->where('id', $grant)->whereNull('revoked_at')->update(['revoked_at' => now()]), 404);
            $this->audit($request, 'staff.grant.revoked', $grant);
        });

        return response()->json(['message' => 'Role revoked.']);
    }

    public function preferences(Request $request): JsonResponse
    {
        $values = $request->validate([
            'preferred_locale' => ['required', Rule::in(['en', 'ta'])],
            'email_notifications' => ['required', 'boolean'],
        ]);
        $request->user()->forceFill($values)->save();

        return response()->json(['message' => 'Preferences saved.']);
    }

    private function audit(Request $request, string $action, int $resource): void
    {
        DB::table('audit_events')->insert([
            'actor_id' => $request->user()->id, 'action' => $action, 'resource_id' => (string) $resource,
            'changed_fields' => '[]', 'occurred_at' => now(),
        ]);
    }
}
