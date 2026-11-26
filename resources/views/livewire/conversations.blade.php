<div class="grid h-[calc(100vh-8rem)] gap-4 lg:grid-cols-[22rem_1fr]" wire:poll.10s>
        <div class="{{ $selected ? 'hidden lg:flex' : 'flex' }} min-h-0 flex-col overflow-hidden rounded-2xl border border-slate-200/80 bg-white shadow-sm">
        <div class="border-b border-slate-200 p-3">
            <input type="search" wire:model.live.debounce.300ms="search" placeholder="Cari nama atau nomor…" class="w-full rounded-lg border-slate-300 text-sm">
        </div>
        <ul class="flex-1 divide-y divide-slate-100 overflow-y-auto">
            @forelse ($conversations as $c)
                <li wire:key="c-{{ $c->id }}">
                    <button wire:click="select({{ $c->id }})" class="block w-full px-4 py-3 text-left hover:bg-slate-50 {{ $selected?->id === $c->id ? 'bg-emerald-50' : '' }}">
                        <div class="flex items-center justify-between gap-2">
                            <span class="truncate font-medium">{{ $c->displayName() }}</span>
                            <span class="shrink-0 text-xs text-slate-400">{{ $c->last_message_at?->diffForHumans(short: true) }}</span>
                        </div>
                        <div class="mt-0.5 flex items-center gap-2">
                            <span class="truncate text-sm text-slate-500">{{ $c->latestMessage?->direction === 'out' ? '↩ ' : '' }}{{ $c->latestMessage?->body }}</span>
                            @if ($c->isBotPaused())
                                <span class="shrink-0 rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-medium text-amber-700">Admin</span>
                            @endif
                        </div>
                    </button>
                </li>
            @empty
                <li class="p-8 text-center text-sm text-slate-500">Belum ada percakapan.</li>
            @endforelse
        </ul>
    </div>

        <div class="{{ $selected ? 'flex' : 'hidden lg:flex' }} min-h-0 flex-col overflow-hidden rounded-2xl border border-slate-200/80 bg-white shadow-sm">
        @if ($selected)
            <div class="flex items-center justify-between gap-3 border-b border-slate-200 px-4 py-3">
                <div class="flex min-w-0 items-center gap-2">
                    <button wire:click="back" class="rounded p-1 hover:bg-slate-100 lg:hidden" aria-label="Kembali">←</button>
                    <div class="min-w-0">
                        <div class="truncate font-semibold">{{ $selected->displayName() }}</div>
                        <div class="text-xs text-slate-500">{{ $selected->phone }}</div>
                    </div>
                </div>
                <button wire:click="togglePause"
                        class="shrink-0 rounded-lg px-3 py-1.5 text-sm font-medium {{ $selected->isBotPaused() ? 'bg-emerald-600 text-white hover:bg-emerald-700' : 'bg-amber-100 text-amber-800 hover:bg-amber-200' }}">
                    {{ $selected->isBotPaused() ? 'Aktifkan bot lagi' : 'Ambil alih (jeda bot)' }}
                </button>
            </div>

            @if ($selected->isBotPaused())
                <div class="bg-amber-50 px-4 py-2 text-xs text-amber-800">
                    Auto-reply dijeda{{ $selected->bot_paused_until->year < now()->year + 5 ? ' sampai '.$selected->bot_paused_until->translatedFormat('d M H:i') : ' sampai Anda mengaktifkannya lagi' }}.
                </div>
            @endif

            <div class="flex-1 space-y-3 overflow-y-auto bg-slate-50 p-4" x-data x-init="$el.scrollTop = $el.scrollHeight">
                @foreach ($messages as $m)
                    <div class="flex {{ $m->isIncoming() ? 'justify-start' : 'justify-end' }}" wire:key="m-{{ $m->id }}">
                        <div class="max-w-[80%] rounded-2xl px-3.5 py-2 text-sm shadow-sm
                            {{ $m->isIncoming() ? 'bg-white ring-1 ring-slate-200' : ($m->sender === 'bot' ? 'bg-emerald-100' : 'bg-sky-100') }}">
                            <div class="whitespace-pre-line break-words">{{ $m->body }}</div>
                            <div class="mt-1 flex flex-wrap items-center gap-x-2 text-[11px] text-slate-500">
                                <span>{{ $m->created_at->format('d/m H:i') }}</span>
                                @if ($m->sender === 'bot') <span>🤖 Otomatis{{ $m->knowledgeBase ? ': '.$m->knowledgeBase->title : ' (default)' }}</span> @endif
                                @if ($m->sender === 'admin') <span>Admin</span> @endif
                                @if ($m->isIncoming() && $m->is_answered === false) <span class="text-amber-600">Tidak terjawab</span> @endif
                                @if ($m->status === 'failed') <span class="text-red-600" title="{{ $m->error }}">Gagal terkirim</span> @endif
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>

            <form wire:submit="send" class="border-t border-slate-200 p-3">
                @error('reply') <p class="mb-2 text-sm text-red-600">{{ $message }}</p> @enderror
                @if ($suggestion)
                    <div class="mb-3 rounded-xl border border-violet-200 bg-violet-50 p-3">
                        <div class="mb-2 flex items-center justify-between gap-2">
                            <span class="text-xs font-semibold text-violet-800">Saran AI — belum dikirim</span>
                            <div class="flex gap-3">
                                <button type="button" wire:click="useSuggestion" class="text-xs font-semibold text-violet-700 hover:underline">Gunakan & edit</button>
                                <button type="button" wire:click="sendSuggestion" wire:loading.attr="disabled" wire:target="sendSuggestion"
                                        class="text-xs font-semibold text-emerald-700 hover:underline">Kirim langsung</button>
                            </div>
                        </div>
                        <p class="whitespace-pre-line text-sm text-slate-700">{{ $suggestion }}</p>
                    </div>
                @endif
                <div class="flex gap-2">
                    <textarea wire:model="reply" rows="2" placeholder="Tulis balasan sebagai admin…"
                              @keydown.enter="if (!$event.shiftKey) { $event.preventDefault(); $wire.send() }"
                              class="flex-1 resize-none rounded-lg border-slate-300 text-sm"></textarea>
                    <div class="flex flex-col gap-2">
                        <button type="button" wire:click="suggestReply" wire:loading.attr="disabled" wire:target="suggestReply"
                                class="rounded-lg border border-violet-200 bg-violet-50 px-3 py-2 text-sm font-semibold text-violet-700 hover:bg-violet-100">Saran AI</button>
                        <button class="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700" wire:loading.attr="disabled" wire:target="send">Kirim</button>
                    </div>
                </div>
                <p class="mt-1 text-xs text-slate-400">Membalas manual akan menjeda auto-reply untuk percakapan ini sesuai pengaturan.</p>
            </form>
        @else
            <div class="flex flex-1 items-center justify-center text-sm text-slate-500">Pilih percakapan di sebelah kiri.</div>
        @endif
    </div>
</div>
