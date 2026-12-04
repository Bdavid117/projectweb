<?php

namespace App\Support;

use App\Models\Student;

/**
 * Forma canónica del documento de identidad: la llave con la que se cruzan las cargas desde Excel, la API institucional y la
 * creación manual de estudiantes. Cada fuente escribe el mismo documento a su manera («1.088.000.001», 1088000001.0 de una celda
 * numérica, «CC 1088000001», un cero a la izquierda o un espacio de no separación copiado de la web); todas dan «1088000001».
 */
final class Document
{
    /** Prefijos de tipo de documento que pueden venir pegados al número. Solo se quitan si lo que sigue son únicamente dígitos. */
    private const TYPE_PREFIX = '/^(?:CC|TI|CE|RC|NUIP)(?=\d+$)/';

    public static function normalize(mixed $value): string
    {
        if (is_int($value)) {
            $value = (string) $value;
        } elseif (is_float($value)) {
            // Excel y JSON entregan los números enteros como decimales: 1088000001.0.
            $value = floor($value) === $value && abs($value) < 1e15 ? sprintf('%.0f', $value) : (string) $value;
        } elseif (! is_string($value)) {
            return '';
        }

        // Cualquier espacio Unicode (incluido el de no separación) y los caracteres invisibles de ancho cero.
        $text = (string) preg_replace('/[\s\p{Z}\x{200B}-\x{200D}\x{2060}\x{FEFF}]+/u', '', $value);

        // «1088000001.0» o «1088000001,00»: un número entero que pasó por una hoja de cálculo o un CSV. Un grupo de miles
        // («1088.000») tiene tres cifras y no entra aquí.
        $text = (string) preg_replace('/^(\d+)[.,]0{1,2}$/', '$1', $text);

        $text = mb_strtoupper((string) preg_replace('/[.,\-_\/\'’]+/u', '', $text));
        $text = (string) preg_replace(self::TYPE_PREFIX, '', $text);

        // Solo números: los ceros a la izquierda no cuentan (Excel los quita al guardar el documento como número).
        if (ctype_digit($text)) {
            return ltrim($text, '0') ?: '0';
        }

        return $text;
    }

    /**
     * Id de cada estudiante por documento canónico, para cruzar muchas filas sin una consulta por fila. Un documento guardado
     * en otro formato («1.088.000.001») también se encuentra; si dos guardados dan la misma llave, gana el que ya está en la forma
     * canónica.
     *
     * @return array<string, int>
     */
    public static function studentIndex(): array
    {
        $index = [];

        foreach (Student::query()->orderBy('id')->pluck('documento', 'id') as $id => $document) {
            $key = self::normalize($document);

            if (! isset($index[$key]) || $document === $key) {
                $index[$key] = $id;
            }
        }

        unset($index['']);

        return $index;
    }

    public static function findStudent(mixed $document): ?Student
    {
        $key = self::normalize($document);

        if ($key === '') {
            return null;
        }

        return Student::where('documento', $key)->first()
            ?? (($id = self::studentIndex()[$key] ?? null) ? Student::find($id) : null);
    }
}
