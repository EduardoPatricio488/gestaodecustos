<?php

namespace App\Http\Controllers;

use App\Models\IncomeSimulation;
use Barryvdh\DomPDF\Facade\Pdf;

class IncomeSimulationPdfController
{
    public function __invoke(IncomeSimulation $simulation)
    {
        $user = auth()->user();
        abort_unless(
            $simulation->user_id === $user->id
                && $simulation->workspace_id === $user->current_workspace_id,
            404
        );

        return Pdf::loadView('pdf.income-simulation', [
            'simulation' => $simulation,
            'inputs' => $simulation->inputs ?? [],
            'results' => $simulation->results ?? [],
            'generatedAt' => now()->format('d/m/Y H:i'),
        ])->setPaper('a4')->download('Simulacao_Rendimentos_'.$simulation->id.'.pdf');
    }
}
