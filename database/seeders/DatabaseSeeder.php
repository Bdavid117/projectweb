<?php

namespace Database\Seeders;

// use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // Los catálogos reales siempre; la demostración (cuentas con contraseña conocida y datos de ejemplo) nunca en producción.
        $this->call(app()->environment('production') ? [CatalogSeeder::class] : [CatalogSeeder::class, DemoSeeder::class]);
    }
}
