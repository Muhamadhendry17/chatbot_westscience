<div class="space-y-4">
    <div class="flex flex-col gap-1">
        <h1 class="text-xl font-semibold title">Percakapan</h1>
        <p class="text-sm muted">Pantau pesan masuk dan balas pelanggan secara manual.</p>
    </div>

    <div class="grid h-[calc(100dvh-11rem)] min-h-[520px] gap-4 lg:grid-cols-[21rem_1fr]">
        {{-- Daftar percakapan --}}
        <div class="{{ $selected ? 'hidden lg:flex' : 'flex' }} min-h-0 flex-col overflow-hidden card">
            <div class="border-b p-3" style="border-color: var(--border)">
                <div class="relative">
                    <svg class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2" style="color: var(--muted-2)" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
                    <input type="search" wire:model.live.debounce.300ms="search" placeholder="Cari nama atau nomor…"
                           class="input" style="padding-left:34px; height:38px">
                </div>
            </div>

            <div class="flex items-center justify-between px-4 py-2.5" style="border-bottom: 1px solid var(--border)">
                <span class="label-font text-[11px] font-medium uppercase tracking-wide dim">Semua percakapan</span>
                <span class="badge badge-neutral">{{ $conversations->count() }}</span>
            </div>

            <ul class="flex-1 divide-y overflow-y-auto" style="border-color: var(--border)" @if (! $selected) wire:poll.15s @endif>
                @forelse ($conversations as $c)
                    <li wire:key="c-{{ $c->id }}">
                        <button wire:click="select({{ $c->id }})" class="conv-item {{ $selected?->id === $c->id ? 'active' : '' }}">
                            <div class="flex items-start gap-3">
                                <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full text-[11px] font-semibold text-white"
                                      style="background-image: linear-gradient(150deg, #cb3cff 10%, #7f25fb 90%)">
                                    {{ strtoupper(mb_substr($c->displayName(), 0, 1)) }}
                                </span>
                                <span class="min-w-0 flex-1">
                                    <span class="flex items-center justify-between gap-2">
                                        <span class="truncate text-sm font-medium title">{{ $c->displayName() }}</span>
                                        <span class="shrink-0 text-[10px] dim">{{ $c->last_message_at?->diffForHumans(short: true) }}</span>
                                    </span>
                                    <span class="mt-0.5 flex items-center gap-2">
                                        <span class="truncate text-xs muted">{{ $c->latestMessage?->direction === 'out' ? '↩ ' : '' }}{{ $c->latestMessage?->body }}</span>
                                        @if ($c->isBotPaused())
                                            <span class="badge badge-warn shrink-0">Admin</span>
                                        @endif
                                    </span>
                                </span>
                            </div>
                        </button>
                    </li>
                @empty
                    <li class="px-6 py-12 text-center text-sm muted">Belum ada percakapan.</li>
                @endforelse
            </ul>
        </div>

        {{-- Ruang chat --}}
        <div class="{{ $selected ? 'flex' : 'hidden lg:flex' }} min-h-0 flex-col overflow-hidden card">
            @if ($selected)
                <div class="flex items-center justify-between gap-3 px-4 py-3" style="border-bottom: 1px solid var(--border)">
                    <div class="flex min-w-0 items-center gap-3">
                        <button wire:click="back" class="btn-icon lg:hidden" aria-label="Kembali">
                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 12H5M11 18l-6-6 6-6"/></svg>
                        </button>
                        <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full text-[11px] font-semibold text-white"
                              style="background-image: linear-gradient(150deg, #cb3cff 10%, #7f25fb 90%)">
                            {{ strtoupper(mb_substr($selected->displayName(), 0, 1)) }}
                        </span>
                        <div class="min-w-0">
                            <div class="truncate text-sm font-semibold title">{{ $selected->displayName() }}</div>
                            <div class="mt-0.5 flex items-center gap-2">
                                @if ($selected->name || $selected->displayPhone() !== $selected->displayName())
                                    <span class="truncate text-xs muted">{{ $selected->displayPhone() }}</span>
                                @endif
                                <span class="flex items-center gap-1 text-[10px] dim">
                                    <span class="stat-dot" style="background: {{ $selected->isBotPaused() ? '#fdb52a' : '#14ca74' }}"></span>
                                    {{ $selected->isBotPaused() ? 'Bot dijeda' : 'Bot aktif' }}
                                </span>
                            </div>
                        </div>
                    </div>
                    <button wire:click="togglePause"
                            class="shrink-0 {{ $selected->isBotPaused() ? 'btn-primary' : 'btn-ghost' }}"
                            style="{{ $selected->isBotPaused() ? '' : 'color:var(--warn-text); border-color: rgba(253,181,42,.4)' }}">
                        @if ($selected->isBotPaused())
                            <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg>
                            Aktifkan bot lagi
                        @else
                            <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 6 6 18M6 6l12 12"/></svg>
                            Ambil alih
                        @endif
                    </button>
                </div>

                @if ($selected->isBotPaused())
                    <div class="flex items-center gap-2 px-4 py-2 text-xs" style="background: rgba(253,181,42,.10); color:var(--warn-text); border-bottom: 1px solid rgba(253,181,42,.2)">
                        <svg class="h-3.5 w-3.5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path d="M12 9v4M12 17h.01"/><circle cx="12" cy="12" r="9"/></svg>
                        Auto-reply dijeda{{ $selected->bot_paused_until->year < now()->year + 5 ? ' sampai '.$selected->bot_paused_until->translatedFormat('d M H:i') : ' sampai Anda mengaktifkannya lagi' }}.
                    </div>
                @endif

                <div class="chat-scroll flex-1 space-y-3 overflow-y-auto p-4"
                     wire:key="chat-scroll-{{ $selected->id }}"
                     wire:poll.5s
                     x-data="{
                         observer: null,
                         stick: true,
                         init() {
                             this.scrollDown();
                             this.$el.addEventListener('scroll', () => {
                                 this.stick = this.$el.scrollHeight - this.$el.scrollTop - this.$el.clientHeight < 80;
                             }, { passive: true });
                             this.observer = new MutationObserver(() => { if (this.stick) this.scrollDown(); });
                             this.observer.observe(this.$el, { childList: true, subtree: true });
                         },
                         destroy() { this.observer?.disconnect(); },
                         scrollDown() { this.$el.scrollTop = this.$el.scrollHeight; }
                     }">
                    @foreach ($messages as $m)
                        <div class="flex {{ $m->isIncoming() ? 'justify-start' : 'justify-end' }}" wire:key="m-{{ $m->id }}">
                            <div class="bubble {{ $m->isIncoming() ? 'bubble-in' : ($m->sender === 'bot' ? 'bubble-bot' : 'bubble-admin') }}">
                                <div class="whitespace-pre-line break-words">{{ $m->body }}</div>
                                <div class="mt-1 flex flex-wrap items-center gap-x-2 gap-y-0.5 text-[10px] dim">
                                    <span>{{ $m->created_at->format('d/m H:i') }}</span>
                                    @if ($m->sender === 'bot')
                                        <span class="flex items-center gap-1" style="color:var(--accent-text)">
                                            <svg class="h-2.5 w-2.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="7" width="18" height="12" rx="3"/><path d="M12 3v4M8 12h.01M16 12h.01"/></svg>
                                            Otomatis{{ $m->knowledgeBase ? ': '.$m->knowledgeBase->title : ' (default)' }}
                                        </span>
                                    @endif
                                    @if ($m->sender === 'admin') <span style="color:var(--info-text)">Admin</span> @endif
                                    @if ($m->isIncoming() && $m->is_answered === false) <span style="color:var(--warn-text)">Tidak terjawab</span> @endif
                                    @if ($m->status === 'failed')
                                        <span style="color:var(--danger-text)" title="{{ $m->error }}">Gagal terkirim</span>
                                        @if ($m->sender === 'bot')
                                            <button type="button" wire:click="retryFailedMessage({{ $m->id }})" wire:loading.attr="disabled"
                                                    wire:target="retryFailedMessage({{ $m->id }})" class="font-medium"
                                                    style="color:var(--accent-text)">
                                                Coba kirim lagi
                                            </button>
                                        @endif
                                    @endif
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>

                <form wire:submit="send" class="p-3" style="border-top: 1px solid var(--border)">
                    @error('reply') <p class="mb-2 text-xs" style="color:var(--danger-text)">{{ $message }}</p> @enderror
                    @if (session()->has('retry-status'))
                        <p class="mb-2 text-xs" style="color:var(--ok-text)">{{ session('retry-status') }}</p>
                    @endif
                    @if ($suggestion)
                        <div class="mb-3 rounded-md p-3" style="background: rgba(203,60,255,.10); border: 1px solid rgba(203,60,255,.26)">
                            <div class="mb-2 flex items-center justify-between gap-2">
                                <span class="flex items-center gap-1.5 text-[11px] font-semibold" style="color:var(--accent-text)">
                                    <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3v3M12 18v3M3 12h3M18 12h3M5.6 5.6l2.1 2.1M16.3 16.3l2.1 2.1M5.6 18.4l2.1-2.1M16.3 7.7l2.1-2.1"/><circle cx="12" cy="12" r="3.5"/></svg>
                                    Saran AI — belum dikirim
                                </span>
                                <div class="flex gap-3">
                                    <button type="button" wire:click="useSuggestion" class="text-[11px] font-semibold" style="color:var(--accent-text)">Gunakan &amp; edit</button>
                                    <button type="button" wire:click="sendSuggestion" wire:loading.attr="disabled" wire:target="sendSuggestion"
                                            class="text-[11px] font-semibold" style="color:var(--ok-text)">Kirim langsung</button>
                                </div>
                            </div>
                            <p class="whitespace-pre-line text-sm soft">{{ $suggestion }}</p>
                        </div>
                    @endif
                    <div class="flex gap-2">
                        <textarea wire:model.live.debounce.600ms="reply" rows="2" placeholder="Tulis balasan sebagai admin…"
                                  @keydown.enter="if (!$event.shiftKey) { $event.preventDefault(); $wire.send() }"
                                  class="textarea" style="resize:none"></textarea>
                        <div class="flex shrink-0 flex-col gap-2">
                            <button type="button" wire:click="suggestReply" wire:loading.attr="disabled" wire:target="suggestReply"
                                    class="btn-ghost" style="color:var(--accent-text); border-color: rgba(203,60,255,.35)">
                                <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3v3M12 18v3M3 12h3M18 12h3M5.6 5.6l2.1 2.1M16.3 16.3l2.1 2.1M5.6 18.4l2.1-2.1M16.3 7.7l2.1-2.1"/><circle cx="12" cy="12" r="3.5"/></svg>
                                Saran AI
                            </button>
                            <button class="btn-primary" wire:loading.attr="disabled" wire:target="send">
                                Kirim
                                <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m22 2-7 20-4-9-9-4Z"/></svg>
                            </button>
                        </div>
                    </div>
                    <p class="mt-1.5 text-[10px] dim">Membalas manual akan menjeda auto-reply untuk percakapan ini sesuai pengaturan.</p>
                </form>
            @else
                <div class="flex flex-1 flex-col items-center justify-center gap-3 p-8 text-center">
                    <span class="flex h-12 w-12 items-center justify-center rounded-full" style="background: var(--surface-2); color: var(--muted-2)">
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M20 12a8 8 0 0 1-8 8H8l-4 2 1.2-4.2A8 8 0 1 1 20 12Z"/></svg>
                    </span>
                    <div>
                        <p class="text-sm font-medium title">Pilih percakapan</p>
                        <p class="mt-1 text-xs muted">Pilih salah satu percakapan di sebelah kiri untuk mulai membalas.</p>
                    </div>
                </div>
            @endif
        </div>
    </div>
</div>
