<?php

namespace App\Support;

use App\Models\Internship;
use App\Models\InternshipFollowUp;
use App\Models\User;

/** Datos de una práctica empresarial para sus tres vistas: la del asesor y Coordinación, la ficha y «Mi práctica». */
class InternshipDetail
{
    public static function summary(Internship $internship): array
    {
        $internship->loadMissing(['company', 'term', 'asesor']);
        $company = $internship->company;
        $finished = $internship->isFinished();

        return [
            'id' => $internship->id,
            'company' => $company?->nombre ?? 'Empresa sin asignar',
            'companyMeta' => implode(' · ', array_filter([$company?->sector, $company?->tamano, $company?->ciudad])),
            'term' => $internship->term?->codigo ?? 'Sin periodo',
            'adviser' => $internship->asesor?->name ?? 'Sin asignar',
            'dates' => Labels::date($internship->fecha_inicio).' – '.($internship->fecha_fin ? Labels::date($internship->fecha_fin) : 'en curso'),
            'supervisor' => $internship->jefe_nombre ? $internship->jefe_nombre.($internship->jefe_cargo ? ' · '.$internship->jefe_cargo : '') : 'No registrado',
            'activities' => $internship->actividades,
            'status' => $finished ? 'Finalizada' : 'En curso',
            'tone' => $finished ? 'success' : 'info',
        ];
    }

    /** RF-23: todos los seguimientos, del más reciente al más antiguo; `editUrl` solo si $viewer aún puede corregirlo. */
    public static function followUps(Internship $internship, ?User $viewer = null): array
    {
        return $internship->followUps()->with('autor')->latest('fecha')->latest('id')->get()
            ->map(fn (InternshipFollowUp $followUp) => [
                'id' => $followUp->id,
                'date' => Labels::date($followUp->fecha),
                'observation' => $followUp->observacion,
                'author' => $followUp->autor?->name ?? '—',
                'editUrl' => $viewer?->can('update', $followUp) ? route('internship-follow-ups.edit', $followUp) : null,
            ])->all();
    }

    /** RF-24: las dos apreciaciones finales, cada una con su fecha (null si sigue pendiente). */
    public static function appraisals(Internship $internship): array
    {
        $appraisals = [];
        foreach (Internship::APRECIACIONES as $key => $label) {
            $date = $internship->{"apreciacion_{$key}_fecha"};
            $appraisals[$key] = [
                'label' => $label,
                'text' => $internship->{"apreciacion_{$key}"},
                'date' => $date ? Labels::date($date) : null,
                'dateValue' => $date?->format('Y-m-d'),
            ];
        }

        return $appraisals;
    }
}
