<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const SOFT = ['students', 'class_groups', 'holidays', 'levels', 'passkeys'];

    public function up(): void
    {
        foreach (self::SOFT as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->softDeletes());
        }

        Schema::table('students', function (Blueprint $t) {
            $t->string('document_type', 12)->nullable();      // dni · nie · pasaporte · otro
            $t->string('document_number', 30)->nullable();
            $t->string('gender', 12)->nullable();             // femenino · masculino · otro
            $t->date('enrolled_on')->nullable();              // fecha de alta
            $t->string('contact_first_name', 80)->nullable(); // persona de contacto
            $t->string('contact_last_name', 120)->nullable();
            $t->string('contact_phone', 30)->nullable();
            $t->json('tags')->nullable();                     // etiquetas: ["Importado"]
            $t->string('external_ref', 60)->nullable()->index(); // id en otra plataforma
        });
    }

    public function down(): void
    {
        Schema::table('students', fn (Blueprint $t) => $t->dropColumn(['document_type', 'document_number', 'gender', 'enrolled_on',
            'contact_first_name', 'contact_last_name', 'contact_phone', 'tags', 'external_ref']));
        foreach (self::SOFT as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->dropSoftDeletes());
        }
    }
};
