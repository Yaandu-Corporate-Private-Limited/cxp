<?php

namespace App\Modules\Feedback;

interface FeedbackSource
{
    public function kind(): string;

    public function scope(): string;

    public function retentionDays(): int;
}
