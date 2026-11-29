<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'user_id',
    'name',
    'telegram_id',
    'telegram_username',
    'invite_token',
    'invite_expires_at',
    'joined_at',
    'is_active',
])]
class BotMember extends Model
{
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'invite_expires_at' => 'datetime',
            'joined_at' => 'datetime',
        ];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function isPending(): bool
    {
        return $this->telegram_id === null && $this->invite_token !== null;
    }

    public function isExpired(): bool
    {
        return $this->invite_expires_at !== null && $this->invite_expires_at->isPast();
    }
}
