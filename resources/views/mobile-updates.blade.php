<!DOCTYPE html>
<html lang="pt-PT">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#10b981">
    <meta name="robots" content="noindex,nofollow">
    <link rel="manifest" href="/manifest.json">
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}?v=20261114-5">
    <title>{{ config('app.name', 'Finance Pro AI') }} — Novidades</title>
    @include('partials.theme')
    @vite('resources/css/app.css')
</head>
<body class="min-h-[100dvh] bg-zinc-50 text-zinc-900 antialiased dark:bg-zinc-950 dark:text-white">
    <main>
        @include('partials.mobile-updates-content', ['embedded' => false])
    </main>
    <script>
        const updatesLink = document.querySelector('[data-mobile-updates-link]');
        const updatesStatus = document.querySelector('[data-mobile-updates-status]');
        updatesLink.addEventListener('click', () => {
            updatesLink.textContent = 'A abrir a aplicação…';
            updatesStatus.textContent = 'A voltar à aplicação. Aguarda um momento.';
        });
        window.addEventListener('pageshow', () => {
            updatesLink.textContent = 'Continuar para a aplicação';
            updatesStatus.textContent = '';
        });
    </script>
</body>
</html>
