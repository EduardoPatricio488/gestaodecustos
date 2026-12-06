<?php

namespace App\Services;

use Illuminate\Cache\RateLimiter;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class InvoiceScanService
{
    public const MODEL = 'openrouter/free';

    public function analyse(
        string $fileContents,
        string $filename,
        string $mimeType,
        array $options = [],
        string $optionField = 'category',
    ): array {
        if (blank(config('services.openrouter.api_key'))) {
            throw new RuntimeException('A chave OpenRouter não está configurada.');
        }

        if ($fileContents === '') {
            throw new RuntimeException('O ficheiro da fatura está vazio ou não pode ser lido.');
        }

        $mimeType = strtolower(trim(explode(';', $mimeType)[0]));
        $isImage = str_starts_with($mimeType, 'image/');
        $isPdf = $mimeType === 'application/pdf' || str_ends_with(strtolower($filename), '.pdf');

        if (! $isImage && ! $isPdf) {
            throw new RuntimeException('Formato não suportado. Envia uma imagem ou um PDF.');
        }

        if ($isImage) {
            [$fileContents, $mimeType] = $this->prepareImage($fileContents, $mimeType);
        }

        $pdfText = null;
        if ($isPdf) {
            try {
                $pdfText = trim((new \Smalot\PdfParser\Parser())->parseContent($fileContents)->getText());
            } catch (\Throwable $exception) {
                Log::notice('Invoice scanner: local PDF text extraction failed.', [
                    'exception' => $exception::class,
                ]);
            }

            if (! is_string($pdfText) || mb_strlen($pdfText) < 20) {
                throw new RuntimeException('Este PDF não contém texto selecionável suficiente. Para manter a análise gratuita, envia uma fotografia JPG/PNG da fatura ou um PDF com texto selecionável. Não foi enviado qualquer pedido de IA.');
            }
        }

        // Consulta sempre o contador atualizado para não iniciar uma análise com quota em cache desatualizada.
        $quota = app(OpenRouterQuotaService::class)->dailyQuota(true);
        if (($quota['available'] ?? false) && (int) ($quota['remaining'] ?? 0) <= 0) {
            throw new RuntimeException('A quota diária gratuita do OpenRouter está esgotada. A reposição ocorre às 00:00 UTC.');
        }

        $limit = max(1, (int) config('services.openrouter.requests_per_minute', 18));
        $limiter = app(RateLimiter::class);
        $rateKey = 'openrouter:invoice-scans:global';
        if ($limiter->tooManyAttempts($rateKey, $limit)) {
            throw new RuntimeException('O limite temporário de análises foi atingido. Aguarda '.max(1, $limiter->availableIn($rateKey)).' segundos.');
        }
        $limiter->hit($rateKey, 60);

        $allowed = array_values(array_filter(array_map(
            static fn ($item) => is_array($item) ? trim((string) ($item['name'] ?? '')) : trim((string) $item),
            $options
        )));
        $allowedText = $allowed ? implode(' | ', $allowed) : 'Não aplicável';

        $prompt = <<<PROMPT
Lê a fatura ou recibo português completo, incluindo cabeçalho, artigos, totais e rodapé.
Devolve APENAS um objeto JSON válido, sem markdown, comentários ou texto adicional.
Não inventes, não estimes e não calcules dados ausentes. Usa null quando um campo não estiver impresso ou não for legível.
amount é o total final pago; gross_amount é o total ilíquido; net_amount é a base tributável; vat_amount é o IVA total.
date deve ser YYYY-MM-DD; time deve ser HH:MM; valores numéricos devem usar ponto decimal.
Não confundas o NIF do emitente com o NIF do cliente.
payment_method deve ser Dinheiro, Multibanco, Cartão, MB Way, Transferência ou null.
{$optionField} deve corresponder exatamente a uma das opções seguintes, ou ser null: {$allowedText}.
Devolve todos estes campos:
{"category":null,"subcategory":null,"amount":null,"date":null,"time":null,"quantity":null,"unit":null,"store":null,"description":null,"item_name":null,"unit_price":null,"vat_rate":null,"gross_amount":null,"net_amount":null,"vat_amount":null,"tax_incidence":null,"amount_tendered":null,"change_amount":null,"payment_condition":null,"payment_method":null,"company_nif":null,"customer_nif":null,"invoice_number":null,"notes":null}
PROMPT;

        $encoded = base64_encode($fileContents);
        $part = $isImage
            ? ['type' => 'image_url', 'image_url' => ['url' => 'data:'.$mimeType.';base64,'.$encoded, 'detail' => 'high']]
            : ['type' => 'text', 'text' => "Texto extraído localmente do PDF (sem serviço externo de parsing):\n".$pdfText];

        $response = null;
        $lastStatus = null;
        $result = null;
        $lastFinishReason = null;
        $dailyQuotaExhausted = false;
        $platformRateLimited = false;
        $retryAfterSeconds = null;
        // Percorre várias rotas gratuitas com suporte a imagem antes do router automático.
        // O limite de preço zero impede a utilização de fornecedores/modelos pagos.
        $configuredModel = (string) config('services.openrouter.model', 'google/gemma-4-26b-a4b-it:free');
        $models = array_values(array_unique(array_filter([
            'nvidia/nemotron-3.5-super-vl:free',
            'google/gemma-4-31b-it:free',
            'google/gemma-4-26b-a4b-it:free',
            'particle-ai/particle-1:free',
            'nvidia/nemotron-3-nano-omni-30b-a3b-reasoning:free',
            $configuredModel,
            self::MODEL,
        ], static fn ($model) => $model === self::MODEL || str_ends_with($model, ':free'))));

        $deadline = microtime(true) + 125;
        foreach ($models as $model) {
            $remainingSeconds = (int) floor($deadline - microtime(true));
            if ($remainingSeconds < 1) {
                Log::warning('Invoice scanner: free model fallback time budget exhausted.');
                break;
            }

            $payload = [
                'model' => $model,
                'temperature' => 0,
                'max_tokens' => 6000,
                'provider' => [
                    'allow_fallbacks' => true,
                    'max_price' => [
                        'prompt' => 0,
                        'completion' => 0,
                        'image' => 0,
                    ],
                ],
                'messages' => [[
                    'role' => 'user',
                    'content' => [['type' => 'text', 'text' => $prompt], $part],
                ]],
            ];

            try {
                $response = Http::withToken(config('services.openrouter.api_key'))
                    ->acceptJson()
                    ->withHeaders([
                        'HTTP-Referer' => (string) config('app.url'),
                        'X-Title' => 'Finance Pro AI',
                    ])
                    ->connectTimeout(min(8, (int) config('services.openrouter.connect_timeout', 6)))
                    ->timeout(min(25, $remainingSeconds, (int) config('services.openrouter.request_timeout', 25)))
                    ->post('https://openrouter.ai/api/v1/chat/completions', $payload);
            } catch (ConnectionException $exception) {
                $response = null;
                $lastStatus = null;
                Log::warning('Invoice scanner: free OpenRouter model timed out; trying next free route.', [
                    'model' => $model,
                    'exception' => $exception::class,
                ]);

                continue;
            }

            if ($response->successful()) {
                $content = $response->json('choices.0.message.content');
                if (is_array($content)) {
                    $content = collect($content)
                        ->map(static fn ($part) => is_string($part) ? $part : data_get($part, 'text', data_get($part, 'content', '')))
                        ->filter(static fn ($part) => is_string($part) && trim($part) !== '')
                        ->implode("\n");
                }

                $raw = trim((string) $content);
                $raw = preg_replace('/^\x60{3}(?:json)?\s*|\s*\x60{3}$/i', '', $raw);
                $candidateResult = json_decode($raw, true);

                if (! is_array($candidateResult) && preg_match('/\{.*\}/s', $raw, $matches)) {
                    $candidateResult = json_decode($matches[0], true);
                }

                $lastFinishReason = $response->json('choices.0.finish_reason');
                if (is_array($candidateResult)) {
                    $result = $candidateResult;
                    break;
                }

                Log::warning('Invoice scanner: free model returned an invalid response; trying next free route.', [
                    'model' => $model,
                    'response_id' => $response->json('id'),
                    'finish_reason' => $lastFinishReason,
                    'content_length' => strlen($raw),
                    'json_error' => json_last_error_msg(),
                ]);

                continue;
            }

            $lastStatus = $response->status();
            Log::warning('Invoice scanner: OpenRouter request failed.', [
                'model' => $model,
                'http_status' => $lastStatus,
                'provider_error' => $response->json('error'),
            ]);

            if ($lastStatus === 429) {
                $metadata = $response->json('error.metadata', []);
                $providerName = data_get($metadata, 'provider_name');
                $providerCode = data_get($metadata, 'provider_error_code') ?? data_get($metadata, 'provider_code');
                $limitSource = (string) data_get($metadata, 'limit_source', '');
                $isUpstreamLimit = filled($providerName)
                    || filled($providerCode)
                    || str_starts_with($limitSource, 'upstream_');

                // Os limites da OpenRouter são partilhados por todos os modelos gratuitos.
                // Não vale a pena consumir mais pedidos de fallback quando o bloqueio é da plataforma.
                if (! $isUpstreamLimit) {
                    $latestQuota = app(OpenRouterQuotaService::class)->dailyQuota(true);

                    if (($latestQuota['available'] ?? false) && (int) ($latestQuota['remaining'] ?? 0) <= 0) {
                        $dailyQuotaExhausted = true;
                        break;
                    }

                    if (data_get($metadata, 'error_type') === 'rate_limit_exceeded'
                        || filled($response->header('X-RateLimit-Reset'))) {
                        $platformRateLimited = true;
                        $retryAfter = $response->header('Retry-After');
                        $retryAfterSeconds = is_numeric($retryAfter) ? max(1, (int) $retryAfter) : null;
                        break;
                    }
                }
            }

            if (! in_array($lastStatus, [404, 429, 502, 503, 504], true)) {
                break;
            }
        }

        if ($dailyQuotaExhausted) {
            throw new RuntimeException('A quota diária gratuita do OpenRouter foi atingida. Todos os modelos gratuitos partilham este limite; aguarda a reposição às 00:00 UTC antes de voltares a analisar a fatura.');
        }

        if ($platformRateLimited) {
            $waitMessage = $retryAfterSeconds
                ? ' Aguarda '.$retryAfterSeconds.' segundos e tenta novamente.'
                : ' Aguarda um pouco e tenta novamente.';
            throw new RuntimeException('O OpenRouter atingiu temporariamente o limite de pedidos gratuitos por minuto. Não foi criada qualquer despesa nem utilizado um modelo pago.'.$waitMessage);
        }

        if (! is_array($result) && ! $response?->successful()) {
            if ($lastStatus === 402) {
                throw new RuntimeException('O OpenRouter recusou o pedido por limite de créditos/orçamento. Não foi criada qualquer despesa.');
            }
            if ($lastStatus === 401 || $lastStatus === 403) {
                throw new RuntimeException('A chave OpenRouter é inválida ou não tem permissões. Confirma OPENROUTER_API_KEY.');
            }
            if ($response === null) {
                throw new RuntimeException('Os fornecedores gratuitos do OpenRouter não responderam a tempo. Não foi criada qualquer despesa nem utilizado um modelo pago; tenta novamente mais tarde.');
            }
            if ($lastStatus === 429) {
                $latestQuota = app(OpenRouterQuotaService::class)->dailyQuota(true);
                if (($latestQuota['available'] ?? false) && (int) ($latestQuota['remaining'] ?? 0) <= 0) {
                    throw new RuntimeException('A quota diária gratuita do OpenRouter foi atingida. Todos os modelos gratuitos partilham este limite; aguarda a reposição às 00:00 UTC antes de voltares a analisar a fatura.');
                }

                $retryAfter = $response->header('Retry-After');
                $waitMessage = is_numeric($retryAfter)
                    ? ' Aguarda '.max(1, (int) $retryAfter).' segundos e tenta novamente.'
                    : ' Aguarda alguns minutos e tenta novamente.';
                throw new RuntimeException('Os fornecedores gratuitos do OpenRouter estão temporariamente sem capacidade (HTTP 429). Foram tentadas alternativas gratuitas; não foi criado qualquer gasto nem utilizado um modelo pago.'.$waitMessage);
            }
            if ($lastStatus === 404) {
                throw new RuntimeException('O OpenRouter não encontrou um endpoint gratuito permitido pelas preferências da conta. Não foi criada qualquer despesa nem utilizado um modelo pago; verifica as preferências de privacidade e guardrails da conta.');
            }

            throw new RuntimeException('Os fornecedores gratuitos do OpenRouter estão temporariamente indisponíveis (HTTP '.$lastStatus.'). Não foi criada qualquer despesa nem utilizado um modelo pago; tenta novamente mais tarde.');
        }

        if (! is_array($result)) {
            $message = $lastFinishReason === 'length'
                ? 'A resposta da IA foi cortada. As rotas gratuitas alternativas também não concluíram a análise; não foi criada qualquer despesa.'
                : 'A IA não devolveu uma leitura completa e válida através das rotas gratuitas disponíveis. Não foi criada qualquer despesa; tenta novamente ou preenche os dados manualmente.';

            throw new RuntimeException($message);
        }

        $aliases = [
            'amount' => ['total', 'total_paid', 'valor_total', 'total_amount'],
            'date' => ['purchase_date', 'invoice_date', 'data'],
            'store' => ['merchant', 'establishment', 'supplier', 'loja', 'estabelecimento'],
            'description' => ['items_description', 'purchase_description', 'details', 'descricao'],
            'item_name' => ['product', 'product_name', 'item', 'purchase'],
            'vat_amount' => ['iva_amount', 'valor_iva', 'tax'],
        ];
        foreach ($aliases as $target => $alternatives) {
            if (! isset($result[$target]) || $result[$target] === '') {
                foreach ($alternatives as $alternative) {
                    if (isset($result[$alternative]) && $result[$alternative] !== '') {
                        $result[$target] = $result[$alternative];
                        break;
                    }
                }
            }
        }

        $result['amount'] = $this->normaliseAmount($result['amount'] ?? null);
        $result['date'] = $this->normaliseDate($result['date'] ?? null);

        $essential = ['amount', 'date', 'store', 'description', 'item_name', 'invoice_number'];
        $hasData = collect($essential)->contains(
            static fn ($field) => isset($result[$field]) && $result[$field] !== '' && $result[$field] !== null
        );
        if (! $hasData) {
            throw new RuntimeException('O documento foi enviado, mas a IA não conseguiu ler dados essenciais. Se for um PDF digitalizado, tenta enviar uma fotografia nítida.');
        }

        if ($allowed && ! empty($result[$optionField])) {
            $matched = collect($allowed)->first(
                static fn ($value) => mb_strtolower($value) === mb_strtolower(trim((string) $result[$optionField]))
            );
            $result[$optionField] = $matched;
        }

        return $result;
    }

    private function prepareImage(string $contents, string $mimeType): array
    {
        if (! function_exists('imagecreatefromstring') || ! function_exists('imagejpeg')) {
            return [$contents, $mimeType];
        }

        $source = @imagecreatefromstring($contents);
        if ($source === false) {
            return [$contents, $mimeType];
        }

        try {
            $width = imagesx($source);
            $height = imagesy($source);
            $scale = min(1, 1500 / max($width, $height));
            if ($scale >= 1) {
                return [$contents, $mimeType];
            }

            $targetWidth = max(1, (int) round($width * $scale));
            $targetHeight = max(1, (int) round($height * $scale));
            $target = imagecreatetruecolor($targetWidth, $targetHeight);
            $white = imagecolorallocate($target, 255, 255, 255);
            imagefill($target, 0, 0, $white);
            imagecopyresampled($target, $source, 0, 0, 0, 0, $targetWidth, $targetHeight, $width, $height);
            ob_start();
            imagejpeg($target, null, 76);
            $compressed = ob_get_clean();
            imagedestroy($target);

            return is_string($compressed) && $compressed !== '' ? [$compressed, 'image/jpeg'] : [$contents, $mimeType];
        } finally {
            imagedestroy($source);
        }
    }

    private function normaliseAmount(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (is_string($value)) {
            $value = str_replace([' ', "\u{00A0}", '€'], '', trim($value));
            if (preg_match('/^\d{1,3}(\.\d{3})+(,\d+)?$/', $value)) {
                $value = str_replace(['.', ','], ['', '.'], $value);
            } else {
                $value = str_replace(',', '.', $value);
            }
        }

        return is_numeric($value) ? (float) $value : null;
    }

    private function normaliseDate(mixed $value): ?string
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        $value = trim($value);
        foreach (['Y-m-d', 'd/m/Y', 'd-m-Y', 'd.m.Y', 'd/m/y', 'd-m-y', 'd.m.y'] as $format) {
            try {
                $date = \DateTimeImmutable::createFromFormat('!'.$format, $value);
                $errors = \DateTimeImmutable::getLastErrors();
                if ($date && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))) {
                    return $date->format('Y-m-d');
                }
            } catch (\Throwable) {
                // Tenta o formato seguinte.
            }
        }

        return null;
    }
}
