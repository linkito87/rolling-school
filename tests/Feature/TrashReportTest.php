<?php

namespace Tests\Feature;

use App\Models\Absence;
use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\Broadcast;
use App\Models\BroadcastRecipient;
use App\Models\ClassGroup;
use App\Models\ClassSession;
use App\Models\Discount;
use App\Models\Holiday;
use App\Models\Level;
use App\Models\Payment;
use App\Models\Student;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Papelera (recuperar lo eliminado) e informe de ingresos para la gestoría. */
class TrashReportTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $family;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Carbon::setTestNow('2026-12-10 10:00:00');
        $this->admin = User::create(['email' => 'admin@example.com', 'name' => 'Admin', 'role' => 'admin']);
        $this->family = User::create(['email' => 'familia@example.com', 'name' => 'Familia Pérez', 'role' => 'member', 'tax_id' => '12345678Z']);
    }

    private function payment(array $attrs, string $kind = 'period'): Payment
    {
        $p = Payment::create($attrs + ['token' => bin2hex(random_bytes(8)), 'user_id' => $this->family->id, 'kind' => 'renewal', 'status' => 'paid']);
        $p->items()->create(['kind' => $kind, 'amount_cents' => $p->amount_cents, 'description' => $kind === 'period' ? 'Cuota Lucía' : 'Matrícula Lucía']);

        return $p;
    }

    public function test_trash_lists_and_restores_everything_that_was_deleted(): void
    {
        $this->actingAs($this->admin)->get('/admin/papelera')->assertOk()->assertSee('La papelera está vacía');

        $kid = Student::create(['guardian_id' => $this->family->id, 'first_name' => 'Lucía', 'last_name' => 'Pérez', 'modality' => 'clasico', 'status' => 'cancelled']);
        $group = ClassGroup::create(['modality' => 'clasico', 'weekday' => 1, 'starts_at' => '18:00', 'ends_at' => '19:00', 'capacity' => 10, 'active' => true]);
        $other = ClassGroup::create(['modality' => 'clasico', 'weekday' => 2, 'starts_at' => '18:00', 'ends_at' => '19:00', 'capacity' => 10, 'active' => true]);
        $level = Level::create(['name' => 'Competición', 'position' => 9]);
        $discount = Discount::create(['name' => 'Hermanos', 'percent' => 10]);
        $draft = Broadcast::create(['kind' => 'notice', 'subject' => 'Exhibición de Navidad', 'body' => 'Hola', 'audience' => 'Todos', 'status' => 'draft', 'total' => 3]);
        $holiday = Holiday::create(['name' => 'Puente', 'starts_on' => '2026-12-14', 'ends_on' => '2026-12-14']);
        $past = Holiday::create(['name' => 'Ya pasó', 'starts_on' => '2026-11-02', 'ends_on' => '2026-11-02']);
        foreach ([$kid, $other, $level, $discount, $draft, $holiday, $past] as $m) {
            $m->delete();
        }
        $void = $this->payment(['amount_cents' => 5000, 'status' => 'void']);

        $this->actingAs($this->admin)->get('/admin/papelera')->assertOk()->assertSee('Lucía Pérez')->assertSee('Competición')->assertSee('Hermanos')
            ->assertSee('Exhibición de Navidad')->assertSee('Puente')->assertDontSee('Ya pasó')->assertSee('Pagos anulados')->assertSee('Reabrir');

        $post = fn (string $type, int $id) => $this->actingAs($this->admin)->post('/admin/papelera/'.$type.'/'.$id.'/restaurar');
        $post('alumnos', $kid->id)->assertRedirect('/admin/alumnos/'.$kid->id)->assertSessionHas('ok', fn ($m) => str_contains($m, 'Sigue de baja'));
        $this->assertSame('cancelled', Student::findOrFail($kid->id)->status);
        $post('clases', $other->id)->assertRedirect('/admin/clases/'.$other->id);
        $post('niveles', $level->id)->assertSessionHas('ok');
        $post('descuentos', $discount->id)->assertSessionHas('ok');
        $post('avisos', $draft->id)->assertRedirect('/admin/avisos/'.$draft->id);
        $this->assertNotNull(Level::find($level->id));
        $this->assertNotNull(Discount::find($discount->id));
        $this->assertSame('draft', Broadcast::findOrFail($draft->id)->status);

        // El festivo recuperado vuelve a dejar sin clase ese lunes.
        $post('festivos', $holiday->id)->assertSessionHas('ok', fn ($m) => str_contains($m, 'Puente'));
        $session = ClassSession::where('class_group_id', $group->id)->where('date', '2026-12-14')->firstOrFail();
        $this->assertTrue($session->cancelled);
        $this->assertSame($holiday->id, $session->holiday_id);

        // El pago anulado vuelve a estar pendiente; no se cobra ni se envía nada.
        $post('pagos', $void->id)->assertRedirect('/admin/pagos/'.$void->id)->assertSessionHas('ok', fn ($m) => str_contains($m, 'pendiente de cobro'));
        $this->assertSame('pending', $void->refresh()->status);
        Mail::assertNothingSent();

        $this->assertSame(7, AuditLog::whereIn('action', ['student.restore', 'group.restore', 'level.restore', 'discount.restore', 'broadcast.restore', 'holiday.restore', 'payment.reopen'])->count());
        $post('alumnos', $kid->id)->assertNotFound();
        $post('cosas', 1)->assertNotFound();
        $this->actingAs($this->admin)->get('/admin/papelera')->assertOk()->assertSee('La papelera está vacía');
    }

    public function test_everything_in_the_trash_can_be_deleted_for_good(): void
    {
        $level = Level::create(['name' => 'Competición', 'position' => 9]);
        $group = ClassGroup::create(['modality' => 'clasico', 'level_id' => $level->id, 'weekday' => 1, 'starts_at' => '18:00', 'ends_at' => '19:00', 'capacity' => 10, 'active' => true]);
        $kid = Student::create(['guardian_id' => $this->family->id, 'first_name' => 'Lucía', 'last_name' => 'Pérez', 'modality' => 'clasico', 'status' => 'cancelled', 'level_id' => $level->id]);
        $pablo = Student::create(['guardian_id' => $this->family->id, 'first_name' => 'Pablo', 'last_name' => 'Pérez', 'modality' => 'clasico', 'status' => 'active', 'level_id' => $level->id]);
        $kid->groups()->attach($group->id);
        $session = $group->sessionOn('2026-12-07');
        Attendance::create(['class_session_id' => $session->id, 'student_id' => $kid->id, 'kind' => 'regular', 'checked_at' => now()]);
        Absence::create(['student_id' => $kid->id, 'class_session_id' => $group->sessionOn('2026-11-30')->id, 'recover_until' => '2027-03-01']);
        $discount = Discount::create(['name' => 'Hermanos', 'percent' => 10]);
        Subscription::create(['student_id' => $kid->id, 'weekly' => 1, 'period' => 'monthly', 'amount_cents' => 5000, 'status' => 'cancelled']);
        $sub = Subscription::create(['student_id' => $pablo->id, 'weekly' => 1, 'period' => 'monthly', 'amount_cents' => 5000, 'status' => 'active']);
        $sub->setDiscount($discount);
        $draft = Broadcast::create(['kind' => 'notice', 'subject' => 'Exhibición de Navidad', 'body' => 'Hola', 'audience' => 'Todos', 'status' => 'draft', 'total' => 1]);
        $draft->recipients()->create(['user_id' => $this->family->id, 'status' => 'pending']);
        $holiday = Holiday::create(['name' => 'Puente', 'starts_on' => '2026-12-14', 'ends_on' => '2026-12-14']);
        $paid = $this->payment(['amount_cents' => 5000, 'paid_at' => '2026-10-05 09:00', 'method' => 'visa', 'number' => 'RS-2026-0001']);
        $paid->items()->update(['student_id' => $kid->id]);
        $owed = $this->payment(['amount_cents' => 5000, 'status' => 'pending']);
        $owed->items()->update(['student_id' => $kid->id]);
        $void = $this->payment(['amount_cents' => 4000, 'status' => 'void']);
        foreach ([$kid, $level, $discount, $draft, $holiday] as $m) {
            $m->delete();
        }

        $purge = fn (string $type, int $id) => $this->actingAs($this->admin)->from('/admin/papelera')->post('/admin/papelera/'.$type.'/'.$id.'/para-siempre');
        // Se dice antes qué se pierde, y lo que aún no se puede eliminar explica por qué.
        $this->actingAs($this->admin)->get('/admin/papelera')->assertOk()
            ->assertSee('tiene un cobro pendiente')->assertSee('lo conserva 1 alumno en alta')->assertSee('/admin/alumnos?descuento='.$discount->id, false)
            ->assertSee('Lo tenían 2 alumnos y 1 clase: se quedan sin nivel')->assertSee('que nunca llegó a cobrarse')->assertSee('No se puede deshacer ni recuperar');

        // Alumno: no mientras deba algo. Después se borra con su asistencia; los pagos de la cuenta se quedan.
        $purge('alumnos', $kid->id)->assertSessionHas('error');
        $owed->update(['status' => 'void']);
        $this->actingAs($this->admin)->get('/admin/papelera')->assertOk()->assertSee('su asistencia (1 día)');
        $purge('alumnos', $kid->id)->assertRedirect('/admin/papelera')->assertSessionHas('ok', fn ($m) => str_contains($m, 'Lucía Pérez eliminado para siempre') && str_contains($m, 'familia@example.com'));
        $this->assertNull(Student::withTrashed()->find($kid->id));
        $this->assertSame([0, 0, 0], [Attendance::count(), Absence::count(), Subscription::where('student_id', $kid->id)->count()]);
        $this->assertSame('paid', $paid->refresh()->status);
        $this->assertNull($paid->items()->first()->student_id);
        $this->assertSame('Cuota Lucía', $paid->items()->first()->description);

        // Nivel: quien lo tenía se queda sin nivel.
        $purge('niveles', $level->id)->assertSessionHas('ok', fn ($m) => str_contains($m, '1 alumno y 1 clase se quedan sin nivel'));
        $this->assertNull(Level::withTrashed()->find($level->id));
        $this->assertNull($pablo->refresh()->level_id);
        $this->assertNull($group->refresh()->level_id);

        // Descuento: no mientras lo conserve alguien en alta; su cuota no se toca sin que lo decida una persona.
        $purge('descuentos', $discount->id)->assertSessionHas('error');
        $this->assertSame(4500, $sub->refresh()->amount_cents);
        $sub->setDiscount(null);
        $purge('descuentos', $discount->id)->assertSessionHas('ok');
        $this->assertNull(Discount::withTrashed()->find($discount->id));

        // Borrador, festivo y cobros anulados. Un pago cobrado no se puede eliminar nunca.
        $purge('avisos', $draft->id)->assertSessionHas('ok');
        $this->assertSame([0, 0], [Broadcast::withTrashed()->count(), BroadcastRecipient::count()]);
        $purge('festivos', $holiday->id)->assertSessionHas('ok');
        $this->assertSame(0, Holiday::withTrashed()->count());
        $purge('pagos', $void->id)->assertSessionHas('ok', fn ($m) => str_contains($m, '40 €'));
        $purge('pagos', $owed->id)->assertSessionHas('ok');
        $purge('pagos', $paid->id)->assertNotFound();
        $this->assertSame([$paid->id], Payment::pluck('id')->all());

        // Solo desde la Papelera: lo que no está eliminado no se puede eliminar para siempre.
        $purge('alumnos', $pablo->id)->assertNotFound();
        $purge('cosas', 1)->assertNotFound();
        $this->actingAs($this->family)->post('/admin/papelera/alumnos/'.$pablo->id.'/para-siempre')->assertForbidden();
        Mail::assertNothingSent();
        $this->assertSame(7, AuditLog::whereIn('action', ['student.purge', 'level.purge', 'discount.purge', 'broadcast.purge', 'holiday.purge', 'payment.purge'])->count());
        $this->actingAs($this->admin)->get('/admin/actividad')->assertOk()->assertSee('Elimina un alumno para siempre')->assertSee('Elimina un nivel para siempre');
        $this->actingAs($this->admin)->get('/admin/papelera')->assertOk()->assertSee('La papelera está vacía');
    }

    public function test_income_report_by_month_method_and_concept(): void
    {
        $this->payment(['amount_cents' => 5000, 'paid_at' => '2026-10-05 09:00', 'method' => 'visa', 'number' => 'RS-2026-0001']);
        $this->payment(['amount_cents' => 2000, 'paid_at' => '2026-10-06 09:00', 'method' => 'efectivo', 'number' => 'RS-2026-0002'], 'enrollment');
        $this->payment(['amount_cents' => 5000, 'paid_at' => '2026-11-05 09:00', 'method' => 'visa', 'number' => 'RS-2026-0003',
            'refunded_cents' => 1000, 'refunded_at' => '2026-12-02 10:00', 'refund_reason' => 'Clase suspendida']);
        $this->payment(['amount_cents' => 9900, 'paid_at' => '2025-12-05 09:00', 'method' => 'visa', 'number' => 'RS-2025-0001']); // otro año
        $this->payment(['amount_cents' => 7700, 'status' => 'pending']);                                                     // sin cobrar

        $this->actingAs($this->admin)->get('/admin/informes?anio=2026')->assertOk()
            ->assertSee('Año 2026')->assertSee('120 €')->assertSee('110 €')->assertSee('Tarjeta')->assertSee('Efectivo')
            ->assertSee('Matrículas')->assertSee('Cuotas')->assertSee('Clase suspendida')->assertSee('Todos los recibos en PDF (3)')->assertDontSee('99 €');

        // Un trimestre y un mes.
        $this->actingAs($this->admin)->get('/admin/informes?anio=2026&periodo=t4')->assertOk()->assertSee('4.º trimestre')->assertSee('120 €');
        $this->actingAs($this->admin)->get('/admin/informes?anio=2026&periodo=12')->assertOk()->assertSee('Diciembre 2026')->assertSee('−10 €')->assertSee('No hay recibos');
        $this->actingAs($this->admin)->get('/admin/informes?anio=2026&periodo=xx')->assertOk()->assertSee('Año 2026');

        $this->actingAs($this->admin)->get('/admin/informes?anio=2026&export=xlsx')->assertOk()->assertHeader('content-disposition');
        $pdf = $this->actingAs($this->admin)->get('/admin/informes/recibos.pdf?anio=2026&periodo=10');
        $pdf->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
        $this->actingAs($this->admin)->from('/admin/informes')->get('/admin/informes/recibos.pdf?anio=2026&periodo=01')->assertRedirect('/admin/informes')->assertSessionHas('error');

        $this->actingAs($this->family)->get('/admin/informes')->assertForbidden();
        $this->actingAs($this->family)->get('/admin/papelera')->assertForbidden();
    }
}
