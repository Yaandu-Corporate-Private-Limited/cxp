<?php

namespace App\Modules\Resolution;

use App\Modules\Feedback\InboxController;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use JsonException;

class ResponseDraftSuggestion
{
    public function __construct(private InboxController $feedback) {}

    public function text(Request $request, object $case, string $audience, string $locale): array
    {
        $greeting = config('response_drafting.greeting.'.$locale);
        $topic = $audience === 'private' && $case->feedback_id !== null ? $this->reviewedTopic($request, $case->feedback_id) : null;
        $acknowledgement = $topic === null ? null : config('response_drafting.acknowledgements.'.$topic.'.'.$locale);

        return [
            'body' => $acknowledgement ?? $greeting,
            'basis' => $acknowledgement === null ? 'generic' : 'reviewed_feedback',
        ];
    }

    private function reviewedTopic(Request $request, int $feedback): ?string
    {
        $review = $this->feedback->records($request)->where('feedback.id', $feedback)
            ->join('feedback_analyses as analysis', 'analysis.feedback_id', '=', 'feedback.id')
            ->where('analysis.state', 'reviewed')->value('analysis.review');
        if ($review === null) {
            return null;
        }

        try {
            $data = json_decode(Crypt::decryptString($review), true, flags: JSON_THROW_ON_ERROR);
        } catch (DecryptException|JsonException) {
            return null;
        }

        if (! in_array($data['decision'] ?? null, ['accepted', 'corrected'], true)) {
            return null;
        }

        $topics = config('response_drafting.acknowledgements');
        foreach ($data['aspects'] ?? [] as $aspect) {
            if (isset($topics[$aspect['topic'] ?? '']) && in_array($aspect['sentiment'] ?? null, ['negative', 'mixed'], true)) {
                return $aspect['topic'];
            }
        }

        return null;
    }
}
