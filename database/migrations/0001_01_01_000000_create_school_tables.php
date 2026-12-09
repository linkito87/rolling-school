<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Personas con acceso: titulares/tutores (pagan), monitores y administradores. Se identifican por email.
        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->string('email', 190)->unique();
            $t->string('name', 120)->nullable();
            $t->string('phone', 30)->nullable();
            $t->string('tax_id', 20)->nullable();
            $t->string('address', 190)->nullable();
            $t->string('role', 16)->default('member'); // member · monitor · admin
            $t->string('stripe_customer_id', 64)->nullable();
            $t->string('stripe_pm_id', 64)->nullable();
            $t->string('card_brand', 20)->nullable();
            $t->string('card_last4', 4)->nullable();
            $t->string('card_exp', 7)->nullable();
            $t->rememberToken();
            $t->timestamp('last_login_at')->nullable();
            $t->timestamps();
        });

        Schema::create('otp_codes', function (Blueprint $t) {
            $t->id();
            $t->string('email', 190)->index();
            $t->string('code_hash', 64);
            $t->unsignedTinyInteger('attempts')->default(0);
            $t->timestamp('expires_at');
            $t->timestamp('used_at')->nullable();
            $t->string('ip', 45)->nullable()->index();
            $t->timestamps();
        });

        Schema::create('login_tokens', function (Blueprint $t) {
            $t->id();
            $t->string('token_hash', 64)->unique();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->timestamp('expires_at');
            $t->timestamp('used_at')->nullable();
        });

        Schema::create('sessions', function (Blueprint $t) {
            $t->string('id')->primary();
            $t->foreignId('user_id')->nullable()->index();
            $t->string('ip_address', 45)->nullable();
            $t->text('user_agent')->nullable();
            $t->longText('payload');
            $t->integer('last_activity')->index();
        });

        Schema::create('levels', function (Blueprint $t) {
            $t->id();
            $t->string('name', 60);
            $t->unsignedSmallInteger('position')->default(0);
            $t->timestamps();
        });

        // Tarifas: modalidad × clases por semana × periodo
        Schema::create('prices', function (Blueprint $t) {
            $t->id();
            $t->string('modality', 16);
            $t->unsignedTinyInteger('weekly');
            $t->string('period', 16);
            $t->unsignedInteger('amount_cents');
            $t->timestamps();
            $t->unique(['modality', 'weekly', 'period']);
        });

        // Clases semanales (grupos): lunes 18:00, patinaje clásico, nivel iniciación...
        Schema::create('class_groups', function (Blueprint $t) {
            $t->id();
            $t->string('modality', 16);
            $t->foreignId('level_id')->nullable()->constrained()->nullOnDelete();
            $t->unsignedTinyInteger('weekday'); // 1 = lunes … 7 = domingo
            $t->time('starts_at');
            $t->time('ends_at');
            $t->unsignedSmallInteger('capacity')->default(15);
            $t->foreignId('monitor_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('location', 80)->nullable();
            $t->boolean('active')->default(true);
            $t->timestamps();
        });

        // Alumnos. El titular (guardian) es quien accede y paga: el propio alumno si es adulto, o su tutor legal.
        Schema::create('students', function (Blueprint $t) {
            $t->id();
            $t->foreignId('guardian_id')->constrained('users')->cascadeOnDelete();
            $t->boolean('is_self')->default(false); // el alumno es el propio titular
            $t->string('first_name', 80);
            $t->string('last_name', 120);
            $t->date('birthdate')->nullable();
            $t->string('email', 190)->nullable();
            $t->string('phone', 30)->nullable();
            $t->string('modality', 16);
            $t->foreignId('level_id')->nullable()->constrained()->nullOnDelete();
            $t->string('status', 20)->default('pending_payment'); // pending_payment · trial · active · cancelled
            $t->unsignedBigInteger('trial_session_id')->nullable();
            $t->text('notes')->nullable();
            $t->text('health_notes')->nullable();
            $t->boolean('image_consent')->default(false);
            $t->timestamps();
            $t->index(['status', 'modality']);
        });

        Schema::create('class_group_student', function (Blueprint $t) {
            $t->foreignId('class_group_id')->constrained()->cascadeOnDelete();
            $t->foreignId('student_id')->constrained()->cascadeOnDelete();
            $t->date('since')->nullable();
            $t->primary(['class_group_id', 'student_id']);
        });

        // Una suscripción por alumno
        Schema::create('subscriptions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('student_id')->unique()->constrained()->cascadeOnDelete();
            $t->unsignedTinyInteger('weekly');
            $t->string('period', 16);
            $t->unsignedInteger('amount_cents'); // importe de cada periodo
            $t->string('status', 16)->default('incomplete'); // incomplete · active · past_due · paused · cancelled
            $t->date('current_period_start')->nullable();
            $t->date('current_period_end')->nullable();
            $t->date('next_charge_on')->nullable();
            $t->date('ends_on')->nullable(); // baja programada
            $t->timestamps();
            $t->index(['status', 'next_charge_on']);
        });

        // Cobros. Un cobro puede incluir varias líneas (p. ej. matrícula + prorrata de dos hermanos).
        Schema::create('payments', function (Blueprint $t) {
            $t->id();
            $t->string('token', 40)->unique();
            $t->string('number', 20)->nullable()->unique(); // nº de recibo, al cobrarse
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('kind', 16); // signup · renewal · manual
            $t->unsignedInteger('amount_cents');
            $t->string('status', 16)->default('pending'); // pending · paid · failed · refunded · void
            $t->string('method', 30)->nullable();
            $t->string('stripe_payment_intent', 64)->nullable()->index();
            $t->unsignedTinyInteger('attempts')->default(0);
            $t->timestamp('last_attempt_at')->nullable();
            $t->string('failure_message', 255)->nullable();
            $t->timestamp('paid_at')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['status', 'kind']);
        });

        Schema::create('payment_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('payment_id')->constrained()->cascadeOnDelete();
            $t->foreignId('student_id')->nullable()->constrained()->nullOnDelete();
            $t->string('kind', 16); // enrollment · prorata · period · other
            $t->string('description', 190);
            $t->integer('amount_cents');
            $t->date('period_start')->nullable();
            $t->date('period_end')->nullable();
        });

        // Cada clase concreta en una fecha
        Schema::create('class_sessions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('class_group_id')->constrained()->cascadeOnDelete();
            $t->date('date');
            $t->boolean('cancelled')->default(false);
            $t->timestamps();
            $t->unique(['class_group_id', 'date']);
        });

        Schema::create('attendances', function (Blueprint $t) {
            $t->id();
            $t->foreignId('class_session_id')->constrained()->cascadeOnDelete();
            $t->foreignId('student_id')->constrained()->cascadeOnDelete();
            $t->string('kind', 12); // regular · recovery · trial · extra
            $t->foreignId('checked_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('checked_at');
            $t->unique(['class_session_id', 'student_id']);
        });

        // Clases que el alumno avisa que no hará, y su recuperación
        Schema::create('absences', function (Blueprint $t) {
            $t->id();
            $t->foreignId('student_id')->constrained()->cascadeOnDelete();
            $t->foreignId('class_session_id')->constrained()->cascadeOnDelete();
            $t->date('recover_until');
            $t->foreignId('recovery_session_id')->nullable()->constrained('class_sessions')->nullOnDelete();
            $t->timestamps();
            $t->unique(['student_id', 'class_session_id']);
        });

        $now = now();
        DB::table('levels')->insert([
            ['name' => 'Iniciación', 'position' => 1, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Básico', 'position' => 2, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Intermedio', 'position' => 3, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Avanzado', 'position' => 4, 'created_at' => $now, 'updated_at' => $now],
        ]);
        // Tarifas iniciales orientativas: se ajustan en Admin → Tarifas.
        $base = ['clasico' => [1 => 45_00, 2 => 75_00], 'linea' => [1 => 45_00, 2 => 75_00]];
        foreach ($base as $modality => $byWeekly) {
            foreach ($byWeekly as $weekly => $monthly) {
                foreach (['mensual' => 1, 'trimestral' => 2.85, 'anual' => 10.5] as $period => $factor) {
                    DB::table('prices')->insert([
                        'modality' => $modality, 'weekly' => $weekly, 'period' => $period,
                        'amount_cents' => (int) (round($monthly * $factor / 100) * 100),
                        'created_at' => $now, 'updated_at' => $now,
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        foreach (['absences', 'attendances', 'class_sessions', 'payment_items', 'payments', 'subscriptions', 'class_group_student',
            'students', 'class_groups', 'prices', 'levels', 'sessions', 'login_tokens', 'otp_codes', 'users'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
