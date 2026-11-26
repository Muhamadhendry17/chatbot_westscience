<div class="space-y-4">
    <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
        <p class="text-sm text-slate-500">Pertanyaan yang tidak ditemukan di Knowledge Base. Tambahkan jawabannya agar chatbot bisa menjawab lain kali.</p>
        <label class="flex items-center gap-2 text-sm text-slate-600">
            <input type="checkbox" wire:model.live="showResolved" class="rounded border-slate-300 text-emerald-600"> Tampilkan yang sudah ditangani
        </label>
    </div>

    <div class="overflow-hidden rounded-2xl border border-slate-200/80 bg-white shadow-sm">
        <ul class="divide-y divide-slate-200">
            @forelse ($items as $item)
                <li class="flex flex-col gap-3 p-5 transition hover:bg-slate-50 sm:flex-row sm:items-center sm:justify-between" wire:key="un-{{ $item->first_id }}">
                    <div class="min-w-0">
                        <p class="whitespace-pre-line break-words">{{ $item->body }}</p>
                        <p class="mt-1 text-xs text-slate-500">{{ $item->total }}× ditanyakan · terakhir {{ \Illuminate\Support\Carbon::parse($item->last_at)->diffForHumans() }}</p>
                    </div>
                    <div class="flex shrink-0 items-center gap-3 text-sm">
                        <button wire:click="suggestAnswer({{ $item->first_id }})" wire:loading.attr="disabled"
                                class="font-medium text-violet-700 hover:underline">Saran AI</button>
                        <button wire:click="addToKnowledgeBase({{ $item->first_id }})" class="font-medium text-emerald-700 hover:underline">Buat jawaban</button>
                        <button wire:click="resolve({{ $item->first_id }})" class="font-medium text-slate-600 hover:text-slate-900">Tandai selesai</button>
                    </div>
                    @if (isset($suggestions[$item->first_id]))
                        <div class="basis-full rounded-xl border border-violet-200 bg-violet-50 p-3">
                            <p class="mb-1 text-xs font-semibold text-violet-800">Saran AI — belum dikirim</p>
                            <p class="whitespace-pre-line text-sm text-slate-700">{{ $suggestions[$item->first_id] }}</p>
                        </div>
                    @elseif (isset($suggestionErrors[$item->first_id]))
                        <p class="basis-full text-sm text-amber-700">{{ $suggestionErrors[$item->first_id] }}</p>
                    @endif
                </li>
            @empty
                <li class="p-8 text-center text-sm text-slate-500">Tidak ada pertanyaan yang menunggu. 🎉</li>
            @endforelse
        </ul>
    </div>
</div>
