<!DOCTYPE html>
<html lang="pt-PT">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#10b981">
    <meta name="robots" content="noindex,nofollow">
    <link rel="manifest" href="/manifest.json">
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}?v=20261114-5">
    <title>{{ config('app.name', 'Finance Pro AI') }} — Calendário</title>
    @include('partials.theme')
    @vite(['resources/css/app.css', 'resources/js/app.js', 'resources/js/modal-controls.js'])
    <link rel="stylesheet" href="/flux/flux.css">
    @livewireStyles
    <style>
        [x-cloak] { display: none !important; }
        .mobile-calendar {
            padding-left: env(safe-area-inset-left);
            padding-right: env(safe-area-inset-right);
        }
        .mobile-calendar .calendar-content { display: flex; flex-direction: column; }
        .mobile-calendar .calendar-content > * { order: 4; }
        .mobile-calendar .calendar-header { order: 0; }
        .mobile-calendar .calendar-navigation { order: 1; }
        .mobile-calendar .calendar-filters { order: 2; }
        .mobile-calendar .calendar-grid { order: 3; overflow-x: auto; overscroll-behavior-x: contain; }
        .mobile-calendar .calendar-summary { order: 4; }
        .mobile-calendar .calendar-grid > .grid { min-width: 700px; }
        .mobile-calendar .calendar-month-label { display: inline; }
        .orientation-tip { display: none; }
        @media (orientation: portrait) and (max-width: 767px) {
            .orientation-tip { display: flex; }
        }
        @media (orientation: landscape) and (max-height: 600px) {
            .mobile-calendar .calendar-day-heading { flex-direction: column; align-items: flex-start; }
            .mobile-calendar .calendar-day-total { max-width: 100%; align-self: flex-start; flex-wrap: wrap; white-space: normal; }
            .mobile-calendar .calendar-day-amount { min-width: 0; overflow-wrap: anywhere; }
        }
    </style>
</head>
<body class="mobile-page mobile-calendar min-h-[100dvh] bg-zinc-50 text-zinc-900 antialiased dark:bg-zinc-950 dark:text-white">
    <main class="mx-auto max-w-screen-2xl py-4">
        <div class="mb-4 flex flex-wrap items-center justify-between gap-3 px-4 sm:px-6 lg:px-8">
            <a href="{{ route('mobile.home') }}" class="inline-flex min-h-11 items-center gap-2 rounded-xl border border-zinc-200 bg-white px-4 text-sm font-bold text-zinc-700 shadow-sm dark:border-zinc-800 dark:bg-zinc-900 dark:text-zinc-200">
                <flux:icon name="arrow-left" class="size-4" /> Voltar ao mobile
            </a>
            <p class="orientation-tip items-center gap-2 rounded-xl bg-sky-50 px-3 py-2 text-sm font-semibold text-sky-800 dark:bg-sky-950 dark:text-sky-200">
                <flux:icon name="arrow-path" class="size-4 shrink-0" /> Roda o telemóvel para veres melhor o calendário. Também podes deslizar a grelha.
            </p>
        </div>
        <livewire:personal-calendar :mobile-calendar="true" />
    </main>
    @livewireScripts
    @fluxScripts
    @include('partials.action-toast')
</body>
</html>
