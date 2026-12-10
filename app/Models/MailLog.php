<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Un email que ha salido de la plataforma. */
class MailLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'email', 'subject', 'kind', 'test'];

    public const KINDS = ['otp' => 'Código de acceso', 'notice' => 'Aviso', 'broadcast' => 'Aviso a varios'];

    protected function casts(): array
    {
        return ['test' => 'boolean'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
