<?php

namespace App\Services;

use App\Models\Level;
use App\Models\Price;
use App\Models\Student;
use App\Models\Subscription;
use App\Models\User;
use App\Support\Audit;
use DateTimeInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use OpenSpout\Reader\XLSX\Reader;
use Throwable;

/**
 * Importa alumnos desde un Excel (plantilla propia o datos de otra plataforma ya normalizados).
 * No envía ningún email: solo crea cuentas, alumnos y suscripciones, y los marca con la etiqueta «Importado».
 */
class StudentImporter
{
    public const TAG = 'Importado';

    private $levels = null;

    /** Columnas de la plantilla: clave => [título, obligatoria, ayuda]. */
    public const COLUMNS = [
        'first_name' => ['Nombre', true, 'Nombre del alumno.'],
        'last_name' => ['Apellidos', false, 'Apellidos del alumno. Si no los tienes, déjalo vacío y complétalo después.'],
        'birthdate' => ['Fecha de nacimiento', false, 'dd/mm/aaaa'],
        'gender' => ['Género', false, 'Femenino, Masculino u Otro.'],
        'document_type' => ['Tipo de documento', false, 'DNI, NIE, Pasaporte u Otro.'],
        'document_number' => ['Número de documento', false, ''],
        'email' => ['Email de acceso', true, 'Con el que entra en la app. Si es menor, el de su madre o padre. Hermanos con el mismo email quedan en la misma cuenta.'],
        'phone' => ['Teléfono', false, ''],
        'address' => ['Dirección', false, ''],
        'modality' => ['Modalidad', true, 'Clásico o En línea (también vale Tradicional).'],
        'level' => ['Nivel', false, 'Tiene que existir en Tarifas y condiciones. Vacío: sin nivel.'],
        'enrolled_on' => ['Fecha de alta', false, 'dd/mm/aaaa. Vacío: hoy.'],
        'status' => ['Estado', true, 'Activo o Baja.'],
        'weekly' => ['Clases por semana', false, '1 o 2. Vacío: 1.'],
        'period' => ['Pago', false, 'Mensual, Trimestral o Anual. Vacío: Mensual.'],
        'amount' => ['Cuota (€)', false, 'Lo que paga en cada cobro. Vacío: la tarifa actual.'],
        'next_charge_on' => ['Próximo cobro', false, 'dd/mm/aaaa. Se pasa al día 5 siguiente (p. ej. 30/03 → 05/04). Vacío: el día 5 del mes que viene.'],
        'ends_on' => ['Fin de la suscripción', false, 'dd/mm/aaaa, solo si no se renueva.'],
        'billing_mode' => ['Forma de cobro', false, 'Manual (efectivo o transferencia) o Tarjeta. Vacío: Manual.'],
        'contact_first_name' => ['Contacto: nombre', false, 'Persona de contacto (p. ej. madre o padre).'],
        'contact_last_name' => ['Contacto: apellidos', false, ''],
        'contact_phone' => ['Contacto: teléfono', false, ''],
        'notes' => ['Notas', false, 'Notas internas.'],
    ];

    /* ---------------- Lectura ---------------- */

    /** Lee la primera hoja: devuelve filas como [título de columna => valor]. */
    public static function readXlsx(string $path): array
    {
        $reader = new Reader;
        $reader->open($path);
        $rows = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            $head = null;
            foreach ($sheet->getRowIterator() as $row) {
                $values = $row->toArray();
                if ($head === null) {
                    $head = array_map(fn ($v) => trim((string) $v), $values);

                    continue;
                }
                if (! array_filter($values, fn ($v) => $v !== null && trim((string) ($v instanceof DateTimeInterface ? 'x' : $v)) !== '')) {
                    continue;
                }
                $rows[] = array_combine($head, array_pad(array_slice($values, 0, count($head)), count($head), null));
            }
            break;
        }
        $reader->close();

        return $rows;
    }

    /** Pasa filas de la plantilla (por título) a filas normalizadas. */
    public function fromTemplate(array $rows): array
    {
        $byTitle = [];
        foreach (self::COLUMNS as $key => [$title]) {
            $byTitle[self::norm($title)] = $key;
        }
        $out = [];
        foreach ($rows as $i => $row) {
            $data = [];
            foreach ($row as $title => $value) {
                if ($key = $byTitle[self::norm((string) $title)] ?? null) {
                    $data[$key] = $value;
                }
            }
            $out[] = $this->normalize($data, $i + 2);
        }

        return $out;
    }

    /**
     * Normaliza y valida una fila. Devuelve los datos listos para importar y sus errores.
     *
     * @return array{line: int, data: array, errors: string[]}
     */
    public function normalize(array $d, int $line): array
    {
        $errors = [];
        $str = fn ($k, $max = 190) => ($v = trim(preg_replace('/\s+/u', ' ', (string) ($d[$k] ?? '')))) === '' ? null : mb_substr($v, 0, $max);

        $first = $str('first_name', 80);
        $last = $str('last_name', 120);
        if (! $first) {
            $errors[] = 'Falta el nombre.';
        }
        $email = mb_strtolower((string) $str('email'));
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = $email ? 'El email «'.$email.'» no es válido.' : 'Falta el email de acceso.';
        }

        $modality = self::pick($d['modality'] ?? null, ['clasico' => ['clasico', 'tradicional', 'quad', 'patines clasicos'], 'linea' => ['en linea', 'linea', 'inline', 'roller']]);
        if (! $modality) {
            $errors[] = 'Modalidad desconocida: «'.($d['modality'] ?? '').'» (usa Clásico o En línea).';
        }
        $status = self::pick($str('status') ?? 'activo', ['active' => ['activo', 'activa', 'alta', 'active'], 'cancelled' => ['baja', 'de baja', 'inactivo', 'cancelado']]);
        if (! $status) {
            $errors[] = 'Estado desconocido: «'.$d['status'].'» (usa Activo o Baja).';
        }

        $gender = self::pick($d['gender'] ?? null, ['femenino' => ['femenino', 'mujer', 'f'], 'masculino' => ['masculino', 'hombre', 'm'], 'otro' => ['otro', 'no binario']]);
        $docType = self::pick($d['document_type'] ?? null, ['dni' => ['dni', 'nif'], 'nie' => ['nie'], 'pasaporte' => ['pasaporte', 'passport'], 'otro' => ['otro', 'other']]);
        $docNumber = $str('document_number', 30) ? mb_strtoupper(str_replace([' ', '-', '.'], '', $str('document_number', 30))) : null;
        if ($docType === 'dni' && $docNumber && preg_match('/^[XYZ]/', $docNumber)) {
            $docType = 'nie';
        }
        if ($docNumber && ! $docType) {
            $docType = preg_match('/^[XYZ]\d{7}[A-Z]$/', $docNumber) ? 'nie' : (preg_match('/^\d{8}[A-Z]$/', $docNumber) ? 'dni' : 'otro');
        }

        $birth = self::date($d['birthdate'] ?? null, $errors, 'fecha de nacimiento');
        $enrolled = self::date($d['enrolled_on'] ?? null, $errors, 'fecha de alta') ?? today();
        $next = self::date($d['next_charge_on'] ?? null, $errors, 'próximo cobro');
        $ends = self::date($d['ends_on'] ?? null, $errors, 'fin de la suscripción');

        $levelId = null;
        if ($levelName = $str('level', 60)) {
            $level = ($this->levels ??= Level::all())->first(fn (Level $l) => self::norm($l->name) === self::norm($levelName));
            $level ? $levelId = $level->id : $errors[] = 'El nivel «'.$levelName.'» no existe (créalo en Tarifas y condiciones).';
        }

        $weekly = (int) ($str('weekly') ?? 1);
        if (! in_array($weekly, [1, 2], true)) {
            $errors[] = 'Clases por semana debe ser 1 o 2.';
        }
        $period = self::pick($str('period') ?? 'mensual', ['mensual' => ['mensual', 'mes', 'una vez al mes'], 'trimestral' => ['trimestral', 'trimestre', 'cada 3 meses'], 'anual' => ['anual', 'año', 'ano', 'una vez al ano']]);
        if (! $period) {
            $errors[] = 'Pago desconocido: «'.$d['period'].'» (usa Mensual, Trimestral o Anual).';
        }
        $amount = null;
        if (($raw = $str('amount')) !== null) {
            $num = str_replace(['€', ' ', "\u{a0}"], '', $raw);
            $num = str_contains($num, ',') ? str_replace(['.', ','], ['', '.'], $num) : $num;
            is_numeric($num) && (float) $num >= 0 ? $amount = (int) round((float) $num * 100) : $errors[] = 'La cuota «'.$raw.'» no es un importe.';
        }
        if ($status === 'active' && $amount === null && $modality && $period) {
            ($price = Price::for($modality, $weekly, $period)) ? $amount = $price->amount_cents : $errors[] = 'No hay tarifa para '.$weekly.' clase(s) '.$period.': indica la cuota.';
        }
        $mode = self::pick($str('billing_mode') ?? 'manual', ['manual' => ['manual', 'efectivo', 'transferencia', 'bizum'], 'card' => ['tarjeta', 'card', 'stripe']]) ?? 'manual';

        return ['line' => $line, 'errors' => $errors, 'data' => [
            'first_name' => $first, 'last_name' => (string) $last, 'birthdate' => $birth?->toDateString(), 'gender' => $gender,
            'document_type' => $docType, 'document_number' => $docNumber, 'email' => $email, 'phone' => $str('phone', 30),
            'address' => $str('address'), 'modality' => $modality, 'level_id' => $levelId, 'level_name' => $levelId ? $level->name : null, 'enrolled_on' => $enrolled->toDateString(),
            'status' => $status, 'weekly' => $weekly, 'period' => $period, 'amount_cents' => $amount,
            'next_charge_on' => $status === 'active' && ! ($ends && ! $next) ? self::chargeDay($next)->toDateString() : null,
            'ends_on' => $ends?->toDateString(), 'billing_mode' => $mode,
            'contact_first_name' => $str('contact_first_name', 80), 'contact_last_name' => $str('contact_last_name', 120),
            'contact_phone' => $str('contact_phone', 30), 'notes' => $str('notes', 2000),
            'external_ref' => $str('external_ref', 60), 'account_name' => $str('account_name', 120),
        ]];
    }

    /* ---------------- Importación ---------------- */

    /**
     * Crea cuentas, alumnos y suscripciones. Nunca envía emails.
     *
     * @param  array<int, array{line:int, data:array, errors:array}>  $rows  (solo se importan las que no tienen errores)
     * @return array{created: int, skipped: string[], accounts: int}
     */
    public function import(array $rows, ?User $by = null, string $source = 'Excel'): array
    {
        $created = 0;
        $skipped = [];
        $accounts = [];
        foreach ($rows as $row) {
            if ($row['errors']) {
                $skipped[] = 'Fila '.$row['line'].': '.implode(' ', $row['errors']);

                continue;
            }
            $d = $row['data'];
            DB::transaction(function () use ($d, &$created, &$skipped, &$accounts, $row) {
                if ($d['external_ref'] && Student::withTrashed()->where('external_ref', $d['external_ref'])->exists()) {
                    $skipped[] = 'Fila '.$row['line'].': '.$d['first_name'].' '.$d['last_name'].' ya estaba importado.';

                    return;
                }
                $user = User::firstOrNew(['email' => User::normalizeEmail($d['email'])]);
                $isNew = ! $user->exists;
                if ($isNew) {
                    $user->fill(['name' => $d['account_name'] ?: $d['first_name'].' '.$d['last_name'], 'role' => 'member']);
                }
                $user->fill(array_filter(['phone' => $user->phone ?: $d['phone'], 'address' => $user->address ?: $d['address']]))->save();
                $accounts[$user->id] = true;
                if (Student::where('guardian_id', $user->id)->where('first_name', $d['first_name'])->where('last_name', $d['last_name'])->exists()) {
                    $skipped[] = 'Fila '.$row['line'].': '.$d['first_name'].' '.$d['last_name'].' ya existe en la cuenta '.$user->email.'.';

                    return;
                }
                $adult = ! $d['birthdate'] || Carbon::parse($d['birthdate'])->age >= config('school.adult_age');
                $student = Student::create([
                    'guardian_id' => $user->id, 'is_self' => $adult && Student::where('guardian_id', $user->id)->doesntExist() && ! $d['contact_first_name'],
                    'first_name' => $d['first_name'], 'last_name' => $d['last_name'], 'birthdate' => $d['birthdate'],
                    'phone' => $d['phone'], 'modality' => $d['modality'], 'level_id' => $d['level_id'], 'status' => $d['status'],
                    'notes' => $d['notes'], 'gender' => $d['gender'], 'document_type' => $d['document_type'], 'document_number' => $d['document_number'],
                    'enrolled_on' => $d['enrolled_on'], 'contact_first_name' => $d['contact_first_name'], 'contact_last_name' => $d['contact_last_name'],
                    'contact_phone' => $d['contact_phone'], 'tags' => [self::TAG], 'external_ref' => $d['external_ref'],
                ]);
                if ($d['status'] === 'active') {
                    $sub = new Subscription(['student_id' => $student->id, 'weekly' => $d['weekly'], 'period' => $d['period'],
                        'amount_cents' => $d['amount_cents'] ?? Price::for($d['modality'], $d['weekly'], $d['period'])?->amount_cents ?? 0,
                        'status' => 'active', 'billing_mode' => $d['billing_mode'], 'next_charge_on' => $d['next_charge_on'], 'ends_on' => $d['ends_on']]);
                    // Periodo ya pagado: hasta el día anterior al próximo cobro (o hasta el fin, si no se renueva).
                    $paidUntil = $d['next_charge_on'] ? Carbon::parse($d['next_charge_on'])->startOfMonth()->subDay() : ($d['ends_on'] ? Carbon::parse($d['ends_on']) : null);
                    if ($paidUntil) {
                        $sub->current_period_end = $paidUntil->toDateString();
                        $sub->current_period_start = $paidUntil->copy()->addDay()->subMonthsNoOverflow($sub->months())->toDateString();
                    }
                    $sub->save();
                }
                $created++;
            });
        }
        Audit::log('import', $source, $created.' alumnos · '.count($accounts).' cuentas'.($skipped ? ' · '.count($skipped).' sin importar' : ''), $by?->id);

        return ['created' => $created, 'skipped' => $skipped, 'accounts' => count($accounts)];
    }

    /* ---------------- Utilidades ---------------- */

    /** Primer día de cobro (día 5) en o después de la fecha, y nunca antes del próximo día 5. */
    public static function chargeDay(?Carbon $date): Carbon
    {
        $day = (int) config('school.billing_day');
        $min = today()->day < $day ? today()->copy()->day($day) : today()->copy()->addMonthNoOverflow()->day($day);
        if (! $date || $date->lt($min)) {
            return $min;
        }
        $c = $date->copy()->startOfDay();

        return $c->day <= $day ? $c->day($day) : $c->addMonthNoOverflow()->day($day);
    }

    public static function norm(string $s): string
    {
        $s = mb_strtolower(trim($s));
        $s = strtr($s, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n', 'à' => 'a', 'è' => 'e', 'ò' => 'o', 'ç' => 'c']);

        return preg_replace('/\s+/', ' ', $s);
    }

    /** Elige la clave cuyo sinónimo coincide con el valor (sin acentos ni mayúsculas). */
    private static function pick($value, array $map): ?string
    {
        $v = self::norm((string) $value);
        if ($v === '') {
            return null;
        }
        foreach ($map as $key => $aliases) {
            if ($v === $key || in_array($v, $aliases, true)) {
                return $key;
            }
        }

        return null;
    }

    private static function date($v, array &$errors, string $what): ?Carbon
    {
        if ($v === null || $v === '' || $v === '-') {
            return null;
        }
        if ($v instanceof DateTimeInterface) {
            return Carbon::instance($v)->startOfDay();
        }
        if (is_numeric($v) && (float) $v > 20000 && (float) $v < 80000) { // número de serie de Excel
            return Carbon::create(1899, 12, 30)->addDays((int) $v);
        }
        $s = trim((string) $v);
        foreach (['d/m/Y', 'd-m-Y', 'Y-m-d', 'd/m/y', 'j/n/Y'] as $f) {
            try {
                $c = Carbon::createFromFormat('!'.$f, $s);
                if ($c && $c->format($f) === $s || ($c && $f === 'j/n/Y')) {
                    return $c->startOfDay();
                }
            } catch (Throwable) {
            }
        }
        $errors[] = 'La '.$what.' «'.$s.'» no es una fecha (usa dd/mm/aaaa).';

        return null;
    }
}
