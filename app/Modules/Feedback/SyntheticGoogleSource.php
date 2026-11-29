<?php

namespace App\Modules\Feedback;

use LogicException;

final class SyntheticGoogleSource implements FeedbackSource
{
    public function __construct()
    {
        if (! app()->environment('local', 'testing') || ! config('feedback.synthetic_google_enabled')) {
            throw new LogicException('Synthetic review adapter is disabled.');
        }
    }

    public function kind(): string
    {
        return 'google_fixture';
    }

    public function scope(): string
    {
        return 'google_fixture:synthetic';
    }

    public function retentionDays(): int
    {
        return config('feedback.retention_days.google_fixture');
    }

    public function fixture(int $branch): array
    {
        return [
            'branch_id' => $branch,
            'message' => 'Synthetic fixture: staff explained the registration process clearly.',
            'language' => 'en',
            'rating' => 4,
        ];
    }
}
