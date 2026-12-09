<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Tarifas de rollingdance.com/escuela (IVA incl.), iguales para clásico y en línea.
 * Solo sustituye las orientativas: si una tarifa ya se cambió en el admin, se respeta.
 */
return new class extends Migration
{
    private const REAL = [
        1 => ['mensual' => 50_00, 'trimestral' => 138_00, 'anual' => 405_00],
        2 => ['mensual' => 92_00, 'trimestral' => 252_00, 'anual' => 745_00],
    ];

    public function up(): void
    {
        foreach (self::REAL as $weekly => $periods) {
            foreach ($periods as $period => $cents) {
                DB::table('prices')
                    ->where('weekly', $weekly)->where('period', $period)
                    ->whereColumn('updated_at', 'created_at')
                    ->update(['amount_cents' => $cents, 'updated_at' => now()->addSecond()]);
            }
        }
    }

    public function down(): void
    {
        // Sin vuelta atrás: las tarifas se gestionan desde el admin.
    }
};
