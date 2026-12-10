<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BroadcastRecipient extends Model
{
    public $timestamps = false;

    protected $fillable = ['broadcast_id', 'user_id', 'status', 'error', 'sent_at'];

    public const STATUSES = ['pending' => 'Pendiente', 'sending' => 'Enviando', 'sent' => 'Enviado', 'failed' => 'Fallido'];

    protected function casts(): array
    {
        return ['sent_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function broadcast(): BelongsTo
    {
        return $this->belongsTo(Broadcast::class);
    }
}
