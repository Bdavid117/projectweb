<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AcademicRecord;
use App\Models\AcademicTerm;
use App\Models\Alert;
use App\Models\AuditLog;
use App\Models\ImportBatch;
use App\Models\Student;
use App\Models\User;
use App\Services\Sync\AcademicSync;
use App\Support\AlertRules;
use App\Support\TermCode;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

/**
 * El reporte institucional «Estudiantes activos» (mokup/EstudiantesActivos.xlsx): una hoja cuya fila 1 es un título combinado y vacío
 * (A1:AL1), con los 37 encabezados en la fila 2. Se carga tal como se descarga, sin reordenarlo ni borrar columnas.
 * Los datos de estas pruebas son inventados; solo el diseño del archivo es el real.
 */
class InstitutionalStudentFileTest extends TestCase
{
    use RefreshDatabase;

    /** Encabezados en el orden exacto del archivo. */
    private const HEADERS = [
        'PERIODO', 'SEDE', 'FACULTAD', 'COD_PLAN', 'PLAN', 'CONVENIO_PLAN', 'NIVEL', 'NOMBRE_LEGAL', 'APELLIDO1_LEGAL', 'APELLIDO2_LEGAL',
        'T_DOCUMENTO', 'DOCUMENTO', 'EXPEDIENTE', 'CONVOCATORIA', 'APERTURA', 'ACCESO', 'SUBACCESO', 'MATRICULADO', 'CAUSA_BLOQUEO',
        'FECHA_BLOQUEO', 'PERIODO_BLOQUEO', 'EDAD', 'SEXO_LEGAL', 'GENERO', 'LOGIN', 'CORREO', 'ESTRATO', 'PBM', 'MATRICULAS',
        'TIPCOLEGIO', 'MODACADEMICA', 'ANO_TERMINACION_COLEGIO', 'NODO_INICIO', 'PROM_ACADEMICO_ACTUAL', 'PAPA', 'PERIODO_PAPA', 'AVANCE_CARRERA',
    ];

    /** @var list<string> */
    private array $tempFiles = [];

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $path) {
            @unlink($path);
        }

        parent::tearDown();
    }

    /** Una fila del reporte; los valores numéricos van como números, igual que los guarda Excel. */
    private function row(array $overrides = []): array
    {
        return $overrides + [
            'PERIODO' => '2026-2', 'SEDE' => 'Manizales', 'FACULTAD' => 'Administración', 'COD_PLAN' => '3068',
            'PLAN' => 'Administración de Sistemas Informáticos', 'CONVENIO_PLAN' => null, 'NIVEL' => 'Pregrado',
            'NOMBRE_LEGAL' => 'JUAN SEBASTIAN', 'APELLIDO1_LEGAL' => 'PEREZ', 'APELLIDO2_LEGAL' => 'ROJAS', 'T_DOCUMENTO' => 'CC',
            'DOCUMENTO' => 1088000101, 'EXPEDIENTE' => 2022101, 'CONVOCATORIA' => '2022-1', 'APERTURA' => 'REGULAR', 'ACCESO' => 'Regular',
            'SUBACCESO' => null, 'MATRICULADO' => 'SI', 'CAUSA_BLOQUEO' => null, 'FECHA_BLOQUEO' => null, 'PERIODO_BLOQUEO' => null,
            'EDAD' => 21, 'SEXO_LEGAL' => 'M', 'GENERO' => null, 'LOGIN' => 'jperez', 'CORREO' => 'JPerez@unal.edu.co', 'ESTRATO' => 3,
            'PBM' => 40, 'MATRICULAS' => 5, 'TIPCOLEGIO' => 'Público', 'MODACADEMICA' => 'Académico', 'ANO_TERMINACION_COLEGIO' => 2021,
            'NODO_INICIO' => null, 'PROM_ACADEMICO_ACTUAL' => 3.9, 'PAPA' => 3.85, 'PERIODO_PAPA' => '2026-1', 'AVANCE_CARRERA' => 60.5,
        ];
    }

    /** Libro con el diseño del reporte: fila 1 = título combinado vacío (A1:AL1), fila 2 = encabezados, desde la 3 los datos. */
    private function report(array $rows, string $name = 'EstudiantesActivos.xlsx'): UploadedFile
    {
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet()->setTitle('Sheet2');
        $sheet->setCellValue('A1', '');
        $sheet->mergeCells('A1:AL1');

        foreach (self::HEADERS as $c => $header) {
            $sheet->setCellValueExplicit([$c + 1, 2], $header, DataType::TYPE_STRING);
        }

        foreach (array_values($rows) as $r => $row) {
            foreach (self::HEADERS as $c => $header) {
                $value = $row[$header] ?? null;
                if ($value === null) {
                    continue;
                }

                is_string($value)
                    ? $sheet->setCellValueExplicit([$c + 1, $r + 3], $value, DataType::TYPE_STRING)
                    : $sheet->setCellValue([$c + 1, $r + 3], $value);
            }
        }

        $path = tempnam(sys_get_temp_dir(), 'rep').'.xlsx';
        (new Xlsx($book))->save($path);
        $book->disconnectWorksheets();
        $this->tempFiles[] = $path;

        return new UploadedFile($path, $name, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    private function upload(UploadedFile $file)
    {
        return $this->post('/admin/cargas', ['tipo' => 'estudiantes', 'archivo' => $file]);
    }

    private function batch(): ImportBatch
    {
        return ImportBatch::latest('id')->firstOrFail();
    }

    private function term(string $code): AcademicTerm
    {
        return AcademicTerm::where('codigo', $code)->firstOrFail();
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->signInSeeded(Role::Coordinacion);
    }

    // --- identidad ------------------------------------------------------------------------------------------------------

    public function test_the_report_loads_as_it_is_downloaded_with_its_title_row_and_all_37_columns(): void
    {
        $this->upload($this->report([
            $this->row(),
            $this->row(['NOMBRE_LEGAL' => 'LAURA', 'APELLIDO1_LEGAL' => 'GOMEZ', 'APELLIDO2_LEGAL' => null, 'DOCUMENTO' => 1088000102, 'EXPEDIENTE' => 2022102, 'CORREO' => 'lgomez@unal.edu.co']),
        ]))->assertRedirect();

        $batch = $this->batch();
        $this->assertSame([2, 0, 0], [$batch->filas_insertadas, $batch->filas_actualizadas, $batch->filas_error], json_encode($batch->rejections()));

        $student = Student::where('documento', '1088000101')->firstOrFail();
        $this->assertSame('2022101', $student->codigo, 'El código sale de EXPEDIENTE.');
        $this->assertSame('2022-1', $student->cohorte, 'La cohorte sale de CONVOCATORIA.');
        $this->assertSame('activo', $student->estado);
        $this->assertSame('2022-02-03', $student->fecha_ingreso->format('Y-m-d'));
        $this->assertSame('Juan Sebastian Perez Rojas', $student->user->name, 'Las tres columnas del nombre se juntan y las mayúsculas se normalizan.');
        $this->assertSame('jperez@unal.edu.co', $student->user->email);
        $this->assertSame('Laura Gomez', Student::where('documento', '1088000102')->firstOrFail()->user->name, 'Sin segundo apellido no queda un espacio de más.');
    }

    public function test_connectors_stay_lowercase_in_the_middle_of_a_name(): void
    {
        $this->upload($this->report([$this->row(['NOMBRE_LEGAL' => 'MARIA DE LOS ANGELES', 'APELLIDO1_LEGAL' => 'DE LA CRUZ', 'APELLIDO2_LEGAL' => 'O\'BRIEN-MUÑOZ'])]))->assertRedirect();

        $this->assertSame('Maria de los Angeles de la Cruz O\'Brien-Muñoz', Student::firstWhere('documento', '1088000101')->user->name);
    }

    public function test_a_name_already_in_mixed_case_is_left_as_written(): void
    {
        $this->upload($this->report([$this->row(['NOMBRE_LEGAL' => 'Juan Sebastián', 'APELLIDO1_LEGAL' => 'Pérez', 'APELLIDO2_LEGAL' => 'Rojas'])]))->assertRedirect();

        $this->assertSame('Juan Sebastián Pérez Rojas', Student::firstWhere('documento', '1088000101')->user->name);
    }

    public function test_the_columns_the_program_has_no_place_for_are_ignored_and_not_stored(): void
    {
        $this->upload($this->report([$this->row(['ESTRATO' => 6, 'PBM' => 99, 'EDAD' => 33, 'SEXO_LEGAL' => 'F', 'ACCESO' => 'PEAMA', 'TIPCOLEGIO' => 'Privado'])]))->assertRedirect();

        $this->assertSame(1, $this->batch()->filas_insertadas);
        $stored = json_encode([Student::firstWhere('documento', '1088000101')->toArray(), User::firstWhere('email', 'jperez@unal.edu.co')->toArray()]);
        foreach (['PEAMA', 'Privado', 'estrato', 'sexo'] as $leak) {
            $this->assertStringNotContainsStringIgnoringCase($leak, $stored, "«{$leak}» no tiene columna en el programa: no debe guardarse.");
        }
    }

    // --- cohorte --------------------------------------------------------------------------------------------------------

    public function test_the_cohort_is_read_from_the_usual_period_spellings(): void
    {
        $this->upload($this->report([
            $this->row(['DOCUMENTO' => 1088000111, 'EXPEDIENTE' => 1, 'CORREO' => 'a1@unal.edu.co', 'CONVOCATORIA' => '2021-2']),
            $this->row(['DOCUMENTO' => 1088000112, 'EXPEDIENTE' => 2, 'CORREO' => 'a2@unal.edu.co', 'CONVOCATORIA' => '2021-1S']),
            $this->row(['DOCUMENTO' => 1088000113, 'EXPEDIENTE' => 3, 'CORREO' => 'a3@unal.edu.co', 'CONVOCATORIA' => '20202']),
            $this->row(['DOCUMENTO' => 1088000114, 'EXPEDIENTE' => 4, 'CORREO' => 'a4@unal.edu.co', 'CONVOCATORIA' => 'Admisión 2020 - II']),
            $this->row(['DOCUMENTO' => 1088000115, 'EXPEDIENTE' => 5, 'CORREO' => 'a5@unal.edu.co', 'CONVOCATORIA' => '2019 1']),
        ]))->assertRedirect();

        $this->assertSame(5, $this->batch()->filas_insertadas, json_encode($this->batch()->rejections()));
        $this->assertSame(
            ['2021-2', '2021-1', '2020-2', '2020-2', '2019-1'],
            array_map(fn (int $d) => Student::firstWhere('documento', (string) $d)->cohorte, [1088000111, 1088000112, 1088000113, 1088000114, 1088000115]),
        );
    }

    public function test_when_the_call_is_not_a_period_the_opening_is_used_and_when_neither_is_the_row_is_rejected(): void
    {
        $this->upload($this->report([
            $this->row(['DOCUMENTO' => 1088000121, 'EXPEDIENTE' => 11, 'CORREO' => 'b1@unal.edu.co', 'CONVOCATORIA' => 'REGULAR', 'APERTURA' => '2022-2']),
            $this->row(['DOCUMENTO' => 1088000122, 'EXPEDIENTE' => 12, 'CORREO' => 'b2@unal.edu.co', 'CONVOCATORIA' => 'REGULAR', 'APERTURA' => 'ESPECIAL']),
        ]))->assertRedirect();

        $this->assertSame('2022-2', Student::firstWhere('documento', '1088000121')->cohorte);
        $this->assertDatabaseMissing('students', ['documento' => '1088000122']);
        $rejection = $this->batch()->rejections()[0];
        $this->assertSame(4, $rejection['fila'], 'Cuenta la fila de la hoja (título + encabezados + 2.ª fila de datos), no la posición en la lista.');
        $this->assertStringContainsString('cohorte', mb_strtolower($rejection['motivo']));
    }

    // --- filas rechazadas ------------------------------------------------------------------------------------------------

    public function test_a_rejected_row_names_its_real_row_in_the_sheet(): void
    {
        $this->upload($this->report([
            $this->row(),
            $this->row(['DOCUMENTO' => 1088000132, 'EXPEDIENTE' => 22, 'CORREO' => null]),
            $this->row(['DOCUMENTO' => 1088000133, 'EXPEDIENTE' => 23, 'CORREO' => 'c3@unal.edu.co']),
        ]))->assertRedirect();

        $batch = $this->batch();
        $this->assertSame([2, 0, 1], [$batch->filas_insertadas, $batch->filas_actualizadas, $batch->filas_error]);
        $this->assertSame(4, $batch->rejections()[0]['fila'], 'En Excel es la fila 4.');
        $this->assertStringContainsString('correo', mb_strtolower($batch->rejections()[0]['motivo']));
    }

    public function test_the_same_report_twice_updates_instead_of_duplicating(): void
    {
        $file = fn () => $this->report([$this->row(), $this->row(['DOCUMENTO' => 1088000102, 'EXPEDIENTE' => 2022102, 'CORREO' => 'lgomez@unal.edu.co'])]);

        $this->upload($file())->assertRedirect();
        $this->upload($file())->assertRedirect();

        $second = $this->batch();
        $this->assertSame([0, 2, 0], [$second->filas_insertadas, $second->filas_actualizadas, $second->filas_error]);
        $this->assertSame(1, Student::where('documento', '1088000101')->count());
    }

    // --- plan -----------------------------------------------------------------------------------------------------------

    /** El reporte puede traer a toda la facultad: los de otro plan no son errores (no deben llenar el detalle de rechazos), se omiten y se cuentan aparte. */
    public function test_with_a_configured_plan_the_students_of_other_plans_are_skipped_not_rejected(): void
    {
        config(['program.import_plan_codes' => ['3068']]);

        $this->upload($this->report([
            $this->row(),
            $this->row(['DOCUMENTO' => 1088000142, 'EXPEDIENTE' => 32, 'CORREO' => 'd2@unal.edu.co', 'COD_PLAN' => '9999']),
            $this->row(['DOCUMENTO' => 1088000143, 'EXPEDIENTE' => 33, 'CORREO' => 'd3@unal.edu.co', 'COD_PLAN' => '8888']),
        ]))->assertRedirect();

        $batch = $this->batch();
        $this->assertSame([1, 0, 0], [$batch->filas_insertadas, $batch->filas_actualizadas, $batch->filas_error], 'Otro plan no es un error.');
        $this->assertSame(2, $batch->skipped());
        $this->assertSame([], $batch->rejections(), 'Los rechazos reales no se mezclan con las filas de otros planes.');
        $this->assertDatabaseMissing('students', ['documento' => '1088000142']);
        $this->assertStringContainsString('2 omitidas', session('status'));
        $this->get('/admin/cargas/'.$batch->id)->assertOk()->assertSee('Omitidas')->assertSee('otro plan');
    }

    public function test_with_a_configured_plan_a_row_without_plan_is_still_rejected(): void
    {
        config(['program.import_plan_codes' => ['3068']]);

        $this->upload($this->report([$this->row(['COD_PLAN' => null])]))->assertRedirect();

        $this->assertSame([0, 0, 1], [$this->batch()->filas_insertadas, $this->batch()->filas_actualizadas, $this->batch()->filas_error]);
        $this->assertStringContainsString('Falta el código del plan', $this->batch()->rejections()[0]['motivo']);
    }

    public function test_without_a_configured_plan_every_row_is_accepted(): void
    {
        $this->upload($this->report([$this->row(['COD_PLAN' => '9999'])]))->assertRedirect();

        $this->assertSame(1, $this->batch()->filas_insertadas);
    }

    // --- datos académicos -----------------------------------------------------------------------------------------------

    public function test_the_academic_columns_beyond_the_30th_are_read_into_the_period_of_the_report(): void
    {
        $this->upload($this->report([$this->row()]))->assertRedirect();

        $record = AcademicRecord::where('student_id', Student::firstWhere('documento', '1088000101')->id)->firstOrFail();
        $this->assertSame($this->term('2026-2')->id, $record->term_id, 'PERIODO, no PERIODO_PAPA: el mismo periodo donde la API guarda esta foto.');
        $this->assertEquals(3.85, $record->papa);
        $this->assertEquals(3.90, $record->promedio_periodo);
        $this->assertEquals(60.5, $record->porcentaje_avance);
        $this->assertSame(5, $record->numero_matricula);
        $this->assertSame(97, $record->creditos_cursados, 'Derivado del avance y del total del plan, igual que en la sincronización.');
        $this->assertNull($record->cupo_creditos, 'El reporte no trae el cupo de créditos.');
    }

    public function test_decimal_commas_and_a_percent_sign_are_understood(): void
    {
        $this->upload($this->report([$this->row(['PAPA' => '3,85', 'PROM_ACADEMICO_ACTUAL' => '4,1', 'AVANCE_CARRERA' => '60,5 %', 'MATRICULAS' => '5'])]))->assertRedirect();

        $record = AcademicRecord::where('student_id', Student::firstWhere('documento', '1088000101')->id)->firstOrFail();
        $this->assertEquals([3.85, 4.1, 60.5, 5], [(float) $record->papa, (float) $record->promedio_periodo, (float) $record->porcentaje_avance, $record->numero_matricula]);
    }

    public function test_a_student_without_papa_yet_is_loaded_without_an_academic_record(): void
    {
        $this->upload($this->report([$this->row(['PAPA' => null, 'PROM_ACADEMICO_ACTUAL' => null, 'PERIODO_PAPA' => null, 'AVANCE_CARRERA' => null, 'MATRICULAS' => null])]))->assertRedirect();

        $this->assertSame(1, $this->batch()->filas_insertadas);
        $this->assertSame(0, AcademicRecord::where('student_id', Student::firstWhere('documento', '1088000101')->id)->count());
    }

    public function test_an_existing_period_record_is_never_overwritten_from_the_excel(): void
    {
        $this->upload($this->report([$this->row()]))->assertRedirect();
        $record = AcademicRecord::where('student_id', Student::firstWhere('documento', '1088000101')->id)->firstOrFail();
        $record->update(['papa' => 3.00]);

        $this->upload($this->report([$this->row(['PAPA' => 4.80])]))->assertRedirect();

        $this->assertSame(1, $this->batch()->filas_actualizadas);
        $this->assertEquals(3.00, (float) $record->fresh()->papa, 'La sincronización es la dueña de las actualizaciones.');
        $this->assertSame(1, AcademicRecord::where('student_id', $record->student_id)->count());
    }

    public function test_the_academic_load_leaves_a_trail_without_a_user_password(): void
    {
        $this->upload($this->report([$this->row()]))->assertRedirect();

        $this->assertDatabaseHas('audit_logs', ['accion' => 'historia_academica_cargada']);
        $this->assertStringNotContainsString('password', json_encode(AuditLog::where('accion', 'historia_academica_cargada')->first()->toArray()));
    }

    public function test_impossible_academic_values_reject_the_row_and_create_nothing(): void
    {
        $this->upload($this->report([
            $this->row(['DOCUMENTO' => 1088000151, 'EXPEDIENTE' => 41, 'CORREO' => 'e1@unal.edu.co', 'PAPA' => 7.2]),
            $this->row(['DOCUMENTO' => 1088000152, 'EXPEDIENTE' => 42, 'CORREO' => 'e2@unal.edu.co', 'AVANCE_CARRERA' => 140]),
            $this->row(['DOCUMENTO' => 1088000153, 'EXPEDIENTE' => 43, 'CORREO' => 'e3@unal.edu.co', 'PERIODO' => '2040-1']),
            $this->row(['DOCUMENTO' => 1088000154, 'EXPEDIENTE' => 44, 'CORREO' => 'e4@unal.edu.co', 'PAPA' => 'abc']),
        ]))->assertRedirect();

        $batch = $this->batch();
        $this->assertSame([0, 0, 4], [$batch->filas_insertadas, $batch->filas_actualizadas, $batch->filas_error]);
        $this->assertSame(0, Student::whereIn('documento', ['1088000151', '1088000152', '1088000153', '1088000154'])->count(), 'Una fila rechazada no deja ni la cuenta a medias.');
        $reasons = implode(' | ', array_column($batch->rejections(), 'motivo'));
        $this->assertStringContainsString('PAPA', $reasons);
        $this->assertStringContainsString('avance', $reasons);
        $this->assertStringContainsString('Catálogos', $reasons);
    }

    /** Un registro en un periodo futuro movía el «periodo actual» de toda la aplicación (AcademicTerm::current() toma el último con registros). */
    public function test_a_papa_in_a_term_that_has_not_started_is_rejected_and_the_current_term_does_not_move(): void
    {
        Carbon::setTestNow('2026-11-20');
        $before = AcademicTerm::current()->codigo;

        $this->upload($this->report([$this->row(['PERIODO' => '2027-1'])]))->assertRedirect();

        $batch = $this->batch();
        $this->assertSame([0, 0, 1], [$batch->filas_insertadas, $batch->filas_actualizadas, $batch->filas_error]);
        $this->assertStringContainsString('todavía no empieza', $batch->rejections()[0]['motivo']);
        $this->assertDatabaseMissing('students', ['documento' => '1088000101']);
        $this->assertSame($before, AcademicTerm::current()->codigo);
        Carbon::setTestNow();
    }

    public function test_without_a_period_the_one_that_covers_today_is_used(): void
    {
        Carbon::setTestNow('2026-11-20');
        $this->upload($this->report([$this->row(['PERIODO' => null])]))->assertRedirect();
        Carbon::setTestNow();

        $this->assertSame($this->term('2026-2')->id, AcademicRecord::where('student_id', Student::firstWhere('documento', '1088000101')->id)->firstOrFail()->term_id);
    }

    public function test_the_report_and_the_api_write_the_same_period_so_no_false_no_progress_alert_appears(): void
    {
        Carbon::setTestNow('2026-11-20 10:00:00');
        config(['services.institutional_api' => ['url' => 'https://api.test/estudiantes', 'token' => '', 'timeout' => 5, 'retries' => 0, 'retry_sleep_ms' => 0]]);
        Http::fake(['api.test/*' => Http::response(['data' => [[
            'DOCUMENTO' => '1088000101', 'PAPA' => '3.85', 'PROMEDIO_ACTUAL' => '3.90', 'PORCENTAJE_AVANCE' => '60.50', 'CANTIDAD_MATRICULAS' => '5',
        ]]])]);

        $this->upload($this->report([$this->row()]))->assertRedirect();
        app(AcademicSync::class)->run();

        $student = Student::firstWhere('documento', '1088000101');
        $this->assertSame(1, AcademicRecord::where('student_id', $student->id)->count(), 'La API actualiza el registro de la carga; no abre otro periodo con la misma foto.');
        app(AlertRules::class)->run();
        $this->assertFalse(Alert::where('student_id', $student->id)->where('tipo', 'matricula_sin_avance')->exists());
        Carbon::setTestNow();
    }

    // --- archivo ---------------------------------------------------------------------------------------------------------

    public function test_a_report_with_only_the_title_and_the_headers_says_it_has_no_data_rows(): void
    {
        $this->upload($this->report([]))->assertSessionHasErrors('archivo');

        $this->assertStringContainsString('no tiene filas de datos', session('errors')->first('archivo'));
    }

    public function test_a_sheet_without_any_known_header_is_refused_naming_the_missing_columns(): void
    {
        $book = new Spreadsheet;
        $book->getActiveSheet()->fromArray([['Reporte de prueba'], ['uno', 'dos', 'tres'], ['a', 'b', 'c']]);
        $path = tempnam(sys_get_temp_dir(), 'rep').'.xlsx';
        (new Xlsx($book))->save($path);
        $this->tempFiles[] = $path;

        $this->upload(new UploadedFile($path, 'raro.xlsx', null, null, true))->assertSessionHasErrors('archivo');

        $this->assertStringContainsString('Faltan columnas obligatorias', session('errors')->first('archivo'));
    }

    public function test_the_same_period_reader_serves_cohorts_and_papa_periods(): void
    {
        foreach (['2022-1' => '2022-1', '2022-2S' => '2022-2', '20211' => '2021-1', '2020 - II' => '2020-2', 'Periodo 2019-I' => '2019-1', ' 2018/2 ' => '2018-2'] as $text => $expected) {
            $this->assertSame($expected, TermCode::parse($text), $text);
        }

        foreach (['', 'REGULAR', '2022', '2022-3', '2022-10', '2022 Ingeniería', '202210', null] as $text) {
            $this->assertNull(TermCode::parse($text), (string) $text);
        }
    }
}
