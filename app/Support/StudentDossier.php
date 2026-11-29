<?php

namespace App\Support;

use App\Models\AcademicRecord;
use App\Models\AcademicTerm;
use App\Models\Student;

/**
 * Datos de la ficha de un estudiante para exportar (RF-39). OMITE los campos sensibles (RNF-05): perfil de salud,
 * resultados psicosociales (Saber Pro) y las notas de las tutorías. De las tutorías solo quedan fecha y motivo.
 */
class StudentDossier
{
    /** @return array<string, mixed> */
    public static function build(Student $student): array
    {
        $student->loadMissing('user');
        $term = AcademicTerm::current();
        $tutor = $term
            ? $student->tutorAssignments()->where('term_id', $term->id)->with('tutor')->first()?->tutor
            : null;

        $records = $student->academicRecords()->with('term')->get()
            ->sortByDesc(fn (AcademicRecord $r) => $r->term->fecha_inicio);

        return [
            'name' => $student->user?->name ?? $student->codigo,
            'identidad' => [
                'Nombre' => $student->user?->name ?? '—',
                'Código' => $student->codigo,
                'Documento' => $student->documento,
                'Cohorte' => $student->cohorte,
                'Estado' => Labels::studentStatus($student->estado)[0],
                'Fecha de ingreso' => Labels::date($student->fecha_ingreso),
                'Tutor del periodo' => $tutor?->name ?? 'Sin tutor asignado',
            ],
            'historia' => $records->map(fn (AcademicRecord $r) => [
                'periodo' => $r->term->codigo,
                'papa' => Labels::decimal($r->papa),
                'promedio' => $r->promedio_periodo !== null ? Labels::decimal($r->promedio_periodo) : '—',
                'creditos' => $r->creditos_cursados !== null ? $r->creditos_cursados.' de '.config('program.total_credits') : '—',
                'avance' => (int) round((float) $r->porcentaje_avance).' %',
            ])->values()->all(),
            'experiencias' => $student->experiences()->with('type')->orderBy('fecha_inicio')->get()->map(fn ($e) => [
                'nombre' => $e->nombre,
                'categoria' => $e->type->categoria,
                'periodo' => Labels::period($e->fecha_inicio),
                'estado' => match ($e->estado()) {
                    'validada' => 'Validada',
                    'rechazada' => 'Rechazada',
                    default => 'Por verificar',
                },
            ])->all(),
            'trabajoGrado' => $student->theses()->with(['director', 'term'])->get()->map(fn ($t) => [
                'modalidad' => Labels::thesisModality($t->modalidad),
                'director' => $t->director ? 'Prof. '.$t->director->name : 'sin asignar',
                'periodo' => $t->term->codigo,
                'estado' => ucfirst(str_replace('_', ' ', $t->estado)),
            ])->all(),
            'practica' => $student->internships()->with(['company', 'asesor'])->get()->map(fn ($i) => [
                'empresa' => $i->company->nombre,
                'asesor' => $i->asesor ? 'Prof. '.$i->asesor->name : 'sin asignar',
                'periodo' => $i->fecha_inicio->isoFormat('MMM YYYY').' – '.($i->fecha_fin ? $i->fecha_fin->isoFormat('MMM YYYY') : 'en curso'),
                'estado' => $i->fecha_fin && $i->fecha_fin->isPast() ? 'Finalizada' : 'En curso',
            ])->all(),
            'solicitudes' => $student->requests()->with(['type', 'term'])->latest('fecha_radicacion')->latest('id')->get()->map(function ($r) {
                [$status] = Labels::requestStatus($r);

                return [
                    'fecha' => Labels::date($r->fecha_radicacion),
                    'tipo' => $r->type->nombre,
                    'periodo' => $r->term->codigo,
                    'estado' => $status,
                ];
            })->all(),
            // Solo fecha y motivo: las observaciones de la tutoría son sensibles y no se exportan (RNF-05).
            'tutorias' => $student->tutorships()->latest('fecha')->latest('id')->get()->map(fn ($t) => [
                'fecha' => Labels::date($t->fecha),
                'motivo' => $t->motivo,
            ])->all(),
        ];
    }
}
