<?php

namespace App\Services;

use Illuminate\Support\Str;

class ContractDayOffSuggestions
{
    public function fromBenefits(array|string|null $benefits): array
    {
        $items = is_array($benefits) ? $benefits : preg_split('/[;\n]+/', $benefits ?? '');
        $suggestions = [];

        foreach ($items as $item) {
            if (! is_string($item) || trim($item) === '') {
                continue;
            }

            $text = Str::ascii(mb_strtolower(trim($item)));
            if (! preg_match('/\b(?:dispensa|folga)\b/', $text)
                || preg_match('/\b(?:sem|nao ha|nao existe|nao concede)\s+(?:a\s+)?(?:dispensa|folga)\b/', $text)
                || preg_match('/\b(?:19|20|21)\d{2}\b/', $text)) {
                continue;
            }

            $dates = [];
            if (preg_match('/\bcarnaval\b/', $text)) {
                $dates[] = 'carnival';
            }
            if (preg_match('/\bvesperas?\s+d[eo]\s+natal\b/', $text)) {
                $dates[] = '12-24';
            }
            if (preg_match('/\bvesperas?\s+d[eo]\s+ano\s+novo\b|\bvesperas?\s+d[eo]\s+natal\s+e\s+(?:d[eo]\s+)?ano\s+novo\b/', $text)) {
                $dates[] = '12-31';
            }

            foreach ($dates as $date) {
                $suggestions[] = ['date' => $date, 'excerpt' => mb_substr(trim($item), 0, 500), 'annual' => true];
            }
        }

        return $suggestions;
    }
}
