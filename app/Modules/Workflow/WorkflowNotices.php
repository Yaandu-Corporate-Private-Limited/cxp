<?php

namespace App\Modules\Workflow;

use App\Modules\Access\StaffAccess;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;

class WorkflowNotices
{
    public function __construct(private StaffAccess $access, private NotificationTemplates $templates) {}

    public function reminder(object $ticket, int $event): void
    {
        $this->enqueue($ticket, 'sla-'.$event, 'sla_reminder', [(int) $ticket->assignee_id, $this->owner($ticket)]);
    }

    public function escalated(object $ticket, int $event, int $level): void
    {
        $targets = $this->access->eligibleUsers('sla.escalation.'.$level, $ticket->branch_id, $ticket->department_id, false)->pluck('id')->all();
        $this->enqueue($ticket, 'sla-'.$event, 'sla_breached', $targets ?: [$this->owner($ticket)]);
    }

    public function verification(object $ticket, int $request, int $actor): void
    {
        $users = $this->access->eligibleUsers('ticket.verify', $ticket->branch_id, $ticket->department_id)->pluck('id')->all();
        if (in_array($ticket->priority, ['high', 'urgent'], true)) {
            $users = array_diff($users, [$actor, $ticket->assignee_id]);
        }
        $this->enqueue($ticket, 'verification-request-'.$request, 'verification_requested', $users);
    }

    public function verificationDecision(object $ticket, int $request, int $user): void
    {
        $this->enqueue($ticket, 'verification-decision-'.$request, 'verification_decided', [$user]);
    }

    public function exceptionRequested(object $ticket, int $exception, int $actor): void
    {
        $users = $this->access->eligibleUsers('ticket.verify', $ticket->branch_id, $ticket->department_id)->pluck('id')->all();
        $this->enqueue($ticket, 'sla-exception-request-'.$exception, 'sla_exception_requested', array_diff($users, [$actor]));
    }

    public function exceptionDecided(object $ticket, int $exception, int $user): void
    {
        $this->enqueue($ticket, 'sla-exception-decision-'.$exception, 'sla_exception_decided', [$user]);
    }

    public function recognitionApproved(int $award, int $recipient): void
    {
        DB::table('workflow_notices')->insertOrIgnore([
            'user_id' => $recipient, 'event_key' => 'recognition-approved-'.$award, 'template' => 'recognition_approved',
            'message' => $this->templates->message('recognition_approved'),
            'created_at' => now(), 'email_claimed_at' => now(),
        ]);
    }

    public function scheduledReportReady(int $run, int $recipient): void
    {
        DB::table('workflow_notices')->insertOrIgnore([
            'user_id' => $recipient, 'event_key' => 'scheduled-report-'.$run, 'template' => 'scheduled_report',
            'message' => $this->templates->message('scheduled_report'),
            'created_at' => now(), 'email_claimed_at' => now(),
        ]);
    }

    public function deliver(): void
    {
        $broadcast = config('broadcasting.default') === 'reverb';
        $notices = DB::table('workflow_notices as notice')->join('users', 'users.id', '=', 'notice.user_id')
            ->where('users.active', true)->where(function ($query) use ($broadcast): void {
                $query->whereNull('notice.email_claimed_at');
                if ($broadcast) {
                    $query->orWhereNull('notice.broadcast_claimed_at');
                }
            })->orderBy('notice.id')->limit(100)->get(['notice.*', 'users.email', 'users.email_notifications']);

        foreach ($notices as $notice) {
            if ($notice->email_claimed_at === null && $this->claim($notice->id, 'email_claimed_at')) {
                if ($notice->email_notifications && config('mail.default') !== 'log' && $this->canDeliver($notice)) {
                    try {
                        $url = rtrim(config('app.url'), '/').'/casework';
                        Mail::raw($notice->message."\n\n".$url,
                            fn ($message) => $message->to($notice->email)->subject('Yaandu CX work notice'));
                        DB::table('workflow_notices')->where('id', $notice->id)->update(['email_delivered_at' => now()]);
                    } catch (Throwable) {
                        // An ambiguous SMTP result is not automatically re-sent.
                    }
                }
            }
            if ($broadcast && $notice->broadcast_claimed_at === null && $this->claim($notice->id, 'broadcast_claimed_at') && $this->canDeliver($notice)) {
                try {
                    event(new StaffNoticeChanged($notice->user_id));
                } catch (Throwable) {
                    // The persisted in-app notice remains available when Reverb is offline.
                }
            }
        }
    }

    private function canDeliver(object $notice): bool
    {
        if ($notice->ticket_id === null) {
            return DB::table('users')->where('id', $notice->user_id)->where('active', true)->exists();
        }

        $ticket = DB::table('tickets')->where('id', $notice->ticket_id)->first(['branch_id', 'department_id', 'assignee_id']);

        return $ticket !== null && $this->access->mayReceiveTicketNotice(
            $notice->user_id,
            $ticket,
            $notice->template === 'sla_breached'
                && DB::table('workflow_notices')->where('id', $notice->id)->where($this->executiveEscalation())->exists(),
        );
    }

    public function executiveEscalation(): \Closure
    {
        $eventKey = in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)
            ? "concat('sla-', escalation.id)"
            : "('sla-' || escalation.id)";

        return fn (Builder $notice) => $notice->where('workflow_notices.template', 'sla_breached')
            ->whereExists(fn (Builder $event) => $event->from('ticket_sla_events as escalation')
                ->join('ticket_sla_timers as timer', 'timer.id', '=', 'escalation.timer_id')
                ->whereColumn('timer.ticket_id', 'workflow_notices.ticket_id')
                ->whereRaw("workflow_notices.event_key = $eventKey")
                ->where('escalation.kind', 'breach')->where('escalation.level', 4));
    }

    private function claim(int $id, string $field): bool
    {
        return (bool) DB::table('workflow_notices')->where('id', $id)->whereNull($field)->update([$field => now()]);
    }

    private function enqueue(object $ticket, string $key, string $template, array $users): void
    {
        $users = array_unique(array_filter($users));
        if ($users === []) {
            return;
        }

        $message = $this->templates->message($template);
        foreach ($users as $user) {
            DB::table('workflow_notices')->insertOrIgnore([
                'user_id' => $user, 'ticket_id' => $ticket->id, 'event_key' => $key, 'template' => $template,
                'message' => $message, 'created_at' => now(),
            ]);
        }
    }

    private function owner(object $ticket): int
    {
        return (int) DB::table('cases')->where('id', $ticket->case_id)->value('owner_id');
    }
}
