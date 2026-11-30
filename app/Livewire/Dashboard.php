<?php

namespace App\Livewire;

use App\Models\Conversation;
use App\Models\KnowledgeBase;
use App\Models\Message;
use App\Models\Setting;
use App\Services\WhatsApp\GatewayManager;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Dashboard')]
class Dashboard extends Component
{
    private const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

    public function refreshConnection(): void
    {
        Cache::forget('gateway.status');
    }

    public function render()
    {
        $incoming = Message::where('direction', 'in');

        $totalIn = (clone $incoming)->count();
        $answered = (clone $incoming)->where('is_answered', true)->count();
        $unanswered = max(0, $totalIn - $answered);
        $totalMessages = Message::count();
        $outgoing = Message::where('direction', 'out')->count();
        $conversations = Conversation::count();
        $activeConversations = Conversation::where('last_message_at', '>=', now()->subDays(7))->count();
        $kbTotal = KnowledgeBase::count();
        $answerRate = $totalIn > 0 ? (int) round($answered / $totalIn * 100) : 0;

        return view('livewire.dashboard', [
            'total' => $totalIn,
            'answered' => $answered,
            'unanswered' => $unanswered,
            'activeKb' => KnowledgeBase::active()->count(),
            'botEnabled' => Setting::bool('bot_enabled'),
            'gateway' => app(GatewayManager::class)->driver()->name(),
            'connection' => Cache::remember('gateway.status', 20, fn () => app(GatewayManager::class)->driver()->status()),

            'conversations' => $conversations,
            'activeConversations' => $activeConversations,
            'outgoing' => $outgoing,
            'totalMessages' => $totalMessages,
            'kbTotal' => $kbTotal,
            'answerRate' => $answerRate,

            'portals' => $this->portalBreakdown($kbTotal),
            'series' => $this->messageSeries(),
            'topContacts' => $this->topContacts(),
            'recentConversations' => $this->recentConversations(),
        ]);
    }

    /**
     * Distribusi entri Knowledge Base per portal (maksimal 4, sisanya digabung).
     */
    private function portalBreakdown(int $total): array
    {
        $rows = KnowledgeBase::query()
            ->whereNotNull('portal')
            ->where('portal', '!=', '')
            ->select('portal', DB::raw('count(*) as total'))
            ->groupBy('portal')
            ->orderByDesc('total')
            ->get();

        $colors = ['#cb3cff', '#0e43fb', '#00c2ff', '#14ca74', '#fdb52a'];
        $max = (int) ($rows->max('total') ?: 1);
        $items = [];

        foreach ($rows->take(4)->values() as $index => $row) {
            $value = (int) $row->total;
            $items[] = [
                'label' => $row->portal,
                'value' => $value,
                'percent' => $total > 0 ? round($value / $total * 100) : 0,
                'color' => $colors[$index] ?? '#7e89ac',
                'ring' => 0.25 + 0.65 * ($value / $max),
                'radius' => 88 - ($index * 16),
            ];
        }

        return $items;
    }

    /**
     * Tren pesan: harian (14 hari) bila data masih rapat, selain itu bulanan (12 bulan).
     */
    private function messageSeries(): array
    {
        $first = Message::min('created_at');
        $spanDays = $first ? Carbon::parse($first)->diffInDays(now()) : 0;
        $daily = $spanDays <= 60;

        $rows = Message::query()
            ->selectRaw("SUM(direction = 'in') as masuk, SUM(direction = 'out') as keluar, SUM(status = 'failed') as gagal");

        if ($daily) {
            $start = now()->subDays(13)->startOfDay();
            $rows->where('created_at', '>=', $start)
                ->selectRaw('DATE(created_at) as bucket')
                ->groupBy('bucket');
        } else {
            $start = now()->subMonths(11)->startOfMonth();
            $rows->where('created_at', '>=', $start)
                ->selectRaw("DATE_FORMAT(created_at, '%Y-%m') as bucket")
                ->groupBy('bucket');
        }

        $map = $rows->get()->keyBy('bucket');
        $buckets = [];

        if ($daily) {
            for ($i = 13; $i >= 0; $i--) {
                $day = now()->subDays($i);
                $row = $map->get($day->toDateString());
                $buckets[] = [
                    'label' => $day->format('d') . ' ' . self::MONTHS[(int) $day->format('n') - 1],
                    'short' => $day->format('d'),
                    'masuk' => (int) ($row->masuk ?? 0),
                    'keluar' => (int) ($row->keluar ?? 0),
                    'gagal' => (int) ($row->gagal ?? 0),
                ];
            }
        } else {
            for ($i = 11; $i >= 0; $i--) {
                $month = now()->subMonths($i);
                $row = $map->get($month->format('Y-m'));
                $buckets[] = [
                    'label' => self::MONTHS[(int) $month->format('n') - 1],
                    'short' => self::MONTHS[(int) $month->format('n') - 1],
                    'masuk' => (int) ($row->masuk ?? 0),
                    'keluar' => (int) ($row->keluar ?? 0),
                    'gagal' => (int) ($row->gagal ?? 0),
                ];
            }
        }

        $max = 0;
        foreach ($buckets as $bucket) {
            $max = max($max, $bucket['masuk'], $bucket['keluar'], $bucket['gagal']);
        }

        return [
            'daily' => $daily,
            'buckets' => $buckets,
            'max' => max(1, $max),
            'total' => array_sum(array_column($buckets, 'masuk')) + array_sum(array_column($buckets, 'keluar')),
        ];
    }

    /**
     * Kontak dengan volume pesan terbanyak.
     */
    private function topContacts(): array
    {
        $rows = Conversation::query()
            ->withCount('messages')
            ->orderByDesc('messages_count')
            ->limit(4)
            ->get();

        $max = (int) ($rows->max('messages_count') ?: 1);

        return $rows->map(fn (Conversation $c) => [
            'name' => $c->displayName(),
            'phone' => $c->displayPhone(),
            'messages' => (int) $c->messages_count,
            'percent' => (int) round($c->messages_count / $max * 100),
        ])->all();
    }

    /**
     * Percakapan terbaru untuk tabel ringkasan.
     */
    private function recentConversations(): array
    {
        $rows = Conversation::query()
            ->withCount('messages')
            ->addSelect(['unanswered_count' => Message::query()
                ->selectRaw('count(*)')
                ->whereColumn('messages.conversation_id', 'conversations.id')
                ->where('direction', 'in')
                ->where(function ($query) {
                    $query->where('is_answered', false)->orWhereNull('is_answered');
                }),
            ])
            ->orderByDesc('last_message_at')
            ->limit(6)
            ->get();

        return $rows->map(fn (Conversation $c) => [
            'id' => $c->id,
            'name' => $c->displayName(),
            'phone' => $c->displayPhone(),
            'messages' => (int) $c->messages_count,
            'unanswered' => (int) $c->unanswered_count,
            'status' => (int) $c->unanswered_count > 0 ? 'pending' : 'selesai',
            'last_message_at' => $c->last_message_at,
        ])->all();
    }
}
