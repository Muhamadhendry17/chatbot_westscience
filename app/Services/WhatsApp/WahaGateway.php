<?php

namespace App\Services\WhatsApp;

use App\Models\Setting;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class WahaGateway implements TypingIndicator, WhatsAppGateway
{
    private const UNRESOLVED_LID = '__unresolved__';

    public function name(): string
    {
        return 'WAHA';
    }

    public function parseWebhook(array $payload): ?IncomingMessage
    {
        if (($payload['event'] ?? null) !== 'message') {
            return null;
        }

        $data = $payload['payload'] ?? [];

        if (! empty($data['fromMe'])) {
            return null;
        }

        $from = (string) ($data['from'] ?? '');
        $text = trim((string) ($data['body'] ?? ''));
        $type = (string) ($data['type'] ?? $data['_data']['type'] ?? '');
        $mediaTypes = ['image', 'video', 'ptt', 'audio', 'document', 'sticker', 'location', 'vcard', 'contact'];
        $mediaType = in_array($type, $mediaTypes, true) ? $type : null;

        if ($from === '' || ($text === '' && $mediaType === null)) {
            return null;
        }

        if ($mediaType !== null && $text === '') {
            $text = '[media:'.$mediaType.']';
        }

        if (str_ends_with($from, '@g.us') || str_contains($from, 'broadcast') || str_ends_with($from, '@newsletter')) {
            return null;
        }

        $phone = str_ends_with($from, '@lid')
            ? $this->phoneFromLid($from)
            : preg_replace('/\D+/', '', explode('@', $from)[0]);

        if ($phone === null || $phone === '') {
            $lid = preg_replace('/\D+/', '', explode('@', $from)[0]);

            if (! str_ends_with($from, '@lid') || $lid === '') {
                return null;
            }

            $phone = 'lid:'.$lid;
        }

        return new IncomingMessage(
            phone: $phone,
            text: $text,
            chatId: $from,
            externalId: isset($data['id']) ? (string) (is_array($data['id']) ? ($data['id']['_serialized'] ?? null) : $data['id']) : null,
            name: $data['_data']['notifyName'] ?? $data['pushName'] ?? null,
            mediaType: $mediaType,
        );
    }

    public function sendText(string $to, string $text): ?string
    {
        $chatId = $this->chatId($to);

        try {
            $response = $this->http()->post('/api/sendText', [
                'session' => Setting::get('waha_session', 'default'),
                'chatId' => $chatId,
                'text' => $text,
            ]);
        } catch (Throwable $e) {
            throw new GatewayException('WAHA tidak dapat dihubungi: '.$e->getMessage(), 0, $e);
        }

        if ($response->failed()) {
            throw new GatewayException('WAHA menolak pesan (HTTP '.$response->status().'): '.mb_substr($response->body(), 0, 300));
        }

        $id = $response->json('id');

        return is_array($id) ? ($id['_serialized'] ?? null) : ($id ? (string) $id : null);
    }

    public function setTyping(string $to, bool $typing): void
    {
        $session = rawurlencode((string) Setting::get('waha_session', 'default'));

        try {
            $response = $this->http()->post("/api/{$session}/presence", [
                'chatId' => $this->chatId($to),
                'presence' => $typing ? 'typing' : 'paused',
            ]);
        } catch (Throwable $e) {
            throw new GatewayException('WAHA tidak dapat mengatur indikator mengetik: '.$e->getMessage(), 0, $e);
        }

        if ($response->failed()) {
            throw new GatewayException('WAHA menolak indikator mengetik (HTTP '.$response->status().'): '.mb_substr($response->body(), 0, 300));
        }
    }

    public function status(): array
    {
        try {
            $session = rawurlencode((string) Setting::get('waha_session', 'default'));
            $response = $this->http()->get("/api/sessions/{$session}");
        } catch (Throwable $e) {
            return ['connected' => false, 'detail' => 'WAHA tidak dapat dihubungi'];
        }

        if ($response->failed()) {
            return ['connected' => false, 'detail' => 'WAHA menjawab HTTP '.$response->status()];
        }

        $status = (string) $response->json('status', 'UNKNOWN');

        return ['connected' => $status === 'WORKING', 'detail' => 'Sesi: '.$status];
    }

    private function http(): PendingRequest
    {
        $request = Http::baseUrl(rtrim((string) Setting::get('waha_url'), '/'))
            ->acceptJson()
            ->timeout(15);

        if ($key = Setting::get('waha_api_key')) {
            $request = $request->withHeaders(['X-Api-Key' => $key]);
        }

        return $request;
    }

    private function chatId(string $to): string
    {
        return str_contains($to, '@') ? $to : preg_replace('/\D+/', '', $to).'@c.us';
    }

    private function phoneFromLid(string $chatId): ?string
    {
        $lid = preg_replace('/\D+/', '', explode('@', $chatId)[0]);

        if ($lid === '') {
            return null;
        }

        $cacheKey = 'waha:lid-phone:'.sha1($chatId);
        $cached = Cache::get($cacheKey);

        if ($cached === self::UNRESOLVED_LID) {
            return null;
        }

        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $session = rawurlencode((string) Setting::get('waha_session', 'default'));

        try {
            $response = $this->http()->timeout(3)->get("/api/{$session}/lids/".rawurlencode($lid));
        } catch (ConnectionException $e) {
            Log::warning('WAHA could not resolve a private WhatsApp ID to a phone number: '.$e->getMessage());
            Cache::put($cacheKey, self::UNRESOLVED_LID, now()->addMinutes(5));

            return null;
        }

        if ($response->failed()) {
            Log::warning('WAHA could not resolve a private WhatsApp ID to a phone number (HTTP '.$response->status().').');
            Cache::put($cacheKey, self::UNRESOLVED_LID, now()->addMinutes(5));

            return null;
        }

        $phoneJid = (string) $response->json('pn', '');

        if (! str_ends_with($phoneJid, '@c.us')) {
            Cache::put($cacheKey, self::UNRESOLVED_LID, now()->addMinutes(5));

            return null;
        }

        $phone = preg_replace('/\D+/', '', explode('@', $phoneJid)[0]);

        if ($phone === '') {
            Cache::put($cacheKey, self::UNRESOLVED_LID, now()->addMinutes(5));

            return null;
        }

        Cache::put($cacheKey, $phone, now()->addHours(12));

        return $phone;
    }
}
