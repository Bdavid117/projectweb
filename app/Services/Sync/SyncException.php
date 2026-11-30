<?php

namespace App\Services\Sync;

use RuntimeException;
use Throwable;

/**
 * Falla al hablar con la API institucional. Como la API entrega a todos los estudiantes en una sola consulta, cualquier falla
 * afecta a toda la corrida. `kind` dice de qué clase es: not_configured, connection, unauthorized, not_found (la dirección),
 * unavailable (5xx o 429), rejected, invalid (formato inesperado), empty (sin estudiantes) o no_term (sin periodo para hoy).
 */
class SyncException extends RuntimeException
{
    public function __construct(public readonly string $kind, string $message, ?Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}
