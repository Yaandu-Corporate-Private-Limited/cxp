<?php

namespace App\Modules\Management;

use App\Modules\Access\StaffAccess;
use App\Modules\Cases\TicketController;
use App\Modules\Improvement\ImprovementController;
use App\Modules\Reports\ReportQueries;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ManagementAssistantController
{
    public function __construct(
        private StaffAccess $access,
        private ReportQueries $reports,
        private ImprovementController $improvements,
        private TicketController $tickets,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorize($request);

        return $this->json([
            'questions' => config('management_assistant.questions'),
            'branches' => $this->branches($request)->orderBy('name')->get(['id', 'name']),
            'departments' => $this->departments($request)->orderBy('name')->get(['id', 'name', 'branch_id']),
        ]);
    }

    public function answer(Request $request): JsonResponse
    {
        $this->authorize($request);
        $values = $request->validate([
            'question' => ['required', 'string', 'max:200'],
            'from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d'],
            'branch_id' => ['nullable', 'integer', 'min:1'], 'department_id' => ['nullable', 'integer', 'min:1'],
            'plan_reference' => ['nullable', 'ulid'],
        ]);
        $questions = config('management_assistant.questions');
        $intent = collect($questions)->search(fn (string $question): bool => $this->normalize($question) === $this->normalize($values['question']));
        if ($intent === false) {
            return $this->json(['answer' => 'Choose a supported reporting or improvement question.', 'sources' => []]);
        }
        if ($intent === 'improvement') {
            return $this->improvement($request, $values['plan_reference'] ?? null);
        }

        $filters = array_filter(array_intersect_key($values, array_flip(['from', 'to', 'branch_id', 'department_id'])), fn ($value) => $value !== null);
        if (isset($filters['branch_id'])) {
            abort_unless($this->branches($request)->where('id', $filters['branch_id'])->exists(), 404, 'This report scope is unavailable.');
        }
        if (isset($filters['department_id'])) {
            $departments = $this->departments($request)->where('id', $filters['department_id']);
            if (isset($filters['branch_id'])) {
                $departments->where('branch_id', $filters['branch_id']);
            }
            abort_unless($departments->exists(), 404, 'This report scope is unavailable.');
        }
        $filters = $this->reports->period($filters);
        if ($intent === 'response_coverage') {
            $eligible = $this->reports->rows($request, $filters, 'validation_eligible')->count();
            $decided = $this->reports->rows($request, $filters, 'validation_decided')->count();
            $answer = $eligible === 0 ? 'No eligible customer validations were found in this period.'
                : $decided.' of '.$eligible.' eligible validations received a customer decision ('.round(100 * $decided / $eligible, 1).'%).';
            $metrics = ['validation_eligible', 'validation_decided'];
        } elseif ($intent === 'satisfaction') {
            $ratings = $this->reports->rows($request, $filters, 'validation_rated');
            $rated = (clone $ratings)->count();
            $average = $rated === 0 ? null : round((float) $ratings->avg('validation.rating'), 2);
            $answer = $rated === 0 ? 'No customer decisions included a satisfaction rating in this period.'
                : 'The average satisfaction rating was '.$average.' out of 5, based on '.$rated.' rated customer decisions.';
            $metrics = ['validation_rated'];
        } else {
            [$label] = config('reporting.metrics')[$intent];
            $answer = $label.' — '.$this->reports->rows($request, $filters, $intent)->count().'.';
            $metrics = [$intent];
        }

        return $this->json([
            'answer' => $answer, 'period' => ['from' => $filters['from'], 'to' => $filters['to']],
            'sources' => array_map(fn (string $metric): array => [
                'label' => config('reporting.metrics')[$metric][0], 'path' => '/reports',
                'query' => [...$filters, 'metric' => $metric],
            ], $metrics),
        ]);
    }

    private function improvement(Request $request, ?string $reference): JsonResponse
    {
        if ($reference === null) {
            return $this->json(['answer' => 'Enter an improvement plan reference to look up its effectiveness review.', 'sources' => []]);
        }
        $plan = $this->improvements->scope($request)->where('plan.reference', strtoupper($reference))
            ->firstOrFail(['plan.id', 'plan.reference', 'plan.state']);
        $measurement = DB::table('improvement_reviews')->where('improvement_plan_id', $plan->id)->value('measurement');
        $sources = [['label' => 'Improvement plan', 'path' => '/improvement', 'query' => ['plan' => $plan->reference]]];
        if ($measurement === null) {
            return $this->json(['answer' => 'This improvement plan has no recorded effectiveness review yet.', 'sources' => $sources]);
        }
        $result = json_decode($measurement, true, flags: JSON_THROW_ON_ERROR);
        $before = $result['before'];
        $after = $result['after'];
        $outcome = match ($result['outcome']) {
            'lower_recurrence' => 'The review recorded lower recurrence.',
            'higher_recurrence' => 'The review recorded higher recurrence.',
            'unchanged' => 'The recurrence rate was unchanged.',
            default => 'The recorded volume was insufficient to classify the change.',
        };
        $related = $this->tickets->scope($request)->join('improvement_tickets as link', 'link.ticket_id', '=', 'ticket.id')
            ->where('link.improvement_plan_id', $plan->id)->orderBy('ticket.id')->limit(5)->pluck('ticket.reference');
        foreach ($related as $ticket) {
            $sources[] = ['label' => 'Related ticket '.$ticket, 'path' => '/casework', 'query' => ['ticket' => $ticket]];
        }

        return $this->json([
            'answer' => $outcome.' The baseline had '.$before['matching'].' of '.$before['total'].' matching tickets. Monitoring had '.$after['matching'].' of '.$after['total'].'.',
            'sources' => $sources,
        ]);
    }

    private function branches(Request $request): Builder
    {
        return $this->access->scope($request->user(), DB::table('branches'), 'id', departmentColumn: null, permission: 'report.view');
    }

    private function departments(Request $request): Builder
    {
        return $this->access->scope($request->user(), DB::table('departments'), 'branch_id', 'id', 'report.view');
    }

    private function authorize(Request $request): void
    {
        abort_unless($this->reports->allowed($request), 403);
    }

    private function normalize(string $question): string
    {
        return rtrim(strtolower(trim($question)), '?');
    }

    private function json(array $data): JsonResponse
    {
        return response()->json($data)->header('Cache-Control', 'no-store');
    }
}
