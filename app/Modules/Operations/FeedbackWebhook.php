<?php

namespace App\Modules\Operations;

use App\Modules\Feedback\FeedbackIntake;
use App\Modules\Feedback\FirstPartyFeedbackSource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class FeedbackWebhook
{
    public function __invoke(Request $request, FeedbackIntake $intake): JsonResponse
    {
        $secret = config('operations.feedback_webhook.secret');
        $branch = config('operations.feedback_webhook.branch_id');
        abort_unless(is_string($secret) && strlen($secret) >= 32 && $branch > 0, 404);

        return $this->receive($request, $intake, $secret, $branch, (string) $branch);
    }

    public function connection(Request $request, FeedbackIntake $intake, string $connection): JsonResponse
    {
        return DB::transaction(function () use ($request, $intake, $connection): JsonResponse {
            $query = DB::table('integration_connections')->where('reference', strtoupper($connection));
            $row = (clone $query)->whereNotNull('secret')->lockForUpdate()->firstOrFail();
            $response = $this->receive($request, $intake, Crypt::decryptString($row->secret), $row->branch_id, 'connection:'.$row->reference);
            $query->update(['last_received_at' => now()]);

            return $response;
        });
    }

    private function receive(Request $request, FeedbackIntake $intake, string $secret, int $branch, string $namespace): JsonResponse
    {
        abort_unless($request->isJson(), 415);
        $body = $request->getContent();
        abort_if(strlen($body) > 32768, 413);

        $timestamp = (string) $request->header('X-Yaandu-Timestamp');
        $event = strtolower((string) $request->header('X-Yaandu-Event'));
        $signature = (string) $request->header('X-Yaandu-Signature');
        abort_unless(preg_match('/^[0-9]{10}$/D', $timestamp) && Str::isUuid($event)
            && abs(now()->timestamp - (int) $timestamp) <= config('operations.feedback_webhook.clock_skew_seconds')
            && preg_match('/^sha256=[a-f0-9]{64}$/D', $signature), 401, 'Event authentication failed.');
        $expected = hash_hmac('sha256', $timestamp."\n".$event."\n".$body, $secret);
        abort_unless(hash_equals('sha256='.$expected, $signature), 401, 'Event authentication failed.');
        abort_unless(DB::table('branches')->where('id', $branch)->where('active', true)->exists(), 404);

        // Decode the signed bytes explicitly so query parameters cannot supply unsigned fields.
        $decoded = json_decode($body, true);
        abort_unless(is_array($decoded) && ! array_is_list($decoded), 422, 'Send a JSON feedback object.');
        $values = Validator::validate(['event' => $decoded], [
            'event' => ['required', 'array:message,language,rating'],
            'event.message' => ['required', 'string', 'min:5', 'max:4000'],
            'event.language' => ['required', Rule::in(['en', 'ta'])],
            'event.rating' => ['nullable', 'integer', 'between:1,5'],
        ])['event'];

        $result = $intake->store(new FirstPartyFeedbackSource('webhook', $namespace), [
            'branch_id' => $branch, 'message' => $values['message'], 'language' => $values['language'],
            'rating' => isset($values['rating']) ? (int) $values['rating'] : null,
        ], $event);

        return response()->json(['reference' => $result['reference']], $result['created'] ? 201 : 200)
            ->header('Cache-Control', 'no-store');
    }
}
