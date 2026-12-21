<?php

namespace App\Modules\Customer;

use App\Modules\Access\StaffAccess;
use App\Modules\Cases\CaseActivity;
use App\Modules\Resolution\CaseResponses;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

class CustomerValidation
{
    public function start(int $case, int $response): void
    {
        DB::table('customer_validations')->where('case_id', $case)->where('state', 'pending')
            ->update(['state' => 'superseded', 'next_action_at' => null]);
        DB::table('customer_validations')->insert([
            'case_id' => $case, 'case_response_id' => $response,
            'follow_up_hours' => config('customer.follow_up_hours'), 'follow_up_limit' => config('customer.follow_ups'),
            'survey_version' => config('customer.survey_version'), 'next_action_at' => now()->addHours(config('customer.follow_up_hours')),
        ]);
    }

    public function latest(int $case): ?object
    {
        return DB::table('customer_validations')->where('case_id', $case)->orderByDesc('id')->first();
    }

    public function decide(object $case, int $validation, string $decision, ?int $rating, ?string $reason): void
    {
        $row = $this->latest($case->id);
        abort_unless($row !== null && (int) $row->id === $validation
            && ($row->state === 'pending' || ($row->state === 'unverified_closed' && $decision === 'rejected')),
            409, 'This resolution is no longer awaiting that decision.');
        DB::table('customer_validations')->where('id', $row->id)->update([
            'state' => $decision, 'rating' => $rating, 'reason' => $reason === null ? null : Crypt::encryptString($reason),
            'decided_at' => now(), 'next_action_at' => null,
        ]);
        if (in_array($decision, ['partly_resolved', 'rejected'], true)) {
            $owners = app(StaffAccess::class)->eligibleUsers('case.manage', $case->branch_id);
            $owner = $owners->first(fn (object $user): bool => (int) $user->id !== (int) $case->owner_id);
            DB::table('customer_validations')->where('id', $row->id)->update([
                'previous_owner_id' => $case->owner_id, 'reassigned_to' => $owner?->id,
            ]);
            DB::table('cases')->where('id', $case->id)->update([
                'owner_id' => $owner?->id ?? $case->owner_id, 'status' => 'open', 'closed_at' => null, 'updated_at' => now(),
            ]);
        }
    }

    public function mayClose(object $row): bool
    {
        return $row->state === 'pending' && $row->next_action_at !== null
            && now()->gte($row->next_action_at) && $row->follow_ups >= $row->follow_up_limit
            && DB::table('customer_follow_ups')->where('customer_validation_id', $row->id)->count() >= $row->follow_up_limit;
    }

    public function closeWithoutConfirmation(object $case, int $id, int $actor, string $reason): void
    {
        $row = $this->latest($case->id);
        abort_unless($row && (int) $row->id === $id && $this->mayClose($row), 409);
        abort_unless(app(CustomerAccess::class)->trackableCases()->where('cases.id', $case->id)->exists(), 409);
        abort_if($this->blocked($case->id), 409, 'Resolve outstanding work before closure.');
        DB::table('cases')->where('id', $case->id)->update(['status' => 'closed', 'closed_at' => $case->closed_at ?? now(), 'updated_at' => now()]);
        DB::table('customer_validations')->where('id', $id)->update(['state' => 'unverified_closed', 'decided_at' => now(), 'next_action_at' => null]);
        app(CaseActivity::class)->record($case->id, null, $actor, 'closed_unconfirmed', ['reason' => $reason]);
    }

    private function blocked(int $case): bool
    {
        return app(CaseResponses::class)->releaseBlocker($case) !== null
            || DB::table('case_responses')->where('case_id', $case)->whereIn('state', ['approved', 'in_review'])->exists();
    }

    public function tick(): void
    {
        DB::table('customer_sessions')->where('expires_at', '<=', now())->delete();
        DB::table('customer_challenges')->where('created_at', '<=', now()->subDay())->delete();

        $missing = app(CustomerAccess::class)->trackableCases()->join('case_responses as response', 'response.case_id', '=', 'cases.id')
            ->where('response.audience', 'private')->where('response.state', 'published')
            ->where('response.id', fn ($latest) => $latest->from('case_responses as candidate')->whereColumn('candidate.case_id', 'cases.id')
                ->where('candidate.audience', 'private')->where('candidate.state', 'published')->selectRaw('max(candidate.id)'))
            ->whereNotExists(fn ($query) => $query->from('customer_validations')->whereColumn('case_response_id', 'response.id'))
            ->orderBy('response.id')->limit(100)->get(['cases.id as case_id', 'response.id']);
        foreach ($missing as $item) {
            DB::transaction(function () use ($item): void {
                DB::table('cases')->where('id', $item->case_id)->lockForUpdate()->firstOrFail();
                if ($this->latest($item->case_id) === null) {
                    $this->start($item->case_id, $item->id);
                }
            });
        }

        $due = DB::table('customer_validations')->where('state', 'pending')->where('next_action_at', '<=', now())
            ->orderBy('id')->limit(100)->get(['id', 'case_id']);
        foreach ($due as $item) {
            DB::transaction(function () use ($item): void {
                $case = DB::table('cases')->where('id', $item->case_id)->lockForUpdate()->firstOrFail();
                $validation = DB::table('customer_validations')->where('id', $item->id)->where('state', 'pending')->where('next_action_at', '<=', now());
                $row = $validation->first();
                if ($row === null) {
                    return;
                }
                $access = app(CustomerAccess::class);
                if (! $access->cases()->where('cases.id', $case->id)->exists()) {
                    $validation->update(['state' => 'expired', 'next_action_at' => null, 'decided_at' => now()]);

                    return;
                }
                if (! $access->trackableCases()->where('cases.id', $case->id)->exists()) {
                    $validation->update(['next_action_at' => now()->addHours($row->follow_up_hours)]);

                    return;
                }
                if ($row->follow_ups < $row->follow_up_limit) {
                    DB::table('customer_follow_ups')->insert([
                        'customer_validation_id' => $row->id, 'sequence' => $row->follow_ups + 1, 'created_at' => now(),
                    ]);
                    $validation->update(['follow_ups' => $row->follow_ups + 1, 'next_action_at' => now()->addHours($row->follow_up_hours)]);

                    return;
                }
                if ($this->blocked($case->id)) {
                    $validation->update(['next_action_at' => now()->addHours($row->follow_up_hours)]);

                    return;
                }
                if ($case->status !== 'closed') {
                    DB::table('cases')->where('id', $case->id)->update(['status' => 'closed', 'closed_at' => now(), 'updated_at' => now()]);
                }
                $validation->update(['state' => 'unverified_closed', 'decided_at' => now(), 'next_action_at' => null]);
            });
        }
    }
}
