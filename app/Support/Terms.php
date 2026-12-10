<?php

namespace App\Support;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Condiciones de la escuela (PDF subido desde Tarifas y condiciones).
 * Para aceptarlas hay que abrirlas antes: /condiciones marca en la sesión que se han abierto.
 * Cada cuenta guarda la versión aceptada; si se sube una versión que hay que volver a aceptar, se pide otra vez.
 */
class Terms
{
    private static ?array $cache = null;

    /** @return array{path:string, name:string, version:string, uploaded_at:string}|null */
    public static function current(): ?array
    {
        if (static::$cache === null) {
            $raw = Setting::find('terms')?->value;
            static::$cache = ['v' => $raw ? json_decode($raw, true) : null];
        }
        $t = static::$cache['v'];

        return $t && Storage::exists($t['path']) ? $t : null;
    }

    public static function version(): ?string
    {
        return static::current()['version'] ?? null;
    }

    /** Hay algo que aceptar (PDF propio o, si no, la URL de condiciones de la configuración). */
    public static function available(): bool
    {
        return static::current() !== null || (string) config('school.business.terms_url') !== '';
    }

    public static function url(): string
    {
        return url('/condiciones');
    }

    public static function upload(UploadedFile $file, bool $reaccept, ?User $by): array
    {
        $old = static::current();
        $path = $file->storeAs('terms', 'condiciones-'.now()->format('Ymd-His').'.pdf');
        $t = [
            'path' => $path, 'name' => $file->getClientOriginalName(), 'uploaded_at' => now()->toIso8601String(),
            'version' => ($reaccept || ! $old) ? now()->format('YmdHis') : $old['version'],
        ];
        Setting::updateOrCreate(['key' => 'terms'], ['value' => json_encode($t)]);
        static::$cache = null;
        Audit::log('terms.upload', $t['name'], $reaccept || ! $old ? 'hay que volver a aceptarlas' : 'misma versión');

        return $t;
    }

    public static function markOpened(): void
    {
        session(['terms_opened' => static::version() ?? 'web']);
    }

    public static function wasOpened(): bool
    {
        return session('terms_opened') === (static::version() ?? 'web');
    }

    /** La cuenta tiene que aceptar la versión vigente del PDF. */
    public static function pending(?User $user): bool
    {
        $v = static::version();

        return $v !== null && $user !== null && $user->terms_version !== $v;
    }

    public static function accept(User $user): void
    {
        $user->forceFill(['terms_accepted_at' => now(), 'terms_version' => static::version() ?? 'web'])->save();
    }

    public static function flush(): void
    {
        static::$cache = null;
    }
}
