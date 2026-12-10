<?php

namespace App\Console\Commands;

use App\Models\Level;
use App\Services\StudentImporter;
use DateTimeInterface;
use Illuminate\Console\Command;
use OpenSpout\Reader\XLSX\Reader;

/**
 * Importa los socios de Berrly a partir de dos exportaciones:
 *  - datos: una fila por socio con todos sus datos (nombre, apellidos, email, documento, contacto, nivel…)
 *  - suscripciones: bloques de 4 filas por suscripción activa (nombre, plan, importe, inicio/fin, último y siguiente cobro)
 * Los socios con suscripción quedan activos; el resto, de baja. No se envía ningún email.
 */
class ImportBerrly extends Command
{
    protected $signature = 'school:import-berrly {datos : Excel con los datos de los socios} {suscripciones : Excel con las suscripciones activas}
        {--dry : Solo muestra lo que haría} {--levels : Deja los niveles como en Berrly (Básico, Medio, Avanzado)}';

    protected $description = 'Importa socios y suscripciones exportados de Berrly (sin enviar emails)';

    private const COMPOUND = ['jose', 'maria', 'luis', 'angel', 'antonio', 'manuel', 'jesus', 'carmen', 'isabel', 'teresa', 'elena', 'pilar', 'dolores', 'carlos', 'miguel', 'ignacio', 'javier', 'eugenia', 'victoria', 'cristina', 'jose maria'];

    public function handle(StudentImporter $importer): int
    {
        $levels = ['Básico', 'Medio', 'Avanzado'];
        if ($this->option('levels') && ! $this->option('dry')) {
            foreach ($levels as $i => $name) {
                $l = Level::withTrashed()->get()->first(fn ($l) => StudentImporter::norm($l->name) === StudentImporter::norm($name)) ?? new Level(['name' => $name]);
                $l->fill(['name' => $name, 'position' => $i + 1])->save();
                if ($l->trashed()) {
                    $l->restore();
                }
            }
            $gone = Level::whereNotIn('name', $levels)->get();
            $gone->each->delete();
            $this->info('Niveles: '.implode(', ', $levels).($gone->isNotEmpty() ? ' (eliminados: '.$gone->pluck('name')->join(', ').')' : ''));
        }

        $people = $this->people($this->argument('datos'));
        $subs = $this->subscriptions($this->argument('suscripciones'));
        $this->line(count($people).' socios en datos · '.count($subs).' suscripciones activas');

        $missing = array_diff(array_keys($subs), array_keys($people));
        foreach ($missing as $k) {
            $this->warn('Suscripción sin datos del socio: '.$subs[$k]['name']);
        }

        $rows = [];
        $line = 1;
        foreach ($people as $key => $p) {
            $line++;
            $s = $subs[$key] ?? null;
            $contact = $this->contact($p['contact'], $p['first'].' '.$p['last']);
            $rows[] = $importer->normalize([
                'first_name' => $p['first'], 'last_name' => $p['last'], 'birthdate' => $p['birth'], 'gender' => $p['gender'],
                'document_type' => $p['doc_type'], 'document_number' => $p['doc'], 'email' => $p['email'],
                'phone' => $p['mobile'] ?: $p['phone'], 'address' => $p['address'], 'modality' => $p['modality'] ?: 'Tradicional',
                'level' => $this->option('levels') || $this->option('dry') ? ($p['level'] ?: null) : (Level::where('name', $p['level'])->exists() ? $p['level'] : null),
                'enrolled_on' => $p['since'], 'status' => $s ? 'Activo' : 'Baja',
                'weekly' => $s['weekly'] ?? 1, 'period' => $s['period'] ?? 'mensual', 'amount' => $s['amount'] ?? null,
                'next_charge_on' => $s['next'] ?? null, 'ends_on' => $s['end'] ?? null, 'billing_mode' => 'manual',
                'contact_first_name' => $contact[0], 'contact_last_name' => $contact[1], 'contact_phone' => $contact[0] ? $p['contact_phone'] : null,
                'notes' => trim('Importado de Berrly (nº '.$p['ref'].'). Pagaba: '.($p['pay'] ?: '—').'.'),
                'external_ref' => 'berrly:'.$p['ref'], 'account_name' => $contact[0] ? trim($contact[0].' '.$contact[1]) : null,
            ], $line);
        }

        $ok = array_filter($rows, fn ($r) => ! $r['errors']);
        $this->table(['Alumno', 'Email', 'Estado', 'Plan', 'Cuota', 'Próximo cobro', 'Fin', 'Nivel', 'Contacto', 'Problemas'], array_map(fn ($r) => [
            $r['data']['first_name'].' '.$r['data']['last_name'], $r['data']['email'], $r['data']['status'],
            $r['data']['status'] === 'active' ? $r['data']['period'] : '', $r['data']['amount_cents'] !== null ? number_format($r['data']['amount_cents'] / 100, 2, ',', '.') : '',
            $r['data']['next_charge_on'], $r['data']['ends_on'], $r['data']['level_id'] ? Level::find($r['data']['level_id'])?->name : '',
            trim($r['data']['contact_first_name'].' / '.$r['data']['contact_last_name'], ' /'), implode(' ', $r['errors']),
        ], $rows));
        $this->line(count($ok).' listos · '.(count($rows) - count($ok)).' con problemas · activos: '.count(array_filter($ok, fn ($r) => $r['data']['status'] === 'active')));

        if ($this->option('dry')) {
            $this->comment('Simulación: no se ha guardado nada.');

            return self::SUCCESS;
        }
        $res = $importer->import($rows, null, 'Berrly');
        $this->info($res['created'].' alumnos importados en '.$res['accounts'].' cuentas.');
        foreach ($res['skipped'] as $s) {
            $this->warn($s);
        }

        return self::SUCCESS;
    }

    /** @return array<string, array> clave = nombre completo normalizado */
    private function people(string $path): array
    {
        $rows = $this->sheet($path);
        $head = array_map(fn ($h) => StudentImporter::norm((string) $h), array_shift($rows));
        $col = fn (string $name, int $nth = 0) => array_keys($head, StudentImporter::norm($name))[$nth] ?? null;
        $get = fn (array $r, ?int $i) => $i === null ? null : (is_string($r[$i] ?? null) ? trim($r[$i]) : ($r[$i] ?? null));
        $out = [];
        foreach ($rows as $r) {
            $first = $get($r, $col('Nombre'));
            $last = $get($r, $col('Apellidos'));
            if (! $first && ! $last) {
                continue;
            }
            $out[$this->key($first.' '.$last)] = [
                'first' => $first, 'last' => $last, 'birth' => $get($r, $col('Cumpleaños')) ?: null,
                'phone' => (string) $get($r, $col('Teléfono')), 'mobile' => (string) $get($r, $col('Teléfono - Móvil')),
                'email' => $get($r, $col('Email')), 'address' => $get($r, $col('Dirección')), 'pay' => $get($r, $col('Métodos de pago')),
                'ref' => (string) $get($r, $col('Núm. de inscripción')), 'doc' => (string) $get($r, $col('Número de documento')),
                'doc_type' => $get($r, $col('Tipo de documento')), 'gender' => $get($r, $col('Género')), 'since' => $get($r, $col('Fecha de alta')) ?: null,
                'contact' => (string) $get($r, $col('Nombre de la persona de contacto')),
                'contact_phone' => (string) $get($r, $col('Teléfono de la persona de contacto')),
                'level' => $get($r, $col('Nivel')), 'modality' => $get($r, $col('Tipo de patinaje')),
            ];
        }

        return $out;
    }

    /** @return array<string, array> clave = nombre completo normalizado */
    private function subscriptions(string $path): array
    {
        $rows = $this->sheet($path);
        array_shift($rows);
        $out = [];
        for ($i = 0; $i < count($rows); $i += 4) {
            $b = array_slice($rows, $i, 4);
            $name = trim((string) ($b[0][1] ?? ''));
            if ($name === '') {
                continue;
            }
            $plan = (string) ($b[0][2] ?? '');
            $price = str_replace("\u{a0}", ' ', (string) ($b[1][2] ?? ''));
            preg_match('/([\d.,]+)\s*€/', $price, $m);
            $date = fn ($v) => $v instanceof DateTimeInterface ? $v->format('d/m/Y') : null;
            $out[$this->key($name)] = [
                'name' => $name, 'weekly' => preg_match('/(\d+)\s*clase/i', $plan, $w) ? (int) $w[1] : 1,
                'period' => str_contains($price, '3 meses') ? 'trimestral' : (str_contains(mb_strtolower($price), 'año') ? 'anual' : 'mensual'),
                'amount' => $m[1] ?? null, 'last' => $date($b[2][4] ?? null), 'next' => $date($b[3][4] ?? null), 'end' => $date($b[3][3] ?? null),
            ];
        }

        return $out;
    }

    /** Separa «Nombre Apellido1 Apellido2» de la persona de contacto. Si es el propio alumno, no hay contacto. */
    private function contact(string $full, string $student): array
    {
        $full = trim(preg_replace('/\s+/u', ' ', $full));
        if ($full === '' || str_starts_with($this->key($student), $this->key($full))) {
            return [null, null];
        }
        $parts = explode(' ', $full);
        $n = 1;
        if (count($parts) >= 2 && mb_strlen(rtrim($parts[0], '.')) === 1) {
            $n = count($parts) >= 3 ? 2 : count($parts);
        } elseif (count($parts) >= 3 && in_array(StudentImporter::norm($parts[1]), self::COMPOUND, true)) {
            $n = 2;
        }

        return [implode(' ', array_slice($parts, 0, $n)), implode(' ', array_slice($parts, $n)) ?: null];
    }

    private function key(string $name): string
    {
        return StudentImporter::norm($name);
    }

    private function sheet(string $path): array
    {
        $reader = new Reader;
        $reader->open($path);
        $rows = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = $row->toArray();
            }
            break;
        }
        $reader->close();

        return $rows;
    }
}
