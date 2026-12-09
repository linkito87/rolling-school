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

    private function remember(string $purpose, WebAuthn $w): void
    {
        session(['passkey.'.$purpose => ['c' => base64_encode($w->getChallenge()->getBinaryString()), 't' => time()]]);
    }

    private function pull(string $purpose): ?ByteBuffer
    {
        $c = session()->pull('passkey.'.$purpose);
        if (! $c || time() - $c['t'] > 300) {
            return null;
        }

        return new ByteBuffer(base64_decode($c['c']));
    }

    /** Opciones para navigator.credentials.create */
    public function createOptions(User $user): object
    {
        $w = $this->webauthn();
        $exclude = $user->passkeys()->pluck('credential_id')->map(fn ($id) => self::b64urlDecode($id))->all();
        $args = $w->getCreateArgs(hash('sha256', 'rs-user-'.$user->id, true), $user->email, $user->displayName(), 120, 'required', 'required', null, $exclude);
        $this->remember('create', $w);

        return $args;
    }

    /** @return array{0: bool, 1: string} */
    public function register(User $user, array $data, string $name): array
    {
        $challenge = $this->pull('create');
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

        return $args;
    }

    /** Comprueba una respuesta de navigator.credentials.get. Devuelve la passkey usada o null. */
    public function verify(array $data, string $purpose, ?User $onlyFor = null): ?Passkey
    {
        $challenge = $this->pull($purpose);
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
