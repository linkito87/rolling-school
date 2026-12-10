<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('discounts', function (Blueprint $t) {
            $t->string('duration', 10)->default('forever');     // forever: todas las cuotas · once: solo el próximo cobro
            $t->unsignedInteger('times_used')->default(0);       // veces que se ha puesto a un alumno: si ya se usó, no se edita
        });
        // Los descuentos que ya tiene algún alumno cuentan como usados.
        foreach (DB::table('subscriptions')->whereNotNull('discount_id')->selectRaw('discount_id, count(*) as n')->groupBy('discount_id')->get() as $row) {
            DB::table('discounts')->where('id', $row->discount_id)->update(['times_used' => $row->n]);
        }
        Schema::table('subscriptions', function (Blueprint $t) {
            $t->string('next_period', 12)->nullable();           // forma de pago pedida para la siguiente renovación
        });
        Schema::table('users', function (Blueprint $t) {
            $t->timestamp('welcomed_at')->nullable();            // ya ha visto la bienvenida de la app
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('welcomed_at'));
        Schema::table('subscriptions', fn (Blueprint $t) => $t->dropColumn('next_period'));
        Schema::table('discounts', fn (Blueprint $t) => $t->dropColumn(['duration', 'times_used']));
    }
};
