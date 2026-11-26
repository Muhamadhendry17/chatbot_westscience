<?php

namespace App\Livewire;

use App\Models\KnowledgeBase;
use App\Models\Message;
use App\Models\Setting;
use App\Services\WhatsApp\GatewayManager;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Dashboard')]
class Dashboard extends Component
{
    public function refreshConnection(): void
    {
        Cache::forget('gateway.status');
    }

    public function render()
    {
        $incoming = Message::where('direction', 'in');

        return view('livewire.dashboard', [
            'total' => (clone $incoming)->count(),
            'answered' => (clone $incoming)->where('is_answered', true)->count(),
            'unanswered' => (clone $incoming)->where('is_answered', false)->count(),
            'activeKb' => KnowledgeBase::active()->count(),
            'botEnabled' => Setting::bool('bot_enabled'),
            'gateway' => app(GatewayManager::class)->driver()->name(),
            'connection' => Cache::remember('gateway.status', 20, fn () => app(GatewayManager::class)->driver()->status()),
        ]);
    }
}
