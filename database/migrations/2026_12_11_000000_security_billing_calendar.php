<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('passkeys', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('name', 80);
            $t->string('credential_id', 255)->unique();
            $t->text('public_key');
            $t->unsignedBigInteger('sign_count')->default(0);
            $t->timestamp('last_used_at')->nullable();
            $t->timestamps();
        });

        Schema::create('audit_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('action', 60)->index();
            $t->string('subject', 120)->nullable();
            $t->text('details')->nullable();
            $t->string('ip', 45)->nullable();
            $t->timestamp('created_at')->useCurrent()->index();
        });

        Schema::create('holidays', function (Blueprint $t) {
            $t->id();
            $t->date('starts_on')->index();
            $t->date('ends_on')->index();
            $t->string('name', 120);
            $t->timestamps();
        });

        Schema::table('payments', function (Blueprint $t) {
            $t->unsignedInteger('refunded_cents')->default(0);
            $t->timestamp('refunded_at')->nullable();
            $t->string('refund_reason', 250)->nullable();
            $t->foreignId('refunded_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('collected_by')->nullable()->constrained('users')->nullOnDelete();
        });

        Schema::table('subscriptions', function (Blueprint $t) {
            $t->string('billing_mode', 10)->default('card'); // card: tarjeta automática · manual: queda pendiente
        });

        Schema::table('class_sessions', function (Blueprint $t) {
            $t->string('cancel_reason', 250)->nullable();
            $t->timestamp('cancelled_at')->nullable();
            $t->unsignedBigInteger('holiday_id')->nullable()->index(); // cancelada por un festivo
        });

        Schema::table('class_groups', function (Blueprint $t) {
            $t->string('inactive_reason', 250)->nullable();
        });

        Schema::table('absences', function (Blueprint $t) {
            $t->boolean('by_school')->default(false); // la cancela la escuela: no cuenta en el límite mensual
        });
    }

    public function down(): void
    {
        Schema::table('absences', fn (Blueprint $t) => $t->dropColumn('by_school'));
        Schema::table('class_groups', fn (Blueprint $t) => $t->dropColumn('inactive_reason'));
        Schema::table('class_sessions', fn (Blueprint $t) => $t->dropColumn(['cancel_reason', 'cancelled_at', 'holiday_id']));
        Schema::table('subscriptions', fn (Blueprint $t) => $t->dropColumn('billing_mode'));
        Schema::table('payments', function (Blueprint $t) {
            $t->dropConstrainedForeignId('refunded_by');
            $t->dropConstrainedForeignId('collected_by');
            $t->dropColumn(['refunded_cents', 'refunded_at', 'refund_reason']);
        });
        Schema::dropIfExists('holidays');
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('passkeys');
    }
};
