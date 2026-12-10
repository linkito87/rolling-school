<?php

namespace App\Services;

use App\Models\Passkey;
use App\Models\User;
use lbuchs\WebAuthn\Binary\ByteBuffer;
use lbuchs\WebAuthn\WebAuthn;
use Throwable;

/**
 * Passkeys (WebAuthn): registro y verificación.
 * El reto se guarda en la sesión y solo vale para una operación.
 */
class Passkeys
{
    private function webauthn(): WebAuthn
    {
        return new WebAuthn('Rolling School', request()->getHost(), null, true);
    }

    private static function b64urlDecode(string $s): string
    {
        return (string) base64_decode(strtr($s, '-_', '+/').str_repeat('=', (4 - strlen($s) % 4) % 4), true);
    }

    private static function b64url(string $bin): string
    {
        return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
    }

    /** Minutos que vale un reto: da tiempo a escanear el QR con el móvil y desbloquearlo. */
    private const CHALLENGE_MINUTES = 15;

    /**
     * Guarda el reto. Se conservan varios a la vez: la página pide opciones por adelantado (y las renueva),
     * así que un reto nuevo no debe invalidar el de una operación que ya está en marcha en el dispositivo.
     */
    private function remember(string $purpose, WebAuthn $w): void
    {
        $list = array_filter((array) session('passkey.'.$purpose, []), fn ($c) => is_array($c) && isset($c['c'], $c['t']) && time() - $c['t'] <= self::CHALLENGE_MINUTES * 60);
        $list[] = ['c' => self::b64url($w->getChallenge()->getBinaryString()), 't' => time()];
        session(['passkey.'.$purpose => array_slice(array_values($list), -6)]);
    }

    /** Busca (y gasta) el reto que firma esta respuesta. */
    private function pull(string $purpose, string $clientDataJSON): ?ByteBuffer
    {
        $sent = rtrim((string) (json_decode($clientDataJSON, true)['challenge'] ?? ''), '=');
        $list = (array) session('passkey.'.$purpose, []);
        foreach ($list as $i => $c) {
            if (is_array($c) && isset($c['c'], $c['t']) && $sent !== '' && hash_equals($c['c'], $sent) && time() - $c['t'] <= self::CHALLENGE_MINUTES * 60) {
                unset($list[$i]);
                session(['passkey.'.$purpose => array_values($list)]);

                return new ByteBuffer(self::b64urlDecode($c['c']));
            }
        }

        return null;
    }

    /** Opciones lo más compatibles posible: sin atestación (no la usamos) ni extensiones, y con tiempo de sobra. */
    private static function plain(object $args): object
    {
        unset($args->publicKey->extensions);
        if (isset($args->publicKey->attestation)) {
            $args->publicKey->attestation = 'none';
        }
        $args->publicKey->timeout = 300000;

        return $args;
    }

    /** Opciones para navigator.credentials.create */
    public function createOptions(User $user): object
    {
        $w = $this->webauthn();
        $exclude = $user->passkeys()->pluck('credential_id')->map(fn ($id) => self::b64urlDecode($id))->all();
        $args = $w->getCreateArgs(hash('sha256', 'rs-user-'.$user->id, true), $user->email, $user->displayName(), 120, 'required', 'required', null, $exclude);
        $this->remember('create', $w);

        return self::plain($args);
    }

    /** @return array{0: bool, 1: string} */
    public function register(User $user, array $data, string $name): array
    {
        $challenge = $this->pull('create', self::b64urlDecode((string) ($data['clientDataJSON'] ?? '')));
        if (! $challenge) {
            return [false, 'Ha caducado. Vuelve a intentarlo.'];
        }
        try {
            $r = $this->webauthn()->processCreate(
                self::b64urlDecode((string) ($data['clientDataJSON'] ?? '')),
                self::b64urlDecode((string) ($data['attestationObject'] ?? '')),
                $challenge, true, true, false
            );
        } catch (Throwable $e) {
            return [false, 'No se ha podido registrar la passkey: '.$e->getMessage()];
        }
        $id = self::b64url($r->credentialId);
        if (Passkey::where('credential_id', $id)->exists()) {
            return [false, 'Esta passkey ya estaba registrada.'];
        }
        $user->passkeys()->create([
            'name' => mb_substr(trim($name) ?: 'Passkey', 0, 80), 'credential_id' => $id,
            'public_key' => $r->credentialPublicKey, 'sign_count' => (int) $r->signatureCounter,
        ]);

        return [true, ''];
    }

    /** Opciones para navigator.credentials.get. Sin usuario: el dispositivo ofrece sus passkeys de este sitio. */
    public function getOptions(?User $user, string $purpose): object
    {
        $w = $this->webauthn();
        $ids = $user ? $user->passkeys()->pluck('credential_id')->map(fn ($id) => self::b64urlDecode($id))->all() : [];
        $args = $w->getGetArgs($ids, 120, true, true, true, true, true, 'required');
        $this->remember($purpose, $w);

        return self::plain($args);
    }

    /** Comprueba una respuesta de navigator.credentials.get. Devuelve la passkey usada o null. */
    public function verify(array $data, string $purpose, ?User $onlyFor = null): ?Passkey
    {
        $challenge = $this->pull($purpose, self::b64urlDecode((string) ($data['clientDataJSON'] ?? '')));
        $passkey = Passkey::where('credential_id', (string) ($data['id'] ?? ''))->with('user')->first();
        if (! $challenge || ! $passkey || ($onlyFor && $passkey->user_id !== $onlyFor->id)) {
            return null;
        }
        try {
            $w = $this->webauthn();
            $w->processGet(
                self::b64urlDecode((string) ($data['clientDataJSON'] ?? '')),
                self::b64urlDecode((string) ($data['authenticatorData'] ?? '')),
                self::b64urlDecode((string) ($data['signature'] ?? '')),
                $passkey->public_key, $challenge, $passkey->sign_count ?: null, true
            );
        } catch (Throwable) {
            return null;
        }
        $passkey->update(['sign_count' => (int) ($w->getSignatureCounter() ?? $passkey->sign_count), 'last_used_at' => now()]);

        return $passkey;
    }
}
