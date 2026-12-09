<div class="w-full max-w-sm">
    <div class="mb-7 text-center">
        <h1 class="text-xl font-semibold title">Lupa kata sandi?</h1>
        <p class="mt-2 text-sm muted">Masukkan email akun admin untuk meminta tautan reset.</p>
    </div>

    <form wire:submit="sendResetLink" class="card space-y-4 p-6">
        @if (session()->has('status'))
            <p class="text-sm muted">{{ session('status') }}</p>
        @endif
        <div>
            <label class="field-label" for="email">Email</label>
            <input id="email" type="email" wire:model="email" autocomplete="email" autofocus
                   class="input" placeholder="nama@email.com">
            @error('email') <p class="mt-1 text-xs" style="color:var(--danger-text)">{{ $message }}</p> @enderror
        </div>
        <button class="btn-primary" wire:loading.attr="disabled" wire:target="sendResetLink">
            Kirim tautan reset
        </button>
        <a href="{{ route('login') }}" class="block text-center text-sm muted">Kembali ke halaman masuk</a>
    </form>
</div>
