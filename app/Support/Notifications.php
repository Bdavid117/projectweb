<?php

namespace App\Support;

use App\Enums\Role;
use App\Models\Alert;
use App\Models\CommitteeRequest;
use App\Models\Experience;
use App\Models\TutorAssignment;
use App\Models\TutorRequest;
use App\Models\User;

class Notifications
{
    private const LIMIT = 5;

    /** Una solicitud ya decidida sigue siendo una novedad para el estudiante solo durante estos días (no hay «leído/no leído»). */
    private const RECENT_DAYS = 14;

    /**
     * Cuántas cosas hay pendientes en total para el número de la campana. La lista que se muestra tiene tope (`LIMIT`): con 40 solicitudes sin
     * decisión el número tiene que decir 40, no 5.
     */
    public static function total(User $user): int
    {
        return match ($user->role) {
            Role::Coordinacion => CommitteeRequest::where('estado', '!=', 'con_decision')->count()
                + Experience::where('validada', false)->whereNull('motivo_rechazo')->count(),
            Role::Profesor => Alert::whereIn('student_id', TutorAssignment::studentIdsOf($user))->where('atendida', false)->count(),
            Role::Estudiante => $user->student === null ? 0
                : TutorRequest::where('student_id', $user->student->id)->where('estado', TutorRequest::PENDING)->count()
                    + self::studentRequests($user->student->id)->count(),
        };
    }

    /** Solicitudes del estudiante que cuentan como novedad: las que siguen en trámite y las decididas hace poco. */
    private static function studentRequests(int $studentId)
    {
        return CommitteeRequest::where('student_id', $studentId)->where(fn ($q) => $q
            ->where('estado', '!=', 'con_decision')
            ->orWhere('updated_at', '>=', now()->subDays(self::RECENT_DAYS)));
    }

    /** @return list<array{icon: string, text: string, meta: string, url: string}> */
    public static function for(User $user): array
    {
        return match ($user->role) {
            Role::Coordinacion => self::forCoordination(),
            Role::Profesor => self::forTutor($user),
            Role::Estudiante => self::forStudent($user),
        };
    }

    private static function forCoordination(): array
    {
        $requests = CommitteeRequest::with(['student.user', 'type'])->where('estado', '!=', 'con_decision')
            ->latest('fecha_radicacion')->latest('id')->limit(self::LIMIT)->get()
            ->map(fn (CommitteeRequest $r) => [
                'at' => $r->fecha_radicacion,
                'icon' => 'file-text',
                'text' => 'Solicitud de '.mb_strtolower($r->type->nombre).' sin decisión',
                'meta' => ($r->student->user?->name ?? $r->student->codigo).' · '.$r->fecha_radicacion->diffForHumans(),
                'url' => route('requests.show', $r),
            ]);

        $experiences = Experience::with('student.user')->where('validada', false)->whereNull('motivo_rechazo')
            ->latest('updated_at')->limit(self::LIMIT)->get()
            ->map(fn (Experience $e) => [
                'at' => $e->updated_at,
                'icon' => 'sparkles',
                'text' => 'Experiencia por validar: '.$e->nombre,
                'meta' => ($e->student->user?->name ?? $e->student->codigo).' · '.$e->updated_at->diffForHumans(),
                'url' => route('experiencias.index', ['estado' => 'pendiente']),
            ]);

        return $requests->concat($experiences)->sortByDesc('at')->take(self::LIMIT)
            ->map(fn (array $item) => collect($item)->except('at')->all())->values()->all();
    }

    private static function forTutor(User $user): array
    {
        return Alert::with('student.user')->whereIn('student_id', TutorAssignment::studentIdsOf($user))->where('atendida', false)
            ->latest('fecha_deteccion')->latest('id')->limit(self::LIMIT)->get()
            ->map(fn (Alert $a) => [
                'icon' => 'triangle-alert',
                'text' => $a->detalle ?? $a->tipo,
                'meta' => ($a->student->user?->name ?? $a->student->codigo).' · '.$a->fecha_deteccion->diffForHumans(),
                'url' => route('students.show', $a->student_id),
            ])->all();
    }

    private static function forStudent(User $user): array
    {
        $studentId = $user->student?->id;

        if ($studentId === null) {
            return [];
        }

        $tutorRequests = TutorRequest::with('tutor')->where('student_id', $studentId)->where('estado', TutorRequest::PENDING)
            ->latest()->limit(self::LIMIT)->get()
            ->map(fn (TutorRequest $t) => [
                'at' => $t->created_at,
                'icon' => 'user-plus',
                'text' => $t->tutor->name.' quiere acompañarle como tutor',
                'meta' => 'Responda la solicitud · '.$t->created_at->diffForHumans(),
                'url' => route('my-tutor.show'),
            ]);

        $requests = self::studentRequests($studentId)->with('type')
            ->latest('updated_at')->limit(self::LIMIT)->get()
            ->map(fn (CommitteeRequest $r) => [
                'at' => $r->updated_at,
                'icon' => 'file-text',
                'text' => $r->type->nombre.': '.Labels::requestStatus($r)[0],
                'meta' => $r->updated_at->diffForHumans(),
                'url' => route('requests.show', $r),
            ]);

        // Lo que espera una respuesta del estudiante va primero.
        return $tutorRequests->concat($requests)->take(self::LIMIT)
            ->map(fn (array $item) => collect($item)->except('at')->all())->values()->all();
    }
}
