<?php

namespace App\Support;

/** Lectura de variables de entorno que distingue «sin definir o vacía» de «falso». */
class Env
{
    /**
     * Interruptor de entorno. Una variable ausente O VACÍA (`FORCE_HTTPS=` tal como suele quedar al copiar un ejemplo) usa el
     * valor por defecto: `env()` devuelve '' para una variable vacía y `(bool) ''` es false, lo que apagaría en silencio algo
     * que debía estar encendido por defecto.
     */
    public static function flag(string $key, bool $default): bool
    {
        $value = env($key);

        if ($value === null || $value === '') {
            return $default;
        }

        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }
}
