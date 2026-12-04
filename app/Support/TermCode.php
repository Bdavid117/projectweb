<?php

namespace App\Support;

/**
 * Lee un periodo académico escrito como lo escriben las fuentes institucionales y lo devuelve como lo guarda el programa (`2026-1`).
 * Acepta «2026-1», «2026-1S», «20261», «2026 - II», «Admisión 2026-2», «2026/1» y «2026 1»; no acepta un año suelto ni un semestre
 * que no sea 1 o 2 (para eso es mejor rechazar la fila que adivinar).
 */
final class TermCode
{
    public static function parse(?string $text): ?string
    {
        if ($text === null) {
            return null;
        }

        // Año de 4 cifras (19xx o 20xx) + separador opcional + semestre 1, 2, I o II. Un «I» pegado a una palabra («2022 Ingeniería») no cuenta.
        if (! preg_match('/(?<!\d)((?:19|20)\d{2})\s*[-\/.]?\s*(?:(II|I)(?![A-Za-z0-9])|([12])(?![0-9]))/iu', $text, $m)) {
            return null;
        }

        $semester = ($m[2] ?? '') !== '' ? (strtoupper($m[2]) === 'II' ? 2 : 1) : (int) $m[3];

        return $m[1].'-'.$semester;
    }
}
