<?php

namespace App\Services;

use App\Models\ClassGroup;
use App\Models\Student;
use App\Support\Audit;

/** Clases fijas de un alumno: asignar, añadir a una clase y quitar. Lo usan la ficha, la clase y las acciones en bloque. */
class Enrollment
{
    public function __construct(private Billing $billing) {}

    /** Deja al alumno exactamente en estas clases. */
    public function setGroups(Student $student, array $ids): void
    {
        $before = $student->groups()->get();
        $sync = [];
        foreach (array_values(array_unique(array_map('intval', $ids))) as $id) {
            $sync[$id] = ['since' => $before->firstWhere('id', $id)?->pivot->since ?? today()->toDateString()];
        }
        $student->groups()->sync($sync);
        $student->unsetRelation('groups');
        $this->activate($student);
        $after = $student->groups()->with('level')->get();
        if ($before->pluck('id')->sort()->values()->all() !== $after->pluck('id')->sort()->values()->all()) {
            Audit::student($student, 'student.groups', $after->isEmpty() ? 'Sin clase fija' : $after->map->label()->implode(' · '));
        }
    }

    /**
     * Añade al alumno a una clase respetando su tarifa: con 1 clase a la semana se sustituye la que tenga;
     * con 2, se añade si le queda hueco.
     *
     * @return array{0: bool, 1: string} [hecho, motivo si no]
     */
    public function add(Student $student, ClassGroup $group): array
    {
        if ($student->status === 'cancelled') {
            return [false, 'está de baja'];
        }
        if ($student->modality !== $group->modality) {
            return [false, 'es de '.mb_strtolower(modality_label($student->modality))];
        }
        $current = $student->groups()->pluck('class_groups.id')->all();
        if (in_array($group->id, $current, true)) {
            return [false, 'ya estaba en esta clase'];
        }
        $weekly = $student->subscription?->weekly ?? 1;
        if (count($current) >= $weekly && $weekly > 1) {
            return [false, 'ya tiene sus '.$weekly.' clases'];
        }
        $this->setGroups($student, $weekly > 1 ? array_merge($current, [$group->id]) : [$group->id]);

        return [true, ''];
    }

    public function remove(Student $student, ClassGroup $group): void
    {
        $this->setGroups($student, array_diff($student->groups()->pluck('class_groups.id')->all(), [$group->id]));
    }

    /** Con clase fija y la cuota al día, deja de estar «en prueba». */
    private function activate(Student $student): void
    {
        if (in_array($student->status, ['trial', 'pending_payment'], true) && $student->subscription?->status === 'active' && $student->groups()->exists()) {
            $student->update(['status' => 'active']);
        }
    }

    /** Email a la familia con el nivel y las clases del alumno. */
    public function notify(Student $student): void
    {
        $student->load('groups.level', 'level', 'guardian');
        $this->billing->notify($student->guardian, 'Ya tienes clase asignada', array_merge(
            [$student->first_name.' ya tiene nivel'.($student->level ? ' ('.$student->level->name.')' : '').' y estas son sus clases:'],
            $student->groups->map(fn ($g) => '• '.$g->label().($g->location ? ' · '.$g->location : ''))->all(),
            ['Si algún día no podéis venir, avisad desde la app y podréis recuperar la clase.'],
        ), url('/app/clases'), 'Ver mis clases');
    }
}
