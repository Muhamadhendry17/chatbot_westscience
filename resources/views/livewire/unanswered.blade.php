<div class="space-y-5">
    <div class="flex flex-col gap-1">
        <h1 class="text-xl font-semibold title">Tidak Terjawab</h1>
        <p class="text-sm muted">Pertanyaan pelanggan yang belum ada jawabannya di Knowledge Base.</p>
    </div>

    <div class="card flex flex-col gap-3 p-5 sm:flex-row sm:items-center sm:justify-between">
        <p class="text-sm muted">Tambahkan jawabannya agar chatbot bisa menjawab lain kali.</p>
        <label class="flex items-center gap-3">
            <span class="text-sm soft">Tampilkan yang sudah ditangani</span>
            <span class="switch">
                <input type="checkbox" wire:model.live="showResolved" @checked($showResolved)>
                <span class="switch-track"></span>
            </span>
        </label>
    </div>

    <div class="card overflow-hidden">
        <ul>
            @forelse ($items as $item)
                <li class="flex flex-col gap-3 p-5 sm:flex-row sm:items-start sm:justify-between"
                    style="{{ $loop->first ? '' : 'border-top: 1px solid var(--border)' }}"
                    wire:key="un-{{ $item->first_id }}">
                    <div class="min-w-0">
                        <p class="whitespace-pre-line break-words text-sm soft">{{ $item->body }}</p>
                        <p class="mt-1.5 text-xs dim">{{ $item->total }}× ditanyakan · terakhir {{ \Illuminate\Support\Carbon::parse($item->last_at)->diffForHumans() }}</p>
                    </div>
                    <div class="flex shrink-0 flex-wrap items-center gap-3 text-sm">
                        <button wire:click="suggestAnswer({{ $item->first_id }})" wire:loading.attr="disabled"
                                class="font-medium transition hover:underline" style="color: var(--accent-text)">Saran AI</button>
                        <button wire:click="addToKnowledgeBase({{ $item->first_id }})"
                                class="font-medium transition hover:underline" style="color: var(--ok-text)">Buat jawaban</button>
                        <button wire:click="resolve({{ $item->first_id }})"
                                class="font-medium muted transition hover:text-[var(--text)]">Tandai selesai</button>
                    </div>
                    @if (isset($suggestions[$item->first_id]))
                        <div class="basis-full rounded-md p-3" style="background: rgba(203,60,255,.10); border: 1px solid rgba(203,60,255,.26)">
                            <p class="mb-1 flex items-center gap-1.5 text-[11px] font-semibold" style="color: var(--accent-text)">
                                <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3v3M12 18v3M3 12h3M18 12h3M5.6 5.6l2.1 2.1M16.3 16.3l2.1 2.1M5.6 18.4l2.1-2.1M16.3 7.7l2.1-2.1"/><circle cx="12" cy="12" r="3.5"/></svg>
                                Saran AI — belum dikirim
                            </p>
                            <p class="whitespace-pre-line text-sm soft">{{ $suggestions[$item->first_id] }}</p>
                        </div>
                    @elseif (isset($suggestionErrors[$item->first_id]))
                        <p class="basis-full text-sm" style="color: var(--warn-text)">{{ $suggestionErrors[$item->first_id] }}</p>
                    @endif
                </li>
            @empty
                <li class="p-10 text-center text-sm muted">Tidak ada pertanyaan yang menunggu. 🎉</li>
            @endforelse
        </ul>
    </div>
</div>
