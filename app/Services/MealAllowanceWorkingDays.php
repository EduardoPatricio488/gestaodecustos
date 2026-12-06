<?php

namespace App\Services;

use App\Models\CalendarVacation;
use App\Models\RecurringIncome;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

class MealAllowanceWorkingDays
{
    public function dates(RecurringIncome $income, CarbonInterface $month, ?array $vacationDates = null): Collection
    {
        return collect($this->breakdown($income, $month, $vacationDates)['working_dates']);
    }

    /**
     * @return array{weekdays: int, holidays: array<string, string>, vacation_dates: list<string>, working_dates: list<string>}
     */
    public function breakdown(RecurringIncome $income, CarbonInterface $month, ?array $vacationDates = null): array
    {
        $monthStart = Carbon::instance($month)->startOfMonth()->startOfDay();
        $monthEnd = $monthStart->copy()->endOfMonth()->startOfDay();
        $metadata = $income->metadata ?? [];
        $contractStart = ! empty($metadata['start_date'])
            ? Carbon::parse($metadata['start_date'])->startOfDay()
            : $monthStart->copy();
        $contractEnd = ! empty($metadata['end_date'])
            ? Carbon::parse($metadata['end_date'])->startOfDay()
            : $monthEnd->copy();
        $start = $contractStart->greaterThan($monthStart) ? $contractStart : $monthStart;
        $end = $contractEnd->lessThan($monthEnd) ? $contractEnd : $monthEnd;

        if ($vacationDates === null) {
            $vacationDates = [];
            $periods = CalendarVacation::where('workspace_id', $income->workspace_id)
                ->where('user_id', $income->user_id)
                ->whereDate('start_date', '<=', $monthEnd->toDateString())
                ->whereDate('end_date', '>=', $monthStart->toDateString())
                ->get();
            foreach ($periods as $period) {
                $first = $period->start_date->greaterThan($monthStart) ? $period->start_date->copy() : $monthStart->copy();
                $last = $period->end_date->lessThan($monthEnd) ? $period->end_date->copy() : $monthEnd->copy();
                for ($day = $first; $day->lessThanOrEqualTo($last); $day = $day->addDay()) {
                    $vacationDates[$day->toDateString()] = true;
                }
            }
        }

        $holidays = app(PortugalPublicHolidays::class)->all($monthStart->year);
        $result = ['weekdays' => 0, 'holidays' => [], 'vacation_dates' => [], 'working_dates' => []];
        for ($day = $start->copy(); $day->lessThanOrEqualTo($end); $day = $day->addDay()) {
            if (! $day->isWeekday()) {
                continue;
            }

            $key = $day->toDateString();
            $result['weekdays']++;
            $nationalHoliday = collect($holidays[$key] ?? [])->firstWhere('scope', 'Feriado nacional');
            if ($nationalHoliday) {
                $result['holidays'][$key] = $nationalHoliday['label'];
            } elseif (isset($vacationDates[$key])) {
                $result['vacation_dates'][] = $key;
            } else {
                $result['working_dates'][] = $key;
            }
        }

        return $result;
    }
}
