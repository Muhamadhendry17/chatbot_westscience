<?php

namespace App\Http\Controllers;

use App\Jobs\ProcessIncomingMessage;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Setting;
use App\Services\WhatsApp\GatewayManager;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class WebhookController extends Controller
{
    public function __invoke(Request $request, string $secret, GatewayManager $gateways): JsonResponse
    {
        if (! hash_equals(Setting::webhookSecret(), $secret)) {
            abort(403);
        }

        $incoming = $gateways->driver()->parseWebhook($request->all());

        if ($incoming === null) {
            return response()->json(['ok' => true, 'ignored' => true]);
        }

        if ($incoming->externalId !== null) {
            if (Message::where('external_id', $incoming->externalId)->exists()) {
                return response()->json(['ok' => true, 'duplicate' => true]);
            }
        } elseif (! Cache::add('wa:dup:'.sha1($incoming->phone.'|'.$incoming->text), 1, 10)) {
            return response()->json(['ok' => true, 'duplicate' => true]);
        }

        $conversation = $incoming->chatId !== null
            ? Conversation::where('chat_id', $incoming->chatId)->first()
            : null;

        $conversation ??= Conversation::where('phone', $incoming->phone)->first();
        $conversation ??= Conversation::firstOrCreate(['phone' => $incoming->phone]);

        if ($incoming->chatId !== null
            && str_ends_with($incoming->chatId, '@lid')
            && $this->isLidPlaceholder($conversation, $incoming->chatId)
            && ! Conversation::where('phone', $incoming->phone)->whereKeyNot($conversation->id)->exists()) {
            $conversation->phone = $incoming->phone;
        }

        $conversation->fill(array_filter([
            'chat_id' => $incoming->chatId,
            'name' => $incoming->name,
        ]));
        $conversation->last_message_at = now();
        $conversation->save();

        try {
            $message = $conversation->messages()->create([
                'direction' => 'in',
                'sender' => 'customer',
                'body' => $incoming->text,
                'external_id' => $incoming->externalId,
            ]);
        } catch (UniqueConstraintViolationException) {
            return response()->json(['ok' => true, 'duplicate' => true]);
        }

        ProcessIncomingMessage::dispatchAfterResponse($message->id);

        return response()->json(['ok' => true]);
    }

    private function isLidPlaceholder(Conversation $conversation, string $chatId): bool
    {
        $lid = preg_replace('/\D+/', '', explode('@', $chatId)[0]);

        return str_starts_with($conversation->phone, 'lid:')
            || ($lid !== '' && $conversation->phone === $lid);
    }
}
