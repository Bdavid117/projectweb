<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AcademicRecord;
use App\Models\AcademicTerm;
use App\Models\ImportBatch;
use App\Models\Student;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx as XlsxReader;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx as XlsxWriter;
use Tests\TestCase;

/** #27: carga masiva desde Excel con validación fila por fila, confirmación y lote en import_batches. */
class ExcelImportTest extends TestCase
{
    use RefreshDatabase;

    private const STUDENT_HEADER = ['Código', 'Documento', 'Nombre', 'Correo', 'Cohorte', 'Estado', 'Fecha ingreso'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Storage::fake('local');
    }

    /** @param  list<list<mixed>>  $rows  la primera es el encabezado */
    private function xlsx(array $rows, string $name = 'carga.xlsx'): UploadedFile
    {
        $book = new Spreadsheet;
        $book->getActiveSheet()->fromArray($rows, null, 'A1', true);
        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        (new XlsxWriter($book))->save($path);

        return new UploadedFile($path, $name, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    private function studentsFile(): UploadedFile
    {
        return $this->xlsx([
            self::STUDENT_HEADER,
            ['2024101', '1053800123', 'Arango López, María José', 'MJArango@unal.edu.co', '2024-1', '', '05/02/2024'],
            ['2024102', '1053800456', 'Bedoya Ríos, Tomás', 'tbedoya@unal.edu.co', '2024-1', 'en riesgo', 45327],
            ['2024103', '', 'Sin Documento', 'sindoc@unal.edu.co', '2024-1', 'activo', ''],
            ['2024104', '1053800789', 'Correo Ajeno', 'estudiante@unal.edu.co', '2024-1', 'activo', ''],
            ['2024101', '1053800999', 'Código Repetido', 'otro@unal.edu.co', '2024-1', 'activo', ''],
            [null, null, null, null, null, null, null],
            ['2024105', '1053800555', 'Cohorte Mala', 'cmala@unal.edu.co', '2024-3', 'graduado', '31/02/2024'],
        ], 'nuevos.xlsx');
    }

    public function test_preview_validates_each_row_without_saving_anything(): void
    {
        $this->signInSeeded(Role::Coordinacion);
        $students = Student::count();

        $this->post('/admin/cargas/previsualizar', ['tipo' => 'estudiantes', 'archivo' => $this->studentsFile()])
            ->assertOk()
            ->assertSee('2 filas listas para guardar')
            ->assertSee('4 con errores, no se guardarán')
            ->assertSee('Fila 4')
            ->assertSee('Falta el documento.')
            ->assertSee('El correo estudiante@unal.edu.co ya pertenece a otra cuenta.')
            ->assertSee('El código 2024101 está repetido en el archivo.')
            ->assertSee('La cohorte debe tener la forma 2024-1 o 2024-2.')
            ->assertSee('El estado debe ser activo, en_riesgo, intercambio o egresado.')
            ->assertSee('La fecha de ingreso debe tener la forma dd/mm/aaaa.')
            ->assertSee('Fila 8', false)
            ->assertDontSee('Fila 7', false);

        $this->assertSame($students, Student::count());
        $this->assertSame(0, ImportBatch::count());
        $this->assertCount(1, Storage::disk('local')->files('cargas'));
    }

    public function test_confirming_saves_valid_rows_and_records_the_batch(): void
    {
        $coordinator = $this->signInSeeded(Role::Coordinacion);
        $this->post('/admin/cargas/previsualizar', ['tipo' => 'estudiantes', 'archivo' => $this->studentsFile()]);

        $this->post('/admin/cargas', ['token' => session('carga.token')])
            ->assertRedirect('/admin/cargas')
            ->assertSessionHas('status', fn ($m) => str_contains($m, 'Se cargaron 2 filas de Estudiantes.') && str_contains($m, '4 con errores'));

        $maria = Student::where('codigo', '2024101')->with('user')->firstOrFail();
        $this->assertSame('mjarango@unal.edu.co', $maria->user->email);
        $this->assertSame(Role::Estudiante, $maria->user->role);
        $this->assertSame('activo', $maria->estado);
        $this->assertSame('2024-02-05', $maria->fecha_ingreso->format('Y-m-d'));
        $this->assertSame('en_riesgo', Student::where('codigo', '2024102')->value('estado'));
        $this->assertSame('2024-02-05', Student::where('codigo', '2024102')->firstOrFail()->fecha_ingreso->format('Y-m-d'), 'Fecha como número de serie de Excel.');
        $this->assertFalse(Student::where('codigo', '2024103')->exists());

        $batch = ImportBatch::sole();
        $this->assertSame(['estudiantes', 'nuevos.xlsx', $coordinator->id, 2, 4], [$batch->tipo, $batch->archivo, $batch->user_id, $batch->filas_ok, $batch->filas_error]);
        $this->assertStringContainsString('Fila 4: Falta el documento.', $batch->log);
        $this->assertDatabaseHas('audit_logs', ['accion' => 'carga.procesada', 'auditable_id' => $batch->id, 'user_id' => $coordinator->id]);
        $this->assertSame([], Storage::disk('local')->files('cargas'), 'El archivo temporal se borra al confirmar.');

        $this->get('/admin/cargas')->assertOk()->assertSee('nuevos.xlsx')->assertSee('Ver errores');
    }

    public function test_an_existing_code_updates_the_student_instead_of_duplicating_it(): void
    {
        $this->signInSeeded(Role::Coordinacion);
        $juan = Student::where('codigo', '2020123')->with('user')->firstOrFail();

        $this->post('/admin/cargas/previsualizar', ['tipo' => 'estudiantes', 'archivo' => $this->xlsx([
            self::STUDENT_HEADER,
            ['2020123', $juan->documento, 'Pérez Rojas, Juan Sebastián', $juan->user->email, '2020-1', 'intercambio', ''],
        ])])->assertSee('1 fila lista para guardar');
        $this->post('/admin/cargas', ['token' => session('carga.token')])->assertRedirect('/admin/cargas');

        $this->assertSame(1, Student::where('codigo', '2020123')->count());
        $this->assertSame('intercambio', $juan->fresh()->estado);
        $this->assertSame($juan->user_id, $juan->fresh()->user_id);
    }

    public function test_academic_history_upserts_one_record_per_student_and_term(): void
    {
        $this->signInSeeded(Role::Coordinacion);
        $juan = Student::where('codigo', '2020123')->firstOrFail();
        $term = AcademicTerm::where('codigo', '2026-2')->firstOrFail();

        $file = $this->xlsx([
            ['codigo', 'periodo', 'papa', 'promedio_periodo', 'creditos_cursados', 'porcentaje_avance', 'numero_matricula'],
            ['2020123', '2026-2', '4,25', '4,5', 120, '75', 8],
            ['2020123', '2026-2', '4,30', '', 121, '76', 8],
            ['9999999', '2026-2', '3', '', 10, '5', ''],
            ['2021045', '1990-1', '6', '', -1, '150', ''],
        ], 'historia.xlsx');

        $this->post('/admin/cargas/previsualizar', ['tipo' => 'historia', 'archivo' => $file])
            ->assertSee('1 fila lista para guardar')
            ->assertSee('ya tiene otra fila para el periodo 2026-2')
            ->assertSee('No hay ningún estudiante con ese código.')
            ->assertSee('El periodo no existe')
            ->assertSee('El PAPA debe estar entre 0 y 5.');
        $this->post('/admin/cargas', ['token' => session('carga.token')])->assertRedirect('/admin/cargas');

        $record = AcademicRecord::where(['student_id' => $juan->id, 'term_id' => $term->id])->sole();
        $this->assertSame(['4.25', '4.50', 120, '75.00', 8], [$record->papa, $record->promedio_periodo, $record->creditos_cursados, $record->porcentaje_avance, $record->numero_matricula]);
    }

    public function test_files_with_wrong_format_or_columns_are_rejected_up_front(): void
    {
        $this->signInSeeded(Role::Coordinacion);

        $this->from('/admin/cargas/nueva')->post('/admin/cargas/previsualizar', [
            'tipo' => 'estudiantes', 'archivo' => UploadedFile::fake()->create('lista.csv', 1, 'text/csv'),
        ])->assertRedirect('/admin/cargas/nueva')->assertSessionHasErrors(['archivo' => 'El archivo debe ser un libro de Excel (.xlsx).']);

        $this->post('/admin/cargas/previsualizar', ['tipo' => 'estudiantes', 'archivo' => $this->xlsx([['codigo', 'nombre'], ['1', 'x']])])
            ->assertSessionHasErrors(['archivo' => 'Faltan columnas en la fila 1: documento, correo, cohorte. Descargue la plantilla para ver el formato.']);

        $this->post('/admin/cargas/previsualizar', ['tipo' => 'estudiantes', 'archivo' => $this->xlsx([self::STUDENT_HEADER])])
            ->assertSessionHasErrors(['archivo' => 'El archivo no tiene filas con datos debajo del encabezado.']);

        $this->post('/admin/cargas/previsualizar', [
            'tipo' => 'estudiantes', 'archivo' => UploadedFile::fake()->createWithContent('falso.xlsx', 'no soy un excel'),
        ])->assertSessionHasErrors('archivo');

        $this->post('/admin/cargas/previsualizar', ['tipo' => 'otra', 'archivo' => $this->studentsFile()])->assertSessionHasErrors('tipo');

        $this->assertSame([], Storage::disk('local')->files('cargas'));
    }

    public function test_confirming_needs_the_pending_upload_of_the_same_session(): void
    {
        $this->signInSeeded(Role::Coordinacion);

        $this->post('/admin/cargas', ['token' => 'inventado'])
            ->assertRedirect('/admin/cargas/nueva')
            ->assertSessionHasErrors(['archivo' => 'La carga ya no está disponible. Vuelva a subir el archivo.']);

        $this->post('/admin/cargas/previsualizar', ['tipo' => 'estudiantes', 'archivo' => $this->studentsFile()]);
        $this->post('/admin/cargas', ['token' => 'otro'])->assertSessionHasErrors('archivo');
        $this->assertSame(0, ImportBatch::count());
    }

    public function test_the_templates_download_with_the_expected_columns(): void
    {
        $this->signInSeeded(Role::Coordinacion);

        $response = $this->get('/admin/cargas/plantilla/estudiantes')->assertOk();
        $this->assertStringContainsString('plantilla-estudiantes.xlsx', $response->headers->get('content-disposition'));

        $path = tempnam(sys_get_temp_dir(), 'tpl');
        file_put_contents($path, $response->streamedContent());
        $sheet = (new XlsxReader)->load($path)->getSheet(0)->toArray();

        $this->assertSame(['codigo', 'documento', 'nombre', 'correo', 'cohorte', 'estado', 'fecha_ingreso'], $sheet[0]);
        $this->get('/admin/cargas/plantilla/historia')->assertOk();
        $this->get('/admin/cargas/plantilla/otra')->assertNotFound();
    }

    public function test_only_coordination_can_import(): void
    {
        foreach ([Role::Profesor, Role::Estudiante] as $role) {
            $this->signInSeeded($role);

            $this->get('/admin/cargas/nueva')->assertForbidden();
            $this->get('/admin/cargas/plantilla/estudiantes')->assertForbidden();
            $this->post('/admin/cargas/previsualizar', ['tipo' => 'estudiantes', 'archivo' => $this->studentsFile()])->assertForbidden();
            $this->post('/admin/cargas', ['token' => 'x'])->assertForbidden();
        }

        $this->assertSame(0, User::where('email', 'mjarango@unal.edu.co')->count());
    }

    public function test_the_upload_buttons_of_panel_and_students_lead_to_the_import(): void
    {
        $this->signInSeeded(Role::Coordinacion);

        $this->get('/panel')->assertOk()->assertSee('href="'.route('cargas.create').'"', false);
        $this->get('/estudiantes')->assertOk()->assertSee('href="'.route('cargas.create', ['tipo' => 'estudiantes']).'"', false);
        $this->get('/admin/cargas/nueva?tipo=historia')->assertOk()->assertSee('value="historia" checked', false);
    }
}
