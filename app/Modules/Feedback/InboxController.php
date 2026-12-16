<?php

namespace App\Modules\Feedback;

use App\Modules\Access\StaffAccess;
use App\Modules\Intelligence\LocalWriting;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class InboxController
{
    public function __construct(private StaffAccess $access, private FeedbackIntake $intake) {}

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:30'],
            'branch_id' => ['nullable', 'integer'],
            'department_id' => ['nullable', 'integer'],
            'source' => ['nullable', Rule::in(array_keys(config('feedback.retention_days')))],
            'status' => ['nullable', Rule::in(config('feedback.statuses'))],
            'sentiment' => ['nullable', Rule::in(config('feedback.sentiments'))],
            'priority' => ['nullable', Rule::in(config('feedback.priorities'))],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $query = $this->records($request);
        foreach (['branch_id', 'department_id', 'source', 'status', 'sentiment', 'priority'] as $column) {
            if (isset($filters[$column])) {
                $query->where('feedback.'.$column, $filters[$column]);
            }
        }
        if (isset($filters['from'])) {
            $query->where('feedback.created_at', '>=', $filters['from'].' 00:00:00');
        }
        if (isset($filters['to'])) {
            $query->where('feedback.created_at', '<', Carbon::parse($filters['to'], 'UTC')->addDay());
        }
        if (isset($filters['q'])) {
            $this->search($query, $filters['q']);
        }
        $page = $query->orderByDesc('feedback.id')->simplePaginate($filters['per_page'] ?? 30, ['feedback.*']);

        return response()->json([
            'data' => collect($page->items())->map(fn (object $row) => $this->summary($row, true)),
            'has_more' => $page->hasMorePages(),
            'intake_branches' => $this->access->scope($request->user(), DB::table('branches'), 'id', departmentColumn: null, permission: 'feedback.intake')
                ->where('active', true)->pluck('id'),
            'case_creation_branches' => $this->access->scope($request->user(), DB::table('branches'), 'id', departmentColumn: null, permission: 'case.manage')
                ->where('active', true)->pluck('id'),
            'can_bulk_triage' => $this->access->scope($request->user(), DB::table('branches'), 'id', departmentColumn: null, permission: 'feedback.triage')->exists(),
            'can_manage_channels' => $this->access->scope($request->user(), DB::table('branches'), 'id', departmentColumn: null, permission: 'feedback.channels')->exists(),
        ]);
    }

    public function show(Request $request, LocalWriting $writing, string $reference): JsonResponse
    {
        $row = $this->records($request)->where('reference', $reference)->firstOrFail();
        $canViewContact = $this->access->allows($request->user(), 'feedback.contact', (int) $row->branch_id, $this->department($row));
        $attachment = $canViewContact ? DB::table('feedback_attachments')->where('feedback_id', $row->id)->first(['name', 'bytes']) : null;
        $data = $this->summary($row) + [
            'message' => Crypt::decryptString($row->message),
            'question_answers' => $row->question_answers === null ? []
                : json_decode(Crypt::decryptString($row->question_answers), true, flags: JSON_THROW_ON_ERROR),
            'contact_mobile' => $row->contact_mobile !== null && $canViewContact
                ? Crypt::decryptString($row->contact_mobile) : null,
            'contact_email' => $row->contact_email !== null && $canViewContact
                ? Crypt::decryptString($row->contact_email) : null,
            'translation_enabled' => $canViewContact && $writing->available() && $writing->canTranslate($row),
            'attachment' => $attachment === null ? null : ['name' => Crypt::decryptString($attachment->name), 'bytes' => $attachment->bytes],
            'consent_version' => $row->consent_version,
            'analysis_state' => DB::table('feedback_analyses')->where('feedback_id', $row->id)->value('state'),
            'case_reference' => $this->access->allows($request->user(), 'case.view', (int) $row->branch_id)
                ? DB::table('cases')->where('feedback_id', $row->id)->value('reference') : null,
            'can_create_case' => $this->access->allows($request->user(), 'case.manage', (int) $row->branch_id) && $row->source !== 'google_fixture',
            'can_triage' => $this->access->allows($request->user(), 'feedback.triage', (int) $row->branch_id, $this->department($row)),
            'duplicates' => $this->records($request)->where('branch_id', $row->branch_id)
                ->where('duplicate_fingerprint', $row->duplicate_fingerprint)->where('id', '<>', $row->id)
                ->orderByDesc('id')->limit(10)->get(['reference', 'status', 'created_at']),
            'events' => DB::table('feedback_events')->where('feedback_id', $row->id)->orderByDesc('id')->limit(50)->get(['action', 'note', 'occurred_at'])
                ->map(fn (object $event) => [
                    'action' => $event->action, 'occurred_at' => Carbon::parse($event->occurred_at, 'UTC')->toISOString(),
                    'note' => $event->note === null ? null : Crypt::decryptString($event->note),
                ]),
        ];
        $data['contact_verified'] = $data['contact_email'] !== null && $row->contact_verified_at !== null;
        if ($data['contact_email'] !== null || $data['contact_mobile'] !== null) {
            DB::table('audit_events')->insert([
                'actor_id' => $request->user()->id, 'action' => 'feedback.contact.viewed', 'resource_id' => $row->reference,
                'changed_fields' => '[]', 'occurred_at' => now(),
            ]);
        }

        return response()->json(['data' => $data]);
    }

    public function triage(Request $request, string $reference): JsonResponse
    {
        $values = $request->validate([
            'status' => ['required', Rule::in(config('feedback.statuses'))],
            'sentiment' => ['required', Rule::in(config('feedback.sentiments'))],
            'priority' => ['required', Rule::in(config('feedback.priorities'))],
            'department_id' => ['present', 'nullable', 'integer'],
            'service_category_id' => ['present', 'nullable', 'integer'],
        ]);

        DB::transaction(function () use ($request, $reference, $values): void {
            $row = $this->writable($request, $reference);
            $department = $values['department_id'] === null ? null : (int) $values['department_id'];
            $branch = (int) $row->branch_id;
            if ($department !== null && ! DB::table('departments')->where('id', $department)->where('branch_id', $branch)->where('active', true)->exists()) {
                throw ValidationException::withMessages(['department_id' => 'Select an active department in this branch.']);
            }
            if ($values['service_category_id'] !== null && ! DB::table('service_categories')
                ->where('id', $values['service_category_id'])->where('branch_id', $branch)->where('department_id', $department)->exists()) {
                throw ValidationException::withMessages(['service_category_id' => 'Select a category mapped to this department.']);
            }
            abort_unless($this->access->allows($request->user(), 'feedback.triage', $branch, $department), 403);
            $this->saveTriage($request, $row, $values);
        });

        return response()->json(['message' => 'Triage saved.']);
    }

    public function bulk(Request $request): JsonResponse
    {
        $values = $request->validate([
            'references' => ['required', 'array', 'list', 'max:30'],
            'references.*' => ['required', 'ulid', 'distinct'],
            'status' => ['required', Rule::in(config('feedback.statuses'))],
        ]);

        DB::transaction(function () use ($request, $values): void {
            $references = $values['references'];
            sort($references);
            foreach ($references as $reference) {
                $this->saveTriage($request, $this->writable($request, $reference), ['status' => $values['status']]);
            }
        });

        return response()->json(['message' => 'Selected feedback updated.']);
    }

    public function note(Request $request, string $reference): JsonResponse
    {
        $note = $request->validate(['note' => ['required', 'string', 'max:2000']])['note'];
        DB::transaction(function () use ($request, $reference, $note): void {
            $row = $this->writable($request, $reference);
            $this->event($request, $row, 'note', Crypt::encryptString($note));
        });

        return response()->json(['message' => 'Note added.'], 201);
    }

    public function records(Request $request): Builder
    {
        return $this->access->scope($request->user(), DB::table('feedback'), 'feedback.branch_id', 'feedback.department_id', 'feedback.view')
            ->when(! config('feedback.synthetic_google_enabled') || ! app()->environment('local', 'testing'),
                fn (Builder $query) => $query->where('feedback.source', '<>', 'google_fixture'))
            ->where('feedback.expires_at', '>', now());
    }

    private function writable(Request $request, string $reference): object
    {
        $row = $this->records($request)->where('reference', $reference)->lockForUpdate()->firstOrFail();
        abort_unless($this->access->allows($request->user(), 'feedback.triage', (int) $row->branch_id, $this->department($row)), 403);

        return $row;
    }

    private function department(object $row): ?int
    {
        return $row->department_id === null ? null : (int) $row->department_id;
    }

    private function search(Builder $query, string $value): void
    {
        if (Str::isUlid($value)) {
            $query->where('reference', Str::upper($value));

            return;
        }
        if (preg_match('/^FB-([0-9A-Z]{6})$/i', $value, $match)) {
            $query->whereLike('reference', '%'.strtoupper($match[1]));

            return;
        }
        $terms = array_slice($this->intake->termHashes($value), 0, 8);
        if ($terms === []) {
            $query->whereRaw('1 = 0');
        }
        foreach ($terms as $term) {
            $query->whereExists(fn (Builder $match) => $match->from('feedback_search_terms')
                ->whereColumn('feedback_search_terms.feedback_id', 'feedback.id')->where('term_hash', $term));
        }
    }

    private function summary(object $row, bool $preview = false): array
    {
        $data = array_intersect_key((array) $row, array_flip([
            'reference', 'branch_id', 'department_id', 'service_category_id', 'source',
            'status', 'sentiment', 'priority', 'rating', 'language', 'created_at',
        ]));
        $data['created_at'] = Carbon::parse($row->created_at, 'UTC')->toISOString();
        if ($preview) {
            $data['preview'] = Str::limit(Crypt::decryptString($row->message), 140);
        }

        return $data;
    }

    private function saveTriage(Request $request, object $row, array $values): void
    {
        DB::table('feedback')->where('id', $row->id)->update([...$values, 'updated_at' => now()]);
        $this->event($request, $row, 'triaged');
    }

    private function event(Request $request, object $row, string $action, ?string $note = null): void
    {
        DB::table('feedback_events')->insert([
            'feedback_id' => $row->id, 'actor_id' => $request->user()->id,
            'action' => $action, 'note' => $note, 'occurred_at' => now(),
        ]);
    }
}
