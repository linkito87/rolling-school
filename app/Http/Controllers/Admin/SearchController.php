<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ClassGroup;
use App\Models\Payment;
use App\Models\Student;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/** Buscador del admin: alumnos, cuentas, pagos y clases desde cualquier pantalla. */
class SearchController extends Controller
{
    public function index(Request $request)
    {
        $q = trim((string) $request->query('q'));
        $json = $request->expectsJson();
        $groups = mb_strlen($q) >= 2 ? $this->search($q, $json ? 5 : 25) : [];
        if ($json) {
            return response()->json(['q' => $q, 'groups' => array_map(fn ($g) => ['title' => $g['title'], 'items' => $g['items']->values()], $groups)]);
        }

        return view('admin.search', ['title' => 'Buscar', 'q' => $q, 'groups' => $groups, 'total' => array_sum(array_map(fn ($g) => $g['items']->count(), $groups))]);
    }

    /** @return list<array{title: string, items: Collection}> */
    private function search(string $q, int $limit): array
    {
        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $q).'%';
        $digits = preg_replace('/\D/', '', $q);
        $phone = strlen($digits) >= 3 ? '%'.$digits.'%' : null;
        $squash = fn (string $col) => "replace(replace($col, ' ', ''), '-', '')";

        $students = Student::with('guardian', 'groups')
            ->where(fn ($w) => $w->where('first_name', 'like', $like)->orWhere('last_name', 'like', $like)
                ->orWhereRaw(full_name_sql().' like ?', [$like])->orWhere('email', 'like', $like)->orWhere('document_number', 'like', $like)
                ->when($phone, fn ($x) => $x->orWhereRaw($squash('phone').' like ?', [$phone])->orWhereRaw($squash('contact_phone').' like ?', [$phone])))
            ->orderByRaw("case when status = 'cancelled' then 1 else 0 end")->orderBy('first_name')->limit($limit)->get()
            ->map(fn (Student $s) => ['title' => $s->fullName(), 'sub' => $s->statusLabel().' · '.$s->guardian->email
                .($s->groups->isNotEmpty() ? ' · '.$s->groups->map(fn ($g) => DAY_SHORT[$g->weekday].' '.substr($g->starts_at, 0, 5))->join(', ') : ''),
                'url' => '/admin/alumnos/'.$s->id]);

        $users = User::withCount('students')
            ->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('email', 'like', $like)->orWhere('tax_id', 'like', $like)
                ->when($phone, fn ($x) => $x->orWhereRaw($squash('phone').' like ?', [$phone])))
            ->orderBy('name')->limit($limit)->get()
            ->map(fn (User $u) => ['title' => $u->displayName(), 'sub' => $u->email.($u->phone ? ' · '.$u->phone : '').' · '
                .($u->isStaff() ? $u->roleLabel() : $u->students_count.' '.($u->students_count === 1 ? 'alumno' : 'alumnos')),
                'url' => '/admin/titulares/'.$u->id]);

        $payments = Payment::with('user', 'items')
            ->where(fn ($w) => $w->where('number', 'like', $like)->orWhere('stripe_payment_intent', $q)
                ->when(ctype_digit(ltrim($q, '#')), fn ($x) => $x->orWhere('id', (int) ltrim($q, '#'))))
            ->latest('id')->limit($limit)->get()
            ->map(fn (Payment $p) => ['title' => ($p->number ?: 'Pago #'.$p->id).' · '.money($p->amount_cents),
                'sub' => $p->statusLabel().' · '.$p->user->displayName().' · '.fmt_date($p->paid_at ?? $p->created_at), 'url' => '/admin/pagos/'.$p->id]);

        $needle = mb_strtolower($q);
        $classes = ClassGroup::with('level', 'monitor')->withCount('activeStudents')->orderBy('weekday')->orderBy('starts_at')->get()
            ->filter(fn (ClassGroup $g) => str_contains(mb_strtolower($g->label().' '.($g->monitor?->displayName() ?? '').' '.$g->location), $needle))
            ->take($limit)->map(fn (ClassGroup $g) => ['title' => $g->label(), 'sub' => ($g->monitor?->displayName() ?? 'Sin monitor').' · '
                .$g->active_students_count.'/'.$g->capacity.' plazas'.($g->active ? '' : ' · desactivada'), 'url' => '/admin/clases/'.$g->id]);

        return array_values(array_filter([
            ['title' => 'Alumnos', 'items' => $students], ['title' => 'Cuentas', 'items' => $users],
            ['title' => 'Pagos y recibos', 'items' => $payments], ['title' => 'Clases', 'items' => $classes],
        ], fn ($g) => $g['items']->isNotEmpty()));
    }
}
