<?php

namespace App\Support;

use App\Models\Expense;
use App\Models\Goal;
use App\Models\Income;
use App\Models\Investment;
use App\Models\Reminder;
use App\Models\Subscription;
use Illuminate\Database\Eloquent\Model;

class MobileRecord
{
    private const TYPES = [
        'expense' => Expense::class,
        'income' => Income::class,
        'investment' => Investment::class,
        'goal' => Goal::class,
        'reminder' => Reminder::class,
        'subscription' => Subscription::class,
    ];

    public static function find(string $type, int $id): Model
    {
        abort_if(auth()->user()->isViewer(), 403);
        abort_unless(isset(self::TYPES[$type]) && $id > 0, 404);

        $query = self::TYPES[$type]::query()
            ->where('workspace_id', auth()->user()->current_workspace_id)
            ->where('user_id', auth()->id());

        if ($type === 'expense') {
            $query->where('is_company', false);
        }

        $record = $query->find($id);
        abort_unless($record, 404);

        return $record;
    }

    public static function fullUrl(string $type, int $id): string
    {
        $record = self::find($type, $id);

        return match ($type) {
            'expense' => $record->category?->slug
                ? route('hub.category', ['slug' => $record->category->slug, 'open_expense' => $id])
                : route('expenses.edit-modal', $id),
            'income' => route('hub.incomes', ['edit_record' => $id]),
            'investment' => route('hub.investments', ['edit_record' => $id]),
            'goal' => route('hub.goals', ['edit_record' => $id]),
            'reminder' => route('hub.reminders', ['edit_record' => $id]),
            'subscription' => route('hub.subscriptions', ['edit_record' => $id]),
        };
    }
}
