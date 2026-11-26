<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? 'Dashboard' }} — {{ config('app.name') }}</title>
    <script>
        if (localStorage.getItem('chatbot-sans-theme') === 'dark') {
            document.documentElement.classList.add('dark');
        }
    </script>
    <script src="https://cdn.tailwindcss.com?plugins=forms"></script>
    <style>
        [x-cloak]{display:none!important}
        body { background: #f1f5f9; }
        aside, header, main { transition: background-color .25s ease, color .25s ease, border-color .25s ease; }
        .dark { color-scheme: dark; }
        .dark body { background: #0f172a; color: #e2e8f0; }
        .dark aside, .dark header { background: #111827 !important; border-color: #1f2937 !important; }
        .dark main { background: #0f172a; }
        .dark .bg-white, .dark .bg-slate-50 { background: #182233 !important; }
        .dark .bg-slate-100 { background: #263247 !important; }
        .dark .bg-emerald-50 { background: #12372f !important; }
        .dark .bg-emerald-100 { background: #17483c !important; }
        .dark .bg-sky-100 { background: #173652 !important; }
        .dark .bg-violet-50 { background: #2d2647 !important; }
        .dark .bg-amber-50, .dark .bg-amber-100 { background: #44351c !important; }
        .dark .bg-red-50 { background: #442525 !important; }
        .dark .text-slate-800, .dark .text-slate-900 { color: #e5e7eb !important; }
        .dark .text-slate-700 { color: #cbd5e1 !important; }
        .dark .text-slate-600, .dark .text-slate-500 { color: #94a3b8 !important; }
        .dark .text-slate-400 { color: #64748b !important; }
        .dark .border-slate-200, .dark .border-slate-100, .dark .border-violet-200 { border-color: #334155 !important; }
        .dark .ring-slate-200 { --tw-ring-color: #334155 !important; }
        .dark input, .dark textarea, .dark select { background: #111827 !important; color: #e5e7eb !important; border-color: #475569 !important; }
        .dark input::placeholder, .dark textarea::placeholder { color: #64748b !important; }
        .dark .shadow-sm { box-shadow: 0 8px 24px rgba(2, 6, 23, .18) !important; }
        .dark .divide-slate-200 > :not([hidden]) ~ :not([hidden]),
        .dark .divide-slate-100 > :not([hidden]) ~ :not([hidden]) { border-color: #334155 !important; }
        .dark .hover\:bg-slate-50:hover { background: #263247 !important; }
        .dark .hover\:bg-slate-100:hover { background: #263247 !important; }
        .dark .hover\:bg-slate-200:hover { background: #334155 !important; }
        .dark .bg-slate-800 { background: #334155 !important; }
        .dark .text-emerald-700 { color: #34d399 !important; }
        .dark .text-emerald-800, .dark .text-emerald-900 { color: #6ee7b7 !important; }
        .dark .text-violet-700, .dark .text-violet-800 { color: #c4b5fd !important; }
        .dark .text-amber-700, .dark .text-amber-800 { color: #fcd34d !important; }
        .theme-switch { box-shadow: inset 0 0 0 1px rgba(15,23,42,.08); }
    </style>
    @livewireStyles
</head>
@php
    $nav = [
        ['dashboard', 'Dashboard', 'M3 12l9-9 9 9M5 10v10h14V10'],
        ['knowledge-bases', 'Knowledge Base', 'M4 6h16M4 12h16M4 18h10'],
        ['conversations', 'Percakapan', 'M8 10h8M8 14h5M21 12a9 9 0 11-4-7.5L21 3v5'],
        ['unanswered', 'Tidak Terjawab', 'M9 9a3 3 0 115 2c-1 1-2 1.5-2 3M12 18h.01'],
        ['settings', 'Pengaturan', 'M12 15a3 3 0 100-6 3 3 0 000 6zM19 12l2-1-2-4-2 1-2-1-1-2h-4l-1 2-2 1-2-1-2 4 2 1v2l-2 1 2 4 2-1 2 1 1 2h4l1-2 2-1 2 1 2-4-2-1z'],
    ];
@endphp
<body class="bg-slate-100 text-slate-800 antialiased" x-data="{ open: false, dark: document.documentElement.classList.contains('dark'),
toggleTheme() { this.dark = !this.dark; document.documentElement.classList.toggle('dark', this.dark); localStorage.setItem('chatbot-sans-theme', this.dark ? 'dark' : 'light'); } }">
    <div class="min-h-screen lg:flex">
                <div x-cloak x-show="open" @click="open = false" class="fixed inset-0 z-30 bg-slate-900/40 lg:hidden"></div>
        <aside class="fixed inset-y-0 left-0 z-40 w-64 -translate-x-full bg-white border-r border-slate-200 flex flex-col transition-transform lg:static lg:translate-x-0"
               :class="{ 'translate-x-0': open }">
            <div class="h-16 px-5 flex items-center gap-2 border-b border-slate-200">
                <span class="inline-flex h-9 w-9 items-center justify-center rounded-xl bg-emerald-600 text-white shadow-sm">
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true">
                        <path d="M21 12a8 8 0 01-8 8H8l-5 2 1.5-5A8 8 0 1121 12z"/>
                        <path d="M8.5 12h.01M12 12h.01M15.5 12h.01"/>
                    </svg>
                </span>
                <span class="font-semibold">{{ config('app.name') }}</span>
            </div>
            <nav class="flex-1 p-3 space-y-1">
                @foreach ($nav as [$route, $label, $icon])
                    <a href="{{ route($route) }}"
                       class="flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium {{ request()->routeIs($route) ? 'bg-emerald-50 text-emerald-700' : 'text-slate-600 hover:bg-slate-100' }}">
                        <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="{{ $icon }}"/></svg>
                        {{ $label }}
                    </a>
                @endforeach
            </nav>
            <div class="p-3 border-t border-slate-200 text-sm">
                <button type="button" @click="toggleTheme()"
                        class="theme-switch mb-3 flex w-full items-center justify-between rounded-xl px-3 py-2.5 text-slate-600 hover:bg-slate-50"
                        :aria-label="dark ? 'Matikan mode gelap' : 'Aktifkan mode gelap'">
                    <span class="flex items-center gap-2 text-sm font-medium">
                        <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                            <path d="M12 2v2M12 20v2M4.93 4.93l1.42 1.42M17.65 17.65l1.42 1.42M2 12h2M20 12h2M4.93 19.07l1.42-1.42M17.65 6.35l1.42-1.42"/>
                            <circle cx="12" cy="12" r="4"/>
                        </svg>
                        <span x-text="dark ? 'Mode gelap' : 'Mode terang'"></span>
                    </span>
                    <span class="relative h-6 w-11 rounded-full transition-colors" :class="dark ? 'bg-emerald-500' : 'bg-slate-300'">
                        <span class="absolute top-1 h-4 w-4 rounded-full bg-white shadow-sm transition-transform" :class="dark ? 'left-6' : 'left-1'"></span>
                    </span>
                </button>
                <div class="px-3 pb-2 text-slate-500 truncate">{{ auth()->user()->email }}</div>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button class="w-full rounded-lg px-3 py-2 text-left font-medium text-slate-600 hover:bg-slate-100">Keluar</button>
                </form>
            </div>
        </aside>

        <div class="flex-1 min-w-0">
            <header class="h-16 bg-white border-b border-slate-200 flex items-center gap-3 px-4 lg:px-8">
                <button @click="open = true" class="lg:hidden rounded-lg p-2 hover:bg-slate-100" aria-label="Buka menu">
                    <svg class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M4 6h16M4 12h16M4 18h16"/></svg>
                </button>
                <h1 class="text-lg font-semibold">{{ $title ?? 'Dashboard' }}</h1>
            </header>
            <main class="p-4 lg:p-8">
                {{ $slot }}
            </main>
        </div>
    </div>
    @livewireScripts
</body>
</html>
