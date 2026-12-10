<?php

use App\Services\Billing;
use App\Services\TeamNotifier;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('billing:run', function (Billing $billing) {
    [$ok, $ko] = $billing->runRenewals();
    $this->info("Cobros correctos: $ok · fallidos: $ko");
})->purpose('Cobra las cuotas vencidas (día de cobro) y reintenta las fallidas');

Artisan::command('school:digest', function () {
    $this->info(TeamNotifier::digest() ? 'Resumen enviado.' : 'Nada que enviar.');
})->purpose('Envía al equipo el resumen diario de avisos');

// Plesk: tarea programada cada minuto con «php artisan schedule:run», o una vez al día con «php artisan billing:run».
Schedule::command('billing:run')->dailyAt('09:00')->withoutOverlapping();
Schedule::command('school:digest')->dailyAt('08:15')->withoutOverlapping();
