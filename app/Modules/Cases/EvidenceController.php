<?php

namespace App\Modules\Cases;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class EvidenceController
{
    public function __construct(
        private TicketController $tickets,
        private EvidenceScanner $scanner,
        private CaseActivity $activity,
    ) {}

    public function index(Request $request, string $reference): JsonResponse
    {
        $ticket = $this->tickets->scope($request)->where('ticket.reference', $reference)->firstOrFail(['ticket.id']);

        return response()->json(['data' => DB::table('ticket_attachments')->where('ticket_id', $ticket->id)
            ->orderByDesc('id')->limit(50)->get(['reference', 'name', 'bytes', 'scanned_at'])
            ->map(fn (object $row): array => [
                'reference' => $row->reference,
                'name' => Crypt::decryptString($row->name),
                'bytes' => $row->bytes,
                'scanned_at' => Carbon::parse($row->scanned_at, 'UTC')->toISOString(),
            ])]);
    }

    public function upload(Request $request, string $reference): JsonResponse
    {
        // Check the scope before passing any file contents to the scanner.
        DB::transaction(fn () => $this->tickets->locked($request, $reference, 'ticket.work'));
        abort_unless(config('casework.evidence_scanner_enabled'), 503, 'Evidence scanner is disabled.');
        $file = $request->validate([
            'file' => ['required', 'file', 'mimes:pdf,png,jpg,jpeg,txt', 'max:768'],
        ])['file'];
        $contents = $file->get();
        abort_if($contents === '', 422, 'Select a non-empty evidence file.');
        try {
            $clean = $this->scanner->clean($contents);
        } catch (RuntimeException) {
            abort(503, 'Evidence scanner is unavailable. Try again later.');
        }

        abort_unless($clean, 422, 'The file did not pass the security scan.');

        $key = (string) Str::ulid();
        $path = $key.'.encrypted';
        $storage = Storage::disk('case_evidence');
        if (! $storage->put($path, Crypt::encryptString($contents))) {
            abort(503, 'Private evidence storage is unavailable.');
        }

        try {
            DB::transaction(function () use ($request, $reference, $file, $key, $path, $contents): void {
                [$ticket] = $this->tickets->locked($request, $reference, 'ticket.work');
                DB::table('ticket_attachments')->insert([
                    'ticket_id' => $ticket->id,
                    'uploaded_by' => $request->user()->id,
                    'reference' => $key,
                    'storage_path' => $path,
                    'name' => Crypt::encryptString(Str::limit($file->getClientOriginalName(), 180, '')),
                    'bytes' => strlen($contents),
                    'scanned_at' => now(),
                ]);
                $this->activity->record($ticket->case_id, $ticket->id, $request->user()->id, 'evidence_uploaded');
            });
        } catch (Throwable $error) {
            $storage->delete($path);

            throw $error;
        }

        return response()->json(['message' => 'Scanned evidence attached.'], 201);
    }

    public function link(Request $request, string $reference, string $attachment): JsonResponse
    {
        $this->find($request, $reference, $attachment);

        return response()->json([
            'url' => URL::temporarySignedRoute('casework.evidence.download', now()->addMinutes(5), [...compact('reference', 'attachment'), 'recipient' => $request->user()->id], absolute: false),
        ]);
    }

    public function download(Request $request, string $reference, string $attachment): StreamedResponse
    {
        abort_unless((string) $request->query('recipient') === (string) $request->user()->id, 404);
        $row = $this->find($request, $reference, $attachment);
        $encrypted = Storage::disk('case_evidence')->get($row->storage_path);
        abort_if($encrypted === null, 404);
        $contents = Crypt::decryptString($encrypted);
        $name = preg_replace('/[^a-zA-Z0-9 ._-]/', '_', Str::ascii(Crypt::decryptString($row->name)));

        return response()->streamDownload(static function () use ($contents): void {
            echo $contents;
        }, trim($name, ' ._') ?: 'ticket-evidence', [
            'Content-Type' => 'application/octet-stream', 'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function find(Request $request, string $reference, string $attachment): object
    {
        return $this->tickets->scope($request)->where('ticket.reference', $reference)
            ->join('ticket_attachments as evidence', 'evidence.ticket_id', '=', 'ticket.id')
            ->where('evidence.reference', $attachment)->firstOrFail(['evidence.*']);
    }
}
