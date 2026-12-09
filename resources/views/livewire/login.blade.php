<div class="w-full max-w-sm">
    <div class="mb-7 flex flex-col items-center text-center">
        @if (file_exists(public_path('images/westscience-press.png')))
            <img src="{{ asset('images/westscience-press.png') }}?v={{ filemtime(public_path('images/westscience-press.png')) }}"
                 alt="Westscience Press" class="h-16 w-auto rounded-lg"
                 style="background:#fff; border: 1px solid var(--border-strong); padding: 3px">
        @else
            <span class="inline-flex h-12 w-12 items-center justify-center rounded-xl text-white"
                  style="background-image: linear-gradient(150deg, #cb3cff 10%, #7f25fb 90%)">
                <svg class="h-7 w-7" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true">
                    <path d="M21 12a8 8 0 01-8 8H8l-5 2 1.5-5A8 8 0 1121 12z"/>
                    <path d="M8.5 12h.01M12 12h.01M15.5 12h.01"/>
                </svg>
            </span>
            <h1 class="mt-3 text-xl font-semibold title">Westscience Press</h1>
        @endif
        <p class="mt-4 text-sm muted">Masuk untuk mengelola chatbot</p>
    </div>

    <form wire:submit="login" class="card space-y-4 p-6">
        @if (session()->has('status'))
            <p class="text-sm" style="color:var(--ok-text)">{{ session('status') }}</p>
        @endif
        <div>
            <label class="field-label" for="email">Email</label>
            <input id="email" type="email" wire:model="email" autocomplete="username" autofocus
                   class="input" placeholder="nama@email.com">
            @error('email') <p class="mt-1 text-xs" style="color:var(--danger-text)">{{ $message }}</p> @enderror
        </div>
        <div>
            <label class="field-label" for="password">Kata sandi</label>
            <input id="password" type="password" wire:model="password" autocomplete="current-password"
                   class="input" placeholder="••••••••">
            @error('password') <p class="mt-1 text-xs" style="color:var(--danger-text)">{{ $message }}</p> @enderror
        </div>

        <label class="flex items-center gap-2 text-sm muted">
            <input type="checkbox" wire:model="remember" @checked($remember) class="h-4 w-4 rounded" style="border-color: var(--input-border)">
            Ingat saya
        </label>

        <div class="text-right">
            <a href="{{ route('password.request') }}" class="text-xs" style="color:var(--accent-text)">Lupa kata sandi?</a>
        </div>

        <button class="btn-primary" wire:loading.attr="disabled" wire:target="login">
            <span wire:loading.remove wire:target="login">Masuk</span>
            <span wire:loading wire:target="login" class="flex items-center gap-2">
                <svg class="h-4 w-4 animate-spin" viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-opacity=".3" stroke-width="3"/><path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" stroke-width="3" stroke-linecap="round"/></svg>
                Memproses…
            </span>
        </button>
    </form>

    <p class="mt-6 text-center text-[11px] dim">© {{ now()->year }} Westscience Press</p>
</div>
