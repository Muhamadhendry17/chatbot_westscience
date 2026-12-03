<!DOCTYPE html>
<html lang="id" class="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? 'Dashboard' }} — {{ config('app.name') }}</title>
    <script>
        (function () {
            var theme = localStorage.getItem('chatbot-sans-theme') || 'dark';
            document.documentElement.classList.toggle('dark', theme === 'dark');
            var sidebar = localStorage.getItem('chatbot-sans-sidebar') === 'hidden';
            document.documentElement.dataset.sidebar = sidebar ? 'hidden' : 'shown';
        })();
        function shell() {
            return {
                open: false,
                menuAnimating: false,
                collapsed: document.documentElement.dataset.sidebar === 'hidden',
                dark: document.documentElement.classList.contains('dark'),
                animateMenu() {
                    this.menuAnimating = true;
                    window.setTimeout(() => this.menuAnimating = false, 280);
                },
                toggleTheme() {
                    this.dark = !this.dark;
                    document.documentElement.classList.toggle('dark', this.dark);
                    localStorage.setItem('chatbot-sans-theme', this.dark ? 'dark' : 'light');
                },
                toggleSidebar() {
                    if (window.matchMedia('(min-width: 1024px)').matches) {
                        this.collapsed = !this.collapsed;
                        document.documentElement.dataset.sidebar = this.collapsed ? 'hidden' : 'shown';
                        localStorage.setItem('chatbot-sans-sidebar', this.collapsed ? 'hidden' : 'shown');
                        return;
                    }
                    this.open = !this.open;
                },
            };
        }
    </script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Mona+Sans:wght@400;500;600;700&family=Work+Sans:wght@400;500;600&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com?plugins=forms"></script>
    <style>
        :root {
            --bg: #f1f5f9;
            --surface: #ffffff;
            --surface-2: #f8fafc;
            --surface-3: #eef2f7;
            --border: #e2e8f0;
            --border-strong: #cbd5e1;
            --text: #0f172a;
            --text-soft: #334155;
            --muted: #64748b;
            --muted-2: #94a3b8;
            --nav-bg: #ffffff;
            --nav-text: #475569;
            --nav-active-bg: #f5edff;
            --nav-active-text: #7e22ce;
            --input-bg: #ffffff;
            --input-border: #cbd5e1;
            --accent: #cb3cff;
            --accent-2: #7f25fb;
            --green: #05c168;
            --green-text: #0f9d58;
            --red: #ff5a65;
            --amber: #fdb52a;
            --blue: #0e43fb;
            --cyan: #00c2ff;
            --ok-text: #0b8f4d;
            --warn-text: #96620a;
            --danger-text: #d92d3a;
            --info-text: #0b7fa8;
            --accent-text: #a21caf;
            --tooltip-bg: #0f172a;
            --tooltip-text: #ffffff;
            --overlay: rgba(15, 23, 42, .45);
            --shadow: 0 8px 24px rgba(15, 23, 42, .06);
        }

        html.dark {
            --bg: #081028;
            --surface: #0b1739;
            --surface-2: #0a1330;
            --surface-3: #101934;
            --border: #16203a;
            --border-strong: #343b4f;
            --text: #ffffff;
            --text-soft: #e9eaf3;
            --muted: #aeb9e1;
            --muted-2: #7e89ac;
            --nav-bg: #081028;
            --nav-text: #aeb9e1;
            --nav-active-bg: #0a1330;
            --nav-active-text: #ffffff;
            --input-bg: #0b1739;
            --input-border: #343b4f;
            --ok-text: #14ca74;
            --warn-text: #fdb52a;
            --danger-text: #ff5a65;
            --info-text: #00c2ff;
            --accent-text: #cb3cff;
            --tooltip-bg: #1a2547;
            --tooltip-text: #ffffff;
            --overlay: rgba(1, 5, 17, .72);
            --shadow: 0 8px 28px rgba(1, 5, 17, .3);
        }

        * { -webkit-tap-highlight-color: transparent; }

        body {
            background: var(--bg);
            color: var(--text);
            font-family: 'Mona Sans', ui-sans-serif, system-ui, -apple-system, 'Segoe UI', sans-serif;
            -webkit-font-smoothing: antialiased;
        }

        [x-cloak] { display: none !important; }

        .label-font { font-family: 'Work Sans', ui-sans-serif, system-ui, sans-serif; }

        .card {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 8px;
        }

        .title { color: var(--text); }
        .soft { color: var(--text-soft); }
        .muted { color: var(--muted); }
        .dim { color: var(--muted-2); }
        .hairline { border-color: var(--border); }

        .sidebar {
            background: var(--nav-bg);
            border-right: 1px solid var(--border);
            box-shadow: var(--shadow);
        }
        @media (min-width: 1024px) {
            html[data-sidebar="hidden"] .sidebar { display: none; }
        }

        .app-header { border-bottom: 1px solid var(--border); }
        @media (min-width: 1024px) {
            .app-header { border-bottom: 0; }
        }

        .menu-icon {
            position: relative;
            display: block;
            width: 18px;
            height: 14px;
        }
        .menu-icon span {
            position: absolute;
            left: 1px;
            width: 16px;
            height: 1.7px;
            border-radius: 999px;
            background: currentColor;
            transition: top .24s cubic-bezier(.2, .8, .2, 1),
                transform .24s cubic-bezier(.2, .8, .2, 1),
                opacity .16s ease;
        }
        .menu-icon span:nth-child(1) { top: 1px; }
        .menu-icon span:nth-child(2) { top: 6px; }
        .menu-icon span:nth-child(3) { top: 11px; }
        .menu-icon.is-open span:nth-child(1) { top: 6px; transform: rotate(45deg); }
        .menu-icon.is-open span:nth-child(2) { opacity: 0; transform: scaleX(.35); }
        .menu-icon.is-open span:nth-child(3) { top: 6px; transform: rotate(-45deg); }
        @media (prefers-reduced-motion: reduce) {
            .menu-icon span { transition: none; }
        }

        .brand-logo {
            background: #fff;
            border: 1px solid rgba(100, 116, 139, .28);
            box-shadow: 0 1px 3px rgba(15, 23, 42, .12);
            padding: 2px;
        }
        html.dark .brand-logo {
            border-color: rgba(255, 255, 255, .18);
            box-shadow: 0 2px 8px rgba(0, 0, 0, .2);
        }

        /* ---------- tooltip ---------- */
        [data-tip] { position: relative; }
        [data-tip]::after {
            content: attr(data-tip);
            position: absolute;
            right: -4px;
            bottom: calc(100% + 7px);
            z-index: 45;
            padding: 4px 8px;
            border: 1px solid var(--border-strong);
            border-radius: 4px;
            background: var(--tooltip-bg);
            color: var(--tooltip-text);
            font-size: 11px;
            font-weight: 500;
            line-height: 1.3;
            white-space: nowrap;
            opacity: 0;
            transform: translateY(3px);
            pointer-events: none;
            transition: opacity .12s ease, transform .12s ease;
        }
        [data-tip]:hover::after,
        [data-tip]:focus-visible::after { opacity: 1; transform: translateY(0); }

        .nav-link {
            position: relative;
            display: flex;
            align-items: center;
            gap: 12px;
            height: 42px;
            padding: 0 12px;
            border-radius: 7px;
            font-size: 14px;
            font-weight: 500;
            color: var(--nav-text);
            transition: background-color .15s ease, color .15s ease;
        }
        .nav-link:hover { background: var(--surface-2); color: var(--text); }
        .nav-link.active { background: var(--nav-active-bg); color: var(--nav-active-text); }
        .nav-link.active::before {
            content: '';
            position: absolute;
            left: 0;
            top: 6px;
            bottom: 6px;
            width: 3px;
            border-radius: 0 3px 3px 0;
            background: var(--accent);
        }
        .nav-link svg { flex: none; opacity: .9; }

        .sidebar-search {
            display: flex;
            align-items: center;
            gap: 8px;
            height: 42px;
            padding: 0 14px;
            border-radius: 4px;
            background: var(--input-bg);
            border: 1px solid var(--input-border);
        }
        .sidebar-search input {
            width: 100%;
            background: transparent;
            border: 0;
            padding: 0;
            font-size: 12px;
            color: var(--text);
            outline: none;
        }
        .sidebar-search input::placeholder { color: var(--muted); }
        .sidebar-search input:focus { box-shadow: none; }

        .btn-primary {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            border-radius: 4px;
            padding: 8px 14px;
            font-size: 14px;
            font-weight: 500;
            color: #fff;
            background-image: linear-gradient(166.5deg, #cb3cff 19.855%, #7f25fb 68.339%);
            transition: filter .15s ease, transform .15s ease;
        }
        .btn-primary:hover { filter: brightness(1.08); }
        .btn-primary:active { transform: translateY(1px); }

        .pill {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            height: 30px;
            padding: 0 10px;
            border-radius: 4px;
            border: 1px solid var(--border-strong);
            background: var(--surface);
            color: var(--muted);
            font-size: 12px;
            font-weight: 500;
            white-space: nowrap;
        }

        .badge {
            display: inline-flex;
            align-items: center;
            gap: 2px;
            border-radius: 2px;
            padding: 2px 4px;
            font-size: 10px;
            font-weight: 500;
            line-height: 14px;
            white-space: nowrap;
        }
        .badge-up { background: rgba(5, 193, 104, .2); color: var(--ok-text); }
        .badge-down { background: rgba(255, 90, 101, .2); color: var(--danger-text); }
        .badge-neutral { background: rgba(174, 185, 225, .16); color: var(--muted); }
        .badge-warn { background: rgba(255, 176, 22, .2); color: var(--warn-text); }

        .table-head { color: var(--muted); font-size: 12px; font-weight: 500; }
        .table-row { border-top: 1px solid var(--border); }
        .table-row:hover { background: var(--surface-2); }

        .stat-dot { width: 7px; height: 7px; border-radius: 2px; display: inline-block; }

        /* ---------- form controls ---------- */
        .field-label {
            display: block;
            margin-bottom: 6px;
            font-family: 'Work Sans', ui-sans-serif, system-ui, sans-serif;
            font-size: 12px;
            font-weight: 500;
            color: var(--muted);
        }
        .field-hint { margin-top: 6px; font-size: 11px; line-height: 1.45; color: var(--muted-2); }
        .input, .textarea, .select {
            width: 100%;
            border: 1px solid var(--input-border);
            border-radius: 6px;
            background: var(--input-bg);
            padding: 9px 12px;
            font-size: 13px;
            line-height: 1.45;
            color: var(--text);
            outline: none;
            transition: border-color .15s ease, box-shadow .15s ease;
        }
        /* keep the theme border/background above the Tailwind forms plugin */
        input.input, textarea.textarea, select.select {
            border: 1px solid var(--input-border);
            background-color: var(--input-bg);
            color: var(--text);
        }
        input.input::placeholder, textarea.textarea::placeholder {
            color: var(--muted-2);
            opacity: 1;
        }
        input.input:focus, textarea.textarea:focus, select.select:focus {
            border-color: var(--accent);
            box-shadow: 0 0 0 3px rgba(203, 60, 255, .16);
        }
        .textarea { resize: vertical; }
        .input::placeholder, .textarea::placeholder { color: var(--muted-2); }
        .input:focus, .textarea:focus, .select:focus {
            border-color: var(--accent);
            box-shadow: 0 0 0 3px rgba(203, 60, 255, .16);
        }
        .select {
            appearance: none;
            padding-right: 34px;
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='14' height='14' viewBox='0 0 24 24' fill='none' stroke='%237e89ac' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='m6 9 6 6 6-6'/%3E%3C/svg%3E");
            background-repeat: no-repeat;
            background-position: right 11px center;
        }

        /* ---------- buttons ---------- */
        .btn-ghost, .btn-soft, .btn-danger {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 7px;
            height: 38px;
            padding: 0 14px;
            border-radius: 4px;
            font-size: 13px;
            font-weight: 500;
            white-space: nowrap;
            transition: background-color .15s ease, color .15s ease, border-color .15s ease, filter .15s ease;
        }
        .btn-ghost {
            border: 1px solid var(--border-strong);
            background: var(--surface);
            color: var(--text-soft);
        }
        .btn-ghost:hover { background: var(--surface-2); color: var(--text); }
        .btn-soft {
            border: 1px solid transparent;
            background: var(--surface-3);
            color: var(--text-soft);
        }
        .btn-soft:hover { background: var(--surface-2); color: var(--text); }
        .btn-danger {
            border: 1px solid rgba(255, 90, 101, .3);
            background: rgba(255, 90, 101, .14);
            color: var(--danger-text);
        }
        .btn-danger:hover { background: rgba(255, 90, 101, .22); }
        .btn-icon {
            display: inline-flex;
            height: 30px;
            width: 30px;
            align-items: center;
            justify-content: center;
            border-radius: 4px;
            color: var(--muted);
            transition: background-color .15s ease, color .15s ease;
        }
        .btn-icon:hover { background: var(--surface-2); color: var(--text); }
        .btn-icon.is-danger:hover { background: rgba(255, 90, 101, .14); color: var(--danger-text); }

        /* ---------- switch ---------- */
        .switch { position: relative; display: inline-flex; height: 22px; width: 40px; flex: none; cursor: pointer; }
        .switch input { position: absolute; height: 1px; width: 1px; opacity: 0; }
        .switch-track {
            position: absolute;
            inset: 0;
            border-radius: 999px;
            border: 1px solid var(--border-strong);
            background: var(--surface-3);
            transition: background .2s ease, border-color .2s ease;
        }
        .switch-track::after {
            content: '';
            position: absolute;
            top: 2px;
            left: 2px;
            height: 16px;
            width: 16px;
            border-radius: 999px;
            background: var(--muted);
            transition: transform .2s ease, background .2s ease;
        }
        .switch input:checked + .switch-track {
            border-color: transparent;
            background-image: linear-gradient(166.5deg, #cb3cff 19.855%, #7f25fb 68.339%);
        }
        .switch input:checked + .switch-track::after { transform: translateX(18px); background: #fff; }
        .switch input:focus-visible + .switch-track { box-shadow: 0 0 0 3px rgba(203, 60, 255, .25); }

        /* ---------- modal ---------- */
        .modal-overlay {
            position: fixed;
            inset: 0;
            z-index: 50;
            display: flex;
            align-items: flex-start;
            justify-content: center;
            overflow-y: auto;
            padding: 16px;
            background: var(--overlay);
            backdrop-filter: blur(4px);
        }
        .modal-card {
            width: 100%;
            margin: 28px 0;
            border: 1px solid var(--border);
            border-radius: 10px;
            background: var(--surface);
            box-shadow: 0 24px 64px rgba(1, 5, 17, .45);
        }

        /* ---------- chat ---------- */
        .chat-scroll { background: var(--surface-2); }
        .bubble {
            max-width: 78%;
            border-radius: 10px;
            padding: 9px 12px;
            font-size: 13px;
            line-height: 1.5;
            box-shadow: 0 1px 2px rgba(1, 5, 17, .12);
        }
        .bubble-in {
            border: 1px solid var(--border);
            border-top-left-radius: 3px;
            background: var(--surface);
            color: var(--text-soft);
        }
        .bubble-bot {
            border: 1px solid rgba(203, 60, 255, .28);
            border-top-right-radius: 3px;
            background: rgba(203, 60, 255, .14);
            color: var(--text-soft);
        }
        .bubble-admin {
            border: 1px solid rgba(0, 194, 255, .28);
            border-top-right-radius: 3px;
            background: rgba(0, 194, 255, .13);
            color: var(--text-soft);
        }
        .conv-item { position: relative; display: block; width: 100%; padding: 12px 16px; text-align: left; transition: background-color .15s ease; }
        .conv-item:hover { background: var(--surface-2); }
        .conv-item.active { background: var(--surface-2); }
        .conv-item.active::before {
            content: '';
            position: absolute;
            left: 0;
            top: 10px;
            bottom: 10px;
            width: 3px;
            border-radius: 0 3px 3px 0;
            background: var(--accent);
        }

        /* ---------- pagination ---------- */
        .pagination-bar {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding: 14px 20px;
            border-top: 1px solid var(--border);
        }
        .pg-btn, .pg-current, .pg-disabled {
            display: inline-flex;
            min-width: 32px;
            height: 32px;
            align-items: center;
            justify-content: center;
            padding: 0 8px;
            border: 1px solid var(--border);
            border-radius: 4px;
            background: var(--surface);
            color: var(--muted);
            font-size: 12px;
            font-weight: 500;
            transition: background-color .15s ease, color .15s ease, border-color .15s ease;
        }
        .pg-btn:hover { background: var(--surface-2); color: var(--text); }
        .pg-current { border-color: rgba(203, 60, 255, .4); background: rgba(203, 60, 255, .16); color: var(--text); }
        .pg-disabled { opacity: .4; cursor: default; }
        .pg-dots { display: inline-flex; min-width: 24px; justify-content: center; color: var(--muted-2); font-size: 12px; }

        /* ---- adaptasi halaman lama (utility Tailwind terang) ke tema ---- */
        html.dark .bg-white { background: var(--surface) !important; }
        html.dark .bg-slate-50 { background: var(--surface-2) !important; }
        html.dark .bg-slate-100 { background: var(--surface-3) !important; }
        html.dark .bg-slate-800 { background: var(--surface-3) !important; }
        html.dark .border-slate-200,
        html.dark .border-slate-100,
        html.dark .border-slate-300,
        html.dark .border-slate-200\/80 { border-color: var(--border) !important; }
        html.dark .divide-slate-200 > :not([hidden]) ~ :not([hidden]),
        html.dark .divide-slate-100 > :not([hidden]) ~ :not([hidden]) { border-color: var(--border) !important; }
        html.dark .text-slate-900,
        html.dark .text-slate-800 { color: var(--text) !important; }
        html.dark .text-slate-700 { color: var(--text-soft) !important; }
        html.dark .text-slate-600,
        html.dark .text-slate-500 { color: var(--muted) !important; }
        html.dark .text-slate-400 { color: var(--muted-2) !important; }
        html.dark .hover\:bg-slate-50:hover,
        html.dark .hover\:bg-slate-100:hover { background: var(--surface-3) !important; }
        html.dark .hover\:bg-slate-200:hover { background: #1a2547 !important; }
        html.dark .hover\:bg-slate-900:hover { background: #1a2547 !important; }
        html.dark input,
        html.dark textarea,
        html.dark select {
            background: var(--input-bg) !important;
            color: var(--text) !important;
            border-color: var(--input-border) !important;
        }
        html.dark input::placeholder,
        html.dark textarea::placeholder { color: var(--muted-2) !important; }
        html.dark .ring-slate-200 { --tw-ring-color: var(--border) !important; }
        html.dark .shadow-sm { box-shadow: var(--shadow) !important; }
        html.dark .bg-emerald-50 { background: rgba(5, 193, 104, .12) !important; }
        html.dark .bg-emerald-100 { background: rgba(5, 193, 104, .18) !important; }
        html.dark .bg-sky-100 { background: rgba(0, 194, 255, .14) !important; }
        html.dark .bg-violet-50 { background: rgba(203, 60, 255, .12) !important; }
        html.dark .bg-amber-50,
        html.dark .bg-amber-100 { background: rgba(253, 181, 42, .14) !important; }
        html.dark .bg-red-50 { background: rgba(255, 90, 101, .12) !important; }
        html.dark .text-emerald-700 { color: #14ca74 !important; }
        html.dark .text-emerald-800,
        html.dark .text-emerald-900 { color: #6ee7b7 !important; }
        html.dark .text-violet-700,
        html.dark .text-violet-800 { color: #d8b4fe !important; }
        html.dark .text-amber-700,
        html.dark .text-amber-800 { color: #fcd34d !important; }
        html.dark .text-red-600 { color: #ff8a92 !important; }

        /* aksi utama memakai aksen ungu agar konsisten dengan desain */
        html.dark .bg-emerald-600 {
            background-color: #cb3cff !important;
            background-image: linear-gradient(166.5deg, #cb3cff 19.855%, #7f25fb 68.339%) !important;
            box-shadow: none;
        }
        html.dark .hover\:bg-emerald-700:hover {
            background-color: #b02ee6 !important;
            background-image: linear-gradient(166.5deg, #cb3cff 19.855%, #7f25fb 68.339%) !important;
            filter: brightness(1.07);
        }

        html.dark input[type="checkbox"],
        html.dark input[type="radio"] {
            background-color: transparent !important;
            border-color: var(--input-border) !important;
            box-shadow: none !important;
        }
        html.dark input[type="checkbox"]:checked,
        html.dark input[type="radio"]:checked {
            background-color: var(--accent) !important;
            border-color: var(--accent) !important;
        }

        ::-webkit-scrollbar { width: 8px; height: 8px; }
        ::-webkit-scrollbar-track { background: transparent; }
        ::-webkit-scrollbar-thumb { background: var(--border-strong); border-radius: 999px; }
    </style>
    @livewireStyles
</head>
@php
    $nav = [
        ['dashboard', 'Dashboard', 'M3 10.5 12 3l9 7.5M5.25 9.75V21h13.5V9.75'],
        ['knowledge-bases', 'Knowledge Base', 'M4 6.5A2.5 2.5 0 0 1 6.5 4H20v16H6.5A2.5 2.5 0 0 1 4 17.5v-11ZM8 8h8M8 12h6'],
        ['conversations', 'Percakapan', 'M20 12a8 8 0 0 1-8 8H8l-4 2 1.2-4.2A8 8 0 1 1 20 12ZM8.5 12h.01M12 12h.01M15.5 12h.01'],
        ['unanswered', 'Tidak Terjawab', 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18ZM9.5 9.5a2.5 2.5 0 1 1 3.5 2.3c-.7.4-1 .9-1 1.7M12 17h.01'],
    ];
    $navSecondary = [
        ['settings', 'Pengaturan', 'M12 15.5a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7ZM19.4 15a1.7 1.7 0 0 0 .34 1.87l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.7 1.7 0 0 0-1.87-.34 1.7 1.7 0 0 0-1.03 1.56V21a2 2 0 1 1-4 0v-.1A1.7 1.7 0 0 0 8.9 19.3a1.7 1.7 0 0 0-1.87.34l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06A1.7 1.7 0 0 0 4.7 15a1.7 1.7 0 0 0-1.56-1.03H3a2 2 0 1 1 0-4h.1A1.7 1.7 0 0 0 4.7 8.9a1.7 1.7 0 0 0-.34-1.87l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06A1.7 1.7 0 0 0 9 4.7a1.7 1.7 0 0 0 1.03-1.56V3a2 2 0 1 1 4 0v.1A1.7 1.7 0 0 0 15 4.7a1.7 1.7 0 0 0 1.87-.34l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06A1.7 1.7 0 0 0 19.3 9v.1a1.7 1.7 0 0 0 1.56 1.03H21a2 2 0 1 1 0 4h-.1A1.7 1.7 0 0 0 19.4 15Z'],
    ];
@endphp
<body class="min-h-screen" x-data="shell()">
    <div class="min-h-screen lg:flex">
        <div x-cloak x-show="open" @click="open = false" class="fixed inset-0 z-30 bg-black/60 backdrop-blur-sm lg:hidden"></div>

        <aside id="app-sidebar" class="sidebar fixed inset-y-0 left-0 z-40 flex w-[280px] -translate-x-full flex-col transition-transform duration-200 lg:sticky lg:top-0 lg:h-screen lg:translate-x-0 xl:w-[300px]"
               :class="{ 'translate-x-0': open }">
            <div class="flex h-[76px] items-center justify-between px-7">
                <a href="{{ route('dashboard') }}" class="flex min-w-0 items-center" aria-label="{{ config('app.name') }}">
                    @if (file_exists(public_path('images/westscience-press.png')))
                        <img src="{{ asset('images/westscience-press.png') }}?v={{ filemtime(public_path('images/westscience-press.png')) }}"
                             alt="WestScience Press" class="brand-logo h-11 w-auto rounded-md">
                    @else
                        <span class="flex h-[26px] w-[26px] items-center justify-center rounded-lg text-white"
                              style="background-image: linear-gradient(150deg, #cb3cff 10%, #7f25fb 90%)">
                            <svg class="h-[15px] w-[15px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M21 12a8 8 0 0 1-8 8H8l-4 2 1.2-4.2A8 8 0 1 1 21 12Z"/>
                            </svg>
                        </span>
                        <span class="ml-2.5 truncate text-[20px] font-semibold leading-[22px] title">{{ config('app.name') }}</span>
                    @endif
                </a>
                <button type="button" @click="open = false" class="rounded p-1 muted hover:bg-[var(--surface-2)] lg:hidden" aria-label="Tutup menu">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path d="m6 6 12 12M18 6 6 18"/></svg>
                </button>
            </div>

            <div class="px-7">
                <form method="GET" action="{{ route('conversations') }}" class="sidebar-search">
                    <svg class="h-4 w-4 shrink-0" style="color: var(--muted)" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round">
                        <circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/>
                    </svg>
                    <input type="search" name="q" value="{{ request('q') }}" placeholder="Cari percakapan..." autocomplete="off">
                </form>
            </div>

            <nav class="mt-7 flex-1 overflow-y-auto px-7 pb-4">
                <div class="space-y-1">
                    @foreach ($nav as [$route, $label, $icon])
                        <a href="{{ route($route) }}" class="nav-link {{ request()->routeIs($route) ? 'active' : '' }}">
                            <svg class="h-[15px] w-[15px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">
                                <path d="{{ $icon }}"/>
                            </svg>
                            <span class="truncate">{{ $label }}</span>
                        </a>
                    @endforeach
                </div>

                <div class="my-5 h-px" style="background: var(--border)"></div>

                <div class="space-y-1">
                    @foreach ($navSecondary as [$route, $label, $icon])
                        <a href="{{ route($route) }}" class="nav-link {{ request()->routeIs($route) ? 'active' : '' }}">
                            <svg class="h-[15px] w-[15px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">
                                <path d="{{ $icon }}"/>
                            </svg>
                            <span class="truncate">{{ $label }}</span>
                        </a>
                    @endforeach
                </div>
            </nav>

            <div class="px-7 pb-6">
                <a href="{{ route('settings') }}" class="flex items-center gap-3 rounded-lg px-1 py-1 transition hover:opacity-90">
                    <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-[13px] font-semibold text-white"
                          style="background-image: linear-gradient(150deg, #cb3cff 10%, #7f25fb 90%)">
                        {{ strtoupper(mb_substr(auth()->user()->name ?? 'A', 0, 1)) }}
                    </span>
                    <span class="min-w-0 flex-1">
                        <span class="block truncate text-sm title">{{ auth()->user()->name ?? 'Admin' }}</span>
                        <span class="block truncate text-xs muted">{{ auth()->user()->email }}</span>
                    </span>
                    <svg class="h-3 w-3 shrink-0" style="color: var(--muted-2)" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m9 6 6 6-6 6"/></svg>
                </a>

                <a href="{{ route('conversations') }}" class="btn-primary mt-5 w-full py-3 text-[15px]">
                    Buka percakapan
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
                </a>

                <div class="mt-4 flex items-center justify-between gap-2">
                    <button type="button" @click="toggleTheme()" class="flex items-center gap-2 rounded px-1 py-1 text-xs muted transition hover:text-[var(--text)]"
                            :aria-label="dark ? 'Mode terang' : 'Mode gelap'">
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round">
                            <path d="M12 3v1.5M12 19.5V21M3 12h1.5M19.5 12H21M5.6 5.6l1 1M17.4 17.4l1 1M5.6 18.4l1-1M17.4 6.6l1-1"/>
                            <circle cx="12" cy="12" r="3.5"/>
                        </svg>
                        <span x-text="dark ? 'Mode gelap' : 'Mode terang'"></span>
                    </button>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button class="flex items-center gap-1.5 rounded px-1 py-1 text-xs muted transition hover:text-[var(--text)]">
                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M15 17l5-5-5-5M20 12H9M12 4H6a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h6"/></svg>
                            Keluar
                        </button>
                    </form>
                </div>
            </div>
        </aside>

        <div class="min-w-0 flex-1">
            <header class="app-header flex h-16 items-center gap-3 px-4 sm:px-6 lg:h-14 lg:px-8">
                <button type="button" @click="animateMenu(); toggleSidebar()" class="btn-icon h-9 w-9 rounded-md border border-[var(--border)] bg-[var(--surface)]" aria-label="Buka menu" aria-controls="app-sidebar" :aria-expanded="open.toString()">
                    <span class="menu-icon" :class="{ 'is-open': open || menuAnimating }" aria-hidden="true">
                        <span></span><span></span><span></span>
                    </span>
                </button>
                <span class="text-base font-semibold title lg:hidden">{{ $title ?? 'Dashboard' }}</span>
            </header>
            <main class="px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
                {{ $slot }}
            </main>
        </div>
    </div>
    @livewireScripts
</body>
</html>
