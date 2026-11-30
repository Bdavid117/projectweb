<?php

namespace App\Services\Import;

use RuntimeException;

/** La fila se deja pasar a propósito (no es un error): se cuenta como omitida y no entra en el detalle de rechazos. */
class RowSkipped extends RuntimeException {}
