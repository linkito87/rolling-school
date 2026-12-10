<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Avisos a varias cuentas: se preparan, se revisan y se envían por lotes.
        Schema::create('broadcasts', function (Blueprint $t) {
            $t->id();
            $t->string('kind', 12)->default('notice'); // notice: texto libre · card: enlace para guardar la tarjeta
            $t->string('subject', 190);
            $t->text('body')->nullable();
            $t->string('audience', 190);               // a quién, en palabras
            $t->string('status', 12)->default('draft'); // draft · sending · done
            $t->unsignedInteger('total')->default(0);
            $t->unsignedInteger('sent')->default(0);
            $t->unsignedInteger('failed')->default(0);
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('started_at')->nullable();
            $t->timestamp('finished_at')->nullable();
            $t->timestamps();
            $t->softDeletes();
        });
        Schema::create('broadcast_recipients', function (Blueprint $t) {
            $t->id();
            $t->foreignId('broadcast_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('status', 10)->default('pending'); // pending · sending · sent · failed
            $t->string('error', 250)->nullable();
            $t->timestamp('sent_at')->nullable();
            $t->unique(['broadcast_id', 'user_id']);
            $t->index(['broadcast_id', 'status']);
        });
        // Registro de todos los emails que salen de la plataforma.
        Schema::create('mail_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('email', 190)->index();
            $t->string('subject', 255);
            $t->string('kind', 20)->nullable();        // otp · notice · broadcast
            $t->boolean('test')->default(false);       // desviado por el modo test
            $t->timestamp('created_at')->useCurrent()->index();
        });
        // La actividad puede referirse a un alumno: es su historial.
        Schema::table('audit_logs', function (Blueprint $t) {
            $t->unsignedBigInteger('student_id')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('audit_logs', fn (Blueprint $t) => $t->dropColumn('student_id'));
        Schema::dropIfExists('mail_logs');
        Schema::dropIfExists('broadcast_recipients');
        Schema::dropIfExists('broadcasts');
    }
};
