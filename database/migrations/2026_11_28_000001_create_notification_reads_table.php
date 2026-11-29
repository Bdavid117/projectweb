<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Estado de lectura de la campana (#47). Las notificaciones se calculan a partir de los datos; aquí se guarda qué
 * aviso (por su clave estable, p. ej. «alerta:12») ya vio cada usuario, para no volver a contarlo como nuevo.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notification_reads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('clave', 120);
            $table->timestamp('leida_en')->useCurrent();
            $table->unique(['user_id', 'clave']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_reads');
    }
};
