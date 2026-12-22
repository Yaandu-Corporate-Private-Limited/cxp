<?php

namespace App\Modules\Reports;

use App\Models\User;
use App\Modules\Access\StaffAccess;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ReportScheduleController
{
    public function __construct(private StaffAccess $access, private ScheduledReports $reports) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($this->access->verified($user), 403);
        $input = $request->validate([
            'page' => ['sometimes', 'integer', 'min:1'],
            'view' => ['sometimes', Rule::in(['pending', 'approved', 'disabled', 'runs'])],
        ]);
        $view = $input['view'] ?? null;
        $page = $this->visible($request)->orderByDesc('schedule.id')
            ->when($view, fn (Builder $query) => $query->where('schedule.state', $view))
            ->join('branches as branch', 'branch.id', '=', 'schedule.branch_id')
            ->join('users as owner', 'owner.id', '=', 'schedule.user_id')
            ->simplePaginate($view ? 25 : 100, ['schedule.id', 'schedule.user_id', 'schedule.branch_id', 'schedule.metric', 'schedule.frequency', 'schedule.channel', 'schedule.state', 'schedule.next_at', 'branch.name as branch', 'owner.name as owner']);
        $rows = $page->getCollection()->map(fn (object $row): array => [
            ...(array) $row,
            'next_at' => $row->next_at === null ? null : Carbon::parse($row->next_at, 'UTC')->toISOString(),
            'mine' => (int) $row->user_id === $user->id,
            'can_approve' => (int) $row->user_id !== $user->id && $this->access->allows($user, 'report.schedule.approve', $row->branch_id),
        ]);
        $runs = $this->access->scope($user, DB::table('report_schedules')->where('user_id', $user->id),
            'branch_id', departmentColumn: null, permission: 'report.schedule')->select('id');
        $history = $view === null || $view === 'runs' ? DB::table('scheduled_report_runs as run')->join('report_schedules as schedule', 'schedule.id', '=', 'run.report_schedule_id')
            ->join('branches as branch', 'branch.id', '=', 'schedule.branch_id')->where('branch.active', true)->whereIn('run.report_schedule_id', $runs)
            ->orderByDesc('run.id')->simplePaginate($view ? 25 : 50, ['run.id', 'run.period_from', 'run.period_to', 'run.record_count', 'run.email_state', 'schedule.metric', 'branch.name as branch']) : null;

        return $this->json([
            'schedules' => $rows,
            'metrics' => collect($this->reports->metrics())->map(fn (array $definition) => $definition[0]),
            'email_available' => $this->reports->emailAvailable($user),
            'branches' => $this->access->scope($user, DB::table('branches'), 'id', departmentColumn: null, permission: 'report.schedule')->where('active', true)->orderBy('name')->get(['id', 'name']),
            'runs' => $history?->items() ?? [],
            'has_more' => $view === 'runs' ? $history->hasMorePages() : $page->hasMorePages(),
        ]);
    }

    public function create(Request $request): JsonResponse
    {
        $values = $request->validate([
            'branch_id' => ['required', 'integer'], 'metric' => ['required', Rule::in(array_keys($this->reports->metrics()))],
            'frequency' => ['required', Rule::in(['daily', 'weekly'])], 'channel' => ['required', Rule::in(['in_app', 'email'])],
        ]);
        $user = $request->user();
        abort_unless($this->access->allows($user, 'report.schedule', $values['branch_id'])
            && DB::table('branches')->where('id', $values['branch_id'])->where('active', true)->exists(), 403);
        abort_if($values['channel'] === 'email' && ! $this->reports->emailAvailable($user), 422, 'Email is unavailable for this account.');
        $id = DB::table('report_schedules')->insertGetId([
            ...$values, 'user_id' => $user->id, 'created_at' => now(),
            'email_digest' => $values['channel'] === 'email' ? $this->reports->emailDigest($user) : null,
        ]);

        return $this->json(['id' => $id, 'message' => 'Report schedule submitted.'], 201);
    }

    public function decide(Request $request, int $schedule): JsonResponse
    {
        $values = $request->validate(['action' => ['required', Rule::in(['approve', 'disable'])]]);
        DB::transaction(function () use ($request, $schedule, $values): void {
            $row = $this->visible($request)->where('schedule.id', $schedule)->lockForUpdate()->firstOrFail();
            $actor = $request->user();
            $approver = $this->access->allows($actor, 'report.schedule.approve', $row->branch_id);
            $own = (int) $row->user_id === $actor->id;
            if ($values['action'] === 'disable') {
                abort_unless($own || $approver, 403);
                DB::table('report_schedules')->where('id', $schedule)->update(['state' => 'disabled', 'next_at' => null]);

                return;
            }

            abort_unless($approver && ! $own, 403, 'An independent approver is required.');
            abort_unless($row->state === 'pending', 409, 'The schedule is no longer pending.');
            abort_unless(DB::table('branches')->where('id', $row->branch_id)->where('active', true)->exists()
                && $this->access->eligibleUsers('report.schedule', $row->branch_id)->contains('id', $row->user_id), 409,
                'This branch or schedule owner is no longer eligible.');
            if ($row->channel === 'email') {
                $owner = User::findOrFail($row->user_id);
                abort_unless($this->reports->emailAvailable($owner) && hash_equals($row->email_digest, $this->reports->emailDigest($owner)),
                    409, 'The approved email destination is unavailable.');
            }
            $first = now('UTC')->startOfDay()->addHours(8);
            $first->addDays($row->frequency === 'weekly' ? 7 : 1);
            DB::table('report_schedules')->where('id', $schedule)->update([
                'state' => 'approved', 'approved_by' => $actor->id, 'approved_at' => now(), 'next_at' => $first,
            ]);
        });

        return $this->json(['message' => 'Report schedule updated.']);
    }

    private function visible(Request $request): Builder
    {
        $user = $request->user();
        abort_unless($this->access->verified($user), 403);

        return DB::table('report_schedules as schedule')->where(function (Builder $query) use ($user): void {
            $query->where(fn (Builder $owned) => $this->access->scope(
                $user, $owned->where('schedule.user_id', $user->id), 'schedule.branch_id', departmentColumn: null, permission: 'report.schedule'
            ))->orWhere(fn (Builder $approved) => $this->access->scope(
                $user, $approved->whereRaw('1 = 1'), 'schedule.branch_id', departmentColumn: null, permission: 'report.schedule.approve'
            ));
        });
    }

    private function json(array $data, int $status = 200): JsonResponse
    {
        return response()->json($data, $status)->header('Cache-Control', 'no-store');
    }
}
