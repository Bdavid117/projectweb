<?php

namespace App\Services\Import;

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;
use Throwable;

/**
 * Lee la primera hoja de un .xlsx y entrega las filas con el nombre canónico de cada columna. Los encabezados pueden estar debajo
 * de filas de título o vacías (la exportación del SIA los trae en la fila 2): se toman de la primera de las HEADER_SEARCH_ROWS filas
 * que tenga todas las columnas obligatorias.
 *
 * El archivo es entrada no confiable: se leen solo los valores (`setReadDataOnly`), las fórmulas NUNCA se calculan y solo
 * se cargan las primeras filas y columnas, de modo que una hoja enorme no agote la memoria.
 */
class SpreadsheetReader
{
    private const MAX_COLUMNS = 60;

    private const HEADER_SEARCH_ROWS = 10;

    /** @return list<array{line: int, data: array<string, ?string>}> */
    public static function read(string $path, ImportType $type): array
    {
        $maxRows = (int) config('program.import_max_rows');

        try {
            $reader = IOFactory::createReader('Xlsx');
            $reader->setReadDataOnly(true);
            $reader->setReadFilter(self::filter($maxRows + self::HEADER_SEARCH_ROWS + 1, self::MAX_COLUMNS));
            $spreadsheet = $reader->load($path);
            $table = $spreadsheet->getSheet(0)->toArray(null, false, false, false);
            // PhpSpreadsheet deja referencias circulares entre libro y hojas: sin esto la memoria no se libera hasta el final del proceso.
            $spreadsheet->disconnectWorksheets();
            unset($spreadsheet);
        } catch (Throwable) {
            throw new ImportFileException('No se pudo leer el archivo. Verifique que sea un libro de Excel (.xlsx) sin protección con contraseña.');
        }

        [$headerIndex, $map] = self::locateHeader($table, $type);
        $table = array_slice($table, $headerIndex + 1);

        $rows = [];
        foreach ($table as $offset => $cells) {
            $data = [];
            foreach ($map as $name => $index) {
                $data[$name] = self::value($cells[$index] ?? null);
            }

            if (array_filter($data, fn ($value) => $value !== null) === []) {
                continue;
            }

            $rows[] = ['line' => $headerIndex + $offset + 2, 'data' => $data];
        }

        if ($rows === []) {
            throw new ImportFileException('El archivo no tiene filas de datos debajo de los encabezados.');
        }

        if (count($rows) > $maxRows) {
            throw new ImportFileException("El archivo tiene más de {$maxRows} filas. Divídalo en archivos más pequeños.");
        }

        return $rows;
    }

    /** Encabezado normalizado («Fecha de ingreso» → fecha_de_ingreso): minúsculas, sin tildes y con guiones bajos. */
    public static function normalize(string $text): string
    {
        $text = mb_strtolower(trim($text));
        $text = strtr($text, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']);

        return trim((string) preg_replace('/[^a-z0-9]+/', '_', $text), '_');
    }

    /**
     * La primera fila (de las HEADER_SEARCH_ROWS primeras) con todas las columnas obligatorias. Si ninguna las tiene, el error
     * nombra las que faltan en la primera fila con contenido.
     *
     * @return array{0: int, 1: array<string, int>} índice de la fila de encabezados y nombre canónico => índice de columna
     */
    private static function locateHeader(array $table, ImportType $type): array
    {
        $first = null;

        foreach (array_slice($table, 0, self::HEADER_SEARCH_ROWS) as $index => $cells) {
            if (! is_array($cells) || array_filter($cells, fn ($cell) => $cell !== null && trim((string) $cell) !== '') === []) {
                continue;
            }

            $first ??= $index;

            try {
                return [$index, self::columnMap($cells, $type)];
            } catch (ImportFileException) {
                continue;
            }
        }

        return [$first ?? 0, self::columnMap(is_array($table[$first ?? 0] ?? null) ? $table[$first ?? 0] : [], $type)];
    }

    /** @return array<string, int> nombre canónico => índice de columna */
    private static function columnMap(array $header, ImportType $type): array
    {
        $byHeader = [];
        foreach ($header as $index => $title) {
            if (is_string($title) || is_numeric($title)) {
                $byHeader[self::normalize((string) $title)] ??= $index;
            }
        }

        $map = [];
        $missing = [];
        foreach ($type->columns() as $name => $definition) {
            $candidates = array_map(self::normalize(...), [$name, ...($definition['aliases'] ?? [])]);
            $found = null;
            foreach ($candidates as $candidate) {
                if (isset($byHeader[$candidate])) {
                    $found = $byHeader[$candidate];
                    break;
                }
            }

            if ($found !== null) {
                $map[$name] = $found;
            } elseif ($definition['required']) {
                $missing[] = '«'.$name.'»';
            }
        }

        if ($missing !== []) {
            throw new ImportFileException('Faltan columnas obligatorias en la fila de encabezados: '.implode(', ', $missing).'. Descargue la plantilla para ver los encabezados esperados.');
        }

        return $map;
    }

    /** Texto recortado; los números enteros que Excel guarda como decimal (1088999001.0) vuelven a ser texto sin «.0». */
    private static function value(mixed $cell): ?string
    {
        if ($cell === null || is_bool($cell)) {
            return null;
        }

        if (is_int($cell)) {
            return (string) $cell;
        }

        if (is_float($cell)) {
            return floor($cell) === $cell && abs($cell) < 1e15 ? (string) (int) $cell : rtrim(rtrim(number_format($cell, 6, '.', ''), '0'), '.');
        }

        $text = trim((string) $cell);

        return $text === '' ? null : $text;
    }

    private static function filter(int $maxRow, int $maxColumn): IReadFilter
    {
        return new class($maxRow, $maxColumn) implements IReadFilter
        {
            public function __construct(private readonly int $maxRow, private readonly int $maxColumn) {}

            public function readCell(string $columnAddress, int $row, string $worksheetName = ''): bool
            {
                return $row <= $this->maxRow && Coordinate::columnIndexFromString($columnAddress) <= $this->maxColumn;
            }
        };
    }
}
