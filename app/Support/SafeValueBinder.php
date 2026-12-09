<?php

namespace App\Support;

use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;

/**
 * Enlazador de valores de PhpSpreadsheet para TODO lo que la aplicación escribe en un .xlsx (exportaciones y plantillas).
 *
 * El predeterminado trata como fórmula cualquier texto que empiece por «=», y en las exportaciones hay textos que escribe un estudiante
 * (su nombre, el de una experiencia): `=HYPERLINK("https://…")` o `=WEBSERVICE(…)` se volvía una fórmula viva que Excel ejecuta al
 * pulsar «Habilitar edición». Aquí un texto es siempre texto. (En .xlsx solo el «=» inicial crea una fórmula; «+», «-» y «@» no.)
 */
final class SafeValueBinder extends DefaultValueBinder
{
    public static function dataTypeForValue(mixed $value): string
    {
        if (is_string($value) && str_starts_with($value, '=')) {
            return DataType::TYPE_STRING;
        }

        return parent::dataTypeForValue($value);
    }
}
