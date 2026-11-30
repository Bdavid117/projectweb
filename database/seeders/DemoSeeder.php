<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\AcademicRecord;
use App\Models\AcademicTerm;
use App\Models\AdmissionProfile;
use App\Models\Alert;
use App\Models\CommitteeRequest;
use App\Models\Company;
use App\Models\Experience;
use App\Models\ExperienceType;
use App\Models\Internship;
use App\Models\RequestStatusHistory;
use App\Models\RequestType;
use App\Models\School;
use App\Models\Student;
use App\Models\Thesis;
use App\Models\TutorAssignment;
use App\Models\TutorRequest;
use App\Models\Tutorship;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

class DemoSeeder extends Seeder
{
    public function run(): void
    {
        // Crea cuentas con la contraseña «password»: en producción sería una puerta abierta. Para la primera cuenta real, use
        // `php artisan coordinacion:crear`.
        if (app()->environment('production')) {
            throw new RuntimeException('DemoSeeder crea cuentas con contraseña conocida y no se ejecuta en producción. Cree la primera cuenta con «php artisan coordinacion:crear».');
        }

        // Catálogos de ejemplo (no van a producción: ahí los carga Coordinación).
        School::updateOrCreate(['nombre' => 'Colegio Nacional de Manizales'], ['caracter' => 'publico', 'municipio' => 'Manizales']);
        School::updateOrCreate(['nombre' => 'Colegio Los Ángeles'], ['caracter' => 'privado', 'municipio' => 'Manizales']);
        Company::updateOrCreate(['nombre' => 'Softlogic S.A.S.'], ['nit' => '900123456-1', 'sector' => 'Tecnología', 'tamano' => 'Mediana', 'ciudad' => 'Manizales']);

        $this->user('Ana Restrepo', 'coordinacion@unal.edu.co', Role::Coordinacion);
        // Profesor con tutorados (vínculos aceptados); profesor@ no tiene ninguno y sirve para probar la solicitud de tutoría.
        $tutor = $this->user('Carlos Pineda', 'profesor2@unal.edu.co', Role::Profesor);
        $profesor = $this->user('María Londoño', 'profesor@unal.edu.co', Role::Profesor);

        $term = AcademicTerm::where('codigo', '2026-2')->firstOrFail();

        // [codigo, nombre, cohorte, papa, avance, estado]
        $roster = [
            ['2019087', 'Ruiz Salazar, Andrés', '2019-2', '3.20', 88, 'activo'],
            ['2020123', 'Pérez Rojas, Juan Sebastián', '2020-1', '4.10', 72, 'activo'],
            ['2021045', 'Gómez Ruiz, Laura', '2021-1', '3.70', 55, 'activo'],
            ['2021098', 'Cardona Vélez, Mateo', '2021-2', '2.90', 41, 'en_riesgo'],
            ['2022011', 'Martínez Cruz, Diana', '2022-1', '4.40', 31, 'activo'],
            ['2022076', 'Ospina Lara, Sofía', '2022-2', '3.50', 27, 'activo'],
            ['2023019', 'Herrera Niño, Camilo', '2023-1', '3.80', 19, 'activo'],
            ['2023044', 'Valencia Toro, Ana', '2023-2', '4.00', 15, 'intercambio'],
        ];

        $students = [];
        foreach ($roster as [$codigo, $nombre, $cohorte, $papa, $avance, $estado]) {
            $email = $codigo === '2020123' ? 'estudiante@unal.edu.co' : "est{$codigo}@unal.edu.co";
            $user = $this->user($nombre, $email, Role::Estudiante);

            $student = Student::updateOrCreate(['codigo' => $codigo], [
                'user_id' => $user->id, 'documento' => '10'.$codigo, 'cohorte' => $cohorte,
                'estado' => $estado, 'fecha_ingreso' => substr($cohorte, 0, 4).(str_ends_with($cohorte, '-1') ? '-02-03' : '-08-03'),
            ]);
            $students[$codigo] = $student;

            AcademicRecord::updateOrCreate(['student_id' => $student->id, 'term_id' => $term->id], [
                'papa' => $papa, 'promedio_periodo' => $papa, 'cupo_creditos' => 21,
                'creditos_cursados' => (int) round($avance * 160 / 100), 'porcentaje_avance' => $avance,
                'numero_matricula' => 7, 'sincronizado_en' => now(),
            ]);
        }

        $this->seedJuanHistory($students['2020123'], $term, $tutor, $profesor);
        $this->seedAccompaniment($students, $term, $tutor);
        $this->seedRequests($students, $term);
    }

    private function seedJuanHistory(Student $juan, AcademicTerm $term, User $tutor, User $profesor): void
    {
        $juan->academicRecords()->where('term_id', $term->id)->update(['promedio_periodo' => '4.00']);

        foreach ([['2020-1', '3.40', 16], ['2021-1', '3.60', 32], ['2021-2', '3.50', 48], ['2022-1', '3.90', 66], ['2022-2', '4.20', 84], ['2023-1', '4.00', 100]] as [$periodo, $papa, $creditos]) {
            AcademicRecord::updateOrCreate(
                ['student_id' => $juan->id, 'term_id' => AcademicTerm::where('codigo', $periodo)->value('id')],
                ['papa' => $papa, 'promedio_periodo' => $papa, 'cupo_creditos' => 21, 'creditos_cursados' => $creditos,
                    'porcentaje_avance' => round($creditos / 160 * 100, 2), 'numero_matricula' => 1]
            );
        }

        AdmissionProfile::updateOrCreate(['student_id' => $juan->id], [
            'school_id' => School::where('nombre', 'Colegio Nacional de Manizales')->value('id'),
            'puntaje_saber11' => 340.5, 'puntaje_admision' => 78.4,
        ]);

        $this->link($juan, $tutor, $term);

        foreach ([
            ['2026-09-12', 'Seguimiento a carga académica', 'Acordó reducir a 15 créditos el próximo periodo.'],
            ['2026-05-03', 'Orientación sobre modalidad de grado', 'Interesado en pasantía; se remitió a Coordinación.'],
            ['2025-11-18', 'Revisión de avance', 'Sin novedades; continúa según plan.'],
        ] as [$fecha, $motivo, $observaciones]) {
            Tutorship::updateOrCreate(
                ['student_id' => $juan->id, 'tutor_id' => $tutor->id, 'fecha' => $fecha],
                ['motivo' => $motivo, 'observaciones' => $observaciones]
            );
        }

        foreach ([
            ['Semillero de investigación SIGMA', 'Semillero o grupo de investigación', '2022-02-01', '2022-06-15'],
            ['Monitoría de Bases de Datos', 'Vinculación (auxiliar, becario o monitor)', '2023-08-01', '2023-12-15'],
            ['Pasantía Sígueme · Univ. de Antioquia', 'Pasantía', '2024-02-01', '2024-06-15'],
            ['Ponencia en Congreso Colombiano de Computación', 'Asistencia o ponencia en evento', '2025-08-20', '2025-08-22'],
        ] as [$nombre, $tipo, $inicio, $fin]) {
            Experience::updateOrCreate(
                ['student_id' => $juan->id, 'nombre' => $nombre],
                ['experience_type_id' => ExperienceType::where('nombre', $tipo)->value('id'), 'fecha_inicio' => $inicio, 'fecha_fin' => $fin, 'validada' => true]
            );
        }

        $thesis = Thesis::updateOrCreate(['student_id' => $juan->id, 'term_id' => $term->id], [
            'modalidad' => 'pasantia', 'estado' => 'en_desarrollo', 'director_id' => $profesor->id,
        ]);
        // Traza del alta (RF-18/RF-20): Coordinación la registró al aprobarse la propuesta.
        $thesis->statusHistory()->firstOrCreate(['estado_anterior' => null, 'estado_nuevo' => 'en_desarrollo'], [
            'user_id' => User::where('email', 'coordinacion@unal.edu.co')->value('id'), 'fecha' => '2026-08-03 09:00',
        ]);

        $internship = Internship::updateOrCreate(
            ['student_id' => $juan->id, 'company_id' => Company::where('nombre', 'Softlogic S.A.S.')->value('id')],
            ['term_id' => $term->id, 'asesor_id' => $tutor->id, 'fecha_inicio' => '2026-07-01', 'fecha_fin' => '2026-12-15']
        );

        foreach ([
            ['2026-08-05', 'Primera visita: el estudiante se integró al equipo de desarrollo y tiene un plan de trabajo claro.'],
            ['2026-09-16', 'Avance según lo previsto; el jefe destaca su autonomía en las tareas de integración de APIs.'],
        ] as [$fecha, $observacion]) {
            $internship->followUps()->updateOrCreate(['fecha' => $fecha], ['observacion' => $observacion, 'autor_id' => $tutor->id]);
        }

        Alert::updateOrCreate(['student_id' => $juan->id, 'tipo' => 'caida_papa'], [
            'detalle' => 'Caída del PAPA frente al periodo anterior', 'fecha_deteccion' => '2026-09-12',
        ]);
    }

    /** Un vínculo de tutoría nace de una solicitud aceptada por el estudiante, igual que en la aplicación. */
    private function link(Student $student, User $tutor, AcademicTerm $term): void
    {
        TutorAssignment::updateOrCreate(['student_id' => $student->id, 'term_id' => $term->id], ['tutor_id' => $tutor->id]);
        TutorRequest::updateOrCreate(
            ['student_id' => $student->id, 'tutor_id' => $tutor->id, 'estado' => TutorRequest::ACCEPTED],
            ['mensaje' => 'Quisiera acompañarle como tutor durante este periodo.', 'respondida_en' => now()]
        );
    }

    private function seedAccompaniment(array $students, AcademicTerm $term, User $tutor): void
    {
        foreach (['2021045', '2021098', '2022011', '2022076'] as $codigo) {
            $this->link($students[$codigo], $tutor, $term);
        }

        foreach ([
            ['2021045', '2026-07-03', 'Seguimiento de solicitud', 'Se revisó el trámite de reingreso.'],
            ['2021098', '2026-05-20', 'Alerta temprana', 'PAPA por debajo del umbral; se acordó plan de estudio.'],
            ['2022011', '2026-09-01', 'Revisión de avance', 'Avance acorde con el plan.'],
            ['2022076', '2026-08-28', 'Seguimiento a carga académica', 'Mantiene 18 créditos.'],
        ] as [$codigo, $fecha, $motivo, $observaciones]) {
            Tutorship::updateOrCreate(
                ['student_id' => $students[$codigo]->id, 'tutor_id' => $tutor->id, 'fecha' => $fecha],
                ['motivo' => $motivo, 'observaciones' => $observaciones]
            );
        }

        foreach ([
            ['2021045', 'solicitudes_recurrentes', 'Tercera solicitud del mismo tipo en el periodo', '2026-09-10', false],
            ['2019087', 'matricula_sin_avance', 'Matrícula sin avance en créditos', '2026-09-05', false],
            ['2022011', 'sin_tutoria', 'Sin registro de tutoría en dos periodos', '2026-09-01', true],
        ] as [$codigo, $tipo, $detalle, $fecha, $atendida]) {
            Alert::updateOrCreate(
                ['student_id' => $students[$codigo]->id, 'tipo' => $tipo],
                ['detalle' => $detalle, 'fecha_deteccion' => $fecha, 'atendida' => $atendida]
            );
        }
    }

    private function seedRequests(array $students, AcademicTerm $term): void
    {
        foreach ([
            ['2020123', 'Cancelación de asignatura', 'radicada', '2026-09-10'],
            ['2021045', 'Reingreso al programa', 'en_revision', '2026-09-05'],
        ] as [$codigo, $tipo, $estado, $fecha]) {
            $request = CommitteeRequest::updateOrCreate(
                ['student_id' => $students[$codigo]->id, 'request_type_id' => RequestType::where('nombre', $tipo)->value('id'), 'term_id' => $term->id],
                ['descripcion' => "Solicitud de ejemplo: $tipo.", 'estado' => $estado, 'fecha_radicacion' => $fecha]
            );

            RequestStatusHistory::firstOrCreate(
                ['request_id' => $request->id, 'estado_nuevo' => 'radicada'],
                ['estado_anterior' => null, 'user_id' => $students[$codigo]->user_id, 'fecha' => $fecha]
            );
        }
    }

    private function user(string $name, string $email, Role $role): User
    {
        return User::updateOrCreate(
            ['email' => $email],
            ['name' => $name, 'role' => $role, 'password' => 'password', 'active' => true]
        );
    }
}
