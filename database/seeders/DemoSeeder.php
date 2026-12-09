<?php

namespace Database\Seeders;

use App\Models\ClassGroup;
use App\Models\Level;
use App\Models\Student;
use App\Models\User;
use App\Services\Billing;
use Illuminate\Database\Seeder;

/** Datos de ejemplo para desarrollo: php artisan db:seed --class=DemoSeeder (no usar en producción). */
class DemoSeeder extends Seeder
{
    public function run(Billing $billing): void
    {
        $monitor = User::forVerifiedEmail('monitor@example.com', 'Laura Monitor');
        $monitor->update(['role' => 'monitor']);
        $levels = Level::ordered();

        $groups = [];
        foreach ([
            ['clasico', 0, 1, '17:30', '18:30'], ['clasico', 0, 3, '17:30', '18:30'], ['clasico', 1, 1, '18:30', '19:30'],
            ['clasico', 2, 2, '19:00', '20:00'], ['linea', 0, 2, '18:00', '19:00'], ['linea', 0, 4, '18:00', '19:00'],
            ['linea', 2, 4, '19:00', '20:00'], ['linea', 3, 6, '11:00', '12:30'], ['clasico', null, 6, '10:00', '11:00'],
        ] as [$mod, $lvl, $day, $from, $to]) {
            $groups[] = ClassGroup::create([
                'modality' => $mod, 'level_id' => $lvl === null ? null : $levels[$lvl]->id, 'weekday' => $day,
                'starts_at' => $from, 'ends_at' => $to, 'capacity' => 12, 'monitor_id' => $monitor->id, 'location' => 'Pista principal',
            ]);
        }

        $families = [
            ['marta@example.com', 'Marta García', [['Lucía', 'Pérez García', '2015-04-12', 'clasico', 2], ['Pablo', 'Pérez García', '2017-09-03', 'linea', 1]]],
            ['jorge@example.com', 'Jorge Martín', [['Jorge', 'Martín', '1988-02-20', 'linea', 1, true]]],
            ['ana@example.com', 'Ana López', [['Sara', 'Ruiz López', '2014-01-30', 'clasico', 1]]],
            ['carlos@example.com', 'Carlos Díaz', [['Carlos', 'Díaz Romero', '1992-06-11', 'clasico', 1, true]]],
        ];
        foreach ($families as $i => [$email, $name, $kids]) {
            $user = User::forVerifiedEmail($email, $name);
            $user->update(['phone' => '600 00 0'.$i.'00', 'stripe_pm_id' => 'pm_demo', 'card_brand' => 'visa', 'card_last4' => '4242', 'card_exp' => '12/2029']);
            $students = [];
            foreach ($kids as $k) {
                $s = Student::create(['guardian_id' => $user->id, 'is_self' => ! empty($k[5]), 'first_name' => $k[0], 'last_name' => $k[1],
                    'birthdate' => $k[2], 'modality' => $k[3], 'status' => 'pending_payment', 'email' => ! empty($k[5]) ? $email : null]);
                $billing->subscribe($s, $k[4], $i === 1 ? 'trimestral' : 'mensual');
                $students[] = $s;
            }
            $payment = $billing->createSignupPayment($user, $students, true);
            if ($i < 3) {
                $billing->markPaid($payment, null, 'visa');
            }
        }

        // Asignar grupos a los primeros
        foreach (Student::where('status', 'trial')->get() as $n => $s) {
            if ($n === 3) {
                $s->update(['trial_session_id' => $groups[0]->sessionOn(today()->next(1))->id]);

                continue;
            }
            $match = collect($groups)->where('modality', $s->modality)->take($s->subscription->weekly);
            $s->groups()->sync($match->mapWithKeys(fn ($g) => [$g->id => ['since' => today()->toDateString()]])->all());
            $s->update(['status' => 'active', 'level_id' => $match->first()->level_id ?? $levels[0]->id]);
        }
    }
}
