<?php

namespace App\Modules\Feedback;

use App\Modules\Access\StaffAccess;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FeedbackAttachmentController
{
    public function __construct(private InboxController $feedback, private StaffAccess $access) {}

    public function link(Request $request, string $reference): JsonResponse
    {
        $this->find($request, $reference)->firstOrFail(['attachment.feedback_id']);

        return response()->json([
            'url' => URL::temporarySignedRoute('feedback.attachment.download', now()->addMinutes(5), [...compact('reference'), 'recipient' => $request->user()->id], absolute: false),
        ])->header('Cache-Control', 'no-store');
    }

    public function download(Request $request, string $reference): StreamedResponse
    {
        abort_unless((string) $request->query('recipient') === (string) $request->user()->id, 404);
        $row = $this->find($request, $reference)->firstOrFail(['attachment.name', 'attachment.contents', 'feedback.reference']);
        $contents = base64_decode(Crypt::decryptString($row->contents), true);
        $name = preg_replace('/[^a-zA-Z0-9 ._-]/', '_', Str::ascii(Crypt::decryptString($row->name)));
        DB::table('audit_events')->insert([
            'actor_id' => $request->user()->id, 'action' => 'feedback.attachment.downloaded', 'resource_id' => $row->reference,
            'changed_fields' => '[]', 'occurred_at' => now(),
        ]);

        return response()->streamDownload(static function () use ($contents): void {
            echo $contents;
        }, trim($name, ' ._') ?: 'feedback-attachment', [
            'Content-Type' => 'application/octet-stream', 'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function find(Request $request, string $reference): Builder
    {
        $query = $this->feedback->records($request)->where('feedback.reference', $reference);
        $row = (clone $query)->firstOrFail(['feedback.branch_id', 'feedback.department_id']);
        abort_unless($this->access->allows($request->user(), 'feedback.contact', (int) $row->branch_id, $row->department_id === null ? null : (int) $row->department_id), 404);

        return $query->join('feedback_attachments as attachment', 'attachment.feedback_id', '=', 'feedback.id');
    }
}
