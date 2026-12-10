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
            $t->string('code', 30)->nullable()->index();   // lo que escribe la familia; vacío si solo lo asigna el equipo
            $t->unsignedInteger('max_uses')->nullable();    // cuántos alumnos pueden usarlo; vacío = sin límite
        });
        // Quién ha usado cada descuento: un alumno no repite código y los usos se cuentan por alumno.
        Schema::create('discount_uses', function (Blueprint $t) {
            $t->id();
            $t->foreignId('discount_id')->constrained()->cascadeOnDelete();
            $t->foreignId('student_id')->nullable()->constrained()->nullOnDelete();
            $t->string('source', 12)->default('team');      // team: lo puso el equipo · signup: en la inscripción · app: desde la app
            $t->timestamp('created_at')->nullable();
            $t->index(['discount_id', 'student_id']);
        });
        // Los que ya lo tienen cuentan como usos (los descuentos que existían los asigna el equipo: no tienen código).
        foreach (DB::table('subscriptions')->whereNotNull('discount_id')->get(['discount_id', 'student_id']) as $row) {
            if (DB::table('discounts')->where('id', $row->discount_id)->exists()) {
                DB::table('discount_uses')->insert(['discount_id' => $row->discount_id, 'student_id' => $row->student_id, 'source' => 'team', 'created_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('discount_uses');
        Schema::table('discounts', fn (Blueprint $t) => $t->dropColumn(['code', 'max_uses']));
    }
};
