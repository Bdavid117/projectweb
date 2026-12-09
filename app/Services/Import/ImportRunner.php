<?php

namespace App\Services\Import;

use App\Models\ImportBatch;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Procesa un archivo de Excel fila por fila (RF-05, RF-12). Cada fila va en su propia transacción: una fila mala se rechaza
 * con su motivo y no arrastra a las demás. El lote guarda cuántas se insertaron, actualizaron y rechazaron.
 */
class ImportRunner
{
    /** @throws ImportFileException si el archivo completo no sirve */
    public function run(ImportType $type, string $path, string $originalName, User $by, Request $request): ImportBatch
    {
        $rows = SpreadsheetReader::read($path, $type);
        $maxLogged = (int) config('program.import_max_logged_rejections');

        $inserted = $updated = $rejected = $skipped = 0;
        $rejections = [];

        foreach ($rows as ['line' => $line, 'data' => $data]) {
            try {
                if (self::isTemplateExample($type, $data)) {
                    throw new RowRejected('Es la fila de ejemplo de la plantilla (datos inventados): bórrela o reemplácela con los datos reales.');
                }

                $result = DB::transaction(fn () => $type->import($data, $line, $request));
                $result === 'insertada' ? $inserted++ : $updated++;
            } catch (RowSkipped) {
                $skipped++;
            } catch (RowRejected $e) {
                $rejected++;
                $reason = $e->getMessage();
            } catch (Throwable $e) {
                report($e);
                $rejected++;
                $reason = 'No se pudo procesar la fila por un error inesperado.';
            }

            if (isset($reason)) {
                if (count($rejections) < $maxLogged) {
                    $rejections[] = ['fila' => $line, 'motivo' => $reason];
                }
                unset($reason);
            }
        }

        // Lo que corre al final no debe tumbar la carga: las filas ya están guardadas.
        try {
            $notes = $type->finish($request);
        } catch (Throwable $e) {
            report($e);
            $notes = ['Las filas se guardaron, pero no se pudo completar el cierre de la carga (por ejemplo, la evaluación de alertas).'];
        }

        $batch = ImportBatch::create([
            'tipo' => $type->key(),
            'archivo' => Str::limit(basename(str_replace('\\', '/', $originalName)), 250, ''),
            'user_id' => $by->id,
            'filas_insertadas' => $inserted,
            'filas_actualizadas' => $updated,
            'filas_ok' => $inserted + $updated,
            'filas_error' => $rejected,
            'log' => json_encode(['rechazos' => $rejections, 'truncado' => $rejected > count($rejections), 'omitidas' => $skipped, 'avisos' => $notes], JSON_UNESCAPED_UNICODE),
        ]);

        Audit::log($request, $batch, 'carga_realizada', [], [
            'tipo' => $type->key(), 'archivo' => $batch->archivo, 'insertadas' => $inserted, 'actualizadas' => $updated, 'rechazadas' => $rejected, 'omitidas' => $skipped,
        ]);

        return $batch;
    }

    /**
     * La plantilla trae una fila de ejemplo con personas inventadas. Si se sube sin tocarla (todas las columnas obligatorias iguales a las
     * del ejemplo) NO se carga: crearía una cuenta con un correo institucional que no es de nadie, y la recuperación de contraseña le
     * escribiría a esa dirección.
     *
     * @param  array<string, mixed>  $data
     */
    private static function isTemplateExample(ImportType $type, array $data): bool
    {
        $required = array_filter($type->columns(), fn (array $definition) => $definition['required']);

        foreach ($required as $name => $definition) {
            if (trim((string) ($data[$name] ?? '')) !== $definition['example']) {
                return false;
            }
        }

        return $required !== [];
    }
}
