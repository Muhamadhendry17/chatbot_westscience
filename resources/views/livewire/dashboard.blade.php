@php
    $months = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    $fmtDate = function ($date) use ($months) {
        if (! $date) {
            return '—';
        }
        $date = $date instanceof \Illuminate\Support\Carbon ? $date : \Illuminate\Support\Carbon::parse($date);

        return $date->format('d') . ' ' . $months[(int) $date->format('n') - 1] . ' ' . $date->format('Y H:i');
    };
    $fmt = fn ($value) => number_format((float) $value, 0, ',', '.');
    $periodYear = (int) substr($period, 0, 4);
    $chartTop = max(1, $series['max']);
    $step = max(1, (int) ceil($chartTop / 4));
    $chartTop = $step * 4;
    $barHeight = fn ($value) => $value > 0 ? max(3, (int) round($value / $chartTop * 100)) : 0;

    $segments = [
        ['label' => 'Terjawab', 'value' => $answered, 'color' => '#cb3cff'],
        ['label' => 'Tidak terjawab', 'value' => $unanswered, 'color' => '#0e43fb'],
        ['label' => 'Pesan dikirim', 'value' => $outgoing, 'color' => '#00c2ff'],
    ];
    $segmentTotal = max(1, array_sum(array_column($segments, 'value')));
    $ringCircumference = 2 * M_PI * 80;
    $ringOffset = 0;
@endphp

<div class="space-y-5" wire:poll.30s>
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <h1 class="text-xl font-semibold title">Analytics</h1>
        <div class="flex flex-wrap items-center gap-2">
            <span class="pill">
                <span class="h-2 w-2 rounded-full" style="background: {{ $connection['connected'] ? '#14ca74' : '#ff5a65' }}"></span>
                {{ $gateway }} {{ $connection['connected'] ? 'terhubung' : 'terputus' }}
            </span>
            <span class="pill">
                <span class="h-2 w-2 rounded-full" style="background: {{ $botEnabled ? '#14ca74' : '#7e89ac' }}"></span>
                Bot {{ $botEnabled ? 'aktif' : 'nonaktif' }}
            </span>
            <span class="pill">
                <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round">
                    <rect x="3.5" y="5" width="17" height="15" rx="2.5"/><path d="M3.5 10h17M8 3.5v3M16 3.5v3"/>
                </svg>
                {{ $months[(int) now()->format('n') - 1] }} {{ now()->format('Y') }}
            </span>
        </div>
    </div>

    {{-- KPI --}}
    <div class="grid gap-5 sm:grid-cols-2 xl:grid-cols-4">
        @foreach ([
            ['Percakapan', $conversations, $activeConversations . ' aktif', 'neutral', 'M20 12a8 8 0 0 1-8 8H8l-4 2 1.2-4.2A8 8 0 1 1 20 12Z'],
            ['Pesan masuk', $total, round($total / max(1, $totalMessages) * 100) . '% dari total', 'neutral', 'M4 6h16v12H4zM4 7l8 6 8-6'],
            ['Terjawab', $answered, $answerRate . '%', 'up', 'M20 6 9 17l-5-5'],
            ['Tidak terjawab', $unanswered, (100 - $answerRate) . '%', 'down', 'M12 9v4M12 17h.01M10.3 3.9 2.4 17a2 2 0 0 0 1.7 3h15.8a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z'],
        ] as [$label, $value, $badge, $tone, $icon])
            <div class="card p-5">
                <div class="flex items-center justify-between gap-2">
                    <div class="flex items-center gap-2.5 muted">
                        <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">
                            <path d="{{ $icon }}"/>
                        </svg>
                        <span class="label-font text-xs font-medium">{{ $label }}</span>
                    </div>
                    <span class="dim text-lg leading-none">···</span>
                </div>
                <div class="mt-3 flex items-center gap-1.5">
                    <span class="text-2xl font-semibold leading-8 title">{{ $fmt($value) }}</span>
                    <span class="badge badge-{{ $tone }}">{{ $badge }}</span>
                </div>
            </div>
        @endforeach
    </div>

    {{-- Donut + tren pesan --}}
    <div class="grid gap-5 xl:grid-cols-12">
        <div class="card flex flex-col p-5 xl:col-span-4">
            <div class="flex items-center justify-between gap-2">
                <h2 class="text-base font-semibold title">Knowledge Base</h2>
                <a href="{{ route('knowledge-bases') }}" class="flex items-center gap-1.5 text-xs font-medium muted transition hover:text-[var(--accent)]">
                    Kelola
                    <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 4v12M7 11l5 5 5-5M5 20h14"/></svg>
                </a>
            </div>

            <div class="relative mx-auto mt-4 aspect-square w-full max-w-[240px]">
                <svg viewBox="0 0 220 220" class="h-full w-full">
                    @foreach (array_slice($portals, 0, 3) as $portal)
                        @php
                            $radius = $portal['radius'];
                            $circumference = 2 * M_PI * $radius;
                            $dash = $portal['ring'] * $circumference;
                        @endphp
                        <circle cx="110" cy="110" r="{{ $radius }}" fill="none"
                                stroke="{{ $portal['color'] }}" stroke-width="11" stroke-linecap="round"
                                stroke-dasharray="{{ $dash }} {{ $circumference }}"
                                transform="rotate(-90 110 110)"/>
                    @endforeach
                </svg>
                <div class="absolute inset-0 flex flex-col items-center justify-center">
                    <span class="text-[28px] font-semibold leading-none title">{{ $fmt($kbTotal) }}</span>
                    <span class="mt-1 text-xs muted">entri aktif</span>
                </div>
            </div>

            <div class="mt-5 space-y-3">
                @forelse ($portals as $portal)
                    <div class="flex items-center justify-between gap-2 text-sm">
                        <span class="flex min-w-0 items-center gap-2">
                            <span class="stat-dot shrink-0" style="background: {{ $portal['color'] }}"></span>
                            <span class="min-w-0 truncate soft">{{ $portal['label'] }}</span>
                        </span>
                        <span class="shrink-0 font-medium title">{{ $portal['percent'] }}%</span>
                    </div>
                @empty
                    <p class="text-sm muted">Belum ada data lembaga.</p>
                @endforelse
            </div>
        </div>

        <div class="card overflow-hidden p-5 xl:col-span-8">
            <div class="flex flex-col gap-3 lg:flex-row lg:items-start lg:justify-between">
                <div>
                    <h2 class="text-base font-semibold title">Volume pesan</h2>
                    <div class="mt-1 flex items-center gap-2">
                        <span class="text-2xl font-semibold leading-8 title">{{ $fmt($series['total']) }}</span>
                        <span class="badge badge-neutral">{{ $series['daily'] ? '14 hari terakhir' : '12 bulan terakhir' }}</span>
                    </div>
                </div>
                <div class="flex flex-wrap items-center gap-3 text-xs muted">
                    <span class="flex items-center gap-1.5"><span class="stat-dot" style="background:#cb3cff"></span>Masuk</span>
                    <span class="flex items-center gap-1.5"><span class="stat-dot" style="background:#00c2ff"></span>Dikirim</span>
                    <span class="flex items-center gap-1.5"><span class="stat-dot" style="background:#ff5a65"></span>Gagal</span>
                </div>
            </div>

            <div class="mt-6 flex gap-3">
                <div class="flex flex-col justify-between pb-6 text-right text-[10px] dim" style="width: 34px; height: 250px">
                    @for ($tick = 4; $tick >= 0; $tick--)
                        <span>{{ $fmt($step * $tick) }}</span>
                    @endfor
                </div>

                <div class="min-w-0 flex-1">
                    <div class="relative" style="height: 220px">
                        <div class="pointer-events-none absolute inset-0 flex flex-col justify-between">
                            @for ($line = 0; $line < 5; $line++)
                                <div style="border-top: 1px solid var(--border)"></div>
                            @endfor
                        </div>
                        <div class="relative flex h-full items-end gap-1 sm:gap-1.5">
                            @foreach ($series['buckets'] as $bucket)
                                <div class="flex h-full min-w-0 flex-1 items-end justify-center gap-[2px] sm:gap-[3px]">
                                    <div class="w-full max-w-[3px] rounded-full transition-all sm:max-w-[5px]" style="height: {{ $barHeight($bucket['masuk']) }}%; background:#cb3cff"
                                         title="Masuk {{ $fmt($bucket['masuk']) }} · {{ $bucket['label'] }}"></div>
                                    <div class="w-full max-w-[3px] rounded-full transition-all sm:max-w-[5px]" style="height: {{ $barHeight($bucket['keluar']) }}%; background:#00c2ff"
                                         title="Dikirim {{ $fmt($bucket['keluar']) }} · {{ $bucket['label'] }}"></div>
                                    <div class="w-full max-w-[3px] rounded-full transition-all sm:max-w-[5px]" style="height: {{ $barHeight($bucket['gagal']) }}%; background:#ff5a65"
                                         title="Gagal {{ $fmt($bucket['gagal']) }} · {{ $bucket['label'] }}"></div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                    <div class="mt-2 flex gap-1 sm:gap-1.5">
                        @foreach ($series['buckets'] as $bucket)
                            <span class="flex-1 text-center text-[10px] dim">
                                {{ $series['daily'] && $loop->index % 2 === 1 ? '' : $bucket['short'] }}
                            </span>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Portal + kontak + tingkat jawaban --}}
    <div class="grid gap-5 xl:grid-cols-12">
        <div class="card p-5 xl:col-span-4">
            <div class="flex items-center justify-between">
                <h2 class="text-base font-semibold title">Portal pengetahuan</h2>
                <a href="{{ route('knowledge-bases') }}" class="text-xs font-medium muted hover:text-[var(--accent)]">Lihat</a>
            </div>
            <div class="mt-4 flex items-center justify-between text-[10px] uppercase tracking-wide dim">
                <span>Portal</span><span>Entri</span>
            </div>
            <div class="mt-2 space-y-3">
                @forelse (array_slice($portals, 0, 4) as $portal)
                    <div class="flex items-center gap-3">
                        <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-md text-xs font-semibold"
                              style="background: var(--surface-2); color: {{ $portal['color'] }}; border: 1px solid var(--border)">
                            {{ strtoupper(mb_substr($portal['label'], 0, 1)) }}
                        </span>
                        <div class="min-w-0 flex-1">
                            <div class="truncate text-sm font-medium title">{{ $portal['label'] }}</div>
                            <div class="text-[11px] muted">{{ $portal['percent'] }}% dari knowledge base</div>
                        </div>
                        <span class="shrink-0 text-sm font-medium title">{{ $fmt($portal['value']) }}</span>
                    </div>
                @empty
                    <p class="text-sm muted">Belum ada portal.</p>
                @endforelse
            </div>
        </div>

        <div class="card p-5 xl:col-span-4">
            <h2 class="text-base font-semibold title">Kontak teraktif</h2>
            <div class="mt-4 space-y-4">
                @forelse ($topContacts as $contact)
                    <div class="flex items-center gap-3">
                        <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-[11px] font-semibold text-white"
                              style="background-image: linear-gradient(150deg, #cb3cff 10%, #7f25fb 90%)">
                            {{ strtoupper(mb_substr($contact['name'], 0, 1)) }}
                        </span>
                        <div class="min-w-0 flex-1">
                            <div class="truncate text-sm font-medium title">{{ $contact['name'] }}</div>
                            <div class="truncate text-[11px] muted">{{ $contact['phone'] }}</div>
                        </div>
                        <span class="shrink-0 text-sm font-medium title">{{ $contact['percent'] }}%</span>
                    </div>
                @empty
                    <p class="text-sm muted">Belum ada percakapan.</p>
                @endforelse
            </div>
        </div>

        <div class="card p-5 xl:col-span-4">
            <h2 class="text-base font-semibold title">Tingkat jawaban</h2>
            <div class="relative mx-auto mt-2 aspect-square w-full max-w-[180px]">
                <svg viewBox="0 0 220 220" class="h-full w-full">
                    <circle cx="110" cy="110" r="80" fill="none" stroke="var(--border)" stroke-width="14"/>
                    @foreach ($segments as $segment)
                        @php
                            $portion = $segment['value'] / $segmentTotal;
                            $length = max(0, $portion * $ringCircumference - 5);
                        @endphp
                        @if ($portion > 0)
                            <circle cx="110" cy="110" r="80" fill="none"
                                    stroke="{{ $segment['color'] }}" stroke-width="14" stroke-linecap="round"
                                    stroke-dasharray="{{ $length }} {{ $ringCircumference }}"
                                    stroke-dashoffset="{{ -$ringOffset }}"
                                    transform="rotate(-90 110 110)"/>
                        @endif
                        @php $ringOffset += $portion * $ringCircumference; @endphp
                    @endforeach
                </svg>
                <div class="absolute inset-0 flex flex-col items-center justify-center">
                    <span class="text-[31px] font-semibold leading-none title">{{ $answerRate }}%</span>
                    <span class="mt-1 text-xs muted">terjawab</span>
                </div>
            </div>
            <div class="mt-4 space-y-2.5">
                @foreach ($segments as $segment)
                    <div class="flex items-center justify-between gap-2 text-sm">
                        <span class="flex items-center gap-2">
                            <span class="stat-dot" style="background: {{ $segment['color'] }}"></span>
                            <span class="soft">{{ $segment['label'] }}</span>
                        </span>
                        <span class="font-medium title">{{ $fmt($segment['value']) }}</span>
                    </div>
                @endforeach
            </div>
        </div>
    </div>

    {{-- Tabel percakapan terbaru --}}
    <div class="card">
        <div class="flex flex-col gap-3 p-5 sm:flex-row sm:items-center sm:justify-between">
            <h2 class="text-base font-semibold title">Percakapan terbaru</h2>
            <div class="flex items-center gap-2">
                <div class="relative" x-data="{
                        open: false,
                        year: {{ $periodYear }},
                        selected: @js($period),
                        months: @js($months),
                        maxYear: {{ (int) now()->format('Y') }},
                        maxMonth: {{ (int) now()->format('n') }},
                        value(m) { return this.year + '-' + String(m).padStart(2, '0'); },
                        pick(m) {
                            this.selected = this.value(m);
                            this.open = false;
                            $wire.set('period', this.selected);
                        },
                        current() {
                            this.year = this.maxYear;
                            this.pick(this.maxMonth);
                        },
                    }"
                     @click.outside="open = false"
                     @keydown.escape.window="open = false">
                    <button type="button" class="pill month-pill" @click="open = !open" :aria-expanded="open" aria-haspopup="dialog" title="Pilih bulan dan tahun">
                        <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round">
                            <rect x="3.5" y="5" width="17" height="15" rx="2.5"/><path d="M3.5 10h17M8 3.5v3M16 3.5v3"/>
                        </svg>
                        <span>{{ $periodLabel }}</span>
                        <svg class="h-3 w-3 transition-transform duration-150" :class="open && 'rotate-180'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="m6 9 6 6 6-6"/>
                        </svg>
                    </button>

                    <div x-cloak x-show="open"
                         x-transition:enter="transition ease-out duration-150"
                         x-transition:enter-start="opacity-0 -translate-y-1"
                         x-transition:enter-end="opacity-100 translate-y-0"
                         x-transition:leave="transition ease-in duration-100"
                         x-transition:leave-start="opacity-100 translate-y-0"
                         x-transition:leave-end="opacity-0 -translate-y-1"
                         class="mp-popover" role="dialog" aria-label="Pilih bulan dan tahun">
                        <div class="mp-head">
                            <button type="button" class="mp-nav" @click="year = Math.max(2000, year - 1)" :disabled="year <= 2000" aria-label="Tahun sebelumnya">
                                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="m15 18-6-6 6-6"/></svg>
                            </button>
                            <span class="mp-year" x-text="year"></span>
                            <button type="button" class="mp-nav" @click="year = Math.min(maxYear, year + 1)" :disabled="year >= maxYear" aria-label="Tahun berikutnya">
                                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="m9 18 6-6-6-6"/></svg>
                            </button>
                        </div>
                        <div class="mp-grid">
                            <template x-for="(m, i) in months" :key="i">
                                <button type="button" class="mp-month"
                                        :class="{ 'is-active': selected === value(i + 1) }"
                                        :disabled="year === maxYear && (i + 1) > maxMonth"
                                        @click="pick(i + 1)"
                                        x-text="m"></button>
                            </template>
                        </div>
                        <div class="mp-foot">
                            <button type="button" @click="current()">Bulan ini</button>
                            <button type="button" class="is-muted" @click="open = false">Tutup</button>
                        </div>
                    </div>
                </div>
                <a href="{{ route('conversations') }}" class="btn-primary">Lihat semua</a>
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full min-w-[720px] text-left">
                <thead>
                    <tr class="table-head">
                        <th class="px-5 py-3 font-medium">Percakapan</th>
                        <th class="px-5 py-3 font-medium">Terakhir</th>
                        <th class="px-5 py-3 font-medium">Status</th>
                        <th class="px-5 py-3 font-medium">Pesan</th>
                        <th class="px-5 py-3 font-medium text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($recentConversations as $conversation)
                        <tr class="table-row">
                            <td class="px-5 py-3.5">
                                <div class="flex items-center gap-3">
                                    <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-md text-[11px] font-semibold"
                                          style="background: var(--surface-2); border: 1px solid var(--border); color: var(--accent)">
                                        {{ strtoupper(mb_substr($conversation['name'], 0, 1)) }}
                                    </span>
                                    <div class="min-w-0">
                                        <div class="truncate text-sm font-medium title">{{ $conversation['name'] }}</div>
                                        <div class="truncate text-[11px] muted">{{ $conversation['phone'] }}</div>
                                    </div>
                                </div>
                            </td>
                            <td class="px-5 py-3.5 text-sm muted">{{ $fmtDate($conversation['last_message_at']) }}</td>
                            <td class="px-5 py-3.5">
                                @if ($conversation['status'] === 'selesai')
                                    <span class="badge badge-up">Selesai</span>
                                @else
                                    <span class="badge badge-warn">Pending</span>
                                @endif
                            </td>
                            <td class="px-5 py-3.5 text-sm soft">{{ $fmt($conversation['messages']) }}</td>
                            <td class="px-5 py-3.5">
                                <div class="flex items-center justify-end gap-3 dim">
                                    <a href="{{ route('conversations', ['c' => $conversation['id']]) }}" class="transition hover:text-[var(--accent)]" aria-label="Buka percakapan">
                                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M20 12a8 8 0 0 1-8 8H8l-4 2 1.2-4.2A8 8 0 1 1 20 12Z"/></svg>
                                    </a>
                                    <a href="{{ route('unanswered') }}" class="transition hover:text-[var(--accent)]" aria-label="Lihat tidak terjawab">
                                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M9.5 9.5a2.5 2.5 0 1 1 3.5 2.3c-.7.4-1 .9-1 1.7M12 17h.01"/><circle cx="12" cy="12" r="9"/></svg>
                                    </a>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr class="table-row">
                            <td colspan="5" class="px-5 py-10 text-center text-sm muted">Belum ada percakapan di {{ $periodLabel }}.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
