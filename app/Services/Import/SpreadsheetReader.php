<?php

namespace App\Services\Import;

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;
use Throwable;

/**
 * Lee la primera hoja de un .xlsx y entrega las filas con el nombre canónico de cada columna.
 *
 * El archivo es entrada no confiable: se leen solo los valores (`setReadDataOnly`), las fórmulas NUNCA se calculan y solo
 * se cargan las primeras filas y columnas, de modo que una hoja enorme no agote la memoria.
 */
class SpreadsheetReader
{
    /** El reporte institucional «Estudiantes activos» tiene 37 columnas; con 30 se perdían el PAPA, el avance y el periodo del PAPA. */
    private const MAX_COLUMNS = 60;

    /** Cuántas filas de arriba se miran para encontrar los encabezados (el reporte trae un título combinado antes de ellos). */
    private const HEADER_SEARCH_ROWS = 15;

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

        $headerAt = self::headerRow($table, $type);
        $map = self::columnMap(is_array($table[$headerAt] ?? null) ? $table[$headerAt] : [], $type);

        $rows = [];
        foreach (array_slice($table, $headerAt + 1, null, true) as $index => $cells) {
            $data = [];
            foreach ($map as $name => $source) {
                $data[$name] = is_array($source) ? self::joined($cells, $source) : self::value($cells[$source] ?? null);
            }

            if (array_filter($data, fn ($value) => $value !== null) === []) {
                continue;
            }

            // Número de fila tal como lo ve la persona en Excel (la primera es la 1), no la posición en la lista.
            $rows[] = ['line' => $index + 1, 'data' => $data];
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
     * En qué fila están los encabezados. La plantilla los trae en la 1; el reporte institucional, en la 2 (la 1 es un título combinado y
     * vacío). Se elige, entre las primeras filas, la que más encabezados reconocidos tiene (la primera si hay empate). Si ninguna reconoce
     * ninguno, la primera fila con algo escrito: así el error dice qué columnas faltan.
     *
     * @param  list<array<int, mixed>>  $table
     */
    private static function headerRow(array $table, ImportType $type): int
    {
        $known = [];
        foreach ($type->columns() as $name => $definition) {
            foreach ([$name, ...($definition['aliases'] ?? []), ...($definition['parts'] ?? [])] as $title) {
                $known[self::normalize($title)] = true;
            }
        }

        $best = null;
        $bestScore = 0;
        $firstWritten = null;

        foreach (array_slice($table, 0, self::HEADER_SEARCH_ROWS, true) as $index => $cells) {
            $titles = array_filter(array_map(fn ($cell) => is_string($cell) || is_numeric($cell) ? self::normalize((string) $cell) : '', is_array($cells) ? $cells : []));
            $firstWritten ??= $titles === [] ? null : $index;
            $score = count(array_unique(array_filter($titles, fn (string $title) => isset($known[$title]))));

            if ($score > $bestScore) {
                [$best, $bestScore] = [$index, $score];
            }
        }

        return $best ?? $firstWritten ?? 0;
    }

    /** @return array<string, int|list<int>> nombre canónico => índice de columna (o varios, si el valor se arma juntando columnas) */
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

            // Sin columna propia, el valor puede armarse con varias («nombre» = nombre + primer apellido + segundo apellido).
            $parts = [];
            foreach ($definition['parts'] ?? [] as $part) {
                if (isset($byHeader[self::normalize($part)])) {
                    $parts[] = $byHeader[self::normalize($part)];
                }
            }

            if ($found !== null) {
                $map[$name] = $found;
            } elseif ($parts !== []) {
                $map[$name] = $parts;
            } elseif ($definition['required']) {
                $missing[] = '«'.$name.'»';
            }
        }

        if ($missing !== []) {
            throw new ImportFileException('Faltan columnas obligatorias en los encabezados: '.implode(', ', $missing).'. Descargue la plantilla para ver los encabezados esperados.');
        }

        return $map;
    }

    /**
     * Junta el texto de varias celdas con un espacio, saltando las vacías («JUAN», «PEREZ», null → «JUAN PEREZ»).
     *
     * @param  array<int, mixed>  $cells
     * @param  list<int>  $indexes
     */
    private static function joined(array $cells, array $indexes): ?string
    {
        $texts = array_filter(array_map(fn (int $index) => self::value($cells[$index] ?? null), $indexes), fn (?string $text) => $text !== null);

        return $texts === [] ? null : implode(' ', $texts);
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
