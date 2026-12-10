<?php

namespace Tests\Feature;

use App\Models\Level;
use App\Models\Price;
use App\Models\Student;
use App\Models\User;
use App\Services\StudentImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Writer\XLSX\Writer;
use Tests\TestCase;

class ImportTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-10 10:00:00');
        $this->admin = User::create(['email' => 'admin@example.com', 'name' => 'Admin', 'role' => 'admin']);
        Level::create(['name' => 'Básico', 'position' => 1]);
        Price::query()->delete();
        Price::create(['modality' => 'linea', 'weekly' => 1, 'period' => 'mensual', 'amount_cents' => 5000]);
    }

    public function test_charge_day_moves_to_the_next_fifth(): void
    {
        $d = fn ($s) => StudentImporter::chargeDay($s ? Carbon::parse($s) : null)->toDateString();

        $this->assertSame('2027-01-05', $d(null));
        $this->assertSame('2027-01-05', $d('2026-12-11'));   // ya pasado el 5 de diciembre
        $this->assertSame('2027-01-05', $d('2026-12-29'));
        $this->assertSame('2027-01-05', $d('2027-01-05'));
        $this->assertSame('2027-02-05', $d('2027-01-07'));
        $this->assertSame('2027-04-05', $d('2027-03-30'));   // trimestral: el 5 siguiente
        $this->assertSame('2027-11-05', $d('2027-10-07'));
    }

    public function test_template_downloads_with_instructions(): void
    {
        $res = $this->actingAs($this->admin)->get('/admin/alumnos/importar/plantilla.xlsx')->assertOk();
        $rows = StudentImporter::readXlsx($res->baseResponse->getFile()->getPathname());

        $this->assertCount(2, $rows);
        $this->assertArrayHasKey('Email de acceso', $rows[0]);
        $reader = new Reader;
        $reader->open($res->baseResponse->getFile()->getPathname());
        $names = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            $names[] = $sheet->getName();
        }
        $reader->close();
        $this->assertSame(['Alumnos', 'Instrucciones'], $names);
    }

    public function test_upload_preview_and_import_without_emails(): void
    {
        Mail::fake();
        Notification::fake();
        $file = $this->xlsx([
            ['Nombre', 'Apellidos', 'Email de acceso', 'Modalidad', 'Estado', 'Pago', 'Cuota (€)', 'Próximo cobro', 'Nivel', 'Contacto: nombre', 'Tipo de documento', 'Número de documento'],
            ['Lucía', 'García', 'familia@example.com', 'Clásico', 'Activo', 'Trimestral', '138,00', '30/03/2027', 'básico', 'Ana', 'DNI', '12345678-z'],
            ['Pablo', 'García', 'familia@example.com', 'En línea', 'Activo', '', '', '', '', '', '', ''],
            ['Sin', 'Email', '', 'Clásico', 'Activo', '', '', '', '', '', '', ''],
            ['Rosa', 'Baja', 'rosa@example.com', 'Tradicional', 'Baja', '', '', '', 'Experto', '', '', ''],
        ]);

        $page = $this->actingAs($this->admin)->post('/admin/alumnos/importar', ['file' => $file])->assertOk()
            ->assertSee('alumnos listos', false)->assertSee('Falta el email de acceso.')->assertSee('El nivel «Experto» no existe');
        preg_match('/name="id" value="([^"]+)"/', $page->getContent(), $m);
        $this->assertSame(0, Student::count(), 'La revisión no guarda nada');

        $this->actingAs($this->admin)->post('/admin/alumnos/importar/confirmar', ['id' => $m[1]])
            ->assertRedirect('/admin/alumnos?estado=todos&etiqueta=Importado')->assertSessionHas('import_skipped');

        $this->assertSame(2, Student::count());
        $this->assertSame(1, User::where('email', 'familia@example.com')->count());
        $lucia = Student::where('first_name', 'Lucía')->first();
        $this->assertTrue($lucia->hasTag('Importado'));
        $this->assertSame('Básico', $lucia->level->name);
        $this->assertSame('12345678Z', $lucia->document_number);
        $this->assertSame('Ana', $lucia->contact_first_name);
        $sub = $lucia->subscription;
        $this->assertSame(13800, $sub->amount_cents);
        $this->assertSame('manual', $sub->billing_mode);
        $this->assertSame('2027-04-05', $sub->next_charge_on->toDateString());
        $pablo = Student::where('first_name', 'Pablo')->first()->subscription;
        $this->assertSame('2027-01-05', $pablo->next_charge_on->toDateString());
        $this->assertSame(5000, $pablo->amount_cents);
        $this->assertSame('mensual', $pablo->period);

        Mail::assertNothingSent();
        Mail::assertNothingQueued();
        Notification::assertNothingSent();

        // El mismo id no sirve dos veces.
        $this->actingAs($this->admin)->post('/admin/alumnos/importar/confirmar', ['id' => $m[1]])->assertRedirect('/admin/alumnos/importar');
        $this->assertSame(2, Student::count());
    }

    public function test_only_admins_can_import(): void
    {
        $member = User::create(['email' => 'socio@example.com', 'name' => 'Socio', 'role' => 'member']);
        $this->actingAs($member)->get('/admin/alumnos/importar')->assertStatus(403);
    }

    private function xlsx(array $rows): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'imp').'.xlsx';
        $w = new Writer;
        $w->openToFile($path);
        foreach ($rows as $r) {
            $w->addRow(Row::fromValues($r));
        }
        $w->close();

        return new UploadedFile($path, 'alumnos.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }
}
