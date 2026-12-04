<?php

namespace App\Services\Import;

use Illuminate\Http\Request;

/** Un tipo de carga masiva desde Excel (RF-05, RF-12): qué columnas espera y cómo se procesa cada fila. */
interface ImportType
{
    /** Clave estable que se guarda en `import_batches.tipo` y viaja en la dirección. */
    public function key(): string;

    public function label(): string;

    /**
     * Columnas por nombre canónico. `aliases` son otros encabezados aceptados; `example` va en la plantilla. `parts` arma el valor juntando
     * varias columnas cuando no hay una propia (nombre = nombre + apellidos). `extra` marca las que se leen si vienen pero no van en la
     * plantilla ni en sus instrucciones.
     *
     * @return array<string, array{required: bool, example: string, help: string, aliases?: list<string>, parts?: list<string>, extra?: bool}>
     */
    public function columns(): array;

    /**
     * Procesa una fila ya normalizada (nombre canónico => valor o null).
     *
     * @return 'insertada'|'actualizada'
     *
     * @throws RowRejected cuando la fila no puede guardarse; el mensaje es el motivo que verá Coordinación
     */
    public function import(array $row, int $line, Request $request): string;

    /**
     * Se llama una vez, después de la última fila: para lo que depende del archivo completo (por ejemplo, evaluar las alertas).
     *
     * @return list<string> avisos para el reporte del lote
     */
    public function finish(Request $request): array;
}
