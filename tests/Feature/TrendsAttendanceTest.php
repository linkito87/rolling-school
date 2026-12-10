<?php

namespace Tests\Feature;

use App\Models\Absence;
use App\Models\Attendance;
use App\Models\ClassGroup;
use App\Models\Student;
use App\Models\Subscription;
use App\Models\User;
use App\Services\AttendanceStats;
use App\Services\Trends;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Tendencias del Resumen (altas, bajas, ocupación) e informe de asistencia. */
class TrendsAttendanceTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $family;

    private ClassGroup $group;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-10 10:00:00'); // jueves
        $this->admin = User::create(['email' => 'admin@example.com', 'name' => 'Admin', 'role' => 'admin']);
        $this->family = User::create(['email' => 'familia@example.com', 'name' => 'Familia', 'role' => 'member', 'phone' => '600111222']);
        $this->group = ClassGroup::create(['modality' => 'clasico', 'weekday' => 1, 'starts_at' => '18:00', 'ends_at' => '19:00', 'capacity' => 2, 'active' => true]);
        $this->group->forceFill(['created_at' => '2026-09-01 09:00:00'])->save();
    }

    private function kid(string $name, array $attrs = []): Student
    {
        $s = Student::create($attrs + ['guardian_id' => $this->family->id, 'first_name' => $name, 'last_name' => 'Pérez', 'modality' => 'clasico', 'status' => 'active', 'enrolled_on' => '2026-09-10']);
        Subscription::create(['student_id' => $s->id, 'weekly' => 1, 'period' => 'mensual', 'amount_cents' => 5000, 'status' => 'active', 'billing_mode' => 'manual']);

        return $s;
    }

    public function test_dashboard_shows_joins_leaves_and_occupancy(): void
    {
        $a = $this->kid('Lucía');
        $this->kid('Pablo', ['enrolled_on' => '2026-11-03']);
        $this->kid('Sara', ['enrolled_on' => '2026-11-20', 'status' => 'cancelled', 'cancelled_on' => '2026-12-02']);
        $this->kid('Antiguo', ['enrolled_on' => '2024-01-10', 'status' => 'cancelled']); // baja sin fecha, alta fuera de rango
        $a->groups()->attach($this->group->id);
        $this->group->waitlist()->create(['name' => 'Carla']);

        $t = Trends::joinsAndLeaves();
        $this->assertCount(12, $t['months']);
        $byLabel = collect($t['months'])->keyBy('label');
        $this->assertSame([1, 0], [$byLabel['Septiembre 2026']['in'], $byLabel['Septiembre 2026']['out']]);
        $this->assertSame(2, $byLabel['Noviembre 2026']['in']);
        $this->assertSame([0, 1], [$byLabel['Diciembre 2026']['in'], $byLabel['Diciembre 2026']['out']]);
        $this->assertSame([3, 1, 1], [$t['in'], $t['out'], $t['undated']]);

        $occ = Trends::occupancy();
        $this->assertSame([1, 2, 50, 1], [$occ[0]['n'], $occ[0]['cap'], $occ[0]['pct'], $occ[0]['waiting']]);

        $this->actingAs($this->admin)->get('/admin')->assertOk()->assertSee('Altas y bajas por mes')->assertSee('Ocupación de las clases')
            ->assertSee('1 baja antigua no tiene fecha')->assertSee('1 libres · 1 en espera')->assertSee('charts.js')->assertSee('Ver en tabla');
    }

    public function test_attendance_counts_only_days_with_roll_taken(): void
    {
        [$a, $b, $c] = [$this->kid('Lucía'), $this->kid('Pablo'), $this->kid('Sara')];
        foreach ([$a, $b, $c] as $s) {
            $s->groups()->attach($this->group->id, ['since' => '2026-09-14']);
        }
        // Lunes 16, 23 y 30 de noviembre: se pasa lista. El 7 de diciembre, no. El 9 de noviembre, cancelada.
        foreach (['2026-11-16', '2026-11-23', '2026-11-30'] as $d) {
            $s = $this->group->sessionOn($d);
            Attendance::create(['class_session_id' => $s->id, 'student_id' => $a->id, 'kind' => 'regular', 'checked_at' => now()]); // Lucía viene siempre
            if ($d === '2026-11-16') {
                Absence::create(['student_id' => $c->id, 'class_session_id' => $s->id, 'recover_until' => '2027-01-31']);            // Sara avisa un día
            }
        }
        $this->group->sessionOn('2026-11-09')->update(['cancelled' => true, 'cancel_reason' => 'Obras']);
        // Pablo vino por última vez el 26 de octubre.
        Attendance::create(['class_session_id' => $this->group->sessionOn('2026-10-26')->id, 'student_id' => $b->id, 'kind' => 'regular', 'checked_at' => now()]);

        $stats = AttendanceStats::build(4); // del 12 de noviembre al 9 de diciembre
        $class = $stats['classes'][0];
        $this->assertSame([4, 3], [$class['held'], $class['rolled']]);          // 16, 23, 30 y 7; lista en tres
        $this->assertSame([8, 3, 5, 1], [$class['expected'], $class['came'], $class['missed'], $class['excused']]);
        $this->assertSame(38, $class['pct']);

        $this->assertSame(['Pablo', 'Sara'], $stats['missing']->map(fn ($p) => $p['student']->first_name)->all());
        $this->assertSame([3, 2], $stats['missing']->pluck('missed')->all());
        $this->assertSame('2026-10-26', $stats['missing'][0]['last']->toDateString());
        // No vienen desde hace semanas: Sara (nunca) y Pablo (26 oct). Lucía, no.
        $this->assertSame(['Sara', 'Pablo'], $stats['away']->map(fn ($p) => $p['student']->first_name)->all());

        $this->actingAs($this->admin)->get('/admin/informes/asistencia?semanas=4')->assertOk()
            ->assertSee('Asistencia · últimas 4 semanas')->assertSee('38 %')->assertSee('3 de 4')->assertSee('Faltan sin avisar')
            ->assertSee('Pablo Pérez')->assertSee('Nunca ha venido')->assertSee('600111222')->assertSee('Ingresos');
        $this->actingAs($this->admin)->get('/admin/informes/asistencia?semanas=99')->assertOk()->assertSee('últimas 8 semanas');
        $this->actingAs($this->admin)->get('/admin/informes')->assertOk()->assertSee('/admin/informes/asistencia');
        $this->actingAs($this->family)->get('/admin/informes/asistencia')->assertForbidden();
    }

    public function test_attendance_ignores_paused_and_newly_enrolled_students(): void
    {
        $new = $this->kid('Nuevo');
        $new->groups()->attach($this->group->id, ['since' => '2026-12-01']);
        $paused = $this->kid('Pausado');
        $paused->groups()->attach($this->group->id, ['since' => '2026-09-14']);
        $paused->subscription->update(['status' => 'paused', 'paused_until' => '2027-02-01']);
        $regular = $this->kid('Lucía');
        $regular->groups()->attach($this->group->id, ['since' => '2026-09-14']);
        $s = $this->group->sessionOn('2026-11-30');
        Attendance::create(['class_session_id' => $s->id, 'student_id' => $regular->id, 'kind' => 'regular', 'checked_at' => now()]);

        $class = AttendanceStats::build(4)['classes'][0];
        $this->assertSame([1, 1, 0], [$class['expected'], $class['came'], $class['missed']]);
        $this->assertSame(100, $class['pct']);

        // Una clase creada hace poco no arrastra semanas en las que no existía.
        $this->group->forceFill(['created_at' => '2026-12-01 09:00:00'])->save();
        $this->assertSame(1, AttendanceStats::build(8)['classes'][0]['held']); // solo el lunes 7
    }
}
