<?php

namespace App\Services\AcademicHistory;

/** Resultado de consultar la API institucional para un estudiante: los periodos recibidos o el motivo del fallo. */
final class ApiResult
{
    public const OK = 'ok';

    public const UNAVAILABLE = 'no_disponible';

    public const NOT_FOUND = 'no_encontrado';

    public const EMPTY = 'vacia';

    public const ERROR = 'error';

    /** @param  list<array<string, mixed>>  $periods */
    private function __construct(
        public readonly string $status,
        public readonly array $periods = [],
        public readonly ?string $message = null,
    ) {
    }

    /** @param  list<array<string, mixed>>  $periods */
    public static function success(array $periods): self
    {
        return new self(self::OK, $periods);
    }

    public static function failure(string $status, string $message): self
    {
        return new self($status, [], $message);
    }

    public function ok(): bool
    {
        return $this->status === self::OK;
    }

    /** La API no respondió: no tiene sentido seguir con los demás estudiantes en esta ejecución. */
    public function serviceDown(): bool
    {
        return $this->status === self::UNAVAILABLE;
    }
}
