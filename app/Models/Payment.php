<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Payment extends Model
{
    protected $fillable = ['token', 'number', 'user_id', 'kind', 'amount_cents', 'status', 'method', 'stripe_payment_intent', 'refunded_cents', 'refunded_at', 'refund_reason', 'refunded_by', 'collected_by',
        'attempts', 'last_attempt_at', 'failure_message', 'paid_at', 'created_by'];

    public const STATUSES = ['pending' => 'Pendiente', 'paid' => 'Pagado', 'failed' => 'Fallido', 'refunded' => 'Devuelto', 'void' => 'Anulado'];

    public const KINDS = ['signup' => 'Alta', 'renewal' => 'Cuota', 'manual' => 'Extra'];

    protected function casts(): array
    {
        return ['paid_at' => 'datetime', 'last_attempt_at' => 'datetime', 'refunded_at' => 'datetime', 'refunded_cents' => 'integer'];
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
        if ($this->status === 'paid' && $this->refunded_cents > 0) {
            return 'Devuelto en parte';
        }

        return self::STATUSES[$this->status] ?? $this->status;
    }

    /** Lo cobrado menos lo devuelto. */
    public function netCents(): int
    {
        return in_array($this->status, ['paid', 'refunded'], true) ? $this->amount_cents - (int) $this->refunded_cents : 0;
    }

    public function refundable(): int
    {
        return $this->status === 'paid' ? $this->amount_cents - (int) $this->refunded_cents : 0;
    }

    public function refunder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'refunded_by');
    }

    public function collector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'collected_by');
    }

    /** Un cobro abierto de un alta todavía sin pagar: lo que cambie en la suscripción cambia su importe. */
    public function isOpenSignup(): bool
    {
        return $this->kind === 'signup' && $this->isOpen();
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
