<?php

namespace App\Services;

use Carbon\Carbon;

class PortugalPublicHolidays
{
    public function all(int $year): array
    {
        $holidays = [];
        $addHoliday = function (Carbon $date, string $label, string $scope) use (&$holidays): void {
            $holidays[$date->toDateString()][] = [
                'label' => $label,
                'scope' => $scope,
            ];
        };
        $nationalHolidays = [
            [1, 1, 'Ano Novo'],
            [4, 25, 'Dia da Liberdade'],
            [5, 1, 'Dia do Trabalhador'],
            [6, 10, 'Dia de Portugal, de Camões e das Comunidades Portuguesas'],
            [8, 15, 'Assunção de Nossa Senhora'],
            [10, 5, 'Implantação da República'],
            [11, 1, 'Todos os Santos'],
            [12, 1, 'Restauração da Independência'],
            [12, 8, 'Imaculada Conceição'],
            [12, 25, 'Natal'],
        ];

        foreach ($nationalHolidays as [$month, $day, $label]) {
            $addHoliday(Carbon::create($year, $month, $day), $label, 'Feriado nacional');
        }

        $easter = $this->easterSunday($year);
        $addHoliday($easter->copy()->subDays(2), 'Sexta-feira Santa', 'Feriado nacional');
        $addHoliday($easter, 'Domingo de Páscoa', 'Feriado nacional');
        $addHoliday($easter->copy()->addDays(39), 'Quinta-feira da Ascensão', 'Feriado municipal · Mafra');
        $addHoliday($easter->copy()->addDays(60), 'Corpo de Deus', 'Feriado nacional');
        $addHoliday(Carbon::create($year, 6, 13), 'Santo António', 'Feriado municipal · Lisboa');

        return $holidays;
    }

    public function nationalDateKeys(int $year): array
    {
        $dates = [];
        foreach ($this->all($year) as $date => $holidays) {
            foreach ($holidays as $holiday) {
                if ($holiday['scope'] === 'Feriado nacional') {
                    $dates[$date] = true;
                    break;
                }
            }
        }

        return $dates;
    }

    public function carnivalTuesday(int $year): Carbon
    {
        return $this->easterSunday($year)->subDays(47);
    }

    private function easterSunday(int $year): Carbon
    {
        $a = $year % 19;
        $b = intdiv($year, 100);
        $c = $year % 100;
        $d = intdiv($b, 4);
        $e = $b % 4;
        $f = intdiv($b + 8, 25);
        $g = intdiv($b - $f + 1, 3);
        $h = (19 * $a + $b - $d - $g + 15) % 30;
        $i = intdiv($c, 4);
        $k = $c % 4;
        $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7;
        $m = intdiv($a + 11 * $h + 22 * $l, 451);
        $month = intdiv($h + $l - 7 * $m + 114, 31);
        $day = (($h + $l - 7 * $m + 114) % 31) + 1;

        return Carbon::create($year, $month, $day)->startOfDay();
    }
}
