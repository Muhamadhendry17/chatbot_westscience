<div class="w-full max-w-sm">
    <div class="mb-7 text-center">
        <h1 class="text-xl font-semibold title">Atur ulang kata sandi</h1>
        <p class="mt-2 text-sm muted">Buat kata sandi baru untuk akun admin.</p>
    </div>

    <form wire:submit="resetPassword" class="card space-y-4 p-6">
        <div>
            <label class="field-label" for="email">Email</label>
            <input id="email" type="email" wire:model="email" autocomplete="username" class="input">
            @error('email') <p class="mt-1 text-xs" style="color:var(--danger-text)">{{ $message }}</p> @enderror
        </div>
        <div>
            <label class="field-label" for="password">Kata sandi baru</label>
            <input id="password" type="password" wire:model="password" autocomplete="new-password" class="input">
            @error('password') <p class="mt-1 text-xs" style="color:var(--danger-text)">{{ $message }}</p> @enderror
        </div>
        <div>
            <label class="field-label" for="password_confirmation">Ulangi kata sandi baru</label>
            <input id="password_confirmation" type="password" wire:model="password_confirmation"
                   autocomplete="new-password" class="input">
        </div>
        <button class="btn-primary" wire:loading.attr="disabled" wire:target="resetPassword">
            Simpan kata sandi baru
        </button>
    </form>
</div>
