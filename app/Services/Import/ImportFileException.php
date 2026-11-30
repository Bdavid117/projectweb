<?php

namespace App\Services\Import;

use RuntimeException;

/** El archivo completo no sirve (no es un Excel, faltan columnas, demasiadas filas): no se procesa ninguna fila. */
class ImportFileException extends RuntimeException {}
