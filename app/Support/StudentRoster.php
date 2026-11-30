<?php

namespace App\Support;

use App\Models\AcademicTerm;
use App\Models\Student;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * Única definición del listado de estudiantes: alcance por rol (Student::visibleTo) + filtros. La usan tanto la
 * pantalla como la exportación (RF-39), para que el archivo respete los filtros y el alcance sin una consulta aparte.
 */
class StudentRoster
{
    public const COLUMNS = ['Código', 'Nombre', 'Cohorte', 'Estado', 'PAPA', 'Avance del plan', 'Tutor del periodo'];

    /** @return array{q: string, cohorte: string, estado: string, tutor: int} */
    public static function filters(Request $request): array
    {
        return [
            'q' => Input::text($request, 'q'),
            'cohorte' => Input::text($request, 'cohorte'),
            'estado' => Input::text($request, 'estado'),
            'tutor' => Input::id($request, 'tutor'),
        ];
    }

    /** @param  array{q: string, cohorte: string, estado: string, tutor: int}  $filters */
    public static function query(User $user, array $filters, ?AcademicTerm $term): Builder
    {
        return Student::query()
            ->visibleTo($user)
            ->select('students.*')
            ->join('users', 'users.id', '=', 'students.user_id')
            ->with(['user', 'academicRecords' => fn ($q) => $q->where('term_id', $term?->id)])
            ->when($filters['q'] !== '', function ($query) use ($filters) {
                $like = '%'.addcslashes($filters['q'], '\\%_').'%';
                $query->where(fn ($w) => $w
                    ->where('users.name', 'ilike', $like)
                    ->orWhere('students.codigo', 'ilike', $like)
                    ->orWhere('students.documento', 'ilike', $like));
            })
            ->when($filters['cohorte'] !== '', fn ($q) => $q->where('students.cohorte', $filters['cohorte']))
            ->when($filters['estado'] !== '', fn ($q) => $q->where('students.estado', $filters['estado']))
            ->when($filters['tutor'] > 0 && $term, fn ($q) => $q->whereExists(fn ($e) => $e
                ->selectRaw('1')
                ->from('tutor_assignments')
                ->whereColumn('tutor_assignments.student_id', 'students.id')
                ->where('tutor_assignments.term_id', $term->id)
                ->where('tutor_assignments.tutor_id', $filters['tutor'])))
            ->orderBy('users.name')
            ->orderBy('students.id'); // desempate: con homónimos, OFFSET/chunk no garantizan el mismo orden entre consultas
    }

    /**
     * Filas del listado para exportar, leídas por bloques para no cargar todo en memoria (RNF-14). Solo campos no
     * sensibles: identificación, desempeño del periodo vigente y tutor asignado (RNF-05).
     *
     * @return list<array<string, string>>
     */
    public static function rows(Builder $query, ?AcademicTerm $term): array
    {
        $rows = [];

        $query->with(['tutorAssignments' => fn ($q) => $q->where('term_id', $term?->id)->with('tutor')])
            ->chunk(500, function ($students) use (&$rows): void {
                foreach ($students as $student) {
                    $record = $student->academicRecords->first();
                    [$status] = Labels::studentStatus($student->estado);

                    $rows[] = [
                        'codigo' => $student->codigo,
                        'nombre' => $student->user->name,
                        'cohorte' => $student->cohorte,
                        'estado' => $status,
                        'papa' => $record ? Labels::papa($record->papa) : '—',
                        'avance' => $record ? (int) round((float) $record->porcentaje_avance).' %' : '—',
                        'tutor' => $student->tutorAssignments->first()?->tutor?->name ?? 'Sin tutor',
                    ];
                }
            });

        return $rows;
    }
}
