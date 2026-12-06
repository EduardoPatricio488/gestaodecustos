<?php

namespace App\Services;

use App\Models\CalendarVacation;
use App\Models\RecurringIncome;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

class CalendarVacationPeriods
{
    public function forMonth(int $workspaceId, int $userId, CarbonInterface $month, ?int $contractId = null): Collection
    {
        $start = Carbon::instance($month)->startOfMonth()->startOfDay();
        $end = $start->copy()->endOfMonth();
        $periods = CalendarVacation::where('workspace_id', $workspaceId)
            ->where('user_id', $userId)
            ->where(function ($query) use ($start, $end): void {
                $query->where(function ($normal) use ($start, $end): void {
                    $normal->where('repeats_annually', false)
                        ->whereDate('start_date', '<=', $end->toDateString())
                        ->whereDate('end_date', '>=', $start->toDateString());
                })->orWhere(function ($annual) use ($end): void {
                    $annual->where('repeats_annually', true)
                        ->whereDate('start_date', '<=', $end->toDateString());
                });
            })->get();

        $contractIds = $periods->where('repeats_annually', true)->pluck('recurring_income_id')->filter()->unique();
        $contracts = RecurringIncome::withoutGlobalScopes()->where('workspace_id', $workspaceId)
            ->where('user_id', $userId)
            ->whereIn('id', $contractIds)
            ->get()->keyBy('id');

        return $periods->filter(function (CalendarVacation $period) use ($contracts, $contractId, $start, $end): bool {
            if (! $period->repeats_annually) {
                return $contractId === null || $period->recurring_income_id === null
                    || (int) $period->recurring_income_id === $contractId;
            }

            $contract = $contracts->get($period->recurring_income_id);
            if (! $contract || ! $contract->is_active
                || ($contract->metadata['contract_status'] ?? 'active') !== 'active'
                || ($contractId !== null && (int) $contract->id !== $contractId)
                || ($period->annual_rule === null && ! checkdate($period->start_date->month, $period->start_date->day, $start->year))) {
                return false;
            }

            $date = match ($period->annual_rule) {
                null => Carbon::create($start->year, $period->start_date->month, $period->start_date->day)->startOfDay(),
                'carnival' => app(PortugalPublicHolidays::class)->carnivalTuesday($start->year),
                default => throw new \UnexpectedValueException('Regra anual de folga inválida.'),
            };
            $metadata = $contract->metadata ?? [];
            if ($date->lt($period->start_date) || $date->lt($start) || $date->gt($end)
                || (! empty($metadata['start_date']) && $date->toDateString() < $metadata['start_date'])
                || (! empty($metadata['end_date']) && $date->toDateString() > $metadata['end_date'])) {
                return false;
            }

            $period->setAttribute('start_date', $date->toDateString());
            $period->setAttribute('end_date', $date->toDateString());

            return true;
        })->sortBy('start_date')->values();
    }

    public function dateKeys(Collection $periods, CarbonInterface $month): array
    {
        $start = Carbon::instance($month)->startOfMonth()->startOfDay();
        $end = $start->copy()->endOfMonth()->startOfDay();
        $keys = [];

        foreach ($periods as $period) {
            $first = $period->start_date->greaterThan($start) ? $period->start_date->copy() : $start->copy();
            $last = $period->end_date->lessThan($end) ? $period->end_date->copy() : $end->copy();
            for ($day = $first; $day->lessThanOrEqualTo($last); $day = $day->addDay()) {
                $keys[$day->toDateString()] = true;
            }
        }

        return $keys;
    }
}
