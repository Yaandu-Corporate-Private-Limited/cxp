<?php

namespace App\Modules\Feedback;

use App\Modules\Access\StaffAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ChannelController
{
    public function __construct(private StaffAccess $access) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $channels = $this->access->scope($user, DB::table('feedback_channels'), 'branch_id', 'department_id', 'feedback.channels')
            ->select('feedback_channels.*')
            ->selectSub(DB::table('feedback')->selectRaw('max(created_at)')
                ->whereColumn('feedback.channel_id', 'feedback_channels.id')->where('expires_at', '>', now()), 'last_received_at')
            ->orderByDesc('id')->get()->map(function (object $channel): object {
                if ($channel->last_received_at !== null) {
                    $channel->last_received_at = Carbon::parse($channel->last_received_at, 'UTC')->toISOString();
                }

                return $channel;
            });

        return response()->json([
            'channels' => $channels,
            'branches' => $this->access->scope($user, DB::table('branches'), 'id', departmentColumn: null, permission: 'feedback.channels')
                ->where('active', true)->orderBy('name')->get(['id', 'name']),
            'departments' => $this->access->scope($user, DB::table('departments'), 'branch_id', 'id', 'feedback.channels')
                ->where('active', true)->orderBy('name')->get(['id', 'name', 'branch_id']),
            'synthetic_google' => config('feedback.synthetic_google_enabled') && app()->environment('local', 'testing'),
        ]);
    }

    public function create(Request $request): JsonResponse
    {
        $values = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'branch_id' => ['required', 'integer', Rule::exists('branches', 'id')->where('active', true)],
            'department_id' => ['nullable', 'integer', Rule::exists('departments', 'id')->where('active', true)
                ->where('branch_id', (int) $request->input('branch_id'))],
            'kind' => ['required', Rule::in(['qr', 'widget'])],
            'website_origin' => [
                'exclude_unless:kind,widget', 'required', 'max:255',
                'regex:/\Ahttps:\/\/(?:[a-z0-9](?:[a-z0-9-]*[a-z0-9])?\.)+[a-z]{2,}(?::[0-9]{1,5})?\z/i',
            ],
            'retention_days' => ['required', 'integer', 'between:1,365'],
        ]);
        $department = isset($values['department_id']) ? (int) $values['department_id'] : null;
        abort_unless($this->access->allows($request->user(), 'feedback.channels', (int) $values['branch_id'], $department), 403);
        $row = [
            ...$values, 'public_key' => (string) Str::ulid(), 'active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ];
        $id = DB::transaction(function () use ($request, $row): int {
            $id = DB::table('feedback_channels')->insertGetId($row);
            $this->audit($request, $id, 'feedback.channel.created');

            return $id;
        });

        return response()->json(['channel' => DB::table('feedback_channels')->where('id', $id)->first()], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $channel = $this->access->scope($request->user(), DB::table('feedback_channels'), 'branch_id', 'department_id', 'feedback.channels')
            ->where('id', $id)->firstOrFail();
        $values = $request->validate([
            'active' => ['required', 'boolean'],
            'retention_days' => ['required', 'integer', 'between:1,365'],
        ]);
        DB::transaction(function () use ($request, $channel, $values): void {
            DB::table('feedback_channels')->where('id', $channel->id)->update([...$values, 'updated_at' => now()]);
            $this->audit($request, $channel->id, 'feedback.channel.updated');
        });

        return response()->json(['message' => 'Channel updated.']);
    }

    private function audit(Request $request, int $id, string $action): void
    {
        DB::table('audit_events')->insert([
            'actor_id' => $request->user()->id, 'action' => $action, 'resource_id' => (string) $id,
            'changed_fields' => '[]', 'occurred_at' => now(),
        ]);
    }
}
