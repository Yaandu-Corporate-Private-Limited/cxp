<?php

namespace App\Modules\Intelligence;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use JsonException;

class ReviewedAspects
{
    public function __construct(private LanguageRules $rules) {}

    public function sync(int $analysis, array $review): void
    {
        DB::table('feedback_reviewed_aspects')->where('analysis_id', $analysis)->delete();
        if (! in_array($review['decision'] ?? null, ['accepted', 'corrected'], true)) {
            return;
        }

        $rows = [];
        foreach ($review['aspects'] ?? [] as $aspect) {
            $topic = $aspect['topic'] ?? null;
            $sentiment = $aspect['sentiment'] ?? null;
            if (in_array($topic, $this->rules->topics(), true) && in_array($sentiment, ['positive', 'negative'], true)) {
                $rows[$topic.':'.$sentiment] = ['analysis_id' => $analysis, 'topic' => $topic, 'sentiment' => $sentiment];
            }
        }
        if ($rows !== []) {
            DB::table('feedback_reviewed_aspects')->insert(array_values($rows));
        }
    }

    public function backfill(): array
    {
        $updated = 0;
        $unreadable = 0;
        DB::table('feedback_analyses')->where('state', 'reviewed')->select('id')->chunkById(200, function ($rows) use (&$updated, &$unreadable): void {
            foreach ($rows as $row) {
                DB::transaction(function () use ($row, &$updated, &$unreadable): void {
                    $saved = DB::table('feedback_analyses')->where('id', $row->id)->where('state', 'reviewed')->lockForUpdate()->value('review');
                    if ($saved === null) {
                        return;
                    }
                    try {
                        $review = json_decode(Crypt::decryptString($saved), true, flags: JSON_THROW_ON_ERROR);
                    } catch (DecryptException|JsonException) {
                        $unreadable++;

                        return;
                    }
                    if (! is_array($review)) {
                        $unreadable++;

                        return;
                    }
                    $this->sync($row->id, $review);
                    $updated++;
                });
            }
        });

        return compact('updated', 'unreadable');
    }
}
