<?php

namespace App\Modules\Feedback;

use App\Modules\Access\StaffAccess;
use App\Modules\Intelligence\LocalWriting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;

class FeedbackTranslationController
{
    public function __invoke(Request $request, string $reference, InboxController $inbox, StaffAccess $access, LocalWriting $writing): JsonResponse
    {
        abort_unless($writing->available(), 404);
        $row = $inbox->records($request)->where('feedback.reference', $reference)->firstOrFail();
        abort_unless($access->allows($request->user(), 'feedback.contact', (int) $row->branch_id,
            $row->department_id === null ? null : (int) $row->department_id), 404);
        abort_unless($writing->canTranslate($row), 422, 'This feedback requires manual translation.');
        $values = $request->validate([
            'locale' => ['required', 'in:en,ta'],
            'safe_to_process' => ['required', 'accepted'],
        ]);
        $text = $writing->transform('translate', $values['locale'], Crypt::decryptString($row->message));

        return response()->json(['text' => $text, 'locale' => $values['locale']])->header('Cache-Control', 'no-store');
    }
}
