<?php

namespace App\Support;

use App\Models\Thesis;
use App\Models\ThesisStatusHistory;

/** Datos de un trabajo de grado para sus tres vistas: la del director y Coordinación, la ficha y «Mi trabajo de grado». */
class ThesisDetail
{
    public static function summary(Thesis $thesis): array
    {
        $thesis->loadMissing(['director', 'codirector', 'term']);
        [$status, $tone] = Thesis::statusBadge($thesis->estado);

        return [
            'id' => $thesis->id,
            'title' => $thesis->titulo ?? 'Sin título',
            'modality' => Thesis::modalityLabel($thesis->modalidad),
            'term' => $thesis->term?->codigo ?? 'Sin periodo',
            'director' => $thesis->director?->name ?? 'Sin asignar',
            'codirector' => $thesis->codirector?->name ?? 'Sin codirector',
            'repository' => $thesis->repositorio_url,
            'status' => $status,
            'tone' => $tone,
        ];
    }

    /** RF-20: traza de estados, del cambio más reciente al alta, con fecha y autor. */
    public static function history(Thesis $thesis): array
    {
        return $thesis->statusHistory()->with('user')->latest('fecha')->latest('id')->get()
            ->map(function (ThesisStatusHistory $entry) {
                [$to, $tone] = Thesis::statusBadge($entry->estado_nuevo);

                return [
                    'from' => $entry->estado_anterior ? Thesis::statusBadge($entry->estado_anterior)[0] : null,
                    'to' => $to,
                    'tone' => $tone,
                    'date' => Labels::date($entry->fecha).' · '.$entry->fecha->format('H:i'),
                    'author' => $entry->user?->name ?? '—',
                ];
            })->all();
    }
}
