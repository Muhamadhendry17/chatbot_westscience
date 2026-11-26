<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ?? 'Masuk' }} — {{ config('app.name') }}</title>
    <script src="https://cdn.tailwindcss.com?plugins=forms"></script>
    @livewireStyles
</head>
<body class="min-h-screen bg-slate-100 text-slate-800 antialiased flex items-center justify-center p-4">
    {{ $slot }}
    @livewireScripts
</body>
</html>
