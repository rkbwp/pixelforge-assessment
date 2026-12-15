<?php

namespace App\Http\Controllers\Admin;

use App\Enums\GenerationStatus;
use App\Models\Generation;
use App\Pixelforge\PixelforgeClient;
use App\Pixelforge\PixelforgeException;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Days follow the generation's completion time in UTC, the same way GET /v1/usage
 * buckets costs, so each day can be compared with Pixelforge's own figure.
 */
class ReportController
{
    public function __invoke(Request $request, PixelforgeClient $client): Response
    {
        Gate::authorize('view-admin-report');

        $days = $request->integer('days', 30);
        $days = max(1, min(92, $days)); // the usage endpoint's maximum range
        $end = now('UTC')->startOfDay();
        $start = $end->copy()->subDays($days - 1);

        $generations = Generation::query()
            ->with('user:id,name,email')
            ->where('status', GenerationStatus::Succeeded)
            ->whereBetween('provider_completed_at', [$start, $end->copy()->endOfDay()])
            ->get();

        $usage = $this->pixelforgeUsage($client, $start, $end);

        $perDay = collect();
        for ($date = $start->copy(); $date->lte($end); $date->addDay()) {
            $key = $date->toDateString();
            $ours = $generations->filter(fn (Generation $g) => $g->provider_completed_at->toDateString() === $key);
            $theirs = $usage['days'][$key] ?? null;
            $row = $this->totals($ours) + ['date' => $key];
            $row['pixelforge_cost'] = $theirs === null ? null : $this->money($theirs['cost_nanos']);
            $row['pixelforge_generations'] = $theirs['generations'] ?? null;
            $row['matches'] = $theirs === null ? null
                : $theirs['cost_nanos'] === $row['cost_nanos'] && $theirs['generations'] === $row['generations'];

            // Quiet days are left out, but a day Pixelforge billed and we didn't record stays in.
            if ($row['generations'] > 0 || ($row['pixelforge_generations'] ?? 0) > 0) {
                $perDay->push($row);
            }
        }

        $perUser = $generations->groupBy('user_id')->map(fn (Collection $rows) => $this->totals($rows) + [
            'user' => $rows->first()->user->only('name', 'email'),
        ])->sortByDesc('charged_nanos')->values();

        $perDayAndUser = $generations
            ->groupBy(fn (Generation $g) => $g->provider_completed_at->toDateString().'|'.$g->user_id)
            ->map(fn (Collection $rows) => $this->totals($rows) + [
                'date' => $rows->first()->provider_completed_at->toDateString(),
                'user' => $rows->first()->user->only('name', 'email'),
            ])->sortByDesc('date')->values();

        return Inertia::render('Admin/Report', [
            'days' => $days,
            'perDay' => $perDay->reverse()->values(),
            'perUser' => $perUser,
            'perDayAndUser' => $perDayAndUser,
            'total' => $this->totals($generations),
            'pixelforgeTotal' => $usage['total'] === null ? null : $this->money($usage['total']),
            'usageError' => $usage['error'],
        ]);
    }

    private function totals(Collection $generations): array
    {
        $charged = (int) $generations->sum('price_nanos');
        $cost = (int) $generations->sum('provider_cost_nanos');

        return [
            'generations' => $generations->count(),
            'charged_nanos' => $charged,
            'cost_nanos' => $cost,
            'charged' => $this->money($charged),
            'cost' => $this->money($cost),
            'profit' => $this->money($charged - $cost),
        ];
    }

    /** @return array{days: array<string, array{cost_nanos: int, generations: int}>, total: ?int, error: ?string} */
    private function pixelforgeUsage(PixelforgeClient $client, Carbon $start, Carbon $end): array
    {
        try {
            $response = $client->usage($start->toDateString(), $end->toDateString());
        } catch (PixelforgeException $e) {
            return ['days' => [], 'total' => null, 'error' => 'Couldn\'t load Pixelforge usage: '.$e->getMessage()];
        }

        $days = [];
        foreach ($response['data'] as $day) {
            $days[$day['date']] = [
                'cost_nanos' => Money::dollarsToNanos($day['cost_usd']),
                'generations' => (int) $day['generations'],
            ];
        }

        return ['days' => $days, 'total' => Money::dollarsToNanos($response['total']['cost_usd']), 'error' => null];
    }

    /** Exact to the nanodollar, like GET /v1/usage, so the columns always add up. */
    private function money(int $nanos): array
    {
        return ['label' => Money::format($nanos, 9), 'exact' => Money::nanosToDollars($nanos)];
    }
}
