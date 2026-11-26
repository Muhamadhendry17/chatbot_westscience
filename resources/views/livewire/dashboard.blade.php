<div class="space-y-6" wire:poll.30s>
    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        @foreach ([
            ['Total pesan masuk', $total, 'text-slate-900'],
            ['Berhasil dijawab', $answered, 'text-emerald-600'],
            ['Tidak terjawab', $unanswered, 'text-amber-600'],
            ['Knowledge Base aktif', $activeKb, 'text-slate-900'],
        ] as [$label, $value, $color])
            <div class="group rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm transition hover:-translate-y-0.5 hover:shadow-md">
                <div class="text-sm font-medium text-slate-500">{{ $label }}</div>
                <div class="mt-3 text-3xl font-semibold tracking-tight {{ $color }}">{{ number_format($value, 0, ',', '.') }}</div>
            </div>
        @endforeach
    </div>

    <div class="grid gap-4 lg:grid-cols-2">
        <div class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm">
            <div class="flex items-center justify-between">
                <h2 class="font-semibold">Koneksi WhatsApp</h2>
                <button wire:click="refreshConnection" class="text-sm font-medium text-emerald-700 hover:underline">Periksa ulang</button>
            </div>
            <div class="mt-4 flex items-center gap-3">
                <span class="h-3 w-3 rounded-full {{ $connection['connected'] ? 'bg-emerald-500' : 'bg-red-500' }}"></span>
                <div>
                    <div class="font-medium">{{ $connection['connected'] ? 'Terhubung' : 'Tidak terhubung' }}</div>
                    <div class="text-sm text-slate-500">{{ $gateway }} · {{ $connection['detail'] }}</div>
                </div>
            </div>
            @unless ($connection['connected'])
                <p class="mt-4 text-sm text-slate-500">Periksa pengaturan gateway di halaman <a class="text-emerald-700 hover:underline" href="{{ route('settings') }}">Pengaturan</a>.</p>
            @endunless
        </div>

        <div class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm">
            <h2 class="font-semibold">Status chatbot</h2>
            <div class="mt-4 flex items-center gap-3">
                <span class="h-3 w-3 rounded-full {{ $botEnabled ? 'bg-emerald-500' : 'bg-slate-400' }}"></span>
                <div class="font-medium">{{ $botEnabled ? 'Aktif — membalas pesan otomatis' : 'Nonaktif — tidak ada balasan otomatis' }}</div>
            </div>
            @if ($unanswered > 0)
                <p class="mt-4 text-sm text-slate-500">Ada pertanyaan yang belum bisa dijawab. Lihat di
                    <a class="text-emerald-700 hover:underline" href="{{ route('unanswered') }}">Tidak Terjawab</a> untuk menambah jawaban baru.</p>
            @endif
        </div>
    </div>
</div>
