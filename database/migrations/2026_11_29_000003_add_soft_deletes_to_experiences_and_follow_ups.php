<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** RNF-19: los registros históricos del estudiante usan borrado lógico; las experiencias y los seguimientos de práctica se borraban de verdad. */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['experiences', 'internship_follow_ups'] as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->softDeletes();
            });
        }
    }

    public function down(): void
    {
        foreach (['experiences', 'internship_follow_ups'] as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->dropSoftDeletes();
            });
        }
    }
};
