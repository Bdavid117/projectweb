<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('internships', function (Blueprint $table) {
            // RF-21: la práctica se registra en un periodo académico, igual que tutorías y trabajos de grado. Es nullable
            // porque las prácticas anteriores a esta migración no lo tenían.
            $table->foreignId('term_id')->nullable()->after('company_id')->constrained('academic_terms')->restrictOnDelete();
            // RF-24: cada apreciación final (la del jefe y la del asesor) conserva su propia fecha.
            $table->date('apreciacion_jefe_fecha')->nullable()->after('apreciacion_jefe');
            $table->date('apreciacion_asesor_fecha')->nullable()->after('apreciacion_asesor');
        });
    }

    public function down(): void
    {
        Schema::table('internships', function (Blueprint $table) {
            $table->dropConstrainedForeignId('term_id');
            $table->dropColumn(['apreciacion_jefe_fecha', 'apreciacion_asesor_fecha']);
        });
    }
};
