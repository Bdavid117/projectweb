<?php

namespace Database\Seeders;

use App\Models\AcademicTerm;
use App\Models\ExperienceType;
use App\Models\RequestType;
use Illuminate\Database\Seeder;

/**
 * Catálogos REALES, seguros para producción: periodos, tipos de solicitud y tipos de experiencia. Los colegios y las empresas los
 * carga Coordinación desde «Catálogos»; los de ejemplo viven en DemoSeeder.
 */
class CatalogSeeder extends Seeder
{
    public function run(): void
    {
        // Fechas de referencia (editables en «Catálogos»). Se siembran varios años por delante: sin un periodo que cubra la fecha, la
        // sincronización diaria no tiene dónde guardar la foto de hoy.
        foreach (range(2019, 2030) as $year) {
            AcademicTerm::updateOrCreate(['codigo' => "$year-1"], ['fecha_inicio' => "$year-02-01", 'fecha_fin' => "$year-06-15"]);
            AcademicTerm::updateOrCreate(['codigo' => "$year-2"], ['fecha_inicio' => "$year-08-01", 'fecha_fin' => "$year-12-15"]);
        }

        foreach ([
            'Cancelación de asignatura', 'Reingreso al programa', 'Homologación de créditos',
            'Ampliación de cupo de créditos', 'Otras',
        ] as $nombre) {
            RequestType::updateOrCreate(['nombre' => $nombre]);
        }

        foreach ([
            ['Pasantía', 'Pasantía'],
            ['Semillero o grupo de investigación', 'Investigación'],
            ['Proyecto de investigación o extensión', 'Investigación'],
            ['Grupo deportivo o cultural', 'Deporte y cultura'],
            ['Asistencia o ponencia en evento', 'Eventos y publicaciones'],
            ['Publicación o certificación', 'Eventos y publicaciones'],
            ['Vinculación (auxiliar, becario o monitor)', 'Vinculación'],
            ['Programa SUMA', 'Programa'],
        ] as [$nombre, $categoria]) {
            ExperienceType::updateOrCreate(['nombre' => $nombre], ['categoria' => $categoria]);
        }
    }
}
