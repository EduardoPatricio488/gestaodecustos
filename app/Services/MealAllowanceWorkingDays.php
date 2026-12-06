<?php

namespace App\Services;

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
            $service = app(CalendarVacationPeriods::class);
            $periods = $service->forMonth((int) $income->workspace_id, (int) $income->user_id, $monthStart, (int) $income->id);
            $vacationDates = $service->dateKeys($periods, $monthStart);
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
