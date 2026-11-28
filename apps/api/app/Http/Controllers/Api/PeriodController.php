<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PeriodClosure;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/** J-3: penutupan periode & snapshot rekap fenomena. */
final class PeriodController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = PeriodClosure::with('closedByUser:id,name')->orderByDesc('year')->orderByDesc('period_value');
        if ($request->filled('year')) {
            $query->where('year', (int) $request->query('year'));
        }

        return response()->json([
            'status' => 'ok',
            'data' => $query->get(),
        ]);
    }

    public function close(Request $request): JsonResponse
    {
        $validated = Validator::make($request->all(), [
            'year' => ['required', 'integer', 'between:2000,2100'],
            'period_type' => ['required', 'string', 'in:month,quarter,subround,year'],
            'period_value' => ['required', 'string', 'max:20'],
            'note' => ['nullable', 'string', 'max:1000'],
        ])->validate();

        $year = (int) $validated['year'];
        $type = (string) $validated['period_type'];
        $value = (string) $validated['period_value'];
        /** @var User $user */
        $user = $request->user();

        $params = $this->periodParams($year, $type, $value);
        $params['live'] = 1;
        $snapshotRequest = Request::create('/api/phenomena/summary', 'GET', $params);
        $snapshotRequest->setUserResolver(static fn () => $user);

        $controller = app(PhenomenonController::class);
        $summary = $controller->summary($snapshotRequest)->getData(true)['data'];
        $pdrbRequest = Request::create('/api/v1/phenomena/pdrb', 'GET', [
            'year' => $year,
            'quarter' => $params['quarter'] ?? 1,
            'live' => 1,
        ]);
        $pdrbRequest->setUserResolver(static fn () => $user);
        $pdrb = $controller->pdrb($pdrbRequest)->getData(true)['data'];

        $payload = ['summary' => $summary, 'pdrb' => $pdrb];
        $encoded = json_encode($payload, JSON_UNESCAPED_UNICODE);
        $hash = hash('sha256', $encoded === false ? '' : $encoded);

        $closure = PeriodClosure::updateOrCreate(
            ['year' => $year, 'period_type' => $type, 'period_value' => $value],
            [
                'closed_by' => $user->id,
                'closed_at' => now(),
                'reopened_by' => null,
                'reopened_at' => null,
                'note' => $validated['note'] ?? null,
                'snapshot_payload' => $payload,
                'snapshot_hash' => $hash,
            ]
        );

        activity('periods')->causedBy($user)->performedOn($closure)->event('closed')
            ->withProperties(['hash' => $hash])->log('Periode '.$year.' '.$type.' '.$value.' ditutup.');

        return response()->json(['status' => 'ok', 'data' => $closure], 201);
    }

    public function reopen(Request $request, PeriodClosure $closure): JsonResponse
    {
        $validated = Validator::make($request->all(), [
            'note' => ['required', 'string', 'min:10', 'max:1000'],
        ])->validate();

        /** @var User $user */
        $user = $request->user();
        $closure->update([
            'reopened_by' => $user->id,
            'reopened_at' => now(),
            'note' => $validated['note'],
        ]);

        activity('periods')->causedBy($user)->performedOn($closure)->event('reopened')
            ->log('Periode dibuka kembali: '.$validated['note']);

        return response()->json(['status' => 'ok', 'data' => $closure]);
    }

    /** @return array<string, int> */
    private function periodParams(int $year, string $type, string $value): array
    {
        return match ($type) {
            'quarter' => ['year' => $year, 'quarter' => max(1, min(4, (int) substr($value, -1)))],
            'subround' => ['year' => $year, 'subround' => max(1, min(3, (int) substr($value, -1)))],
            'month' => ['year' => $year, 'month' => max(1, min(12, (int) substr($value, -2)))],
            default => ['year' => $year],
        };
    }
}
