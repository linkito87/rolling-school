<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Models\PaymentItem;
use App\Services\AttendanceStats;
use App\Services\Billing;
use App\Support\Xlsx;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** Informe de ingresos para la gestoría: por mes y forma de pago, con sus recibos. */
class ReportController extends Controller
{
    /** Recibos que caben en un solo PDF sin que tarde demasiado. */
    public const PDF_LIMIT = 250;

    public const PERIODS = ['' => 'Todo el año', 't1' => '1.er trimestre (ene–mar)', 't2' => '2.º trimestre (abr–jun)', 't3' => '3.er trimestre (jul–sep)', 't4' => '4.º trimestre (oct–dic)'];

    public const CONCEPTS = ['enrollment' => 'Matrículas', 'prorata' => 'Primer mes (parte proporcional)', 'period' => 'Cuotas', 'extra' => 'Cobros extra', 'other' => 'Otros'];

    /** @return array{0: Carbon, 1: Carbon, 2: string, 3: int, 4: string} [desde, hasta, etiqueta, año, periodo] */
    private function range(Request $request): array
    {
        $year = (int) $request->query('anio', today()->year);
        $year = $year >= 2020 && $year <= today()->year + 1 ? $year : today()->year;
        $period = (string) $request->query('periodo', '');
        if (preg_match('/^t([1-4])$/', $period, $m)) {
            $from = Carbon::create($year, ((int) $m[1] - 1) * 3 + 1, 1);
            $to = $from->copy()->addMonths(2)->endOfMonth();
            $label = self::PERIODS[$period].' de '.$year;
        } elseif (preg_match('/^(0[1-9]|1[0-2])$/', $period)) {
            $from = Carbon::create($year, (int) $period, 1);
            $to = $from->copy()->endOfMonth();
            $label = ucfirst(fmt_month($from));
        } else {
            $period = '';
            $from = Carbon::create($year, 1, 1);
            $to = $from->copy()->endOfYear();
            $label = 'Año '.$year;
        }

        return [$from->startOfDay(), $to->endOfDay(), $label, $year, $period];
    }

    /** Forma de pago para el informe: las manuales tal cual, todo lo demás es tarjeta. */
    public static function method(Payment $p): string
    {
        return in_array($p->method, Billing::MANUAL_METHODS, true) ? ucfirst($p->method) : 'Tarjeta';
    }

    private function paid(Carbon $from, Carbon $to)
    {
        return Payment::whereIn('status', ['paid', 'refunded'])->whereBetween('paid_at', [$from, $to]);
    }

    public function index(Request $request)
    {
        [$from, $to, $label, $year, $period] = $this->range($request);
        $payments = $this->paid($from, $to)->with('user', 'items')->orderBy('paid_at')->get();
        $refunds = Payment::where('refunded_cents', '>', 0)->whereBetween('refunded_at', [$from, $to])->with('user', 'items')->orderBy('refunded_at')->get();

        if ($request->query('export') === 'xlsx') {
            return $this->excel($payments, $refunds, $from, $to);
        }

        $methods = $payments->map(fn (Payment $p) => self::method($p))->unique()->sort()->values();
        if ($methods->contains('Tarjeta')) {
            $methods = $methods->reject(fn ($m) => $m === 'Tarjeta')->prepend('Tarjeta')->values();
        }
        $months = [];
        for ($m = $from->copy(); $m->lte($to); $m->addMonth()) {
            $key = $m->format('Y-m');
            $in = $payments->filter(fn (Payment $p) => $p->paid_at->format('Y-m') === $key);
            $back = (int) $refunds->filter(fn (Payment $p) => $p->refunded_at->format('Y-m') === $key)->sum('refunded_cents');
            $months[] = [
                'label' => ucfirst(fmt_month($m)), 'key' => $key, 'count' => $in->count(),
                'by' => $methods->mapWithKeys(fn ($name) => [$name => (int) $in->filter(fn (Payment $p) => self::method($p) === $name)->sum('amount_cents')])->all(),
                'collected' => (int) $in->sum('amount_cents'), 'refunded' => $back, 'net' => (int) $in->sum('amount_cents') - $back,
            ];
        }
        $concepts = PaymentItem::whereIn('payment_id', $payments->pluck('id'))->selectRaw('kind, count(*) as n, sum(amount_cents) as total')->groupBy('kind')->get()
            ->map(fn ($r) => ['label' => self::CONCEPTS[$r->kind] ?? self::CONCEPTS['other'], 'count' => (int) $r->n, 'total' => (int) $r->total])
            ->groupBy('label')->map(fn ($g, $name) => ['label' => $name, 'count' => $g->sum('count'), 'total' => $g->sum('total')])
            ->sortBy(fn ($c) => array_search($c['label'], array_values(self::CONCEPTS), true))->values();

        $collected = (int) $payments->sum('amount_cents');
        $refunded = (int) $refunds->sum('refunded_cents');

        return view('admin.reports', [
            'title' => 'Informes', 'label' => $label, 'year' => $year, 'period' => $period, 'from' => $from, 'to' => $to,
            'years' => range(today()->year, min(today()->year, ($first = Payment::min('paid_at')) ? Carbon::parse($first)->year : today()->year)),
            'methods' => $methods, 'months' => $months, 'concepts' => $concepts, 'refunds' => $refunds,
            'totals' => ['collected' => $collected, 'refunded' => $refunded, 'net' => $collected - $refunded, 'count' => $payments->count(),
                'numbered' => $payments->whereNotNull('number')->count()],
        ]);
    }

    /** Asistencia por clase y alumnos que faltan o han dejado de venir. */
    public function attendance(Request $request)
    {
        $weeks = in_array((int) $request->query('semanas'), [4, 8, 12], true) ? (int) $request->query('semanas') : 8;

        return view('admin.attendance', ['title' => 'Asistencia', 'weeks' => $weeks] + AttendanceStats::build($weeks));
    }

    private function excel($payments, $refunds, Carbon $from, Carbon $to)
    {
        // Los pagos del periodo y, aparte, las devoluciones hechas en el periodo de pagos anteriores.
        $late = $refunds->reject(fn (Payment $p) => $p->paid_at && $p->paid_at->between($from, $to));
        $row = fn (Payment $p, string $what) => [
            'what' => $what, 'number' => $p->number, 'paid' => $p->paid_at, 'name' => $p->user->displayName(), 'tax_id' => $p->user->tax_id,
            'email' => $p->user->email, 'concept' => $p->summary(), 'method' => self::method($p),
            'amount_eur' => $what === 'Cobro' ? $p->amount_cents / 100 : null,
            'refunded_eur' => $p->refunded_cents && $p->refunded_at?->between($from, $to) ? $p->refunded_cents / 100 : null,
            'refunded' => $p->refunded_at, 'reason' => $p->refund_reason,
        ];

        return Xlsx::download('informe-'.$from->format('Y-m').'-'.$to->format('Y-m'), [
            'what' => 'Tipo', 'number' => 'Recibo', 'paid' => 'Fecha de pago', 'name' => 'Cuenta', 'tax_id' => 'NIF', 'email' => 'Email',
            'concept' => 'Concepto', 'method' => 'Forma de pago', 'amount_eur' => 'Cobrado', 'refunded_eur' => 'Devuelto en el periodo',
            'refunded' => 'Fecha de devolución', 'reason' => 'Motivo de la devolución',
        ], $payments->map(fn (Payment $p) => $row($p, 'Cobro'))->concat($late->map(fn (Payment $p) => $row($p, 'Devolución de un pago anterior'))));
    }

    /** Todos los recibos del periodo en un único PDF, uno por página. */
    public function receipts(Request $request)
    {
        [$from, $to, $label] = $this->range($request);
        $query = $this->paid($from, $to)->whereNotNull('number');
        $n = (clone $query)->count();
        if (! $n) {
            return back()->with('error', 'No hay recibos en '.mb_strtolower($label).'.');
        }
        if ($n > self::PDF_LIMIT) {
            return back()->with('error', 'Son '.$n.' recibos: demasiados para un solo PDF. Elige un trimestre o un mes y descárgalos por partes.');
        }
        @set_time_limit(180);
        $payments = $query->with('items.student', 'user')->orderBy('paid_at')->orderBy('id')->get();

        return Pdf::loadView('pdf.receipts', ['payments' => $payments, 'biz' => config('school.business'), 'label' => $label])->setPaper('a4')
            ->download('recibos-'.$from->format('Y-m').($from->isSameMonth($to) ? '' : '-'.$to->format('Y-m')).'.pdf');
    }
}
