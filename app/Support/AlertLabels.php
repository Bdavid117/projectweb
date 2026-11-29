<?php

namespace App\Support;

/** Nombres legibles de los tipos de alerta temprana (RF-37) para la ficha y la campana. */
class AlertLabels
{
    private const LABELS = [
        'papa_bajo' => 'PAPA bajo',
        'caida_papa' => 'Caída del PAPA',
        'matricula_sin_avance' => 'Matrícula sin avance',
        'solicitudes_recurrentes' => 'Solicitudes recurrentes',
        'sin_tutoria' => 'Sin tutoría reciente',
    ];

    /** Texto para el propio estudiante: dice qué se revisará, no cómo lo clasificó la regla. */
    private const FOR_STUDENT = [
        'papa_bajo' => 'su promedio académico',
        'caida_papa' => 'la variación de su promedio',
        'matricula_sin_avance' => 'su avance en créditos',
        'solicitudes_recurrentes' => 'sus solicitudes recientes',
        'sin_tutoria' => 'su acompañamiento de tutoría',
    ];

    public static function label(string $tipo): string
    {
        return self::LABELS[$tipo] ?? ucfirst(str_replace('_', ' ', $tipo));
    }

    public static function forStudent(string $tipo): string
    {
        return self::FOR_STUDENT[$tipo] ?? 'su trayectoria académica';
    }
}
