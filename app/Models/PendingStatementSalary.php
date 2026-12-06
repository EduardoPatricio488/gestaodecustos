<?php

namespace App\Models;

use App\Traits\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

class PendingStatementSalary extends Model
{
    use BelongsToWorkspace;

    protected $fillable = [
        'workspace_id', 'user_id', 'bank_statement_import_id', 'bank_account_id',
        'description', 'amount', 'received_at',
    ];

    protected $casts = ['received_at' => 'date', 'amount' => 'decimal:2'];
}
