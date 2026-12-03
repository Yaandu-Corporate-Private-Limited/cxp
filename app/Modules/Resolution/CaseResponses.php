<?php

namespace App\Modules\Resolution;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

class CaseResponses
{
    public function latest(int $case, string $audience): ?object
    {
        return DB::table('case_responses')->where('case_id', $case)->where('audience', $audience)
            ->orderByDesc('version')->first();
    }

    public function record(int $response, int $actor, string $action, ?string $reason = null): void
    {
        DB::table('case_response_events')->insert([
            'response_id' => $response, 'actor_id' => $actor, 'action' => $action,
            'reason' => $reason === null ? null : Crypt::encryptString($reason), 'created_at' => now(),
        ]);
    }

    public function assertReady(int $case): void
    {
        $blocker = $this->releaseBlocker($case);
        abort_if($blocker !== null, 409, $blocker ?? '');
    }

    public function releaseBlocker(int $case): ?string
    {
        $relevant = DB::table('tickets')->where('case_id', $case)
            ->where(fn ($query) => $query->where('mandatory', true)->orWhereIn('priority', ['high', 'urgent']));
        if ((clone $relevant)->where('status', '<>', 'resolved')->exists()) {
            return 'Resolve the required and high-risk tickets before releasing a response.';
        }

        $unsupported = (clone $relevant)->whereIn('priority', ['high', 'urgent'])->whereNotExists(
            fn ($query) => $query->from('ticket_verification_requests as review')
                ->join('verification_evidence as evidence', 'evidence.verification_request_id', '=', 'review.id')
                ->whereColumn('review.ticket_id', 'tickets.id')
                ->where('review.state', 'approved')->whereColumn('review.decided_by', '<>', 'review.requested_by')
                ->where('review.id', fn ($latest) => $latest->from('ticket_verification_requests as candidate')
                    ->whereColumn('candidate.ticket_id', 'tickets.id')->selectRaw('max(candidate.id)'))
        )->exists();

        return $unsupported ? 'Attach scanned corrective evidence to the latest independent verification for each high-risk ticket.' : null;
    }

    public function customerProjection(int $case): array
    {
        $messages = DB::table('case_responses')->where('case_id', $case)->where('audience', 'private')
            ->where('state', 'published')->orderBy('version')->get(['body', 'version', 'published_at']);

        return ['messages' => $messages->map(fn (object $message): array => [
            'version' => $message->version,
            'message' => Crypt::decryptString($message->body),
            'published_at' => Carbon::parse($message->published_at, 'UTC')->toISOString(),
        ])->all()];
    }

    public function assertNoSensitiveContent(string $body): void
    {
        $normalised = html_entity_decode($body, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $patterns = [
            '/[\pL\pN._%+\-]+\s*@\s*[\pL\pN.-]+\.[\pL]{2,}/u',
            '/(?<!\pN)(?:\pN[\s().+\-]*){8,}(?!\pN)/u',
            '/\b(?:patient\s*(?:name|id)|medical\s+record|diagnos(?:is|ed)|mrn|aadhaar|hospital\s+number)\b/iu',
            '/(?:நோயாளி\s*(?:பெயர்|எண்)|மருத்துவ\s*பதிவு|ஆதார்)/u',
            '~https?://|www\.|<\s*/?\s*[a-z]~iu',
        ];
        foreach ($patterns as $pattern) {
            abort_if(preg_match($pattern, $normalised) === 1, 422,
                'Remove possible personal or clinical details, links and markup before submitting or releasing this public response.');
        }
    }
}
