<?php

namespace App\Support;

use Illuminate\Http\Request;

class Input
{
    /** Valor de texto recortado; vacío si falta o llega como arreglo (`q[]=x`). */
    public static function text(Request $request, string $key): string
    {
        $value = $request->query($key, $request->input($key));

        return is_string($value) ? trim($value) : '';
    }

    /**
     * old() como texto para las vistas. Si el formulario falló con un valor enviado como arreglo (`campo[]=x`),
     * devuelve $default en lugar de romper la pantalla al convertir el arreglo en texto (#38).
     */
    public static function old(string $key, mixed $default = null): string
    {
        $value = old($key, $default);

        return is_scalar($value) || $value instanceof \Stringable ? (string) $value : (string) (is_scalar($default) ? $default : '');
    }

    /** Entero positivo; 0 si falta, no es numérico o llega como arreglo. */
    public static function id(Request $request, string $key): int
    {
        $value = self::text($request, $key);

        return ctype_digit($value) ? (int) $value : 0;
    }
}
