<?php

use App\Models\Broadcast;
use App\Services\Billing;
use App\Services\Broadcaster;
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

Artisan::command('school:send-broadcasts', function (Broadcaster $broadcaster) {
    $n = 0;
    foreach (Broadcast::where('status', 'sending')->get() as $b) {
        $n += $broadcaster->sendBatch($b, 25);
    }
    $this->info("Avisos enviados: $n");
})->purpose('Sigue enviando los avisos a familias que estén a medias');

// Plesk: tarea programada cada minuto con «php artisan schedule:run», o una vez al día con «php artisan billing:run».
Schedule::command('billing:run')->dailyAt('09:00')->withoutOverlapping();
Schedule::command('school:digest')->dailyAt('08:15')->withoutOverlapping();
Schedule::command('school:send-broadcasts')->everyMinute()->withoutOverlapping();
