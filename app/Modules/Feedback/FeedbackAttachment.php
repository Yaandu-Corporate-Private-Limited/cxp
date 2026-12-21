<?php

namespace App\Modules\Feedback;

use App\Modules\Cases\EvidenceScanner;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class FeedbackAttachment
{
    public function __construct(private EvidenceScanner $scanner) {}

    public function acceptsUploads(bool $reopening = false): bool
    {
        return config($reopening ? 'customer.reopening_evidence' : 'feedback.attachments_enabled') && config('casework.evidence_scanner_enabled');
    }

    public function prepare(UploadedFile $file, bool $reopening = false): array
    {
        abort_unless($this->acceptsUploads($reopening), 503, 'Feedback attachments are unavailable.');
        $contents = $file->get();
        abort_if($contents === '', 422, 'Select a non-empty attachment.');

        return ['name' => Str::limit($file->getClientOriginalName(), 180, ''), 'bytes' => strlen($contents),
            'contents' => base64_encode($contents)];
    }

    public function scan(array $attachment): void
    {
        try {
            $clean = $this->scanner->clean(base64_decode($attachment['contents'], true));
        } catch (RuntimeException) {
            abort(503, 'The attachment scanner is unavailable. Try again later or send the feedback without a file.');
        }
        abort_unless($clean, 422, 'The file did not pass the security scan.');
    }

    public function save(int $feedback, array $attachment): void
    {
        $this->scan($attachment);
        DB::table('feedback_attachments')->insert([
            'feedback_id' => $feedback,
            'name' => Crypt::encryptString($attachment['name']),
            'bytes' => $attachment['bytes'],
            'contents' => Crypt::encryptString($attachment['contents']),
        ]);
    }
}
