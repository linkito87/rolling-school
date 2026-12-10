<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Lista de espera de una clase: alumnos que quieren cambiarse o gente que aún no es alumna.
        Schema::create('waitlist_entries', function (Blueprint $t) {
            $t->id();
            $t->foreignId('class_group_id')->constrained()->cascadeOnDelete();
            $t->foreignId('student_id')->nullable()->constrained()->nullOnDelete();
            $t->string('name', 120);
            $t->string('phone', 30)->nullable();
            $t->string('email', 190)->nullable();
            $t->string('note', 190)->nullable();
            $t->timestamp('notified_at')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->softDeletes();
        });

        // Quién da la clase un día concreto cuando no es su monitor habitual.
        Schema::table('class_sessions', function (Blueprint $t) {
            $t->foreignId('substitute_id')->nullable()->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('class_sessions', function (Blueprint $t) {
            $t->dropConstrainedForeignId('substitute_id');
        });
        Schema::dropIfExists('waitlist_entries');
    }
};
