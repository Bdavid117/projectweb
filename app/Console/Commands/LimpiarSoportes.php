<?php

namespace App\Console\Commands;

use App\Models\RequestAttachment;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Borra de `soportes/` los archivos que no tienen un registro en `request_attachments` (#38). Si la radicación se cae a
 * mitad (por ejemplo un error fatal de PHP), la transacción se revierte pero el archivo ya escrito puede quedar suelto.
 * Solo toca archivos con más de una hora, para no borrar los de una radicación que esté en curso.
 */
class LimpiarSoportes extends Command
{
    protected $signature = 'soportes:limpiar {--simular : Lista los archivos huérfanos sin borrarlos}';

    protected $description = 'Elimina los soportes de solicitudes que quedaron sin registro en la base de datos';

    public function handle(): int
    {
        $known = RequestAttachment::pluck('ruta')->flip();
        $limit = now()->subHour()->getTimestamp();

        $orphans = collect(Storage::allFiles('soportes'))
            ->reject(fn (string $path) => $known->has($path))
            ->filter(fn (string $path) => Storage::lastModified($path) < $limit)
            ->values();

        if ($orphans->isEmpty()) {
            $this->info('No hay soportes huérfanos.');

            return self::SUCCESS;
        }

        $orphans->each(fn (string $path) => $this->line(($this->option('simular') ? 'Huérfano: ' : 'Eliminado: ').$path));

        if (! $this->option('simular')) {
            Storage::delete($orphans->all());
        }

        $this->info($orphans->count().' '.($orphans->count() === 1 ? 'archivo' : 'archivos').($this->option('simular') ? ' por eliminar.' : ' eliminados.'));

        return self::SUCCESS;
    }
}
