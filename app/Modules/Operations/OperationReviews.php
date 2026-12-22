<?php

namespace App\Modules\Operations;

use App\Modules\Feedback\InboxController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

class OperationReviews
{
    public static function active(string $kind): ?object
    {
        if (! Schema::hasTable('operation_reviews')) {
            return null;
        }

        return DB::table('operation_reviews')->where('kind', $kind)->where('state', 'approved')->latest('id')->first();
    }

    public static function threshold(): float
    {
        $percent = self::active('classifier')?->value;

        return $percent === null ? (float) config('feedback_ai.confidence_threshold') : $percent / 100;
    }

    public function history(Request $request, bool $classifier): array
    {
        if (! Schema::hasTable('operation_reviews')) {
            return ['available' => false];
        }

        $items = DB::table('operation_reviews as review')
            ->when($classifier, fn ($q) => $q->where('kind', 'classifier'), fn ($q) => $q->where('kind', '<>', 'classifier'))
            ->orderByRaw("case when state = 'pending' then 0 else 1 end")->orderByDesc('id')->limit(50)->get();

        return [
            'available' => true,
            'version' => self::active($classifier ? 'classifier' : 'retention')?->id,
            'cap' => $classifier ? null : self::active('retention')?->value,
            'items' => $items->map(function ($row) use ($request) {
                $reference = $row->feedback_id ? app(InboxController::class)->records($request)
                    ->where('feedback.id', $row->feedback_id)->value('reference') : null;

                return [
                    'id' => $row->id, 'kind' => $row->kind, 'value' => $row->value, 'state' => $row->state,
                    'created_at' => $row->created_at, 'reference' => $reference,
                    'reason' => $row->kind !== 'deletion' || $reference ? Crypt::decryptString($row->reason) : null,
                    'can_decide' => $row->state === 'pending' && $row->requested_by !== $request->user()->id
                        && ($row->kind !== 'deletion' || $reference !== null),
                ];
            }),
        ];
    }

    public function submit(Request $request): void
    {
        $values = $request->validate([
            'kind' => ['required', Rule::in(['classifier', 'retention', 'deletion'])],
            'reason' => ['required', 'string', 'max:500'],
            'version' => ['present', 'nullable', 'integer'],
            'value' => ['exclude_if:kind,deletion', 'required', 'integer', 'min:1', 'max:'.($request->input('kind') === 'classifier' ? 100 : 365)],
            'reference' => ['exclude_unless:kind,deletion', 'required', 'ulid'],
        ]);
        DB::transaction(function () use ($values, $request): void {
            $kind = $values['kind'];
            $feedback = $kind === 'deletion' ? app(InboxController::class)->records($request)
                ->where('reference', $values['reference'])->lockForUpdate()->firstOrFail(['id'])->id : null;
            $this->serializeChanges();
            if ($kind !== 'deletion') {
                abort_if((int) $values['version'] !== (int) self::active($kind)?->id, 409, 'Refresh the current policy.');
            }
            abort_if(DB::table('operation_reviews')->where('kind', $kind)->where('feedback_id', $feedback)
                ->where('state', 'pending')->exists(), 409, 'A request is already pending.');
            $immediate = $kind === 'classifier';
            $id = DB::table('operation_reviews')->insertGetId([
                'kind' => $kind, 'state' => $immediate ? 'approved' : 'pending',
                'requested_by' => $request->user()->id, 'created_at' => now(), 'feedback_id' => $feedback,
                'decided_by' => $immediate ? $request->user()->id : null, 'decided_at' => $immediate ? now() : null,
                'reason' => Crypt::encryptString($values['reason']), 'value' => $values['value'] ?? null,
            ]);
            $this->audit($request, $id, $kind.($immediate ? '.updated' : '.requested'));
        }, attempts: 3);
    }

    public function decide(Request $request, int $review): void
    {
        $state = $request->validate(['state' => ['required', Rule::in(['approved', 'rejected'])]])['state'];
        DB::transaction(function () use ($request, $review, $state): void {
            $this->serializeChanges();
            $query = DB::table('operation_reviews')->where('id', $review);
            $row = $query->lockForUpdate()->firstOrFail();
            abort_if($row->requested_by === $request->user()->id, 403);
            abort_unless($row->state === 'pending', 409);
            if ($row->kind === 'deletion') {
                app(InboxController::class)->records($request)->where('feedback.id', $row->feedback_id)->firstOrFail();
            }
            $query->update(['state' => $state, 'decided_at' => now(), 'decided_by' => $request->user()->id]);
            $this->audit($request, $review, $row->kind.'.'.$state);
        }, attempts: 3);
    }

    private function serializeChanges(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('LOCK TABLE operation_reviews IN SHARE ROW EXCLUSIVE MODE');

            return;
        }

        DB::table('operation_reviews')->orderBy('id')->lockForUpdate()->get(['id']);
    }

    private function audit(Request $request, int $id, string $action): void
    {
        DB::table('audit_events')->insert([
            'actor_id' => $request->user()->id, 'action' => $action, 'resource_id' => (string) $id,
            'changed_fields' => '["state"]', 'occurred_at' => now(),
        ]);
    }
}
