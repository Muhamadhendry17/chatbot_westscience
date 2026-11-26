<div class="w-full max-w-sm">
    <div class="mb-6 text-center">
        <span class="inline-flex h-12 w-12 items-center justify-center rounded-2xl bg-emerald-600 text-white shadow-sm">
            <svg class="h-7 w-7" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true">
                <path d="M21 12a8 8 0 01-8 8H8l-5 2 1.5-5A8 8 0 1121 12z"/>
                <path d="M8.5 12h.01M12 12h.01M15.5 12h.01"/>
            </svg>
        </span>
        <h1 class="mt-3 text-xl font-semibold">{{ config('app.name') }}</h1>
        <p class="text-sm text-slate-500">Masuk untuk mengelola chatbot</p>
    </div>

    <form wire:submit="login" class="space-y-4 rounded-2xl bg-white p-6 shadow-sm ring-1 ring-slate-200">
        <div>
            <label class="block text-sm font-medium" for="email">Email</label>
            <input id="email" type="email" wire:model="email" autocomplete="username" autofocus
                   class="mt-1 w-full rounded-lg border-slate-300 text-sm focus:border-emerald-500 focus:ring-emerald-500">
            @error('email') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
        </div>
        <div>
            <label class="block text-sm font-medium" for="password">Kata sandi</label>
            <input id="password" type="password" wire:model="password" autocomplete="current-password"
                   class="mt-1 w-full rounded-lg border-slate-300 text-sm focus:border-emerald-500 focus:ring-emerald-500">
            @error('password') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
        </div>
        <label class="flex items-center gap-2 text-sm text-slate-600">
            <input type="checkbox" wire:model="remember" class="rounded border-slate-300 text-emerald-600"> Ingat saya
        </label>
        <button class="w-full rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700" wire:loading.attr="disabled">
            Masuk
        </button>
    </form>
</div>
