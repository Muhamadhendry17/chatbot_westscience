<div class="mx-auto max-w-5xl space-y-6 pb-24">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <p class="text-xs font-medium uppercase tracking-[.14em] muted">Akun</p>
            <h1 class="mt-1 text-2xl font-semibold title">Profil admin</h1>
            <p class="mt-1 text-sm muted">Kelola informasi akun dan keamanan masuk Anda.</p>
        </div>
        <a href="{{ route('settings') }}" class="btn-ghost w-fit">
            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M19 12H5m7 7-7-7 7-7"/></svg>
            Pengaturan
        </a>
    </div>

    <section class="card overflow-hidden">
        <div class="flex flex-col gap-5 p-5 sm:flex-row sm:items-center sm:p-6">
            <div class="flex h-16 w-16 shrink-0 items-center justify-center rounded-2xl text-xl font-semibold text-white"
                 style="background-image: linear-gradient(145deg, #cb3cff, #7f25fb); box-shadow: 0 8px 18px rgba(127, 37, 251, .18)">
                {{ strtoupper(mb_substr($name ?: 'A', 0, 1)) }}
            </div>
            <div class="min-w-0 flex-1">
                <div class="flex flex-wrap items-center gap-2">
                    <h2 class="truncate text-lg font-semibold title">{{ $name }}</h2>
                    <span class="badge badge-neutral">Admin</span>
                </div>
                <p class="mt-1 truncate text-sm muted">{{ $email }}</p>
            </div>
            <div class="flex items-center gap-2 rounded-lg px-3 py-2 text-xs muted" style="background:var(--surface-2); border:1px solid var(--border)">
                <span class="h-2 w-2 rounded-full" style="background:var(--ok-text)"></span>
                Akses administrator
            </div>
        </div>
    </section>

    <div class="grid gap-5 lg:grid-cols-2">
        <section class="card overflow-hidden">
            <div class="p-5 sm:p-6" style="border-bottom:1px solid var(--border)">
                <div class="flex items-start gap-3">
                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg" style="background:rgba(203,60,255,.12); color:var(--accent-text)">
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="4"/><path d="M5 21a7 7 0 0 1 14 0"/></svg>
                    </span>
                    <div>
                        <h2 class="text-base font-semibold title">Informasi akun</h2>
                        <p class="mt-1 text-xs muted">Nama dan email yang digunakan untuk masuk.</p>
                    </div>
                </div>
            </div>

            <form wire:submit="saveProfile" class="space-y-4 p-5 sm:p-6">
                @if (session('profile-status'))
                    <div role="status" class="rounded-lg px-3.5 py-3 text-sm" style="background:rgba(5,193,104,.10); border:1px solid rgba(5,193,104,.24); color:var(--ok-text)">
                        {{ session('profile-status') }}
                    </div>
                @endif

                <div>
                    <label for="profile-name" class="field-label">Nama</label>
                    <input id="profile-name" type="text" wire:model="name" autocomplete="name" class="input">
                    @error('name') <p class="mt-1.5 text-xs" style="color:var(--danger-text)">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="profile-email" class="field-label">Email</label>
                    <input id="profile-email" type="email" wire:model="email" autocomplete="email" class="input">
                    @error('email') <p class="mt-1.5 text-xs" style="color:var(--danger-text)">{{ $message }}</p> @enderror
                </div>

                <div class="flex justify-end pt-1">
                    <button type="submit" class="btn-primary min-h-10 px-4" wire:loading.attr="disabled" wire:target="saveProfile">
                        <svg wire:loading.remove wire:target="saveProfile" class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M20 7 10 17l-5-5"/></svg>
                        <span wire:loading.remove wire:target="saveProfile">Simpan profil</span>
                        <span wire:loading wire:target="saveProfile">Menyimpan…</span>
                    </button>
                </div>
            </form>
        </section>

        <section class="card overflow-hidden">
            <div class="p-5 sm:p-6" style="border-bottom:1px solid var(--border)">
                <div class="flex items-start gap-3">
                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg" style="background:rgba(0,194,255,.12); color:var(--info-text)">
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="10" width="16" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3M12 14v3"/></svg>
                    </span>
                    <div>
                        <h2 class="text-base font-semibold title">Keamanan</h2>
                        <p class="mt-1 text-xs muted">Gunakan kata sandi yang kuat dan tidak dipakai di tempat lain.</p>
                    </div>
                </div>
            </div>

            <form wire:submit="updatePassword" class="space-y-4 p-5 sm:p-6">
                @if (session('password-status'))
                    <div role="status" class="rounded-lg px-3.5 py-3 text-sm" style="background:rgba(5,193,104,.10); border:1px solid rgba(5,193,104,.24); color:var(--ok-text)">
                        {{ session('password-status') }}
                    </div>
                @endif

                <div>
                    <label for="current-password" class="field-label">Kata sandi saat ini</label>
                    <input id="current-password" type="password" wire:model="current_password" autocomplete="current-password" class="input">
                    @error('current_password') <p class="mt-1.5 text-xs" style="color:var(--danger-text)">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="new-password" class="field-label">Kata sandi baru</label>
                    <input id="new-password" type="password" wire:model="password" autocomplete="new-password" class="input">
                    <p class="field-hint">Minimal 8 karakter.</p>
                    @error('password') <p class="mt-1.5 text-xs" style="color:var(--danger-text)">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="password-confirmation" class="field-label">Ulangi kata sandi baru</label>
                    <input id="password-confirmation" type="password" wire:model="password_confirmation" autocomplete="new-password" class="input">
                </div>

                <div class="flex justify-end pt-1">
                    <button type="submit" class="btn-primary min-h-10 px-4" wire:loading.attr="disabled" wire:target="updatePassword">
                        <svg wire:loading.remove wire:target="updatePassword" class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M20 7 10 17l-5-5"/></svg>
                        <span wire:loading.remove wire:target="updatePassword">Perbarui kata sandi</span>
                        <span wire:loading wire:target="updatePassword">Memperbarui…</span>
                    </button>
                </div>
            </form>
        </section>
    </div>
</div>
