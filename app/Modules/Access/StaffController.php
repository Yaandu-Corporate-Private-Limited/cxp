<?php

namespace App\Modules\Access;

use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class StaffController
{
    public function index(Request $request, StaffRoleCatalogue $catalogue): JsonResponse
    {
        return $this->listing($request, $catalogue, null);
    }

    public function directory(Request $request, StaffRoleCatalogue $catalogue): JsonResponse
    {
        $filters = $request->validate([
            'page' => ['required', 'integer', 'min:1'],
            'search' => ['nullable', 'string', 'max:254'],
            'status' => ['nullable', Rule::in(['Active', 'Inactive', 'Invited'])],
            'selected' => ['nullable', 'integer', 'min:1'],
            'metadata' => ['sometimes', 'boolean'],
            'delegates' => ['sometimes', 'boolean'],
        ]);
        if ($filters['delegates'] ?? false) {
            return response()->json(['data' => User::query()->where('active', true)->orderBy('name')->get(['id', 'name'])]);
        }

        return $this->listing($request, $catalogue, $filters);
    }

    private function listing(Request $request, StaffRoleCatalogue $catalogue, ?array $filters): JsonResponse
    {
        $invite = 'exists (select 1 from staff_invitations where staff_invitations.user_id = users.id)';
        $users = User::query()->select(['id', 'name', 'email', 'active', 'is_administrator'])
            ->selectRaw($invite.' as invitation_pending')->withCasts(['invitation_pending' => 'boolean']);
        $query = (clone $users)->orderBy('name')->orderBy('id');
        $grants = DB::table('staff_grants')->whereNull('revoked_at');
        $extra = [];
        if ($filters !== null) {
            if ($filters['status'] ?? null) {
                if ($filters['status'] === 'Invited') {
                    $query->whereRaw($invite);
                } else {
                    $query->whereRaw('not '.$invite)->where('active', $filters['status'] === 'Active');
                }
            }
            if (($filters['search'] ?? '') !== '') {
                $term = '%'.strtr(Str::lower($filters['search']), ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
                $query->where(fn ($where) => $where->whereRaw("lower(name) like ? escape '!'", [$term])
                    ->orWhereRaw("lower(email) like ? escape '!'", [$term]));
            }
            $page = $query->paginate(10, ['*'], 'page', $filters['page']);
            $data = $page->items();
            $ids = $page->getCollection()->pluck('id');
            $selected = isset($filters['selected']) ? $users->find($filters['selected']) : null;
            $extra = ['total' => $page->total(), 'selected' => $selected];
            if ($filters['metadata'] ?? false) {
                $extra['role_counts'] = (clone $grants)->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
                    ->groupBy('role')->selectRaw('role, count(*) as total')->pluck('total', 'role');
            }
            $grants->whereIn('user_id', $selected ? $ids->push($selected->id) : $ids);
        } else {
            $data = $query->get();
        }
        $payload = $extra + ['data' => $data, 'grants' => $grants->orderBy('id')->get()];
        if ($filters !== null && ! ($filters['metadata'] ?? false)) {
            return response()->json($payload);
        }
        $roles = collect($catalogue->definitions());

        return response()->json($payload + [
            'roles' => $roles->map(fn (array $role) => $role['scope']),
            'permissions' => $roles->map(fn (array $role) => $role['permissions']),
            'custom_roles' => $roles->filter(fn (array $role, string $key): bool => isset($role['name']) && ! array_key_exists($key, config('staff_roles'))),
            'role_names' => $roles->filter(fn (array $role): bool => isset($role['name']))->map(fn (array $role): string => $role['name']),
            'assignable_permissions' => $request->user()->is_administrator
                ? collect(['installation', 'branch', 'department'])->mapWithKeys(fn (string $scope): array => [$scope => $catalogue->assignablePermissions($scope)])
                : [],
            'editable_permissions' => $request->user()->is_administrator
                ? $roles->map(fn (array $role, string $key): array => $catalogue->editablePermissions($key, $role['scope']))
                : [],
        ]);
    }

    public function create(Request $request, StaffRoleCatalogue $catalogue): JsonResponse
    {
        if (is_string($request->input('email'))) {
            $request->merge(['email' => Str::lower($request->input('email'))]);
        }
        $values = $request->validate($this->accountRules());
        $user = DB::transaction(function () use ($request, $values, $catalogue): User {
            $this->lockStaffChanges();

            return $this->createAccount($request, $values, $this->validateGrant($request->all(), $catalogue->definitions()));
        });

        return response()->json(['message' => 'Staff account created.', 'id' => $user->id], 201);
    }

    public function bulkCreate(Request $request, StaffRoleCatalogue $catalogue): JsonResponse
    {
        $batch = $request->validate(['accounts' => ['required', 'array', 'list', 'min:1', 'max:50']])['accounts'];
        foreach ($batch as &$row) {
            if (is_array($row) && is_string($row['email'] ?? null)) {
                $row['email'] = Str::lower(trim($row['email']));
            }
        }
        unset($row);
        $rules = ['accounts.*' => ['required', 'array:name,email,password,password_confirmation,role,branch_id,department_id']];
        foreach ($this->accountRules() as $field => $validators) {
            $rules['accounts.*.'.$field] = $validators;
        }
        $rules['accounts.*.email'][] = 'distinct';
        Validator::make(['accounts' => $batch], $rules)->validate();

        try {
            $ids = DB::transaction(function () use ($request, $batch, $catalogue): array {
                $this->lockStaffChanges();
                $roles = $catalogue->definitions();
                $ids = [];
                foreach ($batch as $index => $row) {
                    try {
                        $values = array_intersect_key($row, array_flip(['name', 'email', 'password']));
                        $ids[] = $this->createAccount($request, $values, $this->validateGrant($row, $roles))->id;
                    } catch (ValidationException $failure) {
                        throw ValidationException::withMessages(collect($failure->errors())
                            ->mapWithKeys(fn (array $messages, string $field): array => ["accounts.$index.$field" => $messages])->all());
                    }
                }

                return $ids;
            }, attempts: 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['accounts' => 'An email already belongs to a staff account. Check the batch and try again.']);
        }

        return response()->json(['count' => count($ids), 'ids' => $ids], 201);
    }

    private function accountRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'password' => $this->passwordRules(),
            'expires_at' => ['prohibited'],
        ];
    }

    private function passwordRules(): array
    {
        return ['bail', 'required', 'string', 'confirmed', 'max:72', Password::min(12), function ($attribute, $value, $fail): void {
            if (is_string($value) && strlen($value) > 72) {
                $fail('The password must be at most 72 bytes.');
            }
        }];
    }

    private function lockStaffChanges(): void
    {
        DB::table('organisation_settings')->where('id', 1)->lockForUpdate()->firstOrFail();
    }

    private function createAccount(Request $request, array $values, array $scope): User
    {
        $user = User::query()->where('email', $values['email'])->first();
        if ($user !== null) {
            $invitation = DB::table('staff_invitations')->where('user_id', $user->id)->lockForUpdate()->first();
            if ($invitation === null || $user->active || $user->is_administrator) {
                throw ValidationException::withMessages(['email' => 'This email already belongs to a staff account.']);
            }
            DB::table('staff_invitations')->where('id', $invitation->id)->delete();
        }

        $user ??= new User;
        $user->fill($values)->forceFill(['active' => true])->save();
        $this->audit($request, 'staff.created', $user->id);
        $this->recordGrant($request, $user->id, $scope, allowExisting: true);

        return $user;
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

    public function update(Request $request, int $user): JsonResponse
    {
        if (is_string($request->input('email'))) {
            $request->merge(['email' => Str::lower($request->input('email'))]);
        }
        $values = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
        ]);

        DB::transaction(function () use ($request, $user, $values): void {
            $this->lockStaffChanges();
            $staff = User::query()->lockForUpdate()->findOrFail($user);
            abort_if($staff->is_administrator || $request->user()->id === $staff->id, 403);
            abort_if(DB::table('staff_invitations')->where('user_id', $user)->exists(), 409, 'Set up this pending account before editing it.');
            Validator::make($values, ['email' => [Rule::unique('users')->ignore($user)]])->validate();

            $previousEmail = $staff->email;
            $staff->fill($values);
            if ($staff->isDirty('email')) {
                $staff->forceFill(['email_verified_at' => null, 'remember_token' => null]);
                DB::table('password_reset_tokens')->whereIn('email', [$previousEmail, $staff->email])->delete();
                DB::table('sessions')->where('user_id', $user)->delete();
            }
            if ($staff->isDirty()) {
                $staff->save();
                $this->audit($request, 'staff.updated', $user);
            }
        }, attempts: 3);

        return response()->json(['message' => 'Staff profile updated.']);
    }

    public function resetPassword(Request $request, int $user): JsonResponse
    {
        abort_unless($request->user()->is_administrator, 403);
        $values = $request->validate(['password' => $this->passwordRules()]);

        DB::transaction(function () use ($request, $user, $values): void {
            $staff = User::query()->lockForUpdate()->findOrFail($user);
            abort_if($staff->is_administrator || $request->user()->id === $staff->id, 403);
            abort_if(! $staff->active || DB::table('staff_invitations')->where('user_id', $user)->exists(), 409,
                'Only active staff accounts can have their password reset here.');

            $staff->forceFill(['password' => $values['password'], 'remember_token' => null])->save();
            DB::table('sessions')->where('user_id', $user)->delete();
            DB::table('password_reset_tokens')->where('email', $staff->email)->delete();
            $this->audit($request, 'staff.password.reset', $user);
        }, attempts: 3);

        return response()->json(['message' => 'Staff password reset.']);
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
            $this->lockStaffChanges();
            abort_if($role === 'system_administrator', 403, 'System administrator is protected.');
            $existing = $role === null ? null : DB::table('custom_staff_roles')->where('key', $role)->lockForUpdate()->first();
            $builtIn = config('staff_roles')[$role] ?? null;
            abort_if($existing?->retired_at !== null || ($role !== null && $existing === null && $builtIn === null), 404);
            $scope = $existing?->scope ?? $builtIn['scope'] ?? $request->input('scope');
            $values = $request->validate([
                'name' => ['required', 'string', 'max:80'],
                'scope' => $role === null ? ['required', Rule::in(['installation', 'branch', 'department'])] : ['prohibited'],
                'permissions' => ['required', 'array', 'min:1', 'max:60'],
                'permissions.*' => ['required', 'string', 'distinct', Rule::in($catalogue->editablePermissions($role ?? '', is_string($scope) ? $scope : ''))],
            ]);

            $fields = [
                'name' => $values['name'],
                'permissions' => json_encode(array_values($values['permissions']), JSON_THROW_ON_ERROR),
                'updated_at' => now(),
            ];
            if ($existing === null) {
                $key = $role ?? 'custom_'.strtolower((string) Str::ulid());
                $id = DB::table('custom_staff_roles')->insertGetId([
                    ...$fields, 'key' => $key, 'scope' => $scope, 'created_at' => now(),
                ]);
            } else {
                $key = $existing->key;
                $id = $existing->id;
                DB::table('custom_staff_roles')->where('id', $id)->update($fields);
            }
            $this->audit($request, $role === null ? 'staff.role.created' : 'staff.role.updated', $id);

            return response()->json(['key' => $key], $role === null ? 201 : 200);
        });
    }

    public function deleteRole(Request $request, string $role): JsonResponse
    {
        abort_unless($request->user()->is_administrator, 403);
        DB::transaction(function () use ($request, $role): void {
            $this->lockStaffChanges();
            abort_if($role === 'system_administrator', 403, 'System administrator is protected.');
            $builtIn = config('staff_roles')[$role] ?? null;
            $existing = DB::table('custom_staff_roles')->where('key', $role)->whereNull('retired_at')->lockForUpdate()->first();
            abort_if($existing === null && ($builtIn === null || DB::table('custom_staff_roles')->where('key', $role)->exists()), 404);
            abort_if(DB::table('staff_grants')->where('role', $role)->whereNull('revoked_at')
                ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))
                ->exists(), 409, 'Revoke active grants for this role before deleting it.');
            if ($builtIn !== null) {
                $id = $existing?->id ?? DB::table('custom_staff_roles')->insertGetId([
                    'key' => $role, 'name' => $role, 'scope' => $builtIn['scope'],
                    'permissions' => json_encode($builtIn['permissions'], JSON_THROW_ON_ERROR),
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                DB::table('custom_staff_roles')->where('id', $id)->update(['retired_at' => now(), 'updated_at' => now()]);
            } else {
                $id = $existing->id;
                DB::table('custom_staff_roles')->where('id', $id)->delete();
            }
            $this->audit($request, 'staff.role.deleted', $id);
        });

        return response()->json(null, 204);
    }

    public function grant(Request $request, StaffRoleCatalogue $catalogue, int $user): JsonResponse
    {
        DB::transaction(function () use ($request, $user, $catalogue): void {
            $this->lockStaffChanges();
            $values = $this->validateGrant($request->all(), $catalogue->definitions());
            User::query()->lockForUpdate()->findOrFail($user);
            $this->recordGrant($request, $user, $values);
        });

        return response()->json(['message' => 'Role granted.'], 201);
    }

    private function validateGrant(array $input, array $roles): array
    {
        $values = Validator::make($input, [
            'role' => ['required', Rule::in(array_keys($roles))],
            'branch_id' => ['nullable', 'integer', Rule::exists('branches', 'id')],
            'department_id' => ['nullable', 'integer', Rule::exists('departments', 'id')->where('branch_id', (int) ($input['branch_id'] ?? 0))],
            'expires_at' => ['nullable', 'date', 'after:now', 'before:1 year'],
        ])->validate();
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

        return $values;
    }

    private function recordGrant(Request $request, int $user, array $values, bool $allowExisting = false): void
    {
        $branch = $values['branch_id'] ?? null;
        $department = $values['department_id'] ?? null;
        $match = DB::table('staff_grants')->where('user_id', $user)->where('role', $values['role'])
            ->where('branch_id', $branch)->where('department_id', $department)->whereNull('revoked_at')
            ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()));
        if ($match->exists()) {
            if ($allowExisting) {
                return;
            }
            throw ValidationException::withMessages(['role' => 'This staff member already has an active matching role grant.']);
        }
        $id = DB::table('staff_grants')->insertGetId([
            'user_id' => $user, 'role' => $values['role'], 'branch_id' => $branch, 'department_id' => $department,
            'expires_at' => isset($values['expires_at']) ? Carbon::parse($values['expires_at'])->utc() : null,
        ]);
        $this->audit($request, 'staff.grant.created', $id);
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
