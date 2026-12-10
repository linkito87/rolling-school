<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->string('login_link_hash', 64)->nullable()->unique();
            $t->timestamp('login_link_expires_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->dropUnique(['login_link_hash']);
            $t->dropColumn(['login_link_hash', 'login_link_expires_at']);
        });
    }
};
