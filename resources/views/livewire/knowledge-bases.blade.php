<div class="space-y-5">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
        <div class="flex flex-col gap-1">
            <h1 class="text-xl font-semibold title">Knowledge Base</h1>
            <p class="text-sm muted">Kelola jawaban yang dipakai chatbot untuk membalas pesan pelanggan.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <button wire:click="openImport" class="btn-ghost">
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3v12M7 10l5 5 5-5M5 21h14"/></svg>
                Impor Excel
            </button>
            <button wire:click="create" class="btn-primary">
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M12 5v14M5 12h14"/></svg>
                Tambah jawaban
            </button>
        </div>
    </div>

    @if (session('status'))
        <div class="flex items-start gap-2.5 rounded-md px-4 py-3 text-sm" style="background: rgba(5,193,104,.12); border: 1px solid rgba(5,193,104,.28); color: var(--ok-text)">
            <svg class="mt-0.5 h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg>
            <span>{{ session('status') }}</span>
        </div>
    @endif

    {{-- Uji chatbot --}}
    <div class="card p-5">
        <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
            <div class="max-w-md">
                <div class="flex items-center gap-2">
                    <span class="flex h-7 w-7 items-center justify-center rounded-md" style="background: rgba(203,60,255,.14); color: var(--accent-text)">
                        <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M9 3h6M10 3v5.5L5.5 17A2.5 2.5 0 0 0 7.7 21h8.6a2.5 2.5 0 0 0 2.2-4L14 8.5V3"/><path d="M7.5 14h9"/></svg>
                    </span>
                    <h2 class="text-base font-semibold title">Uji chatbot</h2>
                </div>
                <p class="mt-2 text-sm muted">Ketik contoh pesan pelanggan untuk melihat jawaban mana yang akan dikirim.</p>
            </div>
            <form wire:submit="test" class="flex w-full max-w-xl gap-2">
                <input type="text" wire:model="testText" placeholder="mis. cara kirim naskah" class="input" style="height:38px">
                <button class="btn-ghost shrink-0" style="height:38px">Uji</button>
            </form>
        </div>

        @if ($testResult)
            <div class="mt-4 rounded-md p-4 text-sm"
                 style="background: {{ $testResult['found'] ? 'rgba(5,193,104,.10)' : 'rgba(253,181,42,.10)' }}; border: 1px solid {{ $testResult['found'] ? 'rgba(5,193,104,.26)' : 'rgba(253,181,42,.26)' }}">
                @if ($testResult['found'])
                    <div class="flex flex-wrap items-center gap-2 font-medium" style="color: {{ $testResult['found'] ? 'var(--ok-text)' : 'var(--warn-text)' }}">
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg>
                        @if (($testResult['method'] ?? null) === 'Pemilihan AI')
                            AI memilih “{{ $testResult['title'] }}” — jawaban asli Knowledge Base akan dikirim
                        @else
                            Cocok dengan “{{ $testResult['title'] }}” @if (! is_null($testResult['score'] ?? null)) (kecocokan {{ $testResult['score'] }}%) @endif
                        @endif
                    </div>
                @else
                    <div class="flex items-center gap-2 font-medium" style="color:var(--warn-text)">
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 9v4M12 17h.01"/><circle cx="12" cy="12" r="9"/></svg>
                        Tidak ada yang cocok — pesan default akan dikirim
                    </div>
                @endif
                <div class="mt-2 whitespace-pre-line soft">{{ $testResult['reply'] }}</div>
            </div>
        @endif
    </div>

    {{-- Daftar jawaban --}}
    <div class="card overflow-hidden">
        <div class="flex flex-col gap-3 p-5 sm:flex-row sm:items-center sm:justify-between">
            <div class="flex items-center gap-2.5">
                <h2 class="text-base font-semibold title">Daftar jawaban</h2>
                <span class="badge badge-neutral">{{ number_format($items->total(), 0, ',', '.') }} entri</span>
            </div>
            <div class="relative w-full sm:max-w-xs">
                <svg class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2" style="color: var(--muted-2)" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
                <input type="search" wire:model.live.debounce.300ms="search" placeholder="Cari jawaban…"
                       class="input" style="padding-left:34px">
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left md:min-w-[860px]">
                <thead>
                    <tr class="table-head">
                        <th class="px-4 py-3 font-medium md:w-[300px] md:px-5">Topik</th>
                        <th class="hidden px-5 py-3 font-medium md:table-cell md:w-[440px]">Pertanyaan &amp; jawaban</th>
                        <th class="px-4 py-3 font-medium md:px-5">Status</th>
                        <th class="px-3 py-3 text-right font-medium md:px-5">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($items as $kb)
                        <tr class="table-row" wire:key="kb-{{ $kb->id }}">
                            <td class="max-w-[200px] px-4 py-3.5 align-top md:max-w-[300px] md:px-5">
                                <div class="line-clamp-2 text-sm font-medium title md:line-clamp-1">{{ $kb->title }}</div>
                                <div class="mt-1 flex items-center gap-1.5 text-[11px] dim">
                                    @if ($kb->journal_code)
                                        <span class="badge badge-neutral shrink-0">{{ $kb->journal_code }}</span>
                                    @endif
                                    @if ($kb->portal || $kb->category)
                                        <span class="truncate">{{ $kb->portal ?: $kb->category }}</span>
                                    @endif
                                    @if ($kb->link)
                                        <a href="{{ $kb->link }}" target="_blank" rel="noopener" class="shrink-0 transition hover:text-[var(--accent)]" aria-label="Buka tautan">
                                            <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M14 3h7v7M21 3l-9 9"/><path d="M19 14v5a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2h5"/></svg>
                                        </a>
                                    @endif
                                </div>
                            </td>
                            <td class="hidden max-w-[440px] px-5 py-3.5 align-top md:table-cell">
                                <div class="line-clamp-1 text-sm soft">{{ $kb->question }}</div>
                                <div class="mt-1 line-clamp-1 text-xs dim">{{ $kb->answer }}</div>
                            </td>
                            <td class="px-4 py-3.5 align-top md:px-5">
                                @if ($kb->is_active)
                                    <span class="badge badge-up">Aktif</span>
                                @else
                                    <span class="badge badge-neutral">Nonaktif</span>
                                @endif
                            </td>
                            <td class="px-3 py-3.5 align-top md:px-5">
                                <div class="flex items-center justify-end gap-1">
                                    <button wire:click="toggle({{ $kb->id }})" class="btn-icon"
                                            data-tip="{{ $kb->is_active ? 'Nonaktifkan' : 'Aktifkan' }}"
                                            aria-label="{{ $kb->is_active ? 'Nonaktifkan' : 'Aktifkan' }}">
                                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3v9"/><path d="M6.5 6.5a8 8 0 1 0 11 0"/></svg>
                                    </button>
                                    <button wire:click="edit({{ $kb->id }})" class="btn-icon" data-tip="Ubah" aria-label="Ubah">
                                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z"/></svg>
                                    </button>
                                    <button wire:click="confirmDelete({{ $kb->id }})" class="btn-icon is-danger" data-tip="Hapus" aria-label="Hapus">
                                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18M8 6V4h8v2M19 6l-1 14H6L5 6M10 11v5M14 11v5"/></svg>
                                    </button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr class="table-row">
                            <td colspan="4" class="px-5 py-12 text-center text-sm muted">
                                {{ $search !== '' ? 'Tidak ada jawaban yang cocok dengan pencarian.' : 'Belum ada data. Klik “Tambah jawaban” untuk memulai.' }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($items->hasPages())
            {{ $items->links() }}
        @endif
    </div>

    {{-- Modal impor --}}
    @if ($showImport)
        <div class="modal-overlay">
            <div class="modal-card max-w-xl p-6">
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <h2 class="text-base font-semibold title">Impor Knowledge Base</h2>
                        <p class="mt-1 text-sm muted">Unggah file .xlsx, .xls, atau .csv. Baris kosong akan dilewati.</p>
                    </div>
                    <button type="button" wire:click="closeImport" class="btn-icon" aria-label="Tutup">
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path d="m6 6 12 12M18 6 6 18"/></svg>
                    </button>
                </div>

                <div class="mt-5 rounded-md border border-dashed p-4" style="border-color: var(--border-strong)">
                    <input type="file" wire:model="importFile" accept=".xlsx,.xls,.csv"
                           class="block w-full text-sm" style="color: var(--muted)">
                    @error('importFile') <p class="mt-2 text-sm" style="color:var(--danger-text)">{{ $message }}</p> @enderror
                    <div wire:loading wire:target="importFile" class="mt-2 text-xs muted">Memuat file…</div>
                    @if ($importFile)
                        <div class="mt-2 text-xs font-medium" style="color:var(--ok-text)">File siap: {{ $importFile->getClientOriginalName() }}</div>
                    @endif
                </div>

                <div class="mt-4 flex flex-wrap items-center justify-between gap-3">
                    <button type="button" wire:click="downloadImportTemplate" class="text-sm font-medium" style="color:var(--accent-text)">Unduh template Excel</button>
                    <div class="flex gap-2">
                        <button type="button" wire:click="closeImport" class="btn-ghost">Batal</button>
                        <button type="button" wire:click="importExcel"
                                wire:loading.attr="disabled" wire:target="importExcel,importFile"
                                class="btn-primary disabled:cursor-not-allowed disabled:opacity-50">Impor data</button>
                    </div>
                </div>

                @if ($importReport)
                    <div class="mt-5 space-y-2 rounded-md p-4 text-sm" style="background: var(--surface-2); border: 1px solid var(--border)">
                        <p class="font-medium" style="color:var(--ok-text)">{{ $importReport['imported'] }} baris berhasil diimpor.</p>
                        @if ($importReport['failed'])
                            <p class="font-medium" style="color:var(--warn-text)">{{ count($importReport['failed']) }} baris dilewati karena tidak valid:</p>
                            <ul class="max-h-40 space-y-1 overflow-y-auto text-xs muted">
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

    {{-- Modal form --}}
    @if ($showForm)
        <div class="modal-overlay">
            <form wire:submit="save" class="modal-card max-w-2xl space-y-4 p-6">
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <h2 class="text-base font-semibold title">{{ $editingId ? 'Ubah' : 'Tambah' }} jawaban</h2>
                        <p class="mt-1 text-sm muted">Perubahan langsung berlaku untuk pesan berikutnya.</p>
                    </div>
                    <button type="button" wire:click="cancel" class="btn-icon" aria-label="Tutup">
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path d="m6 6 12 12M18 6 6 18"/></svg>
                    </button>
                </div>

                <div>
                    <label class="field-label">Judul / topik</label>
                    <input type="text" wire:model="title" class="input" placeholder="Cara Submit Artikel">
                    @error('title') <p class="mt-1 text-xs" style="color:var(--danger-text)">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="field-label">Pertanyaan</label>
                    <textarea wire:model="question" rows="2" class="textarea" placeholder="Bagaimana cara submit artikel?"></textarea>
                    <p class="field-hint">Boleh lebih dari satu, satu pertanyaan per baris.</p>
                    @error('question') <p class="mt-1 text-xs" style="color:var(--danger-text)">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="field-label">Kata kunci / variasi pertanyaan</label>
                    <textarea wire:model="keywords" rows="2" class="textarea" placeholder="cara kirim naskah, mau submit artikel, upload naskah"></textarea>
                    <p class="field-hint">Pisahkan dengan koma atau baris baru. Tambahkan cara lain pelanggan menanyakan hal yang sama.</p>
                    @error('keywords') <p class="mt-1 text-xs" style="color:var(--danger-text)">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="field-label">Jawaban</label>
                    <textarea wire:model="answer" rows="4" class="textarea"></textarea>
                    @error('answer') <p class="mt-1 text-xs" style="color:var(--danger-text)">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="field-label">Link (opsional)</label>
                    <input type="url" wire:model="link" class="input" placeholder="https://example.com/submit">
                    @error('link') <p class="mt-1 text-xs" style="color:var(--danger-text)">{{ $message }}</p> @enderror
                </div>

                <label class="flex items-center justify-between gap-4 rounded-md px-3.5 py-3" style="background: var(--surface-2); border: 1px solid var(--border)">
                    <span>
                        <span class="block text-sm font-medium title">Aktif</span>
                        <span class="block text-xs muted">Dipakai chatbot untuk menjawab</span>
                    </span>
                    <span class="switch">
                        <input type="checkbox" wire:model="is_active" @checked($is_active)>
                        <span class="switch-track"></span>
                    </span>
                </label>

                <div class="flex justify-end gap-2 pt-1">
                    <button type="button" wire:click="cancel" class="btn-ghost">Batal</button>
                    <button class="btn-primary">Simpan</button>
                </div>
            </form>
        </div>
    @endif

    {{-- Modal hapus --}}
    @if ($deletingId)
        <div class="modal-overlay" style="align-items:center">
            <div class="modal-card max-w-sm p-6">
                <div class="flex h-10 w-10 items-center justify-center rounded-full" style="background: rgba(255,90,101,.14); color:var(--danger-text)">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18M8 6V4h8v2M19 6l-1 14H6L5 6M10 11v5M14 11v5"/></svg>
                </div>
                <h2 class="mt-3 text-base font-semibold title">Hapus jawaban ini?</h2>
                <p class="mt-1 text-sm muted">Chatbot tidak akan bisa menjawab topik ini lagi. Untuk berhenti sementara, gunakan “Nonaktifkan”.</p>
                <div class="mt-5 flex justify-end gap-2">
                    <button wire:click="$set('deletingId', null)" class="btn-ghost">Batal</button>
                    <button wire:click="delete" class="btn-danger">Hapus</button>
                </div>
            </div>
        </div>
    @endif
</div>
