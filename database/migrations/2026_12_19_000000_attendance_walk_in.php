<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Recuperación que se gastó al marcar a un alumno que vino sin reserva: si se quita la marca, se le devuelve.
        Schema::table('attendances', function (Blueprint $t) {
            $t->foreignId('absence_id')->nullable()->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('attendances', function (Blueprint $t) {
            $t->dropConstrainedForeignId('absence_id');
        });
    }
};
