<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Aviso a varias cuentas. Nace como borrador, se revisa y se envía por lotes. */
class Broadcast extends Model
{
    use SoftDeletes;

    protected $fillable = ['kind', 'subject', 'body', 'audience', 'status', 'total', 'sent', 'failed', 'created_by', 'started_at', 'finished_at'];

    public const KINDS = ['notice' => 'Aviso', 'card' => 'Guardar tarjeta'];

    public const STATUSES = ['draft' => 'Borrador', 'sending' => 'Enviando', 'done' => 'Enviado'];

    protected function casts(): array
    {
        return ['started_at' => 'datetime', 'finished_at' => 'datetime'];
    }

    public function recipients(): HasMany
    {
        return $this->hasMany(BroadcastRecipient::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function pending(): int
    {
        return max(0, $this->total - $this->sent - $this->failed);
    }

    /** Párrafos del mensaje. */
    public function lines(): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\R/u', (string) $this->body) ?: [])));
    }
}
