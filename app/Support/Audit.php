<?php

namespace App\Support;

use App\Models\AuditLog;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class Audit
{
    /**
     * Registra en la bitácora los campos que cambiaron al actualizar $model con $changes;
     * no guarda nada si ningún valor es distinto.
     */
    public static function update(Request $request, Model $model, array $changes, string $accion): void
    {
        $model->fill($changes);
        $dirty = $model->getDirty();

        if ($dirty === []) {
            return;
        }

        $old = array_map(self::plain(...), array_intersect_key($model->getOriginal(), $dirty));

        // Cambio y rastro van juntos: si falla el segundo, el primero se deshace y no queda un cambio sin bitácora.
        DB::transaction(function () use ($request, $model, $accion, $old, $dirty) {
            $model->save();
            self::log($request, $model, $accion, $old, $dirty);
        });
    }

    /** Valor tal como se guarda en la bitácora: las fechas sin zona (el JSON de Carbon las pasa a UTC) y los enums por su valor. */
    private static function plain(mixed $value): mixed
    {
        return match (true) {
            $value instanceof \DateTimeInterface => Carbon::instance($value)->toDateTimeString(),
            $value instanceof \BackedEnum => $value->value,
            default => $value,
        };
    }

    /** Asienta un hecho que no es una actualización de campos (alta o baja de un registro). */
    public static function log(Request $request, Model $model, string $accion, array $old = [], array $new = []): void
    {
        AuditLog::create([
            'user_id' => $request->user()->id,
            'auditable_type' => $model->getMorphClass(),
            'auditable_id' => $model->getKey(),
            'accion' => $accion,
            'valores_anteriores' => $old,
            'valores_nuevos' => $new,
            'ip' => $request->ip(),
        ]);
    }
}
