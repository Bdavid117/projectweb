<?php

namespace App\Support;

use App\Models\AcademicRecord;
use App\Models\Experience;
use App\Models\Internship;
use App\Models\Student;
use App\Models\Thesis;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/** Datos del panel propio del estudiante: solo lee lo que pertenece a la ficha recibida. */
class StudentDashboard
{
    public static function for(Student $student): array
    {
        $header = StudentProfile::header($student);
        $records = $student->academicRecords()->with('term')->get()->sortBy(fn ($r) => $r->term->fecha_inicio)->values();
        $latest = $records->last();

        $requests = $student->requests()->with('type')->latest('fecha_radicacion')->limit(5)->get()
            ->map(fn ($r) => [
                'id' => $r->id,
                'type' => $r->type->nombre,
                'when' => $r->fecha_radicacion->diffForHumans(),
                'status' => Labels::requestStatus($r),
            ])->all();

        $thesis = Thesis::where('student_id', $student->id)->orderByRaw("estado = 'cancelado'")->latest('id')->first();
        $internship = Internship::where('student_id', $student->id)->latest('id')->first();

        $progress = $latest ? (int) round((float) $latest->porcentaje_avance) : null;
        $experiences = [
            'validated' => $student->experiences()->where('validada', true)->count(),
            'pending' => Experience::where('student_id', $student->id)->where('validada', false)->whereNull('motivo_rechazo')->count(),
        ];

        return [
            'summary' => [
                'progress' => $progress,
                'papa' => $header['papa'],
                'enrollment' => $latest?->numero_matricula ? $latest->numero_matricula.'.ª matrícula' : null,
                'open' => $student->requests()->whereIn('estado', ['radicada', 'en_revision'])->count(),
                'experiences' => $experiences,
            ],
            'journey' => self::journey($student, $header, $records, $internship, $thesis, $experiences),
            'header' => $header,
            'requests' => $requests,
            'thesis' => $thesis ? ['title' => $thesis->titulo ?? 'Sin título', 'status' => ucfirst(str_replace('_', ' ', $thesis->estado))] : null,
            'internship' => $internship ? ['period' => Labels::date($internship->fecha_inicio).' – '.($internship->fecha_fin ? Labels::date($internship->fecha_fin) : 'en curso')] : null,
        ];
    }

    /**
     * Recorrido del estudiante: ingreso, práctica, trabajo de grado y grado (`state` es done, current o pending) y el avance de cada
     * periodo con registro, que la montaña recorre parada por parada. La práctica y el trabajo no tienen un punto fijo en el plan:
     * por eso van como lista de hitos y no sobre la montaña.
     *
     * @param  Collection<int, AcademicRecord>  $records  del más antiguo al más reciente
     */
    private static function journey(Student $student, array $header, Collection $records, ?Internship $internship, ?Thesis $thesis, array $experiences): array
    {
        $internshipState = match (true) {
            $internship === null => 'pending',
            ! $internship->isFinished() => 'current',
            default => 'done',
        };
        $thesisState = match (true) {
            $thesis === null => 'pending',
            in_array($thesis->estado, Thesis::EN_CURSO, true) => 'current',
            $thesis->estado === 'cancelado' => 'pending',
            default => 'done',
        };

        $history = $records->map(fn (AcademicRecord $r) => [
            'period' => Labels::termLabel($r->term),
            'advance' => $r->porcentaje_avance === null ? null : (int) round((float) $r->porcentaje_avance),
        ])->all();

        // Con el plan completo (último avance conocido en 100 %, lo mismo que celebra la montaña) el grado es lo que sigue.
        $known = array_values(array_filter(array_column($history, 'advance'), fn ($advance) => $advance !== null));
        $complete = $known !== [] && end($known) >= 100;

        $points = $records->map(fn (AcademicRecord $r, int $i) => $history[$i] + ['papa' => $r->papa])->all();
        $flags = Achievements::evaluate($points, self::firstExperienceAt($student, $records));

        return [
            'history' => $history,
            'flags' => $flags,
            'next' => self::next($student, $known === [] ? null : (int) end($known), Mountain::rhythm($history), $internship, $thesis, $experiences),
            'camps' => array_values(array_filter([
                self::camp('practica', $internshipState, $records, $internship?->term?->fecha_inicio ?? $internship?->fecha_inicio),
                self::camp('trabajo', $thesisState, $records, $thesis?->term?->fecha_inicio),
            ])),
            'steps' => [
                ['key' => 'ingreso', 'title' => 'Ingreso', 'detail' => $header['cohort'], 'state' => 'done'],
                ['key' => 'practica', 'title' => 'Práctica', 'state' => $internshipState, 'detail' => match ($internshipState) {
                    'pending' => 'Sin registrar',
                    'current' => 'En curso desde el '.Labels::date($internship->fecha_inicio),
                    default => 'Terminó el '.Labels::date($internship->fecha_fin),
                }],
                ['key' => 'trabajo', 'title' => 'Trabajo de grado', 'state' => $thesisState, 'detail' => $thesis
                    ? ucfirst(Labels::thesisModality($thesis->modalidad)).', '.($thesis->estado === 'en_desarrollo' ? 'desde '.Labels::termLabel($thesis->term) : mb_strtolower(Thesis::statusBadge($thesis->estado)[0]))
                    : 'Sin registrar'],
                ['key' => 'grado', 'title' => 'Grado', 'state' => $complete ? 'current' : 'pending', 'detail' => $complete ? 'Plan de estudios completo' : 'Meta del plan'],
            ],
        ];
    }

    /**
     * El campamento de un hito (práctica o trabajo de grado): el avance que llevaba el estudiante cuando lo empezó, que es el del último
     * registro con dato cuyo periodo empezó en esa fecha o antes (el periodo en que se registró el hito, o su fecha de inicio si no tiene
     * periodo). Un hito sin registrar o cancelado (`pending`), sin fecha o sin ningún registro anterior no lleva campamento: no se inventa un sitio.
     *
     * @param  Collection<int, AcademicRecord>  $records  del más antiguo al más reciente
     * @return array{key: string, state: string, p: int}|null
     */
    private static function camp(string $key, string $state, Collection $records, ?CarbonInterface $since): ?array
    {
        if ($state === 'pending' || $since === null) {
            return null;
        }

        $advance = self::advanceAt($records, $since);

        return $advance === null ? null : ['key' => $key, 'state' => $state, 'p' => $advance];
    }

    /**
     * El avance (%) que llevaba el estudiante en una fecha: el del último registro con dato cuyo periodo empezó en esa fecha o antes; null si
     * todavía no tenía ninguno.
     *
     * @param  Collection<int, AcademicRecord>  $records  del más antiguo al más reciente
     */
    private static function advanceAt(Collection $records, CarbonInterface $date): ?int
    {
        $record = $records->filter(fn (AcademicRecord $r) => $r->porcentaje_avance !== null && $r->term->fecha_inicio->lte($date))->last();

        return $record ? (int) round((float) $record->porcentaje_avance) : null;
    }

    /**
     * Dónde iba el estudiante cuando empezó su primera experiencia validada (su fecha de inicio, o la de registro si no la tiene): para ponerle
     * el banderín a esa altura. Si la empezó antes de su primer registro académico, va a la altura del primero. Null si no hay ninguna validada.
     *
     * @param  Collection<int, AcademicRecord>  $records  del más antiguo al más reciente
     */
    private static function firstExperienceAt(Student $student, Collection $records): ?int
    {
        $since = $student->experiences()->where('validada', true)->get()
            ->map(fn (Experience $e) => $e->fecha_inicio ?? $e->created_at)->filter()->sort()->first();

        if ($since === null) {
            return null;
        }

        $first = $records->first(fn (AcademicRecord $r) => $r->porcentaje_avance !== null);

        return self::advanceAt($records, $since) ?? ($first ? (int) round((float) $first->porcentaje_avance) : null);
    }

    /**
     * «Lo que sigue»: lo que la persona tiene por delante, dicho con hechos que ya están en sus pantallas (trámites abiertos, fechas de su
     * práctica, su trabajo de grado, lo que espera validación y cuánto del plan le falta). NO hay un calendario de semestres ni una
     * estimación de cuándo terminaría: cada persona avanza a su paso y compararla con un plan de N periodos la pondría «atrasada» sin
     * razón. Lo único que se dice de ritmo es el propio (Mountain::rhythm), como dato y no como meta.
     *
     * @param  array{validated: int, pending: int}  $experiences
     * @return list<array{icon: string, title: string, detail: string, href: string}>
     */
    private static function next(Student $student, ?int $progress, ?float $rhythm, ?Internship $internship, ?Thesis $thesis, array $experiences): array
    {
        $items = [];

        $student->requests()->whereIn('estado', ['radicada', 'en_revision'])->with('type')->oldest('fecha_radicacion')->limit(2)->get()
            ->each(function ($request) use (&$items) {
                $status = Labels::requestStatus($request)[0];

                $items[] = [
                    'icon' => 'file-text',
                    'title' => 'Solicitud de '.mb_strtolower($request->type->nombre),
                    'detail' => 'Radicada '.$request->fecha_radicacion->diffForHumans().($status === 'Radicada' ? '' : ' · '.$status),
                    'href' => route('requests.show', $request->id, false),
                ];
            });

        if ($internship !== null && ! $internship->isFinished()) {
            $items[] = [
                'icon' => 'briefcase',
                'title' => 'Práctica',
                'detail' => $internship->fecha_fin
                    ? 'Termina el '.Labels::date($internship->fecha_fin).self::daysLeft($internship->fecha_fin)
                    : 'En curso desde el '.Labels::date($internship->fecha_inicio),
                'href' => '/practica',
            ];
        }

        if ($thesis !== null && in_array($thesis->estado, Thesis::EN_CURSO, true)) {
            $items[] = ['icon' => 'graduation-cap', 'title' => 'Trabajo de grado', 'detail' => Thesis::statusBadge($thesis->estado)[0], 'href' => '/trabajo-de-grado'];
        }

        if ($experiences['pending'] > 0) {
            $items[] = [
                'icon' => 'sparkles',
                'title' => 'Experiencias por validar',
                'detail' => ($experiences['pending'] === 1 ? 'Una espera' : $experiences['pending'].' esperan').' a Coordinación',
                'href' => '/experiencias',
            ];
        }

        if ($progress !== null) {
            $pace = $rhythm === null ? '' : ' · Su paso habitual: unos '.($rhythm == (int) $rhythm ? (int) $rhythm : Labels::decimal($rhythm)).' puntos por periodo con avance';

            $items[] = $progress >= 100
                ? ['icon' => 'book-open', 'title' => 'Plan de estudios completo', 'detail' => 'Consulte con Coordinación los pasos para su grado', 'href' => '/historia-academica']
                : ['icon' => 'book-open', 'title' => 'Lo que falta del plan', 'detail' => 'Le falta el '.(100 - $progress).' % para la cima'.$pace, 'href' => '/historia-academica'];
        }

        return array_slice($items, 0, 5);
    }

    /** « (en 12 días)», « (hoy)» o « (mañana)» para una fecha que aún no pasó. */
    private static function daysLeft(CarbonInterface $date): string
    {
        $days = (int) now()->startOfDay()->diffInDays($date->copy()->startOfDay(), false);

        return match (true) {
            $days <= 0 => ' (hoy)',
            $days === 1 => ' (mañana)',
            default => ' (en '.$days.' días)',
        };
    }
}
