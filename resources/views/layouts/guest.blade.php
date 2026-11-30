<!DOCTYPE html>
<html lang="id" class="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? 'Masuk' }} — {{ config('app.name') }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Mona+Sans:wght@400;500;600;700&family=Work+Sans:wght@400;500;600&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com?plugins=forms"></script>
    <style>
        :root {
            --bg: #f1f5f9;
            --surface: #ffffff;
            --surface-2: #f8fafc;
            --border: #e2e8f0;
            --border-strong: #cbd5e1;
            --text: #0f172a;
            --text-soft: #334155;
            --muted: #64748b;
            --muted-2: #94a3b8;
            --input-bg: #ffffff;
            --input-border: #cbd5e1;
            --accent: #cb3cff;
            --accent-2: #7f25fb;
            --danger-text: #d92d3a;
            --shadow: 0 20px 60px rgba(15, 23, 42, .10);
        }

        html.dark {
            --bg: #081028;
            --surface: #0b1739;
            --surface-2: #0a1330;
            --border: #16203a;
            --border-strong: #343b4f;
            --text: #ffffff;
            --text-soft: #e9eaf3;
            --muted: #aeb9e1;
            --muted-2: #7e89ac;
            --input-bg: #0b1739;
            --input-border: #343b4f;
            --danger-text: #ff5a65;
            --shadow: 0 24px 80px rgba(1, 5, 17, .55);
        }

        body {
            min-height: 100vh;
            background:
                radial-gradient(1100px 560px at 15% -10%, rgba(203, 60, 255, .14), transparent 60%),
                radial-gradient(900px 520px at 100% 0%, rgba(0, 194, 255, .10), transparent 55%),
                var(--bg);
            color: var(--text);
            font-family: 'Mona Sans', ui-sans-serif, system-ui, -apple-system, 'Segoe UI', sans-serif;
            -webkit-font-smoothing: antialiased;
        }

        .title { color: var(--text); }
        .soft { color: var(--text-soft); }
        .muted { color: var(--muted); }
        .dim { color: var(--muted-2); }

        .card {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: 10px;
            box-shadow: var(--shadow);
        }

        .field-label {
            display: block;
            margin-bottom: 6px;
            font-family: 'Work Sans', ui-sans-serif, system-ui, sans-serif;
            font-size: 12px;
            font-weight: 500;
            color: var(--muted);
        }

        .input {
            width: 100%;
            height: 42px;
            border: 1px solid var(--input-border);
            border-radius: 6px;
            background: var(--input-bg);
            padding: 0 12px;
            font-size: 13px;
            color: var(--text);
            outline: none;
            transition: border-color .15s ease, box-shadow .15s ease;
        }
        .input::placeholder { color: var(--muted-2); }
        .input:focus {
            border-color: var(--accent);
            box-shadow: 0 0 0 3px rgba(203, 60, 255, .16);
        }
        /* keep the theme border/background above the Tailwind forms plugin */
        input.input {
            border: 1px solid var(--input-border);
            background-color: var(--input-bg);
            color: var(--text);
        }
        input.input::placeholder { color: var(--muted-2); opacity: 1; }
        input.input:focus {
            border-color: var(--accent);
            box-shadow: 0 0 0 3px rgba(203, 60, 255, .16);
        }

        .btn-primary {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            height: 42px;
            width: 100%;
            border-radius: 5px;
            font-size: 14px;
            font-weight: 600;
            color: #fff;
            background-image: linear-gradient(166.5deg, #cb3cff 19.855%, #7f25fb 68.339%);
            transition: filter .15s ease, transform .15s ease;
        }
        .btn-primary:hover { filter: brightness(1.08); }
        .btn-primary:active { transform: translateY(1px); }

        input[type="checkbox"] { accent-color: var(--accent); }

        ::-webkit-scrollbar { width: 8px; height: 8px; }
        ::-webkit-scrollbar-thumb { background: var(--border-strong); border-radius: 999px; }
    </style>
    @livewireStyles
</head>
<body>
    <main class="flex min-h-screen items-center justify-center p-4 py-10">
        {{ $slot }}
    </main>
    @livewireScripts
</body>
</html>
