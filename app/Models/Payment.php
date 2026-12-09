<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Payment extends Model
{
    protected $fillable = ['token', 'number', 'user_id', 'kind', 'amount_cents', 'status', 'method', 'stripe_payment_intent',
        'attempts', 'last_attempt_at', 'failure_message', 'paid_at', 'created_by'];

    public const STATUSES = ['pending' => 'Pendiente', 'paid' => 'Pagado', 'failed' => 'Fallido', 'refunded' => 'Devuelto', 'void' => 'Anulado'];

    public const KINDS = ['signup' => 'Alta', 'renewal' => 'Cuota', 'manual' => 'Manual'];

    protected function casts(): array
    {
        return ['paid_at' => 'datetime', 'last_attempt_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(PaymentItem::class);
    }

    public function isOpen(): bool
    {
        return in_array($this->status, ['pending', 'failed'], true);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function summary(): string
    {
        return $this->items->pluck('description')->implode(' · ');
    }

    public function payUrl(): string
    {
        return url('/pago/'.$this->token);
    }
}
