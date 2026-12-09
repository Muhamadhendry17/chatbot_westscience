<form wire:submit="save" class="mx-auto max-w-3xl space-y-5 pb-24">
    <div class="flex flex-col gap-1">
        <h1 class="text-xl font-semibold title">Pengaturan</h1>
        <p class="text-sm muted">Konfigurasi chatbot, gateway WhatsApp, dan integrasi AI.</p>
    </div>

    @if (session('status'))
        <div class="flex items-start gap-2.5 rounded-md px-4 py-3 text-sm" style="background: rgba(5,193,104,.12); border: 1px solid rgba(5,193,104,.28); color:var(--ok-text)">
            <svg class="mt-0.5 h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg>
            <span>{{ session('status') }}</span>
        </div>
    @endif

    {{-- Chatbot --}}
    <section class="card overflow-hidden">
        <div class="flex items-start gap-3 p-5" style="border-bottom: 1px solid var(--border)">
            <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-md" style="background: rgba(203,60,255,.14); color:var(--accent-text)">
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M20 12a8 8 0 0 1-8 8H8l-4 2 1.2-4.2A8 8 0 1 1 20 12Z"/><path d="M8.5 12h.01M12 12h.01M15.5 12h.01"/></svg>
            </span>
            <div>
                <h2 class="text-base font-semibold title">Chatbot</h2>
                <p class="mt-0.5 text-sm muted">Atur perilaku balasan otomatis dan ambang kecocokan jawaban.</p>
            </div>
        </div>

        <div class="space-y-4 p-5">
            <label class="flex items-center justify-between gap-4 rounded-md px-3.5 py-3" style="background: var(--surface-2); border: 1px solid var(--border)">
                <span>
                    <span class="block text-sm font-medium title">Aktifkan chatbot</span>
                    <span class="block text-xs muted">Bila dimatikan, pesan tetap tersimpan tetapi tidak ada balasan otomatis.</span>
                </span>
                <span class="switch">
                    <input type="checkbox" wire:model="botEnabled" @checked($botEnabled)>
                    <span class="switch-track"></span>
                </span>
            </label>

            <div>
                <label class="field-label">Pesan default (jawaban tidak ditemukan)</label>
                <textarea wire:model="defaultMessage" rows="3" class="textarea"></textarea>
                @error('defaultMessage') <p class="mt-1 text-xs" style="color:var(--danger-text)">{{ $message }}</p> @enderror
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="field-label">Jeda auto-reply saat admin membalas (menit)</label>
                    <input type="number" wire:model="takeoverMinutes" min="0" class="input">
                    <p class="field-hint">0 = bot tidak dijeda otomatis.</p>
                    @error('takeoverMinutes') <p class="mt-1 text-xs" style="color:var(--danger-text)">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="field-label">Ambang kecocokan (%)</label>
                    <input type="number" wire:model="threshold" min="40" max="100" class="input">
                    <p class="field-hint">Makin tinggi makin ketat. Disarankan 60.</p>
                    @error('threshold') <p class="mt-1 text-xs" style="color:var(--danger-text)">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="field-label">Kurs USD ke IDR (Rp)</label>
                    <input type="number" wire:model="usdToIdrRate" min="1" class="input">
                    <p class="field-hint">Dipakai untuk estimasi harga USD. Contoh: 18000.</p>
                    @error('usdToIdrRate') <p class="mt-1 text-xs" style="color:var(--danger-text)">{{ $message }}</p> @enderror
                </div>
            </div>
        </div>
    </section>

    {{-- Koneksi WhatsApp --}}
    <section class="card overflow-hidden">
        <div class="flex items-start gap-3 p-5" style="border-bottom: 1px solid var(--border)">
            <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-md" style="background: rgba(0,194,255,.14); color:var(--info-text)">
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1.9.3 1.8.6 2.7a2 2 0 0 1-.5 2.1L8 9.7a16 16 0 0 0 6 6l1.2-1.2a2 2 0 0 1 2.1-.5c.9.3 1.8.5 2.7.6a2 2 0 0 1 1.7 2Z"/></svg>
            </span>
            <div>
                <h2 class="text-base font-semibold title">Koneksi WhatsApp</h2>
                <p class="mt-0.5 text-sm muted">Gateway, sesi, dan URL webhook yang dipakai untuk menerima pesan.</p>
            </div>
        </div>

        <div class="space-y-4 p-5">
            <div>
                <label class="field-label">Gateway</label>
                <select wire:model.live="gateway" class="select sm:w-64">
                    <option value="waha">WAHA</option>
                    <option value="fonnte">Fonnte</option>
                </select>
            </div>

            @if ($gateway === 'waha')
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="field-label">URL WAHA</label>
                        <input type="url" wire:model="wahaUrl" placeholder="http://localhost:3000" class="input">
                        @error('wahaUrl') <p class="mt-1 text-xs" style="color:var(--danger-text)">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="field-label">Nama sesi</label>
                        <input type="text" wire:model="wahaSession" placeholder="default" class="input">
                        @error('wahaSession') <p class="mt-1 text-xs" style="color:var(--danger-text)">{{ $message }}</p> @enderror
                    </div>
                </div>
                <div>
                    <label class="field-label">API key WAHA</label>
                    <input type="password" wire:model="wahaApiKey" autocomplete="off" placeholder="{{ $hasWahaKey ? '•••••••• (tersimpan — kosongkan bila tidak diubah)' : 'Kosongkan bila WAHA tanpa API key' }}"
                           class="input">
                </div>
            @else
                <div>
                    <label class="field-label">Token Fonnte</label>
                    <input type="password" wire:model="fonnteToken" autocomplete="off" placeholder="{{ $hasFonnteToken ? '•••••••• (tersimpan — kosongkan bila tidak diubah)' : 'Token perangkat dari dashboard Fonnte' }}"
                           class="input">
                </div>
            @endif

            <div>
                <label class="field-label">URL webhook</label>
                <p class="field-hint" style="margin-top:-2px; margin-bottom:8px">Isikan URL ini di {{ $gateway === 'waha' ? 'pengaturan webhook sesi WAHA (event: message)' : 'pengaturan Webhook perangkat Fonnte' }}. Jaga kerahasiaannya.</p>
                <div class="flex gap-2" x-data="{ copied: false }">
                    <input type="text" readonly value="{{ $webhookUrl }}" class="input" @focus="$el.select()">
                    <button type="button" class="btn-soft shrink-0"
                            @click="navigator.clipboard.writeText('{{ $webhookUrl }}'); copied = true; setTimeout(() => copied = false, 1500)"
                            x-text="copied ? 'Tersalin' : 'Salin'">Salin</button>
                </div>
                <button type="button" wire:click="regenerateWebhook" wire:confirm="Buat URL webhook baru? URL lama berhenti berfungsi sampai Anda memperbaruinya di gateway."
                        class="mt-2 text-xs font-medium" style="color:var(--accent-text)">Buat ulang URL webhook</button>
            </div>

            <div class="flex flex-wrap items-center gap-3">
                <button type="button" wire:click="testConnection" class="btn-ghost">
                    <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M22 12h-4l-3 9L9 3l-3 9H2"/></svg>
                    Tes koneksi
                </button>
                <span class="text-xs muted">Simpan dulu bila baru mengubah URL/token.</span>
            </div>

            @if ($connection)
                <div class="flex items-start gap-2.5 rounded-md px-4 py-3 text-sm"
                     style="background: {{ $connection['connected'] ? 'rgba(5,193,104,.10)' : 'rgba(255,90,101,.10)' }}; border: 1px solid {{ $connection['connected'] ? 'rgba(5,193,104,.28)' : 'rgba(255,90,101,.28)' }}; color: {{ $connection['connected'] ? 'var(--ok-text)' : 'var(--danger-text)' }}">
                    <span class="stat-dot mt-1.5" style="background: {{ $connection['connected'] ? '#14ca74' : '#ff5a65' }}"></span>
                    <span>{{ $connection['connected'] ? 'Terhubung' : 'Tidak terhubung' }} — {{ $connection['detail'] }}</span>
                </div>
            @endif
        </div>
    </section>

    {{-- AI --}}
    <section class="card overflow-hidden">
        <div class="flex items-start gap-3 p-5" style="border-bottom: 1px solid var(--border)">
            <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-md" style="background: rgba(253,181,42,.14); color:var(--warn-text)">
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3v3M12 18v3M3 12h3M18 12h3M5.6 5.6l2.1 2.1M16.3 16.3l2.1 2.1M5.6 18.4l2.1-2.1M16.3 7.7l2.1-2.1"/><circle cx="12" cy="12" r="3.5"/></svg>
            </span>
            <div>
                <h2 class="text-base font-semibold title">AI (opsional)</h2>
                <p class="mt-0.5 text-sm muted">Bantu pahami pertanyaan yang tidak cocok dengan Knowledge Base.</p>
            </div>
        </div>

        <div class="space-y-4 p-5">
            <label class="flex items-center justify-between gap-4 rounded-md px-3.5 py-3" style="background: var(--surface-2); border: 1px solid var(--border)">
                <span>
                    <span class="block text-sm font-medium title">Bantu pahami pertanyaan yang tidak cocok</span>
                    <span class="block text-xs muted">AI hanya memilih jawaban yang sudah ada di Knowledge Base; ia tidak menulis jawaban sendiri. Teks pesan pelanggan dikirim ke penyedia AI.</span>
                </span>
                <span class="switch">
                    <input type="checkbox" wire:model.live="aiEnabled" @checked($aiEnabled)>
                    <span class="switch-track"></span>
                </span>
            </label>

            @if ($aiEnabled)
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="field-label">URL API (kompatibel OpenAI)</label>
                        <input type="url" wire:model="aiBaseUrl" class="input">
                        @error('aiBaseUrl') <p class="mt-1 text-xs" style="color:var(--danger-text)">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="field-label">Model</label>
                        <input type="text" wire:model="aiModel" class="input">
                    </div>
                </div>
                <div>
                    <label class="field-label">API key</label>
                    <input type="password" wire:model="aiApiKey" autocomplete="off" placeholder="{{ $hasAiKey ? '•••••••• (tersimpan — kosongkan bila tidak diubah)' : 'API key' }}"
                           class="input">
                </div>
            @endif
        </div>
    </section>

    <div class="sticky bottom-4 z-10 flex items-center justify-between gap-3 rounded-md px-4 py-3"
         style="background: var(--surface); border: 1px solid var(--border); box-shadow: var(--shadow)">
        <span class="text-xs muted">Perubahan berlaku setelah disimpan.</span>
        <button class="btn-primary">
            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2Z"/><path d="M17 21v-8H7v8M7 3v5h8"/></svg>
            Simpan pengaturan
        </button>
    </div>
</form>
