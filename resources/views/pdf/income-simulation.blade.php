<!doctype html>
<html lang="pt">
<head>
    <meta charset="utf-8">
    <title>Simulação de rendimentos</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; color: #172033; font-size: 10px; }
        h1 { font-size: 22px; margin: 0 0 4px; }
        h2 { font-size: 13px; margin: 20px 0 8px; color: #4338ca; }
        .muted { color: #64748b; }
        .hero { background: #111827; color: white; padding: 18px; border-radius: 12px; }
        .hero p { color: #cbd5e1; margin: 5px 0 0; }
        table { width: 100%; border-collapse: collapse; }
        td, th { padding: 8px; border-bottom: 1px solid #e2e8f0; text-align: left; }
        th { background: #f1f5f9; }
        .value { text-align: right; font-weight: bold; }
        .note { margin-top: 18px; padding: 10px; background: #fff7ed; border: 1px solid #fed7aa; }
    </style>
</head>
<body>
    <div class="hero">
        <h1>Calculadora Inteligente de Rendimentos</h1>
        <p>{{ $simulation->name }} · Gerado em {{ $generatedAt }}</p>
    </div>

    <h2>Dados principais</h2>
    <table>
        <tr><th>Salário base bruto mensal</th><td class="value">{{ number_format((float) ($inputs['salary_gross_monthly'] ?? 0), 2, ',', ' ') }} €</td></tr>
        <tr><th>Pagamentos anuais</th><td class="value">{{ $inputs['annual_payments'] ?? '—' }}</td></tr>
        <tr><th>Duodécimos</th><td class="value">{{ !empty($inputs['duodecimos_enabled']) ? 'Ativados' : 'Desativados' }}</td></tr>
        <tr><th>Subsídio de alimentação diário</th><td class="value">{{ number_format((float) ($inputs['meal_daily'] ?? 0), 2, ',', ' ') }} €</td></tr>
        <tr><th>Ano e região fiscal</th><td class="value">{{ $inputs['tax_year'] ?? '—' }} · {{ ucfirst($inputs['tax_region'] ?? 'continente') }}</td></tr>
        <tr><th>Subsídio de férias · valor bruto</th><td class="value">{{ number_format((float) ($results['vacation_subsidy_gross'] ?? 0), 2, ',', ' ') }} €</td></tr>
        <tr><th>Subsídio de Natal · valor bruto</th><td class="value">{{ number_format((float) ($results['christmas_subsidy_gross'] ?? 0), 2, ',', ' ') }} €</td></tr>
        <tr><th>Duodécimos mensais</th><td class="value">{{ number_format((float) ($results['monthly_duodecimos'] ?? 0), 2, ',', ' ') }} €</td></tr>
        <tr><th>Subsídios de férias e Natal · total bruto anual</th><td class="value">{{ number_format((float) ($results['annual_subsidies'] ?? 0), 2, ',', ' ') }} €</td></tr>
    </table>

    <h2>Resultados calculados</h2>
    <table>
        @foreach([
            'hourly_gross' => 'Bruto por hora (mês regular)',
            'hourly_net' => 'Líquido estimado por hora (mês regular)',
            'annualized_hourly_gross' => 'Média anual bruta por hora',
            'annualized_hourly_net' => 'Média anual líquida por hora',
            'annualized_hourly_additional' => 'Média anual de componentes adicionais por hora',
            'daily_gross' => 'Bruto por dia de trabalho (mês regular)',
            'daily_net' => 'Líquido estimado por dia (mês regular)',
            'annualized_daily_gross' => 'Média anual bruta por dia trabalhado',
            'annualized_daily_net' => 'Média anual líquida por dia trabalhado',
            'weekly_gross' => 'Bruto por semana (mês regular)',
            'weekly_net' => 'Líquido estimado por semana (mês regular)',
            'annualized_weekly_gross' => 'Média anual bruta por semana trabalhada',
            'annualized_weekly_net' => 'Média anual líquida por semana trabalhada',
            'monthly_gross' => 'Bruto mensal',
            'monthly_net_salary' => 'Líquido estimado mensal (salário)',
            'meal_monthly' => 'Subsídio de alimentação mensal',
            'monthly_total' => 'Total mensal com alimentação',
            'annual_gross' => 'Bruto anual',
            'annual_net_total' => 'Líquido anual estimado com alimentação',
            'annual_meal' => 'Subsídio de alimentação anual',
            'annual_bonus' => 'Prémios anuais',
            'annual_other_income' => 'Outros rendimentos anuais',
            'annual_total' => 'Total anual com alimentação',
        ] as $key => $label)
            <tr><td>{{ $label }}</td><td class="value">{{ number_format((float) ($results[$key] ?? 0), 2, ',', ' ') }} €</td></tr>
        @endforeach
    </table>

    <div class="note">
        <strong>Nota:</strong> Os valores líquidos são estimativas. A retenção de IRS depende dos dados fiscais e das tabelas aplicáveis ao ano selecionado. @if(empty($results['meal_exemption_known'])) Os limites legais de isenção do subsídio de alimentação para este ano não estão configurados. @endif Esta simulação não cria movimentos financeiros nem substitui um recibo de vencimento.
    </div>
</body>
</html>
