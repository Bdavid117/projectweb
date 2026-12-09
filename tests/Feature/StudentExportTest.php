<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AcademicTerm;
use App\Models\AuditLog;
use App\Models\Student;
use App\Models\User;
use App\Support\StudentDossier;
use App\Support\StudentRoster;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StudentExportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function juan(): Student
    {
        return Student::where('codigo', '2020123')->firstOrFail();
    }

    public function test_coordination_exports_the_list_to_excel(): void
    {
        $this->signInSeeded(Role::Coordinacion);

        $response = $this->get('/estudiantes/exportar');

        $response->assertOk();
        $response->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $this->assertStringContainsString('.xlsx', $response->headers->get('content-disposition'));
        $this->assertStringStartsWith('PK', $response->streamedContent()); // un .xlsx es un zip (empieza con PK)
    }

    public function test_coordination_exports_the_list_to_pdf(): void
    {
        $this->signInSeeded(Role::Coordinacion);

        $response = $this->get('/estudiantes/exportar?formato=pdf');

        $response->assertOk();
        $response->assertHeader('content-type', 'application/pdf');
        $this->assertStringContainsString('.pdf', $response->headers->get('content-disposition'));
        $this->assertStringStartsWith('%PDF', $response->getContent());
    }

    /** Dompdf arma todo el PDF en memoria (~0,35 MB por estudiante): con ~1000 estudiantes el listado agotaba los 128 MB y daba un 500. */
    public function test_a_pdf_list_too_big_for_memory_is_refused_with_a_clear_message_and_is_not_recorded_as_exported(): void
    {
        config(['program.export_pdf_max_rows' => 3]);
        $this->signInSeeded(Role::Coordinacion);

        $response = $this->from('/estudiantes')->get('/estudiantes/exportar?formato=pdf');

        $response->assertRedirect('/estudiantes');
        $this->assertStringContainsString('El PDF admite hasta 3 estudiantes', session('error'));
        $this->assertStringContainsString('exporte a Excel', session('error'));
        $this->assertSame(0, AuditLog::where('accion', 'exportacion_listado')->count(), 'Lo que no se entregó no cuenta como exportado.');
    }

    public function test_the_excel_list_has_no_such_limit_and_a_pdf_within_the_limit_is_delivered_and_recorded(): void
    {
        config(['program.export_pdf_max_rows' => 3]);
        $this->signInSeeded(Role::Coordinacion);
        $this->get('/estudiantes/exportar')->assertOk()->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        config(['program.export_pdf_max_rows' => 100]);
        $this->get('/estudiantes/exportar?formato=pdf')->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertSame(1, AuditLog::where('accion', 'exportacion_listado')->where('valores_nuevos->formato', 'pdf')->count());
    }

    /** Un estudiante puede escribir su propio nombre (RF-06) y Coordinación abre la exportación en Excel: un texto «=…» no puede ser una fórmula. */
    public function test_text_that_looks_like_a_formula_is_exported_as_text_in_every_excel_file(): void
    {
        $juan = $this->juan();
        $juan->user->forceFill(['name' => '=HYPERLINK("http://evil.example","x")'])->save();
        $this->signInSeeded(Role::Coordinacion);

        foreach (['/estudiantes/exportar', '/estudiantes/'.$juan->id.'/exportar'] as $url) {
            $file = $this->get($url)->streamedContent();
            $path = tempnam(sys_get_temp_dir(), 'xl').'.xlsx';
            file_put_contents($path, $file);
            $zip = new \ZipArchive;
            $zip->open($path);
            $xml = '';
            for ($i = 0; $i < $zip->numFiles; $i++) {
                if (str_starts_with($zip->getNameIndex($i), 'xl/worksheets/') || $zip->getNameIndex($i) === 'xl/sharedStrings.xml') {
                    $xml .= $zip->getFromIndex($i);
                }
            }
            $zip->close();
            @unlink($path);

            $this->assertStringNotContainsString('<f>', $xml, "{$url}: una celda quedó como fórmula.");
            $this->assertStringContainsString('HYPERLINK', $xml, "{$url}: el texto sí debe aparecer, como texto.");
        }
    }

    public function test_only_staff_can_export_the_list(): void
    {
        $this->signInSeeded(Role::Estudiante);
        $this->get('/estudiantes/exportar')->assertForbidden();
    }

    public function test_the_list_export_respects_the_role_scope_and_the_filters(): void
    {
        $term = AcademicTerm::current();

        // Coordinación ve a todos; un filtro de estado se respeta.
        $coord = User::where('email', 'coordinacion@unal.edu.co')->firstOrFail();
        $all = StudentRoster::rows(StudentRoster::query($coord, StudentRoster::filters(request()), $term), $term);
        $this->assertGreaterThan(1, count($all));

        $filtered = StudentRoster::rows(StudentRoster::query($coord, ['q' => '', 'cohorte' => '', 'estado' => 'en_riesgo', 'tutor' => 0], $term), $term);
        $this->assertNotEmpty($filtered);
        foreach ($filtered as $row) {
            $this->assertSame('En riesgo', $row['estado']);
        }

        // El profesor con tutorados solo exporta a los suyos (mismo alcance que la pantalla).
        $tutor = User::where('email', 'profesor2@unal.edu.co')->firstOrFail();
        $mine = StudentRoster::rows(StudentRoster::query($tutor, ['q' => '', 'cohorte' => '', 'estado' => '', 'tutor' => 0], $term), $term);
        $this->assertNotEmpty($mine);
        $this->assertLessThan(count($all), count($mine));
    }

    public function test_the_dossier_omits_the_sensitive_fields(): void
    {
        $juan = $this->juan();
        $note = $juan->tutorships()->whereNotNull('observaciones')->value('observaciones');
        $this->assertNotNull($note, 'El estudiante de prueba debe tener una tutoría con observaciones.');

        $data = StudentDossier::build($juan);

        // No hay secciones de salud ni psicosociales.
        $this->assertArrayNotHasKey('salud', $data);
        $this->assertArrayNotHasKey('saberPro', $data);

        // Las tutorías solo llevan fecha y motivo: la observación (sensible) no se exporta.
        $this->assertNotEmpty($data['tutorias']);
        foreach ($data['tutorias'] as $tutoria) {
            $this->assertSame(['fecha', 'motivo'], array_keys($tutoria));
        }
        $this->assertStringNotContainsString($note, json_encode($data, JSON_UNESCAPED_UNICODE));
    }

    public function test_coordination_exports_a_student_file_to_excel_and_pdf(): void
    {
        $this->signInSeeded(Role::Coordinacion);
        $id = $this->juan()->id;

        $excel = $this->get("/estudiantes/$id/exportar");
        $excel->assertOk()->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        $pdf = $this->get("/estudiantes/$id/exportar?formato=pdf");
        $pdf->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
    }

    public function test_each_export_is_recorded_in_the_audit_log(): void
    {
        $this->signInSeeded(Role::Coordinacion);

        $this->get('/estudiantes/exportar?estado=activo');
        $log = AuditLog::where('accion', 'exportacion_listado')->firstOrFail();
        $this->assertSame('excel', $log->valores_nuevos['formato']);
        $this->assertSame('activo', $log->valores_nuevos['filtros']['estado']);

        $this->get('/estudiantes/'.$this->juan()->id.'/exportar?formato=pdf');
        $ficha = AuditLog::where('accion', 'exportacion_ficha')->firstOrFail();
        $this->assertSame('pdf', $ficha->valores_nuevos['formato']);
        $this->assertSame($this->juan()->id, $ficha->auditable_id);
    }

    public function test_the_file_export_respects_the_view_scope(): void
    {
        $id = $this->juan()->id;

        // profesor@ no tiene vínculo con Juan.
        $this->signInSeeded(Role::Profesor);
        $this->get("/estudiantes/$id/exportar")->assertForbidden();

        // El profesor con vínculo sí.
        $this->signInSeededTutor();
        $this->get("/estudiantes/$id/exportar")->assertOk();

        // El estudiante no exporta fichas.
        $this->signInSeeded(Role::Estudiante);
        $this->get("/estudiantes/$id/exportar")->assertForbidden();
    }
}
