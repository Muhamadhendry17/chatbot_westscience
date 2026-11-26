<form wire:submit="save" class="mx-auto max-w-3xl space-y-6">
    @if (session('status'))
        <div class="rounded-lg bg-emerald-50 px-4 py-3 text-sm text-emerald-800 ring-1 ring-emerald-200">{{ session('status') }}</div>
    @endif

        <section class="space-y-4 rounded-2xl border border-slate-200/80 bg-white p-6 shadow-sm">
        <h2 class="font-semibold">Chatbot</h2>
        <label class="flex items-start gap-3">
            <input type="checkbox" wire:model="botEnabled" class="mt-1 rounded border-slate-300 text-emerald-600">
            <span><span class="block text-sm font-medium">Aktifkan chatbot</span>
                <span class="block text-xs text-slate-500">Bila dimatikan, pesan tetap tersimpan tetapi tidak ada balasan otomatis.</span></span>
        </label>
        <div>
            <label class="block text-sm font-medium">Pesan default (jawaban tidak ditemukan)</label>
            <textarea wire:model="defaultMessage" rows="3" class="mt-1 w-full rounded-lg border-slate-300 text-sm"></textarea>
            @error('defaultMessage') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
        </div>
        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label class="block text-sm font-medium">Jeda auto-reply saat admin membalas (menit)</label>
                <input type="number" wire:model="takeoverMinutes" min="0" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                <p class="mt-1 text-xs text-slate-500">0 = bot tidak dijeda otomatis.</p>
                @error('takeoverMinutes') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="block text-sm font-medium">Ambang kecocokan (%)</label>
                <input type="number" wire:model="threshold" min="40" max="100" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                <p class="mt-1 text-xs text-slate-500">Makin tinggi makin ketat. Disarankan 60.</p>
                @error('threshold') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
            </div>
        </div>
    </section>

        <section class="space-y-4 rounded-2xl border border-slate-200/80 bg-white p-6 shadow-sm">
        <h2 class="font-semibold">Koneksi WhatsApp</h2>
        <div>
            <label class="block text-sm font-medium">Gateway</label>
            <select wire:model.live="gateway" class="mt-1 w-full rounded-lg border-slate-300 text-sm sm:w-64">
                <option value="waha">WAHA</option>
                <option value="fonnte">Fonnte</option>
            </select>
        </div>

        @if ($gateway === 'waha')
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="block text-sm font-medium">URL WAHA</label>
                    <input type="url" wire:model="wahaUrl" placeholder="http://localhost:3000" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                    @error('wahaUrl') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="block text-sm font-medium">Nama sesi</label>
                    <input type="text" wire:model="wahaSession" placeholder="default" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                    @error('wahaSession') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                </div>
            </div>
            <div>
                <label class="block text-sm font-medium">API key WAHA</label>
                <input type="password" wire:model="wahaApiKey" autocomplete="off" placeholder="{{ $hasWahaKey ? '•••••••• (tersimpan — kosongkan bila tidak diubah)' : 'Kosongkan bila WAHA tanpa API key' }}"
                       class="mt-1 w-full rounded-lg border-slate-300 text-sm">
            </div>
        @else
            <div>
                <label class="block text-sm font-medium">Token Fonnte</label>
                <input type="password" wire:model="fonnteToken" autocomplete="off" placeholder="{{ $hasFonnteToken ? '•••••••• (tersimpan — kosongkan bila tidak diubah)' : 'Token perangkat dari dashboard Fonnte' }}"
                       class="mt-1 w-full rounded-lg border-slate-300 text-sm">
            </div>
        @endif

        <div>
            <label class="block text-sm font-medium">URL webhook</label>
            <p class="text-xs text-slate-500">Isikan URL ini di {{ $gateway === 'waha' ? 'pengaturan webhook sesi WAHA (event: message)' : 'pengaturan Webhook perangkat Fonnte' }}. Jaga kerahasiaannya.</p>
            <div class="mt-1 flex gap-2" x-data="{ copied: false }">
                <input type="text" readonly value="{{ $webhookUrl }}" class="flex-1 rounded-lg border-slate-300 bg-slate-50 text-sm" @focus="$el.select()">
                <button type="button" class="rounded-lg bg-slate-100 px-3 text-sm font-medium hover:bg-slate-200"
                        @click="navigator.clipboard.writeText('{{ $webhookUrl }}'); copied = true; setTimeout(() => copied = false, 1500)"
                        x-text="copied ? 'Tersalin' : 'Salin'">Salin</button>
            </div>
            <button type="button" wire:click="regenerateWebhook" wire:confirm="Buat URL webhook baru? URL lama berhenti berfungsi sampai Anda memperbaruinya di gateway."
                    class="mt-2 text-xs font-medium text-slate-500 hover:text-slate-800 hover:underline">Buat ulang URL webhook</button>
        </div>

        <div class="flex items-center gap-3">
            <button type="button" wire:click="testConnection" class="rounded-lg bg-slate-100 px-3 py-2 text-sm font-medium hover:bg-slate-200">Tes koneksi</button>
            <span class="text-sm text-slate-500">Simpan dulu bila baru mengubah URL/token.</span>
        </div>
        @if ($connection)
            <div class="rounded-lg p-3 text-sm {{ $connection['connected'] ? 'bg-emerald-50 text-emerald-800' : 'bg-red-50 text-red-800' }}">
                {{ $connection['connected'] ? 'Terhubung' : 'Tidak terhubung' }} — {{ $connection['detail'] }}
            </div>
        @endif
    </section>

        <section class="space-y-4 rounded-2xl border border-slate-200/80 bg-white p-6 shadow-sm">
        <h2 class="font-semibold">AI (opsional)</h2>
        <label class="flex items-start gap-3">
            <input type="checkbox" wire:model.live="aiEnabled" class="mt-1 rounded border-slate-300 text-emerald-600">
            <span><span class="block text-sm font-medium">Bantu pahami pertanyaan yang tidak cocok</span>
                <span class="block text-xs text-slate-500">AI hanya memilih jawaban yang sudah ada di Knowledge Base; ia tidak menulis jawaban sendiri. Teks pesan pelanggan dikirim ke penyedia AI.</span></span>
        </label>
        @if ($aiEnabled)
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="block text-sm font-medium">URL API (kompatibel OpenAI)</label>
                    <input type="url" wire:model="aiBaseUrl" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                    @error('aiBaseUrl') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="block text-sm font-medium">Model</label>
                    <input type="text" wire:model="aiModel" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
                </div>
            </div>
            <div>
                <label class="block text-sm font-medium">API key</label>
                <input type="password" wire:model="aiApiKey" autocomplete="off" placeholder="{{ $hasAiKey ? '•••••••• (tersimpan — kosongkan bila tidak diubah)' : 'API key' }}"
                       class="mt-1 w-full rounded-lg border-slate-300 text-sm">
            </div>
        @endif
    </section>

    <div class="flex justify-end">
        <button class="rounded-lg bg-emerald-600 px-5 py-2 text-sm font-semibold text-white hover:bg-emerald-700">Simpan pengaturan</button>
    </div>
</form>
