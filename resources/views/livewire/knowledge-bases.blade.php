<div class="space-y-6">
    @if (session('status'))
        <div class="rounded-lg bg-emerald-50 px-4 py-3 text-sm text-emerald-800 ring-1 ring-emerald-200">{{ session('status') }}</div>
    @endif

    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <input type="search" wire:model.live.debounce.300ms="search" placeholder="Cari judul, pertanyaan, atau jawaban…"
               class="w-full rounded-lg border-slate-300 text-sm sm:max-w-sm">
        <div class="flex gap-2">
            <button wire:click="openImport" class="rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Impor Excel</button>
            <button wire:click="create" class="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700">+ Tambah jawaban</button>
        </div>
    </div>

        <div class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200">
        <h2 class="font-semibold">Uji chatbot</h2>
        <p class="text-sm text-slate-500">Ketik contoh pesan pelanggan untuk melihat jawaban mana yang akan dikirim.</p>
        <form wire:submit="test" class="mt-3 flex gap-2">
            <input type="text" wire:model="testText" placeholder="mis. cara kirim naskah" class="flex-1 rounded-lg border-slate-300 text-sm">
            <button class="rounded-lg bg-slate-800 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-900">Uji</button>
        </form>
        @if ($testResult)
            <div class="mt-3 rounded-lg p-3 text-sm {{ $testResult['found'] ? 'bg-emerald-50 text-emerald-900' : 'bg-amber-50 text-amber-900' }}">
                @if ($testResult['found'])
                    @if (($testResult['method'] ?? null) === 'Pemilihan AI')
                        <div class="font-medium">AI memilih “{{ $testResult['title'] }}” — jawaban asli Knowledge Base akan dikirim</div>
                    @else
                        <div class="font-medium">Cocok dengan “{{ $testResult['title'] }}” (kecocokan {{ $testResult['score'] }}%)</div>
                    @endif
                @else
                    <div class="font-medium">Tidak ada yang cocok — pesan default akan dikirim</div>
                @endif
                <div class="mt-2 whitespace-pre-line text-slate-700">{{ $testResult['reply'] }}</div>
            </div>
        @endif
    </div>

        <div class="overflow-hidden rounded-2xl border border-slate-200/80 bg-white shadow-sm">
        <ul class="divide-y divide-slate-200">
            @forelse ($items as $kb)
                <li class="flex flex-col gap-3 p-5 transition hover:bg-slate-50 sm:flex-row sm:items-start sm:justify-between" wire:key="kb-{{ $kb->id }}">
                    <div class="min-w-0">
                        <div class="flex items-center gap-2">
                            <span class="font-medium">{{ $kb->title }}</span>
                            <span class="rounded-full px-2 py-0.5 text-xs font-medium {{ $kb->is_active ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-100 text-slate-500' }}">
                                {{ $kb->is_active ? 'Aktif' : 'Nonaktif' }}
                            </span>
                        </div>
                        <p class="mt-1 text-sm text-slate-500 line-clamp-1">{{ $kb->question }}</p>
                        <p class="mt-1 text-sm text-slate-700 line-clamp-2">{{ $kb->answer }}</p>
                        @if ($kb->link)
                            <a href="{{ $kb->link }}" target="_blank" rel="noopener" class="mt-1 block truncate text-sm text-emerald-700 hover:underline">{{ $kb->link }}</a>
                        @endif
                    </div>
                    <div class="flex shrink-0 items-center gap-3 text-sm">
                        <button wire:click="toggle({{ $kb->id }})" class="font-medium text-slate-600 hover:text-slate-900">{{ $kb->is_active ? 'Nonaktifkan' : 'Aktifkan' }}</button>
                        <button wire:click="edit({{ $kb->id }})" class="font-medium text-emerald-700 hover:underline">Ubah</button>
                        <button wire:click="confirmDelete({{ $kb->id }})" class="font-medium text-red-600 hover:underline">Hapus</button>
                    </div>
                </li>
            @empty
                <li class="p-8 text-center text-sm text-slate-500">Belum ada data. Klik “Tambah jawaban” untuk memulai.</li>
            @endforelse
        </ul>
    </div>
    {{ $items->links() }}

        @if ($showImport)
        <div class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-slate-900/50 p-4">
            <div class="my-8 w-full max-w-xl rounded-2xl bg-white p-6 shadow-xl">
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <h2 class="text-lg font-semibold">Impor Knowledge Base</h2>
                        <p class="mt-1 text-sm text-slate-500">Unggah file .xlsx, .xls, atau .csv. Baris kosong akan dilewati.</p>
                    </div>
                    <button type="button" wire:click="closeImport" class="rounded-lg px-2 py-1 text-slate-500 hover:bg-slate-100" aria-label="Tutup">×</button>
                </div>

                <div class="mt-5 rounded-xl border border-dashed border-slate-300 p-4">
                    <input type="file" wire:model="importFile" accept=".xlsx,.xls,.csv"
                           class="block w-full text-sm text-slate-600 file:mr-3 file:rounded-lg file:border-0 file:bg-emerald-50 file:px-3 file:py-2 file:text-sm file:font-semibold file:text-emerald-700">
                    @error('importFile') <p class="mt-2 text-sm text-red-600">{{ $message }}</p> @enderror
                    <div wire:loading wire:target="importFile" class="mt-2 text-xs text-slate-500">Memuat file…</div>
                    @if ($importFile)
                        <div class="mt-2 text-xs font-medium text-emerald-700">
                            File siap: {{ $importFile->getClientOriginalName() }}
                        </div>
                    @endif
                </div>

                <div class="mt-4 flex flex-wrap items-center justify-between gap-3">
                    <button type="button" wire:click="downloadImportTemplate"
                            class="text-sm font-semibold text-emerald-700 hover:underline">Unduh template Excel</button>
                    <div class="flex gap-2">
                        <button type="button" wire:click="closeImport" class="rounded-lg px-4 py-2 text-sm font-medium text-slate-600 hover:bg-slate-100">Batal</button>
                        <button type="button" wire:click="importExcel"
                                wire:loading.attr="disabled" wire:target="importExcel,importFile"
                                class="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700 disabled:cursor-not-allowed disabled:opacity-50">Impor data</button>
                    </div>
                </div>

                @if ($importReport)
                    <div class="mt-5 space-y-2 rounded-xl bg-slate-50 p-4 text-sm">
                        <p class="font-medium text-emerald-700">{{ $importReport['imported'] }} baris berhasil diimpor.</p>
                        @if ($importReport['failed'])
                            <p class="font-medium text-amber-700">{{ count($importReport['failed']) }} baris dilewati karena tidak valid:</p>
                            <ul class="max-h-40 space-y-1 overflow-y-auto text-xs text-slate-600">
                                @foreach ($importReport['failed'] as $failure)
                                    <li>Baris {{ $failure['row'] }}: {{ implode(' ', $failure['errors']) }}</li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                @endif
            </div>
        </div>
    @endif

        @if ($showForm)
        <div class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-slate-900/50 p-4">
            <form wire:submit="save" class="my-8 w-full max-w-2xl space-y-4 rounded-2xl bg-white p-6 shadow-xl">
                <h2 class="text-lg font-semibold">{{ $editingId ? 'Ubah' : 'Tambah' }} jawaban</h2>

                <div>
                    <label class="block text-sm font-medium">Judul / topik</label>
                    <input type="text" wire:model="title" class="mt-1 w-full rounded-lg border-slate-300 text-sm" placeholder="Cara Submit Artikel">
                    @error('title') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="block text-sm font-medium">Pertanyaan</label>
                    <textarea wire:model="question" rows="2" class="mt-1 w-full rounded-lg border-slate-300 text-sm" placeholder="Bagaimana cara submit artikel?"></textarea>
                    <p class="mt-1 text-xs text-slate-500">Boleh lebih dari satu, satu pertanyaan per baris.</p>
                    @error('question') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="block text-sm font-medium">Kata kunci / variasi pertanyaan</label>
                    <textarea wire:model="keywords" rows="2" class="mt-1 w-full rounded-lg border-slate-300 text-sm" placeholder="cara kirim naskah, mau submit artikel, upload naskah"></textarea>
                    <p class="mt-1 text-xs text-slate-500">Pisahkan dengan koma atau baris baru. Tambahkan cara lain pelanggan menanyakan hal yang sama.</p>
                    @error('keywords') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="block text-sm font-medium">Jawaban</label>
                    <textarea wire:model="answer" rows="4" class="mt-1 w-full rounded-lg border-slate-300 text-sm"></textarea>
                    @error('answer') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="block text-sm font-medium">Link (opsional)</label>
                    <input type="url" wire:model="link" class="mt-1 w-full rounded-lg border-slate-300 text-sm" placeholder="https://example.com/submit">
                    @error('link') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                </div>
                <label class="flex items-center gap-2 text-sm">
                    <input type="checkbox" wire:model="is_active" class="rounded border-slate-300 text-emerald-600"> Aktif (dipakai chatbot untuk menjawab)
                </label>

                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" wire:click="cancel" class="rounded-lg px-4 py-2 text-sm font-medium text-slate-600 hover:bg-slate-100">Batal</button>
                    <button class="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700">Simpan</button>
                </div>
            </form>
        </div>
    @endif

        @if ($deletingId)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4">
            <div class="w-full max-w-sm rounded-2xl bg-white p-6 shadow-xl">
                <h2 class="font-semibold">Hapus jawaban ini?</h2>
                <p class="mt-1 text-sm text-slate-500">Chatbot tidak akan bisa menjawab topik ini lagi. Untuk berhenti sementara, gunakan “Nonaktifkan”.</p>
                <div class="mt-5 flex justify-end gap-2">
                    <button wire:click="$set('deletingId', null)" class="rounded-lg px-4 py-2 text-sm font-medium text-slate-600 hover:bg-slate-100">Batal</button>
                    <button wire:click="delete" class="rounded-lg bg-red-600 px-4 py-2 text-sm font-semibold text-white hover:bg-red-700">Hapus</button>
                </div>
            </div>
        </div>
    @endif
</div>
