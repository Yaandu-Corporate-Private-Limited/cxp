<?php

namespace App\Modules\Reports;

use App\Models\User;
use App\Modules\Access\StaffAccess;
use App\Modules\Operations\ProductEdition;
use App\Modules\Workflow\WorkflowNotices;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;

class ScheduledReports
{
    public function __construct(private StaffAccess $access, private ReportQueries $queries, private WorkflowNotices $notices) {}

    public function metrics(): array
    {
        return array_diff_key(config('reporting.metrics'), array_fill_keys(config('reporting.personal_metrics'), true));
    }

    public function emailAvailable(User $user): bool
    {
        return config('reporting.scheduled_email_enabled') && config('mail.default') !== 'log'
            && $user->email_notifications && $user->email_verified_at !== null;
    }

    public function emailDigest(User $user): string
    {
        return hash_hmac('sha256', 'scheduled-report:'.$user->email, config('app.key'));
    }

    private function canRun(object $schedule, ?User $recipient): bool
    {
        return $recipient !== null && $recipient->active && $recipient->hasEnabledTwoFactorAuthentication()
            && DB::table('branches')->where('id', $schedule->branch_id)->where('active', true)->exists()
            && $this->access->eligibleUsers('report.schedule', $schedule->branch_id)->contains('id', $schedule->user_id)
            && $this->access->eligibleUsers('report.schedule.approve', $schedule->branch_id)->contains('id', $schedule->approved_by);
    }

    public function generate(): void
    {
        if (! app(ProductEdition::class)->includes('scheduled_reports')) {
            return;
        }

        $due = DB::table('report_schedules')->where('state', 'approved')->where('next_at', '<=', now())
            ->orderBy('next_at')->limit(100)->pluck('id');
        foreach ($due as $id) {
            DB::transaction(function () use ($id): void {
                $schedule = DB::table('report_schedules')->where('id', $id)->where('state', 'approved')->where('next_at', '<=', now())
                    ->lockForUpdate()->first();
                if ($schedule === null) {
                    return;
                }
                $owner = User::find($schedule->user_id);
                if (! $this->canRun($schedule, $owner)) {
                    DB::table('report_schedules')->where('id', $id)->update(['state' => 'disabled', 'next_at' => null]);

                    return;
                }

                $scheduleTime = Carbon::parse($schedule->next_at, 'UTC');
                $days = $schedule->frequency === 'weekly' ? 7 : 1;
                $elapsed = (int) $scheduleTime->diffInDays(now('UTC'));
                $slot = $scheduleTime->addDays(intdiv(max(0, $elapsed), $days) * $days);
                $from = $slot->copy()->subDays($days)->toDateString();
                $to = $slot->copy()->subDay()->toDateString();
                $count = $this->queries->scheduledCount($schedule->branch_id, $from, $to, $schedule->metric);
                $run = DB::table('scheduled_report_runs')->insertGetId([
                    'report_schedule_id' => $id, 'scheduled_at' => $slot, 'period_from' => $from, 'period_to' => $to,
                    'record_count' => $count, 'email_state' => $schedule->channel === 'email' ? 'pending' : 'none', 'created_at' => now(),
                ]);
                DB::table('report_schedules')->where('id', $id)->update(['next_at' => $slot->addDays($days)]);
                $this->notices->scheduledReportReady($run, $schedule->user_id);
            });
        }
    }

    public function deliver(): void
    {
        if (! app(ProductEdition::class)->includes('scheduled_reports')) {
            return;
        }

        $pending = DB::table('scheduled_report_runs as run')->join('report_schedules as schedule', 'schedule.id', '=', 'run.report_schedule_id')
            ->where('run.email_state', 'pending')->orderBy('run.id')->limit(100)
            ->get(['schedule.*', 'run.id as run_id']);
        foreach ($pending as $item) {
            $run = DB::table('scheduled_report_runs')->where('id', $item->run_id);
            if (! (clone $run)->where('email_state', 'pending')->update(['email_state' => 'claimed'])) {
                continue;
            }
            $schedule = DB::table('report_schedules')->find($item->id);
            $owner = User::find($item->user_id);
            if ($schedule->state !== 'approved' || ! $this->canRun($schedule, $owner) || ! $this->emailAvailable($owner)
                || ! hash_equals($schedule->email_digest, $this->emailDigest($owner))) {
                $run->update(['email_state' => 'suppressed']);

                continue;
            }
            try {
                $url = rtrim(config('app.url'), '/').'/scheduled-reports';
                Mail::raw("A scheduled report is ready. Open Yaandu CX and sign in to view it.\n\n".$url,
                    fn ($message) => $message->to($owner->email)->subject('Yaandu CX scheduled report'));
                $run->update(['email_state' => 'delivered']);
            } catch (Throwable) {
                // Transport failures can be ambiguous. Preserve the attempt and avoid duplicate email.
                $run->update(['email_state' => 'failed']);
            }
        }
    }
}
