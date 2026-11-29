<?php

namespace App\Support;

use App\Enums\Role;
use App\Models\Alert;
use App\Models\CommitteeRequest;
use App\Models\Experience;
use App\Models\TutorAssignment;
use App\Models\TutorRequest;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Avisos de la campana. Se calculan a partir de los datos; cada uno lleva una clave estable (`key`) con la que se
 * guarda su estado de lectura en `notification_reads` (#47). El contador muestra solo los no leídos y se descarta al
 * abrir la campana. Si un aviso cambia (otra decisión sobre la misma solicitud), su clave cambia y vuelve a ser nuevo.
 */
class Notifications
{
    private const LIMIT = 5;

    /** @return list<array{key: string, icon: string, text: string, meta: string, url: string, read: bool}> */
    public static function for(User $user): array
    {
        $items = match ($user->role) {
            Role::Coordinacion => self::forCoordination(),
            Role::Profesor => self::forTutor($user),
            Role::Estudiante => self::forStudent($user),
        };

        $read = DB::table('notification_reads')->where('user_id', $user->id)
            ->whereIn('clave', array_column($items, 'key'))->pluck('clave')->flip();

        return array_map(fn (array $item) => $item + ['read' => $read->has($item['key'])], $items);
    }

    /** Cantidad de avisos sin leer: es el número de la campana. */
    public static function unread(array $items): int
    {
        return count(array_filter($items, fn (array $item) => ! $item['read']));
    }

    /** Marca como leídos los avisos que el usuario tiene ahora en la campana (se calculan aquí, no se confía en el navegador). */
    public static function markAllRead(User $user): void
    {
        $now = now();
        $rows = array_map(fn (array $item) => ['user_id' => $user->id, 'clave' => $item['key'], 'leida_en' => $now], self::for($user));

        DB::table('notification_reads')->insertOrIgnore($rows);
    }

    private static function forCoordination(): array
    {
        $requests = CommitteeRequest::with(['student.user', 'type'])->where('estado', '!=', 'con_decision')
            ->latest('fecha_radicacion')->latest('id')->limit(self::LIMIT)->get()
            ->map(fn (CommitteeRequest $r) => [
                'at' => $r->fecha_radicacion,
                'key' => 'solicitud:'.$r->id.':'.$r->estado,
                'icon' => 'file-text',
                'text' => 'Solicitud de '.mb_strtolower($r->type->nombre).' sin decisión',
                'meta' => ($r->student->user?->name ?? $r->student->codigo).' · '.$r->fecha_radicacion->diffForHumans(),
                'url' => route('requests.show', $r),
            ]);

        $experiences = Experience::with('student.user')->where('validada', false)->whereNull('motivo_rechazo')
            ->latest('updated_at')->limit(self::LIMIT)->get()
            ->map(fn (Experience $e) => [
                'at' => $e->updated_at,
                'key' => 'experiencia:'.$e->id.':'.$e->updated_at->timestamp,
                'icon' => 'sparkles',
                'text' => 'Experiencia por validar: '.$e->nombre,
                'meta' => ($e->student->user?->name ?? $e->student->codigo).' · '.$e->updated_at->diffForHumans(),
                'url' => route('experiencias.index', ['estado' => 'pendiente']),
            ]);

        // Coordinación también recibe las alertas tempranas abiertas de todo el programa (RF-37).
        $alerts = self::openAlerts(Alert::query());

        return self::merge($alerts->concat($requests)->concat($experiences));
    }

    private static function forTutor(User $user): array
    {
        return self::merge(self::openAlerts(Alert::whereIn('student_id', TutorAssignment::studentIdsOf($user))));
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
                'key' => 'tutoria:'.$t->id,
                'icon' => 'user-plus',
                'text' => $t->tutor->name.' quiere acompañarle como tutor',
                'meta' => 'Responda la solicitud · '.$t->created_at->diffForHumans(),
                'url' => route('my-tutor.show'),
            ]);

        // El estudiante sabe que el programa le hace seguimiento, sin el detalle técnico de la regla.
        $alerts = Alert::where('student_id', $studentId)->where('atendida', false)
            ->latest('fecha_deteccion')->latest('id')->limit(self::LIMIT)->get()
            ->map(fn (Alert $a) => [
                'at' => $a->created_at,
                'key' => 'alerta:'.$a->id,
                'icon' => 'triangle-alert',
                'text' => 'Coordinación le hará seguimiento: '.AlertLabels::forStudent($a->tipo),
                'meta' => 'Detectada '.$a->fecha_deteccion->diffForHumans(),
                'url' => route('academic-history.index'),
            ]);

        $requests = CommitteeRequest::with('type')->where('student_id', $studentId)
            ->latest('updated_at')->limit(self::LIMIT)->get()
            ->map(fn (CommitteeRequest $r) => [
                'at' => $r->updated_at,
                'key' => 'solicitud:'.$r->id.':'.$r->estado,
                'icon' => 'file-text',
                'text' => $r->type->nombre.': '.Labels::requestStatus($r)[0],
                'meta' => $r->updated_at->diffForHumans(),
                'url' => route('requests.show', $r),
            ]);

        // Lo que espera una respuesta del estudiante va primero.
        return $tutorRequests->concat($alerts)->concat($requests)->take(self::LIMIT)
            ->map(fn (array $item) => collect($item)->except('at')->all())->values()->all();
    }

    private static function openAlerts($query): Collection
    {
        return $query->with('student.user')->where('atendida', false)
            ->latest('fecha_deteccion')->latest('id')->limit(self::LIMIT)->get()
            ->map(fn (Alert $a) => [
                'at' => $a->created_at,
                'key' => 'alerta:'.$a->id,
                'icon' => 'triangle-alert',
                'text' => $a->detalle ?? AlertLabels::label($a->tipo),
                'meta' => ($a->student->user?->name ?? $a->student->codigo).' · '.$a->fecha_deteccion->diffForHumans(),
                'url' => route('students.show', $a->student_id).'#alertas',
            ]);
    }

    private static function merge(Collection $items): array
    {
        return $items->sortByDesc('at')->take(self::LIMIT)
            ->map(fn (array $item) => collect($item)->except('at')->all())->values()->all();
    }
}
