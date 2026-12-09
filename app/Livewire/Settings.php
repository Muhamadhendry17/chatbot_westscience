<?php

namespace App\Livewire;

use App\Models\Setting;
use App\Services\WhatsApp\GatewayManager;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Pengaturan')]
class Settings extends Component
{
    public bool $botEnabled = true;

    public string $defaultMessage = '';

    public int $takeoverMinutes = 60;

    public int $usdToIdrRate = 18000;

    public int $threshold = 60;

    public string $gateway = 'waha';

    public string $wahaUrl = '';

    public string $wahaSession = '';

    public string $wahaApiKey = '';

    public string $fonnteToken = '';

    public bool $aiEnabled = false;

    public string $aiBaseUrl = '';

    public string $aiModel = '';

    public string $aiApiKey = '';

    public ?array $connection = null;

    public function mount(): void
    {
        $this->botEnabled = Setting::bool('bot_enabled');
        $this->defaultMessage = (string) Setting::get('default_message');
        $this->takeoverMinutes = (int) Setting::get('takeover_minutes');
        $this->usdToIdrRate = (int) Setting::get('usd_to_idr_rate', 18000);
        $this->threshold = (int) round(((float) Setting::get('match_threshold')) * 100);
        $this->gateway = (string) Setting::get('gateway');
        $this->wahaUrl = (string) Setting::get('waha_url');
        $this->wahaSession = (string) Setting::get('waha_session');
        $this->aiEnabled = Setting::bool('ai_enabled');
        $this->aiBaseUrl = (string) Setting::get('ai_base_url');
        $this->aiModel = (string) Setting::get('ai_model');
    }

    public function save(): void
    {
        $this->validate([
            'defaultMessage' => ['required', 'string', 'max:1000'],
            'takeoverMinutes' => ['required', 'integer', 'min:0', 'max:10080'],
            'usdToIdrRate' => ['required', 'integer', 'min:1', 'max:100000'],
            'threshold' => ['required', 'integer', 'min:40', 'max:100'],
            'gateway' => ['required', 'in:waha,fonnte'],
            'wahaUrl' => ['required_if:gateway,waha', 'nullable', 'url', 'max:255'],
            'wahaSession' => ['required_if:gateway,waha', 'nullable', 'string', 'max:100'],
            'aiBaseUrl' => ['nullable', 'url', 'max:255'],
            'aiModel' => ['nullable', 'string', 'max:100'],
        ], [], [
            'defaultMessage' => 'pesan default', 'takeoverMinutes' => 'lama jeda', 'usdToIdrRate' => 'kurs USD ke IDR', 'threshold' => 'ambang kecocokan',
            'wahaUrl' => 'URL WAHA', 'wahaSession' => 'nama sesi', 'aiBaseUrl' => 'URL AI', 'aiModel' => 'model AI',
        ]);

        Setting::set('bot_enabled', $this->botEnabled ? '1' : '0');
        Setting::set('default_message', $this->defaultMessage);
        Setting::set('takeover_minutes', $this->takeoverMinutes);
        Setting::set('usd_to_idr_rate', $this->usdToIdrRate);
        Setting::set('match_threshold', $this->threshold / 100);
        Setting::set('gateway', $this->gateway);
        Setting::set('waha_url', $this->wahaUrl);
        Setting::set('waha_session', $this->wahaSession);
        Setting::set('ai_enabled', $this->aiEnabled ? '1' : '0');
        Setting::set('ai_base_url', $this->aiBaseUrl);
        Setting::set('ai_model', $this->aiModel);

        foreach (['waha_api_key' => 'wahaApiKey', 'fonnte_token' => 'fonnteToken', 'ai_api_key' => 'aiApiKey'] as $key => $prop) {
            if (trim($this->$prop) !== '') {
                Setting::set($key, trim($this->$prop));
                $this->$prop = '';
            }
        }

        Cache::forget('gateway.status');
        $this->connection = null;
        session()->flash('status', 'Pengaturan disimpan.');
    }

    public function testConnection(): void
    {
        Cache::forget('gateway.status');
        $this->connection = app(GatewayManager::class)->driver($this->gateway)->status();
    }

    public function regenerateWebhook(): void
    {
        Setting::regenerateWebhookSecret();
        session()->flash('status', 'URL webhook baru dibuat. Perbarui URL ini di WAHA/Fonnte.');
    }

    public function render()
    {
        return view('livewire.settings', [
            'webhookUrl' => url('/api/webhook/whatsapp/'.Setting::webhookSecret()),
            'hasWahaKey' => Setting::has('waha_api_key'),
            'hasFonnteToken' => Setting::has('fonnte_token'),
            'hasAiKey' => Setting::has('ai_api_key'),
        ]);
    }
}
