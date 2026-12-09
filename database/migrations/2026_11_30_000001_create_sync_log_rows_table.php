<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Los datos que la API entregó en cada corrida, para mostrarlos en la pantalla de Sincronizaciones. Los valores se guardan como
        // llegaron (texto): una fila rechazada por un valor fuera de rango también se muestra. Sin ninguna columna para nombres.
        Schema::create('sync_log_rows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sync_log_id')->constrained('sync_logs')->cascadeOnDelete();
            $table->string('documento', 40);
            $table->foreignId('student_id')->nullable()->constrained('students')->nullOnDelete();
            $table->string('papa', 40)->nullable();
            $table->string('promedio_periodo', 40)->nullable();
            $table->string('cupo_creditos', 40)->nullable();
            $table->string('porcentaje_avance', 40)->nullable();
            $table->string('numero_matricula', 40)->nullable();
            $table->string('resultado', 20); // creado, actualizado, sin_cambios, cerrado, rechazado, omitido, solo_api
            $table->string('mensaje', 255)->nullable();

            $table->index(['sync_log_id', 'resultado']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sync_log_rows');
    }
};
