<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Conversation extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'bot_paused_until' => 'datetime',
            'last_message_at' => 'datetime',
            'greeted_at' => 'datetime',
            'menu_sent_at' => 'datetime',
            'fallback_sent_at' => 'datetime',
            'link_offered_at' => 'datetime',
            'pending_journal_at' => 'datetime',
        ];
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    public function latestMessage(): HasOne
    {
        return $this->hasOne(Message::class)->latestOfMany();
    }

    public function recipient(): string
    {
        return $this->chat_id ?: $this->phone;
    }

    public function isBotPaused(): bool
    {
        return $this->bot_paused_until !== null && $this->bot_paused_until->isFuture();
    }

    public function pauseBot(?int $minutes = null): void
    {
        $minutes ??= (int) Setting::get('takeover_minutes', 60);

        $this->update([
            'bot_paused_until' => $minutes > 0 ? now()->addMinutes($minutes) : now()->addYears(10),
        ]);
    }

    public function resumeBot(): void
    {
        $this->update(['bot_paused_until' => null]);
    }

    public function displayName(): string
    {
        return $this->name ?: $this->phone;
    }
}
