<?php

namespace App\Services\Import;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx as XlsxReader;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx as XlsxWriter;
use Throwable;

/** Lee un .xlsx, valida cada fila con su tipo de carga y guarda las válidas (#27). */
class SpreadsheetImporter
{
    public const MAX_ROWS = 2000;

    /** @return array<string, ImportType> */
    public static function types(): array
    {
        return collect([new StudentImport, new AcademicRecordImport])
            ->keyBy(fn (ImportType $type) => $type->key())
            ->all();
    }

    public static function type(string $key): ?ImportType
    {
        return self::types()[$key] ?? null;
    }

    /**
     * @return array{fatal: ?string, rows: list<array{line: int, data: array, errors: list<string>}>, ok: int, failed: int}
     */
    public function analyze(ImportType $type, string $path): array
    {
        $result = ['fatal' => null, 'rows' => [], 'ok' => 0, 'failed' => 0];

        try {
            $reader = new XlsxReader;
            $reader->setReadDataOnly(true);
            $sheet = $reader->load($path)->getSheet(0);
            $table = $sheet->toArray(null, true, false, false);
        } catch (Throwable) {
            return ['fatal' => 'No se pudo leer el archivo. Verifique que sea un libro de Excel (.xlsx) sin contraseña.'] + $result;
        }

        $header = array_map(fn ($cell) => Str::slug((string) $cell, '_'), array_shift($table) ?? []);
        $missing = array_values(array_diff($type->requiredColumns(), $header));
        if ($missing !== []) {
            return ['fatal' => 'Faltan columnas en la fila 1: '.implode(', ', $missing).'. Descargue la plantilla para ver el formato.'] + $result;
        }

        $rows = [];
        foreach ($table as $index => $cells) {
            if (collect($cells)->every(fn ($cell) => $cell === null || trim((string) $cell) === '')) {
                continue;
            }
            $rows[$index + 2] = array_combine($header, array_pad(array_slice($cells, 0, count($header)), count($header), null));
        }

        if ($rows === []) {
            return ['fatal' => 'El archivo no tiene filas con datos debajo del encabezado.'] + $result;
        }
        if (count($rows) > self::MAX_ROWS) {
            return ['fatal' => 'El archivo tiene '.count($rows).' filas; el máximo por carga es '.self::MAX_ROWS.'. Divídalo en varios archivos.'] + $result;
        }

        $seen = [];
        foreach ($rows as $line => $row) {
            $checked = $type->check($row, $seen);
            $result['rows'][] = ['line' => $line] + $checked;
            $checked['errors'] === [] ? $result['ok']++ : $result['failed']++;
        }

        return $result;
    }

    /** Guarda las filas válidas en una sola transacción: o entran todas o ninguna. */
    public function persist(ImportType $type, array $analysis, Request $request): void
    {
        DB::transaction(function () use ($type, $analysis, $request) {
            foreach ($analysis['rows'] as $row) {
                if ($row['errors'] === []) {
                    $type->persist($row['data'], $request);
                }
            }
        });
    }

    /** Texto para la columna `log` del lote: una línea por fila con error. */
    public static function log(array $analysis): ?string
    {
        $lines = collect($analysis['rows'])
            ->filter(fn ($row) => $row['errors'] !== [])
            ->map(fn ($row) => 'Fila '.$row['line'].': '.implode(' ', $row['errors']));

        return $lines->isEmpty() ? null : $lines->implode("\n");
    }

    public function template(ImportType $type): Spreadsheet
    {
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet();
        $sheet->setTitle(Str::limit($type->label(), 31, ''));

        $columns = array_keys($type->columns());
        $sheet->fromArray($columns, null, 'A1');
        foreach ($type->example() as $i => $example) {
            $sheet->fromArray(array_map(fn ($column) => $example[$column] ?? null, $columns), null, 'A'.($i + 2), true);
        }
        foreach (range(1, count($columns)) as $col) {
            $sheet->getColumnDimensionByColumn($col)->setAutoSize(true);
        }
        $sheet->getStyle('1:1')->getFont()->setBold(true);

        // Segunda hoja con la explicación de cada columna.
        $help = $book->createSheet();
        $help->setTitle('Instrucciones');
        $help->fromArray([
            ['Columna', 'Descripción'],
            ...collect($type->columns())->map(fn ($text, $column) => [$column, $text])->values()->all(),
            [null, null],
            ['Nota', 'La fila 2 de la primera hoja es un ejemplo: reemplácela o bórrela antes de cargar el archivo.'],
        ], null, 'A1');
        $help->getStyle('1:1')->getFont()->setBold(true);
        $help->getColumnDimension('A')->setAutoSize(true);
        $help->getColumnDimension('B')->setWidth(80);
        $book->setActiveSheetIndex(0);

        return $book;
    }

    public static function writer(Spreadsheet $book): XlsxWriter
    {
        return new XlsxWriter($book);
    }
}
