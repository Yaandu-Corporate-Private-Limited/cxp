<?php

namespace App\Modules\Recognition;

use App\Modules\Access\StaffAccess;
use App\Modules\Feedback\InboxController;
use App\Modules\Workflow\WorkflowNotices;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class RecognitionController
{
    public function __construct(private StaffAccess $access, private WorkflowNotices $notices, private InboxController $feedback) {}

    public function index(Request $request): JsonResponse
    {
        $actor = $request->user();
        abort_unless($this->access->verified($actor), 403);
        $request->validate(['page' => ['nullable', 'integer', 'min:1', 'max:10000']]);
        $queue = $this->scoped($request)->leftJoin('recognitions as award', 'award.recommendation_id', '=', 'suggestion.id')
            ->join('branches as branch', 'branch.id', '=', 'cases.branch_id')
            ->leftJoin('departments as department', 'department.id', '=', 'suggestion.department_id')
            ->orderByDesc('suggestion.id')->simplePaginate(25, [
                'suggestion.id', 'suggestion.topic', 'branch.name as branch', 'award.state', 'department.name as department',
            ]);
        $mine = DB::table('recognitions as award')->join('case_recognition_recommendations as suggestion', 'suggestion.id', '=', 'award.recommendation_id')
            ->where('award.recipient_id', $actor->id)->where('award.state', 'approved')
            ->join('recognition_events as decision', 'decision.recognition_id', '=', 'award.id')->where('decision.action', 'approved')
            ->orderByDesc('decision.id')->limit(50)->get(['suggestion.topic', 'decision.created_at'])
            ->map(fn (object $item): array => [
                'topic' => $item->topic, 'created_at' => Carbon::parse($item->created_at, 'UTC')->toISOString(),
            ]);

        return $this->json(['data' => $queue->items(), 'has_more' => $queue->hasMorePages(), 'mine' => $mine]);
    }

    public function show(Request $request, int $suggestion): JsonResponse
    {
        $row = $this->find($request, $suggestion);
        $award = DB::table('recognitions')->where('recommendation_id', $suggestion)->first();
        $actor = $request->user();
        $source = $this->sourceReference($request, $row);

        return $this->json(['data' => [
            'id' => $row->id, 'topic' => $row->topic,
            'case_reference' => $this->access->allows($actor, 'case.view', $row->branch_id) ? $row->case_reference : null,
            'source_reference' => $source,
            'source_available' => $this->sourceAvailable($row),
            'can_nominate' => $this->allows($request, $row, 'recognition.nominate'),
            'can_verify' => $award !== null && $this->independent($request, $award) && $this->allows($request, $row, 'recognition.verify'),
            'can_approve' => $award !== null && $this->independent($request, $award) && $this->allows($request, $row, 'recognition.approve'),
            'recipients' => $award === null && $this->allows($request, $row, 'recognition.nominate') ? $this->eligible($row) : [],
            'nomination' => $award === null ? null : [
                'state' => $award->state, 'recipient' => DB::table('users')->where('id', $award->recipient_id)->value('name'),
                'rationale' => Crypt::decryptString($award->rationale),
                'history' => DB::table('recognition_events as event')->join('users as actor', 'actor.id', '=', 'event.actor_id')
                    ->where('event.recognition_id', $award->id)->orderBy('event.id')->get(['event.action', 'event.note', 'event.created_at', 'actor.name'])
                    ->map(fn (object $event): array => [...(array) $event, 'note' => $event->note === null ? null : Crypt::decryptString($event->note)]),
            ],
        ]]);
    }

    public function nominate(Request $request, int $suggestion): JsonResponse
    {
        $values = $request->validate(['recipient_id' => ['required', 'integer'], 'rationale' => ['required', 'string', 'max:2000']]);
        DB::transaction(function () use ($request, $suggestion, $values): void {
            $row = $this->find($request, $suggestion, lock: true);
            abort_unless($this->allows($request, $row, 'recognition.nominate'), 403);
            abort_unless($this->sourceAvailable($row), 409, 'The source feedback is unavailable.');
            abort_if(DB::table('recognitions')->where('recommendation_id', $suggestion)->exists(), 409, 'A nomination already exists.');
            abort_unless($this->eligible($row)->contains('id', $values['recipient_id']), 422, 'Choose an eligible staff recipient.');
            $award = DB::table('recognitions')->insertGetId([
                'recommendation_id' => $suggestion, 'recipient_id' => $values['recipient_id'],
                'submitted_by' => $request->user()->id, 'rationale' => Crypt::encryptString($values['rationale']),
                'state' => 'nominated', 'created_at' => now(),
            ]);
            $this->record($award, $request->user()->id, 'nominated');
        });

        return $this->json(['message' => 'Nomination recorded.'], 201);
    }

    public function decide(Request $request, int $suggestion): JsonResponse
    {
        $values = $request->validate([
            'action' => ['required', Rule::in(['verify', 'approve', 'reject'])], 'note' => ['required', 'string', 'max:2000'],
        ]);
        DB::transaction(function () use ($request, $suggestion, $values): void {
            $row = $this->find($request, $suggestion, lock: true);
            $award = DB::table('recognitions')->where('recommendation_id', $suggestion)->firstOrFail();
            [$expected, $permission, $state] = match ($values['action']) {
                'verify' => ['nominated', 'recognition.verify', 'verified'],
                'approve' => ['verified', 'recognition.approve', 'approved'],
                'reject' => in_array($award->state, ['verified', 'approved'], true)
                    ? ['verified', 'recognition.approve', 'rejected'] : ['nominated', 'recognition.verify', 'rejected'],
            };
            abort_unless($this->independent($request, $award) && $this->allows($request, $row, $permission), 403,
                'An independent scoped reviewer is required.');
            abort_unless($award->state === $expected, 409, 'This decision is unavailable in the current state.');
            if ($values['action'] === 'verify') {
                abort_unless($this->sourceReference($request, $row) !== null, 403, 'Source feedback access is required for verification.');
            }
            if ($values['action'] !== 'reject') {
                abort_unless($this->sourceAvailable($row) && $this->eligible($row)->contains('id', $award->recipient_id), 409,
                    'The feedback or nominated recipient is no longer eligible.');
            }
            DB::table('recognitions')->where('id', $award->id)->update(['state' => $state]);
            $this->record($award->id, $request->user()->id, $state, $values['note']);
            if ($state === 'approved') {
                $this->notices->recognitionApproved($award->id, $award->recipient_id);
            }
        });

        return $this->json(['message' => 'Recognition decision saved.']);
    }

    private function scoped(Request $request): Builder
    {
        return $this->access->scope($request->user(), DB::table('case_recognition_recommendations as suggestion')
            ->join('cases', 'cases.id', '=', 'suggestion.case_id'), 'cases.branch_id', 'suggestion.department_id', 'recognition.view');
    }

    private function find(Request $request, int $id, bool $lock = false): object
    {
        return $this->scoped($request)->where('suggestion.id', $id)->when($lock, fn (Builder $query) => $query->lockForUpdate())
            ->firstOrFail(['suggestion.id', 'suggestion.topic', 'suggestion.department_id', 'cases.branch_id', 'cases.feedback_id', 'cases.reference as case_reference']);
    }

    private function sourceReference(Request $request, object $row): ?string
    {
        return $this->feedback->records($request)->where('feedback.id', $row->feedback_id)->value('feedback.reference');
    }

    private function sourceAvailable(object $row): bool
    {
        return $row->feedback_id !== null && DB::table('feedback')->where('id', $row->feedback_id)
            ->where('expires_at', '>', now())->exists();
    }

    private function eligible(object $row): Collection
    {
        return $this->access->eligibleUsers('recognition.receive', $row->branch_id, $row->department_id, false);
    }

    private function allows(Request $request, object $row, string $ability): bool
    {
        return $this->access->allows($request->user(), $ability, $row->branch_id, $row->department_id);
    }

    private function independent(Request $request, object $award): bool
    {
        return ! in_array($request->user()->id, [(int) $award->submitted_by, (int) $award->recipient_id], true);
    }

    private function record(int $award, int $actor, string $action, ?string $note = null): void
    {
        DB::table('recognition_events')->insert([
            'recognition_id' => $award, 'actor_id' => $actor, 'action' => $action,
            'note' => $note === null ? null : Crypt::encryptString($note), 'created_at' => now(),
        ]);
    }

    private function json(array $data, int $status = 200): JsonResponse
    {
        return response()->json($data, $status)->header('Cache-Control', 'no-store');
    }
}
