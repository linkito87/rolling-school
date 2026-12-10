<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Tipos de descuento (Hermanos 10 %, Monitor 100 %…). Se aplican a mano a cada alumno.
        Schema::create('discounts', function (Blueprint $t) {
            $t->id();
            $t->string('name', 60);
            $t->unsignedTinyInteger('percent')->nullable();   // o porcentaje…
            $t->unsignedInteger('amount_cents')->nullable();  // …o importe fijo por cuota
            $t->timestamps();
            $t->softDeletes();
        });
        Schema::table('subscriptions', function (Blueprint $t) {
            $t->unsignedBigInteger('discount_id')->nullable()->index();
            $t->unsignedInteger('base_cents')->nullable();    // tarifa antes del descuento
            $t->date('discount_until')->nullable();           // último día con descuento (vacío: sin fin)
            $t->date('paused_until')->nullable();             // primer día del mes en que vuelve
            $t->string('pause_reason', 190)->nullable();
        });
        Schema::table('students', function (Blueprint $t) {
            $t->string('cancel_reason', 20)->nullable();      // clave de Student::LEAVE_REASONS
            $t->string('cancel_note', 190)->nullable();
            $t->date('cancelled_on')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('students', fn (Blueprint $t) => $t->dropColumn(['cancel_reason', 'cancel_note', 'cancelled_on']));
        Schema::table('subscriptions', fn (Blueprint $t) => $t->dropColumn(['discount_id', 'base_cents', 'discount_until', 'paused_until', 'pause_reason']));
        Schema::dropIfExists('discounts');
    }
};
