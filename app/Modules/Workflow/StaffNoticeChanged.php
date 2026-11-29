<?php

namespace App\Modules\Workflow;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

class StaffNoticeChanged implements ShouldBroadcastNow
{
    public function __construct(private int $userId) {}

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel('staff.notices.'.$this->userId);
    }

    public function broadcastAs(): string
    {
        return 'notices.changed';
    }

    public function broadcastWith(): array
    {
        return ['refresh' => true];
    }
}
