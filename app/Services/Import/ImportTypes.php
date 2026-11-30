<?php

namespace App\Services\Import;

/** Registro de los tipos de carga. Cada carga usa una instancia nueva: algunos tipos recuerdan lo ya visto en el archivo. */
class ImportTypes
{
    /** @var array<string, class-string<ImportType>> */
    private const TYPES = [
        'estudiantes' => StudentImport::class,
        'saber-pro' => SaberProImport::class,
    ];

    public static function make(string $key): ?ImportType
    {
        $class = self::TYPES[$key] ?? null;

        return $class ? new $class : null;
    }

    /** @return array<string, string> clave => etiqueta */
    public static function options(): array
    {
        return array_map(fn (string $class) => (new $class)->label(), self::TYPES);
    }

    public static function label(string $key): string
    {
        return self::make($key)?->label() ?? ucfirst($key);
    }
}
