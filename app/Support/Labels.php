<?php

namespace App\Support;

use App\Models\AcademicTerm;
use App\Models\CommitteeRequest;
use App\Models\Thesis;
use App\Models\TutorRequest;
use Carbon\CarbonInterface;

class Labels
{
    /** @return array{0: string, 1: string} */
    public static function studentStatus(string $estado): array
    {
        return match ($estado) {
            'activo' => ['Activo', 'success'],
            'en_riesgo' => ['En riesgo', 'danger'],
            'intercambio' => ['Intercambio', 'info'],
            'egresado' => ['Egresado', 'primary'],
            default => [ucfirst(str_replace('_', ' ', $estado)), 'info'],
        };
    }

    /** @return array{0: string, 1: string} */
    public static function requestStatus(CommitteeRequest $request): array
    {
        return match ($request->estado) {
            'radicada' => ['Radicada', 'neutral'],
            'en_revision' => ['En revisión', 'review'],
            default => match ($request->decision) {
                'aprobada' => ['Aprobada', 'success'],
                'rechazada' => ['Rechazada', 'danger'],
                'aplazada' => ['Aplazada', 'warning'],
                default => ['Con decisión', 'success'],
            },
        };
    }

    public static function thesisModality(string $modalidad): string
    {
        // En minúscula inicial porque va dentro de frases («modalidad pasantía»); quien la pone sola le aplica ucfirst.
        $label = Thesis::modalityLabel($modalidad);

        return mb_strtolower(mb_substr($label, 0, 1)).mb_substr($label, 1);
    }

    public static function stateLabel(string $estado): string
    {
        return match ($estado) {
            'radicada' => 'Radicada',
            'en_revision' => 'En revisión',
            'con_decision' => 'Con decisión',
            default => ucfirst(str_replace('_', ' ', $estado)),
        };
    }

    /** @return array{0: string, 1: string} */
    public static function tutorRequestStatus(string $estado): array
    {
        return match ($estado) {
            TutorRequest::PENDING => ['Pendiente', 'warning'],
            TutorRequest::ACCEPTED => ['Aceptada', 'success'],
            TutorRequest::REJECTED => ['Rechazada', 'danger'],
            TutorRequest::CANCELLED => ['Retirada', 'info'],
            TutorRequest::REVOKED => ['Revocada', 'info'],
            default => [ucfirst($estado), 'info'],
        };
    }

    public static function period(CarbonInterface $date): string
    {
        return $date->year.'-'.($date->month <= 6 ? 1 : 2);
    }

    public static function date(?CarbonInterface $date): string
    {
        return $date?->format('d/m/Y') ?? '—';
    }

    public static function termLabel(?AcademicTerm $term): string
    {
        return $term ? $term->codigo : 'sin periodo';
    }

    /** Número con coma decimal (4,1), como se lee en español; `—` cuando no hay dato. */
    public static function decimal(float|int|string|null $value, int $digits = 1): string
    {
        return $value === null || $value === '' ? '—' : number_format((float) $value, $digits, ',', '.');
    }

    /**
     * PAPA o promedio de UN estudiante: dos decimales, como lo entrega la institución (4,95). Con uno solo, 4,95 se vería «5,0» y
     * 2,96 se vería «3,0» justo cuando la alerta dice que está por debajo de 3,00. Los promedios de una cohorte siguen con uno.
     */
    public static function papa(float|int|string|null $value): string
    {
        return self::decimal($value, 2);
    }

    /** Número para un campo de formulario: con coma decimal y sin ceros sobrantes (78.40 → 78,4); vacío si no hay dato. */
    public static function decimalInput(float|int|string|null $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        return rtrim(rtrim(number_format((float) $value, 2, ',', ''), '0'), ',');
    }

    public static function bytes(int $bytes): string
    {
        return $bytes < 1048576
            ? round($bytes / 1024).' KB'
            : number_format($bytes / 1048576, 1, ',', '.').' MB';
    }
}
