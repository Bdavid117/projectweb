<?php

namespace App\Services\Import;

use Illuminate\Contracts\Validation\Validator;
use RuntimeException;

/** Una fila de la carga no se pudo guardar. El mensaje es el motivo que se muestra a Coordinación. */
class RowRejected extends RuntimeException
{
    /** Junta los errores de validación en frases con mayúscula inicial: «El correo no es un correo válido.» */
    public static function fromValidator(Validator $validator): self
    {
        $sentences = array_map(
            fn (string $message) => mb_strtoupper(mb_substr($message, 0, 1)).mb_substr($message, 1),
            $validator->errors()->all(),
        );

        return new self(implode(' ', $sentences));
    }
}
