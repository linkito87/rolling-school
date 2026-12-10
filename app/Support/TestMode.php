<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Mail\Events\MessageSending;
use Symfony\Component\Mime\Address;

/**
 * Modo test (SCHOOL_TEST_MODE=true): ningún email sale hacia alumnos o familias.
 * Se desvía al superadmin, con el destinatario original en el asunto y en una cabecera.
 * Los emails al equipo (administradores y monitores) se envían normal.
 */
class TestMode
{
    public static function on(): bool
    {
        return (bool) config('school.test_mode');
    }

    public static function handle(MessageSending $event): void
    {
        if (! self::on() || ! ($to = config('school.superadmin'))) {
            return;
        }
        $email = $event->message;
        $all = array_merge($email->getTo(), $email->getCc(), $email->getBcc());
        $outside = array_values(array_filter($all, fn (Address $a) => ! self::isTeam($a->getAddress())));
        if (! $outside) {
            return; // solo equipo: sin cambios
        }
        $list = implode(', ', array_map(fn (Address $a) => $a->getAddress(), $outside));
        $keep = array_values(array_filter($email->getTo(), fn (Address $a) => self::isTeam($a->getAddress())));
        $email->to(new Address($to), ...$keep);
        $email->cc();
        $email->bcc();
        $email->subject('[TEST → '.$list.'] '.$email->getSubject());
        $email->getHeaders()->addTextHeader('X-Test-Original-To', $list);
    }

    private static function isTeam(string $address): bool
    {
        $address = mb_strtolower($address);
        if ($address === config('school.superadmin') || in_array($address, config('school.admins'), true)) {
            return true;
        }

        return User::whereIn('role', ['admin', 'monitor'])->where('email', $address)->exists();
    }
}
