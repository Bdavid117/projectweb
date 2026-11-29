<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // RF-20: cada cambio de estado del trabajo de grado guarda el estado anterior, el nuevo, el autor y la fecha.
        Schema::create('thesis_status_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('thesis_id')->constrained('theses')->cascadeOnDelete();
            $table->string('estado_anterior')->nullable();
            $table->string('estado_nuevo');
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->timestamp('fecha');
            $table->timestamps();
        });

        // Un solo trabajo de grado vigente por estudiante: uno cancelado se conserva y permite registrar otro.
        DB::statement("CREATE UNIQUE INDEX theses_student_vigente_unique ON theses (student_id) WHERE estado <> 'cancelado'");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS theses_student_vigente_unique');
        Schema::dropIfExists('thesis_status_history');
    }
};
