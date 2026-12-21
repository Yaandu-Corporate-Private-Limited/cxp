<?php

namespace App\Modules\Feedback;

use App\Modules\Operations\OperationReviews;

final readonly class FirstPartyFeedbackSource implements FeedbackSource
{
    public function __construct(private string $source, private string $namespace, private ?int $days = null) {}

    public function kind(): string
    {
        return $this->source;
    }

    public function scope(): string
    {
        return $this->source.':'.$this->namespace;
    }

    public function retentionDays(): int
    {
        $days = $this->days ?? config('feedback.retention_days.'.$this->source);
        $cap = OperationReviews::active('retention')?->value;

        return $cap === null ? $days : min($days, $cap);
    }
}
