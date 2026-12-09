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
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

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
            $existing = Message::where('external_id', $incoming->externalId)->first();

            if ($existing !== null) {
                if ($existing->direction === 'in' && $existing->processed_at === null) {
                    ProcessIncomingMessage::dispatchAfterResponse($existing->id);
                }

                return response()->json(['ok' => true, 'duplicate' => true]);
            }
        }

        $conversation = $incoming->chatId !== null
            ? Conversation::where('chat_id', $incoming->chatId)->first()
            : null;

        $conversation ??= Conversation::where('phone', $incoming->phone)->first();
        $conversation ??= Conversation::firstOrCreate(['phone' => $incoming->phone]);

        if ($incoming->chatId !== null && str_ends_with($incoming->chatId, '@lid')) {
            $conversation = $this->reconcileLidConversation($conversation, $incoming->chatId, $incoming->phone);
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

    private function reconcileLidConversation(Conversation $conversation, string $chatId, string $phone): Conversation
    {
        if (! $this->isLidPlaceholder($conversation, $chatId)) {
            return $conversation;
        }

        $existing = Conversation::where('phone', $phone)->whereKeyNot($conversation->id)->first();

        if ($existing === null) {
            $conversation->phone = $phone;

            return $conversation;
        }

        DB::transaction(function () use ($conversation, $existing, $chatId): void {
            Message::where('conversation_id', $conversation->id)->update(['conversation_id' => $existing->id]);
            DB::table('fallback_questions')->where('conversation_id', $conversation->id)->update(['conversation_id' => $existing->id]);

            $pendingSource = $conversation->pending_journal_at !== null
                && ($existing->pending_journal_at === null || $conversation->pending_journal_at->gt($existing->pending_journal_at));

            $existing->fill([
                'chat_id' => $chatId,
                'name' => $existing->name ?: $conversation->name,
                'greeted_at' => $this->laterDate($existing->greeted_at, $conversation->greeted_at),
                'menu_sent_at' => $this->laterDate($existing->menu_sent_at, $conversation->menu_sent_at),
                'fallback_sent_at' => $this->laterDate($existing->fallback_sent_at, $conversation->fallback_sent_at),
                'link_offered_at' => $this->laterDate($existing->link_offered_at, $conversation->link_offered_at),
                'bot_paused_until' => $this->laterDate($existing->bot_paused_until, $conversation->bot_paused_until),
                'last_message_at' => $this->laterDate($existing->last_message_at, $conversation->last_message_at),
                'pending_journal_code' => $pendingSource ? $conversation->pending_journal_code : $existing->pending_journal_code,
                'pending_journal_typo' => $pendingSource ? $conversation->pending_journal_typo : $existing->pending_journal_typo,
                'pending_journal_at' => $pendingSource ? $conversation->pending_journal_at : $existing->pending_journal_at,
            ])->save();

            $conversation->delete();
        });

        return $existing->fresh();
    }

    private function laterDate(?Carbon $first, ?Carbon $second): ?Carbon
    {
        if ($first === null) {
            return $second;
        }

        if ($second === null) {
            return $first;
        }

        return $first->gte($second) ? $first : $second;
    }

    private function isLidPlaceholder(Conversation $conversation, string $chatId): bool
    {
        $lid = preg_replace('/\D+/', '', explode('@', $chatId)[0]);

        return str_starts_with($conversation->phone, 'lid:')
            || ($lid !== '' && $conversation->phone === $lid);
    }
}
