<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CalendarVacation extends Model
{
    protected $fillable = [
        'workspace_id',
        'user_id',
        'start_date',
        'end_date',
        'notes',
        'recurring_income_id',
        'repeats_annually',
        'annual_rule',
    ];

    protected $casts = [
        'start_date' => 'date',
        'end_date' => 'date',
        'repeats_annually' => 'boolean',
    ];
}
