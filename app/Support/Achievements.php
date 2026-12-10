<?php

namespace App\Support;

/**
 * Logros del camino del estudiante (los banderines de «Mi panel»). Se derivan al vuelo de datos que la persona ya ve —su avance, su PAPA y
 * sus experiencias validadas—, no se guardan: si una sincronización corrige un registro, el logro que dependía de él desaparece o se
 * mueve, y no queda una insignia que contradiga la historia académica.
 *
 * Reglas de diseño (propuesta del desarrollo, no del documento de análisis):
 *  - Solo logros positivos y privados: nada de «bajó el PAPA», ni comparaciones con otros, ni rachas que se pierdan.
 *  - Ninguno depende de cuántos periodos se tardó: no hay un número de semestres «normal». Los hitos son de AVANCE (25, 50, 75 %) y la
 *    constancia cuenta periodos CON avance, sean cuantos sean los que lleve el plan a cada persona.
 *  - Nada de tutorías: su actividad la ven solo el profesor vinculado y Coordinación, no el estudiante (RNF-05 y convenciones del proyecto).
 *  - La corriente de cada uno marca su forma en el dibujo: `academico` (círculo azul) o `experiencia` (rombo ámbar).
 */
class Achievements
{
    /** Hitos de avance: [porcentaje, clave, texto]. */
    private const MILESTONES = [
        [25, 'cuarto', 'Primer cuarto del plan'],
        [50, 'mitad', 'Mitad del plan'],
        [75, 'tres_cuartos', 'Tres cuartos del plan'],
    ];

    /** Periodos seguidos con avance para ganar la constancia, y periodos seguidos con el PAPA al alza. */
    public const STEADY_RUN = 3;

    public const PAPA_RUN = 2;

    /**
     * @param  list<array{period: string, advance: int|float|null, papa?: int|float|string|null}>  $points  por periodo con registro, del más antiguo al más reciente
     * @param  int|null  $experienceAt  avance (%) que llevaba el estudiante cuando empezó su primera experiencia validada; null si no hay ninguna
     * @return list<array{key: string, label: string, stream: string, p: int, period: string|null}> de menor a mayor altura
     */
    public static function evaluate(array $points, ?int $experienceAt = null): array
    {
        $flags = [];

        // 1) Hitos de avance: el primer periodo en que se llegó a cada uno. El dibujo los pone a la altura exacta del hito.
        foreach (self::MILESTONES as [$threshold, $key, $label]) {
            foreach ($points as $point) {
                if (self::advance($point) !== null && self::advance($point) >= $threshold) {
                    $flags[] = ['key' => $key, 'label' => $label, 'stream' => 'academico', 'p' => $threshold, 'period' => (string) $point['period']];
                    break;
                }
            }
        }

        // 2) PAPA al alza y constancia: se ganan en el periodo en que se completa la racha y quedan a la altura que se llevaba entonces.
        $carried = null;
        $first = collect($points)->map(fn ($point) => self::advance($point))->first(fn ($advance) => $advance !== null);
        $previousAdvance = null;
        $previousPapa = null;
        $risingRun = 0;
        $steadyRun = 0;
        $papaEarned = false;
        $steadyEarned = false;

        foreach ($points as $point) {
            $advance = self::advance($point);
            $papa = isset($point['papa']) && $point['papa'] !== '' ? round((float) $point['papa'], 2) : null;
            $carried = $advance ?? $carried;
            $altitude = (int) ($carried ?? $first ?? 0);

            if ($papa !== null) {
                $risingRun = $previousPapa !== null && $papa > $previousPapa ? $risingRun + 1 : 0;
                $previousPapa = $papa;

                if (! $papaEarned && $risingRun >= self::PAPA_RUN) {
                    $papaEarned = true;
                    $flags[] = ['key' => 'papa_alza', 'label' => 'PAPA al alza, dos periodos seguidos', 'stream' => 'academico', 'p' => $altitude, 'period' => (string) $point['period']];
                }
            }

            if ($advance !== null) {
                // El primer registro es lo acumulado hasta entonces, no un periodo con avance.
                $steadyRun = $previousAdvance !== null && $advance > $previousAdvance ? $steadyRun + 1 : 0;
                $previousAdvance = $advance;

                if (! $steadyEarned && $steadyRun >= self::STEADY_RUN) {
                    $steadyEarned = true;
                    $flags[] = ['key' => 'constancia', 'label' => 'Tres periodos seguidos con avance', 'stream' => 'academico', 'p' => $advance, 'period' => (string) $point['period']];
                }
            }
        }

        // 3) Primera experiencia validada (rombo ámbar): a la altura que llevaba cuando la empezó.
        if ($experienceAt !== null) {
            $flags[] = ['key' => 'experiencia', 'label' => 'Primera experiencia validada', 'stream' => 'experiencia', 'p' => max(0, min(100, $experienceAt)), 'period' => null];
        }

        usort($flags, fn (array $a, array $b) => [$a['p'], $a['key']] <=> [$b['p'], $b['key']]);

        return $flags;
    }

    /** El avance de un periodo como entero entre 0 y 100; null si no se conoce. */
    private static function advance(array $point): ?int
    {
        return ($point['advance'] ?? null) === null ? null : (int) max(0, min(100, round((float) $point['advance'])));
    }
}
