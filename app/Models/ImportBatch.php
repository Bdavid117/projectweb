<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ImportBatch extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['tipo', 'archivo', 'user_id', 'filas_insertadas', 'filas_actualizadas', 'filas_ok', 'filas_error', 'log'];

    /** Filas rechazadas con su motivo, tal como las guardó la carga: lista de ['fila' => int, 'motivo' => string]. */
    public function rejections(): array
    {
        $decoded = json_decode((string) $this->log, true);

        return is_array($decoded['rechazos'] ?? null) ? $decoded['rechazos'] : [];
    }

    /** Filas que se dejaron pasar a propósito (por ejemplo, de otro plan): no son errores. */
    public function skipped(): int
    {
        return (int) (json_decode((string) $this->log, true)['omitidas'] ?? 0);
    }

    /** Avisos del cierre de la carga («Historia académica del periodo 2026-2: 450 registros.», «3 alertas nuevas.»). */
    public function notes(): array
    {
        $decoded = json_decode((string) $this->log, true);

        return is_array($decoded['avisos'] ?? null) ? array_values(array_filter($decoded['avisos'], 'is_string')) : [];
    }

    /** True si hubo más rechazos que los que se guardaron en el detalle. */
    public function rejectionsTruncated(): bool
    {
        return (bool) (json_decode((string) $this->log, true)['truncado'] ?? false);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
