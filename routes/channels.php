<?php

use App\Models\User;
use App\Modules\Access\StaffAccess;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('staff.notices.{userId}', fn (User $user, string $userId): bool => app(StaffAccess::class)->canSubscribeToNotices($user) && (string) $user->id === $userId
);
