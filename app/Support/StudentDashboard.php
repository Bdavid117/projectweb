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
            'journey' => self::journey($header, $records, $internship, $thesis),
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
    private static function journey(array $header, Collection $records, ?Internship $internship, ?Thesis $thesis): array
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

        return [
            'history' => $history,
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

        $record = $records->filter(fn (AcademicRecord $r) => $r->porcentaje_avance !== null && $r->term->fecha_inicio->lte($since))->last();

        return $record ? ['key' => $key, 'state' => $state, 'p' => (int) round((float) $record->porcentaje_avance)] : null;
    }
}
