<?php

namespace App\Modules\Operations;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class IntegrationConnectionController
{
    public function index(Request $request): JsonResponse
    {
        $request->validate(['page' => ['nullable', 'integer', 'min:1', 'max:10000']]);
        $page = DB::table('integration_connections as connection')->join('branches as branch', 'branch.id', '=', 'connection.branch_id')
            ->orderByDesc('connection.id')->simplePaginate(25, [
                'connection.reference', 'connection.name', 'branch.name as branch', 'connection.last_received_at',
                DB::raw('case when connection.secret is null then 0 else 1 end as active'),
                'branch.active as branch_active',
            ]);

        return $this->json([
            'data' => collect($page->items())->map(fn (object $row): array => [
                ...(array) $row,
                'last_received_at' => $row->last_received_at === null ? null : Carbon::parse($row->last_received_at, 'UTC')->toISOString(),
            ]), 'has_more' => $page->hasMorePages(),
            'branches' => DB::table('branches')->where('active', true)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function history(IntegrationDeliveryHistory $history, string $reference): JsonResponse
    {
        $connection = DB::table('integration_connections')->where('reference', $reference)->firstOrFail(['id', 'name']);

        return $this->json(['name' => $connection->name, 'days' => $history->recent($connection->id)]);
    }

    public function create(Request $request): JsonResponse
    {
        $values = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'branch_id' => ['required', 'integer', Rule::exists('branches', 'id')->where('active', true)],
        ]);
        $reference = (string) Str::ulid();
        $secret = bin2hex(random_bytes(32));
        DB::transaction(function () use ($request, $values, $reference, $secret): void {
            DB::table('integration_connections')->insert([
                ...$values, 'reference' => $reference, 'secret' => Crypt::encryptString($secret), 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->audit($request, $reference, 'created');
        });

        return $this->json(compact('reference', 'secret'), 201);
    }

    public function update(Request $request, string $reference): JsonResponse
    {
        $action = $request->validate(['action' => ['required', Rule::in(['rotate', 'revoke'])]])['action'];
        $secret = DB::transaction(function () use ($request, $reference, $action): ?string {
            $connection = DB::table('integration_connections')->where('reference', $reference);
            $record = (clone $connection)->lockForUpdate()->firstOrFail();
            if ($record->secret === null) {
                abort_if($action === 'rotate', 409, 'Revoked connections cannot be rotated.');

                return null;
            }
            $secret = $action === 'rotate' ? bin2hex(random_bytes(32)) : null;
            $connection->update(['secret' => $secret === null ? null : Crypt::encryptString($secret), 'updated_at' => now()]);
            $this->audit($request, $reference, $action === 'rotate' ? 'rotated' : 'revoked');

            return $secret;
        });

        return $this->json($secret === null ? ['reference' => $reference] : compact('reference', 'secret'));
    }

    private function audit(Request $request, string $reference, string $action): void
    {
        DB::table('audit_events')->insert([
            'actor_id' => $request->user()->id, 'action' => 'integration.connection.'.$action, 'resource_id' => $reference,
            'changed_fields' => json_encode([], JSON_THROW_ON_ERROR), 'occurred_at' => now(),
        ]);
    }

    private function json(array $payload, int $status = 200): JsonResponse
    {
        return response()->json($payload, $status)->header('Cache-Control', 'no-store');
    }
}
