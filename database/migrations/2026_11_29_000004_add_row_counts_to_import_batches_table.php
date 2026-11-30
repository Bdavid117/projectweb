<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * RF-05: la carga reporta filas insertadas, actualizadas y rechazadas. `filas_ok` sigue siendo la suma de las dos primeras y
 * `filas_error` las rechazadas; el motivo de cada rechazo va en `log` (JSON).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('import_batches', function (Blueprint $table) {
            $table->unsignedInteger('filas_insertadas')->default(0)->after('user_id');
            $table->unsignedInteger('filas_actualizadas')->default(0)->after('filas_insertadas');
        });
    }

    public function down(): void
    {
        Schema::table('import_batches', function (Blueprint $table) {
            $table->dropColumn(['filas_insertadas', 'filas_actualizadas']);
        });
    }
};
