<?php

namespace App\Modules\Reports;

use App\Modules\Access\StaffAccess;
use App\Modules\Cases\CaseController;
use App\Modules\Cases\TicketController;
use App\Modules\Feedback\InboxController;
use App\Modules\Improvement\ImprovementController;
use App\Modules\Recognition\RecognitionController;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class ReportQueries
{
    public function __construct(private StaffAccess $access, private CaseController $cases, private TicketController $tickets, private InboxController $feedback, private ImprovementController $improvement, private RecognitionController $recognition) {}

    public function allowed(Request $request, string $permission = 'report.view'): bool
    {
        return $this->access->allows($request->user(), $permission)
            || $this->access->scope($request->user(), DB::table('branches'), 'id', departmentColumn: null, permission: $permission)->exists();
    }

    public function rows(Request $request, array $filters, string $metric, bool $export = false): Builder
    {
        return $this->build($request, $filters, $metric, $export);
    }

    public function validationSummary(Request $request, array $filters): array
    {
        $states = $this->rows($request, $filters, 'validation_eligible')
            ->select('validation.state')
            ->selectRaw('count(*) as total, count(validation.rating) as rated, sum(validation.rating) as points')
            ->groupBy('validation.state')->get()->keyBy('state');
        $decisions = $states->only(['confirmed', 'partly_resolved', 'rejected']);
        $rated = (int) $decisions->sum('rated');

        return [
            'counts' => [
                'validation_eligible' => (int) $states->sum('total'),
                'validation_pending' => (int) ($states['pending']->total ?? 0),
                'validation_decided' => (int) $decisions->sum('total'),
                'validation_confirmed' => (int) ($states['confirmed']->total ?? 0),
                'validation_rejected' => (int) $states->only(['partly_resolved', 'rejected'])->sum('total'),
                'validation_unverified' => (int) ($states['unverified_closed']->total ?? 0),
                'validation_rated' => $rated,
            ],
            'average' => $rated ? round($decisions->sum('points') / $rated, 2) : null,
        ];
    }

    public function sentimentCounts(Request $request, array $filters): array
    {
        return $this->rows($request, $filters, 'feedback_received')
            ->select('feedback.sentiment')->selectRaw('count(*) as total')
            ->groupBy('feedback.sentiment')->pluck('total', 'sentiment')->all();
    }

    public function completionMinutes(Request $request, array $filters, string $metric, string $milestone): ?float
    {
        $records = $this->rows($request, $filters, $metric);
        $minutes = match (DB::getDriverName()) {
            'sqlite' => '(julianday(completion.completed_at) - julianday(records.event_time)) * 1440.0',
            'mysql', 'mariadb' => 'timestampdiff(microsecond, records.event_time, completion.completed_at) / 60000000.0',
            default => 'extract(epoch from (completion.completed_at - records.event_time)) / 60.0',
        };
        $average = DB::query()->fromSub($records, 'records')
            ->join('ticket_sla_timers as completion', 'completion.ticket_id', '=', 'records.record_id')
            ->where('completion.cycle', 1)->where('completion.milestone', $milestone)
            ->selectRaw('avg('.$minutes.') as minutes')->first()->minutes;

        return $average === null ? null : round((float) $average, 1);
    }

    public function period(array $filters): array
    {
        $to = Carbon::parse($filters['to'] ?? now('UTC')->toDateString(), 'UTC');
        $from = Carbon::parse($filters['from'] ?? $to->copy()->subDays(29)->toDateString(), 'UTC');
        abort_if($from->gt($to) || $from->diffInDays($to) > 365, 422, 'Choose a report period of up to 366 days.');
        $filters['from'] = $from->toDateString();
        $filters['to'] = $to->toDateString();

        return $filters;
    }

    public function scheduledCount(int $branch, string $from, string $to, string $metric): int
    {
        abort_if(in_array($metric, config('reporting.personal_metrics'), true), 422);

        return $this->build(null, ['branch_id' => $branch, 'from' => $from, 'to' => $to], $metric, false)->count();
    }

    private function build(?Request $request, array $filters, string $metric, bool $export): Builder
    {
        $definition = config('reporting.metrics')[$metric] ?? null;
        abort_if($definition === null, 404);
        [, $kind] = $definition;
        $executive = $request === null || $this->access->allows($request->user(), 'report.executive');
        [$query, $table, $department, $cohort, $status, $rating] = match ($kind) {
            'feedback' => [$executive ? DB::table('feedback')->where('feedback.expires_at', '>', now())->where('feedback.source', '<>', 'google_fixture') : $this->feedback->records($request),
                'feedback', 'feedback.department_id', 'feedback.created_at', 'feedback.status', 'feedback.rating'],
            'ticket' => [$executive ? DB::table('tickets as ticket') : $this->tickets->scope($request),
                'ticket', 'ticket.department_id', 'ticket.created_at', 'ticket.status', null],
            'case' => [$executive ? DB::table('cases') : $this->cases->scope($request),
                'cases', null, 'cases.created_at', 'cases.status', null],
            'validation' => [$this->validations($request, $executive), 'cases', null, 'response.published_at', 'validation.state', 'validation.rating'],
            'improvement' => [$this->improvement->scope($request), 'plan', 'plan.department_id', 'plan.created_at', 'plan.state', null],
            'recognition' => [$this->recognition->scoped($request)
                ->join('recognitions as award', 'award.recommendation_id', '=', 'suggestion.id')
                ->join('recognition_events as decision', 'decision.recognition_id', '=', 'award.id')
                ->where('award.state', 'approved')->where('decision.action', 'approved'),
                'cases', 'suggestion.department_id', 'decision.created_at', 'award.state', null],
        };

        if ($metric === 'response_review') {
            $query = $this->cases->scope($request);
            $this->access->scope($request->user(), $query, 'cases.branch_id', departmentColumn: null, permission: 'response.review');
        }
        if ($request !== null) {
            $this->access->scope($request->user(), $query, $table.'.branch_id', $department, 'report.view');
        }
        if ($export) {
            $this->access->scope($request->user(), $query, $table.'.branch_id', $department, 'report.export');
        }
        if (isset($filters['branch_id'])) {
            $query->where($table.'.branch_id', $filters['branch_id']);
        }
        if (isset($filters['department_id'])) {
            if ($department !== null) {
                $query->where($department, $filters['department_id']);
            } else {
                $related = ($executive && $metric !== 'response_review') ? DB::table('tickets as ticket') : $this->tickets->scope($request);
                $query->whereExists($related->selectRaw('1')->whereColumn('ticket.case_id', 'cases.id')
                    ->where('ticket.department_id', $filters['department_id']));
            }
        }
        if ($kind === 'feedback' && isset($filters['category_id'])) {
            $query->where('feedback.service_category_id', $filters['category_id']);
        }
        $query->where($cohort, '>=', $filters['from'].' 00:00:00')
            ->where($cohort, '<', Carbon::parse($filters['to'], 'UTC')->addDay());

        match ($metric) {
            'feedback_new' => $query->where('feedback.status', 'new'),
            'feedback_critical' => $query->where('feedback.status', '<>', 'dismissed')
                ->where(fn (Builder $critical) => $critical->where('feedback.priority', 'urgent')
                    ->orWhereExists(fn (Builder $analysis) => $analysis->from('feedback_analyses as analysis')
                        ->whereColumn('analysis.feedback_id', 'feedback.id')->where('analysis.critical_hint', true)
                        ->where('analysis.state', '<>', 'reviewed'))),
            'feedback_positive', 'feedback_negative', 'feedback_mixed', 'feedback_neutral', 'feedback_unclassified' => $query->where('feedback.sentiment', config('reporting.sentiment_metrics')[$metric]),
            'actionable_grievances' => $query->whereIn('feedback.status', ['new', 'reviewed'])
                ->where(fn (Builder $grievance) => $grievance->whereIn('feedback.sentiment', ['negative', 'mixed'])->orWhere('feedback.priority', 'urgent')),
            'recurring_complaints' => $this->recurring($query),
            'cases_reopened' => $query->where(fn (Builder $reopened) => $reopened
                ->whereExists(fn (Builder $event) => $event->from('case_activities as history')
                    ->whereColumn('history.case_id', 'cases.id')->where('history.action', 'case_reopened'))
                ->orWhereExists(fn (Builder $decision) => $decision->from('customer_validations as rejection')
                    ->whereColumn('rejection.case_id', 'cases.id')->whereIn('rejection.state', ['partly_resolved', 'rejected']))),
            'tickets_escalated' => $query->whereExists(fn (Builder $event) => $event->from('ticket_sla_timers as timer')
                ->join('ticket_sla_events as escalation', 'escalation.timer_id', '=', 'timer.id')
                ->whereColumn('timer.ticket_id', 'ticket.id')->where('escalation.kind', 'breach')),
            'corrective_pending' => $query->whereExists(fn (Builder $action) => $action->from('improvement_actions as action')
                ->whereColumn('action.improvement_plan_id', 'plan.id')->where('action.kind', 'corrective')->whereNull('action.completed_at')),
            'feedback_positive_aspect', 'feedback_negative_aspect' => $query->whereExists(fn (Builder $aspect) => $aspect
                ->from('feedback_reviewed_aspects as reviewed')->join('feedback_analyses as analysis', 'analysis.id', '=', 'reviewed.analysis_id')
                ->whereColumn('analysis.feedback_id', 'feedback.id')
                ->where('reviewed.sentiment', $metric === 'feedback_positive_aspect' ? 'positive' : 'negative')
                ->when(isset($filters['aspect_topic']), fn (Builder $topic) => $topic->where('reviewed.topic', $filters['aspect_topic']))),
            'feedback_rated' => $query->whereNotNull('feedback.rating'),
            'cases_responded' => $query->whereExists(fn (Builder $response) => $response->from('case_responses as sent')
                ->whereColumn('sent.case_id', 'cases.id')->where('sent.audience', 'private')
                ->where('sent.state', 'published')->whereNotNull('sent.published_at')),
            'cases_open' => $query->where('cases.status', 'open'),
            'tickets_open' => $query->where('ticket.status', '<>', 'resolved'),
            'tickets_unassigned' => $query->where('ticket.status', '<>', 'resolved')->whereNull('ticket.assignee_id'),
            'tickets_verification' => $query->where('ticket.status', 'pending_verification'),
            'tickets_overdue' => $query->where('ticket.status', '<>', 'resolved')
                ->whereExists(fn (Builder $timer) => $timer->from('ticket_sla_timers as timer')->whereColumn('timer.ticket_id', 'ticket.id')
                    ->where('timer.state', 'running')->where('timer.due_at', '<=', now())),
            'tickets_acknowledged' => $query->whereExists(fn (Builder $timer) => $this->completion($timer, 'acknowledgement')),
            'tickets_sla_completed' => $query->whereExists(fn (Builder $timer) => $this->completion($timer, 'internal_resolution')
                ->whereNotNull('completed.due_at')),
            'tickets_sla_met' => $query->whereExists(fn (Builder $timer) => $this->completion($timer, 'internal_resolution')
                ->whereColumn('completed.completed_at', '<=', 'completed.due_at')),
            'response_review' => $query->whereExists(fn (Builder $response) => $response->from('case_responses as review')
                ->whereColumn('review.case_id', 'cases.id')->where('review.state', 'in_review')->where('review.authored_by', '<>', $request->user()->id)),
            'validation_pending' => $query->where('validation.state', 'pending'),
            'validation_decided' => $query->whereIn('validation.state', ['confirmed', 'partly_resolved', 'rejected']),
            'validation_confirmed' => $query->where('validation.state', 'confirmed'),
            'validation_rejected' => $query->whereIn('validation.state', ['partly_resolved', 'rejected']),
            'validation_unverified' => $query->where('validation.state', 'unverified_closed'),
            'validation_rated' => $query->whereIn('validation.state', ['confirmed', 'partly_resolved', 'rejected'])->whereNotNull('validation.rating'),
            default => null,
        };

        $query->join('branches as report_branch', 'report_branch.id', '=', $table.'.branch_id');
        if ($department !== null) {
            $query->leftJoin('departments as report_department', 'report_department.id', '=', $department);
        }

        $identity = $kind === 'recognition'
            ? ['suggestion.id as record_id', DB::raw(in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)
                ? 'cast(suggestion.id as char) as reference' : 'cast(suggestion.id as varchar) as reference')]
            : [$table.'.id as record_id', $table.'.reference'];

        return $query->select([
            ...$identity, 'report_branch.name as branch', $cohort.' as event_time', $status.' as status',
            $department === null ? DB::raw('NULL as department') : 'report_department.name as department',
            $rating === null ? DB::raw('NULL as rating') : $rating.' as rating',
        ]);
    }

    private function recurring(Builder $query): Builder
    {
        $complaints = $query->whereIn('feedback.sentiment', ['negative', 'mixed'])
            ->whereIn('feedback.status', ['new', 'reviewed'])->whereNotNull('feedback.service_category_id');
        $groups = (clone $complaints)->select('feedback.branch_id', 'feedback.service_category_id')
            ->groupBy('feedback.branch_id', 'feedback.service_category_id')->havingRaw('count(*) >= 2');

        return $complaints->whereExists(DB::query()->fromSub($groups, 'repeated')
            ->whereColumn('repeated.branch_id', 'feedback.branch_id')
            ->whereColumn('repeated.service_category_id', 'feedback.service_category_id'));
    }

    private function completion(Builder $query, string $milestone): Builder
    {
        return $query->from('ticket_sla_timers as completed')->whereColumn('completed.ticket_id', 'ticket.id')
            ->where('completed.cycle', 1)->where('completed.milestone', $milestone)->where('completed.state', 'completed')
            ->whereColumn('completed.completed_at', '>=', 'ticket.created_at');
    }

    private function validations(?Request $request, bool $executive): Builder
    {
        $query = $executive ? DB::table('cases') : $this->cases->scope($request);

        return $query->join('customer_validations as validation', 'validation.case_id', '=', 'cases.id')
            ->join('case_responses as response', 'response.id', '=', 'validation.case_response_id')
            ->where('validation.id', fn (Builder $latest) => $latest->from('customer_validations as candidate')
                ->whereColumn('candidate.case_id', 'cases.id')->selectRaw('max(candidate.id)'))
            ->whereIn('validation.state', ['pending', 'confirmed', 'partly_resolved', 'rejected', 'unverified_closed']);
    }

    public function destinations(Request $request, string $kind, array $ids): array
    {
        [$query, $column, $path, $parameter] = match ($kind) {
            'feedback' => [$this->feedback->records($request), 'feedback.id', '/feedback-inbox', 'record'],
            'ticket' => [$this->tickets->scope($request), 'ticket.id', '/casework', 'ticket'],
            'improvement' => [$this->improvement->scope($request), 'plan.id', '/improvement', 'plan'],
            'recognition' => [$this->recognition->scoped($request), 'suggestion.id', '/recognition', 'recognition'],
            default => [$this->cases->scope($request), 'cases.id', '/casework', 'case'],
        };

        return [$query->whereIn($column, $ids)->pluck($column)->flip(), $path, $parameter];
    }
}
