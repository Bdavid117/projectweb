<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\Student;
use App\Models\Thesis;
use App\Models\ThesisStatusHistory;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Ciclo de vida del trabajo de grado: alta al aprobarse la propuesta (RF-18) y cambios de estado con traza (RF-20).
 * Cada operación corre en una transacción con la fila bloqueada, como RequestWorkflow.
 */
class ThesisWorkflow
{
    /** @param  array{modalidad: string, term_id: int, director_id: int, titulo?: ?string, codirector_id?: ?int}  $data */
    public function register(Student $student, array $data, User $actor): Thesis
    {
        return DB::transaction(function () use ($student, $data, $actor) {
            // Bloquea la fila del estudiante para que dos altas simultáneas no dejen dos trabajos vigentes.
            Student::whereKey($student->id)->lockForUpdate()->firstOrFail();

            if (Thesis::where('student_id', $student->id)->where('estado', '!=', 'cancelado')->exists()) {
                throw new DomainException('El estudiante ya tiene un trabajo de grado vigente. Cancele el actual antes de registrar otro.');
            }

            $thesis = Thesis::create([
                'student_id' => $student->id,
                'modalidad' => $data['modalidad'],
                'estado' => Thesis::ESTADO_INICIAL,
                'titulo' => $data['titulo'] ?? null,
                'director_id' => $data['director_id'],
                'codirector_id' => $data['codirector_id'] ?? null,
                'term_id' => $data['term_id'],
            ]);

            $this->record($thesis, null, Thesis::ESTADO_INICIAL, $actor);

            return $thesis;
        });
    }

    public function transition(Thesis $thesis, string $to, User $actor): void
    {
        DB::transaction(function () use ($thesis, $to, $actor) {
            $locked = Thesis::whereKey($thesis->id)->lockForUpdate()->firstOrFail();
            $from = $locked->estado;

            if (! in_array($to, $locked->allowedTransitions(), true)) {
                throw new DomainException(sprintf(
                    'No se puede pasar de «%s» a «%s».',
                    Thesis::statusBadge($from)[0],
                    Thesis::statusBadge($to)[0]
                ));
            }

            if (! $this->mayMove($actor, $locked, $to)) {
                throw new DomainException('Solo Coordinación puede finalizar o cancelar el trabajo de grado.');
            }

            $locked->update(['estado' => $to]);
            $this->record($locked, $from, $to, $actor);
        });

        $thesis->refresh();
    }

    /** @return list<string> estados a los que $actor puede llevar el trabajo desde su estado actual */
    public function transitionsFor(User $actor, Thesis $thesis): array
    {
        return array_values(array_filter($thesis->allowedTransitions(), fn (string $to) => $this->mayMove($actor, $thesis, $to)));
    }

    /** Coordinación hace cualquier transición permitida; el director, solo entre desarrollo y evaluación. */
    private function mayMove(User $actor, Thesis $thesis, string $to): bool
    {
        if ($actor->role === Role::Coordinacion) {
            return true;
        }

        return $actor->role === Role::Profesor
            && $thesis->director_id === $actor->id
            && in_array($to, Thesis::TRANSICIONES_DIRECTOR[$thesis->estado] ?? [], true);
    }

    private function record(Thesis $thesis, ?string $from, string $to, User $actor): void
    {
        ThesisStatusHistory::create([
            'thesis_id' => $thesis->id,
            'estado_anterior' => $from,
            'estado_nuevo' => $to,
            'user_id' => $actor->id,
            'fecha' => now(),
        ]);
    }
}
