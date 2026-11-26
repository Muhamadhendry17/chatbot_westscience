<?php

namespace App\Services\WhatsApp;

use App\Models\Setting;
use Illuminate\Support\Facades\Http;
use Throwable;

class FonnteGateway implements WhatsAppGateway
{
    private const BASE = 'https://api.fonnte.com';

    public function name(): string
    {
        return 'Fonnte';
    }

    public function parseWebhook(array $payload): ?IncomingMessage
    {
        $sender = preg_replace('/\D+/', '', (string) ($payload['sender'] ?? ''));
        $text = trim((string) ($payload['message'] ?? ''));

        if ($sender === '' || $text === '' || ! empty($payload['member'])) {
            return null;
        }

        return new IncomingMessage(
            phone: $sender,
            text: $text,
            chatId: null,
            externalId: ! empty($payload['id']) ? (string) $payload['id'] : null,
            name: $payload['name'] ?? $payload['pushname'] ?? null,
        );
    }

    public function sendText(string $to, string $text): ?string
    {
        $target = preg_replace('/\D+/', '', explode('@', $to)[0]);

        try {
            $response = Http::withHeaders(['Authorization' => (string) Setting::get('fonnte_token')])
                ->asForm()
                ->timeout(15)
                ->post(self::BASE.'/send', [
                    'target' => $target,
                    'message' => $text,
                    'countryCode' => '62',
                ]);
        } catch (Throwable $e) {
            throw new GatewayException('Fonnte tidak dapat dihubungi: '.$e->getMessage(), 0, $e);
        }

        if ($response->failed() || $response->json('status') !== true) {
            throw new GatewayException('Fonnte menolak pesan: '.($response->json('reason') ?: 'HTTP '.$response->status()));
        }

        $id = $response->json('id');

        return is_array($id) ? ($id[0] ?? null) : ($id ? (string) $id : null);
    }

    public function status(): array
    {
        if (! Setting::get('fonnte_token')) {
            return ['connected' => false, 'detail' => 'Token Fonnte belum diisi'];
        }

        try {
            $response = Http::withHeaders(['Authorization' => (string) Setting::get('fonnte_token')])
                ->asForm()
                ->timeout(15)
                ->post(self::BASE.'/device');
        } catch (Throwable $e) {
            return ['connected' => false, 'detail' => 'Fonnte tidak dapat dihubungi'];
        }

        if ($response->failed() || $response->json('status') === false) {
            return ['connected' => false, 'detail' => (string) ($response->json('reason') ?: 'HTTP '.$response->status())];
        }

        $state = (string) $response->json('device_status', 'unknown');

        return ['connected' => $state === 'connect', 'detail' => 'Perangkat: '.$state];
    }
}
