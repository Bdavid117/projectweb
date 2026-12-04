<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AcademicRecord;
use App\Models\AcademicTerm;
use App\Models\Alert;
use App\Models\AuditLog;
use App\Models\ImportBatch;
use App\Models\SaberProResult;
use App\Models\Student;
use App\Models\User;
use App\Support\ProgramMetrics;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesStudents;
use Tests\TestCase;

/** RF-05 y RF-12: cargas masivas desde Excel con su reporte de filas insertadas, actualizadas y rechazadas (y el motivo). */
class ExcelImportTest extends TestCase
{
    use CreatesStudents;
    use RefreshDatabase;

    private const STUDENT_HEADERS = ['documento', 'codigo', 'nombre', 'correo', 'cohorte', 'estado', 'fecha_ingreso', 'telefono', 'ciudad', 'direccion'];

    private const SABER_HEADERS = ['documento', 'fecha_presentacion', 'puntaje_global', 'razonamiento_cuantitativo', 'lectura_critica'];

    /** @var list<string> */
    private array $tempFiles = [];

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $path) {
            @unlink($path);
        }

        parent::tearDown();
        gc_collect_cycles();
    }

    /** Libro de Excel real. Los textos se guardan como texto; los enteros y decimales, como números. */
    private function workbook(array $rows, string $name = 'carga.xlsx'): UploadedFile
    {
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet();

        foreach (array_values($rows) as $r => $cells) {
            foreach (array_values($cells) as $c => $value) {
                if ($value === null) {
                    continue;
                }

                is_string($value)
                    ? $sheet->setCellValueExplicit([$c + 1, $r + 1], $value, DataType::TYPE_STRING)
                    : $sheet->setCellValue([$c + 1, $r + 1], $value);
            }
        }

        $path = tempnam(sys_get_temp_dir(), 'imp').'.xlsx';
        (new Xlsx($book))->save($path);
        $book->disconnectWorksheets();
        $this->tempFiles[] = $path;

        return new UploadedFile($path, $name, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    private function studentRow(array $overrides = []): array
    {
        $row = $overrides + [
            'documento' => '1088000001', 'codigo' => '2026001', 'nombre' => 'Laura Gómez Pardo', 'correo' => 'laura.gomez@unal.edu.co',
            'cohorte' => '2026-1', 'estado' => null, 'fecha_ingreso' => null, 'telefono' => null, 'ciudad' => null, 'direccion' => null,
        ];

        return array_map(fn (string $key) => $row[$key], self::STUDENT_HEADERS);
    }

    private function upload(string $type, UploadedFile $file)
    {
        return $this->post('/admin/cargas', ['tipo' => $type, 'archivo' => $file]);
    }

    private function lastBatch(): ImportBatch
    {
        return ImportBatch::latest('id')->firstOrFail();
    }

    private function signInCoordinator(): User
    {
        $this->seed(DatabaseSeeder::class);

        return $this->signInSeeded(Role::Coordinacion);
    }

    // --- acceso y plantillas -------------------------------------------------------------------------------------

    public function test_the_screen_offers_the_form_and_both_templates(): void
    {
        $this->signInCoordinator();

        $this->get('/admin/cargas')->assertOk()
            ->assertSee('Nueva carga')
            ->assertSee('Archivo de Excel')
            ->assertSee('/admin/cargas/plantilla/estudiantes', false)
            ->assertSee('/admin/cargas/plantilla/saber-pro', false)
            ->assertSee('Aún no se ha importado ningún archivo.');
    }

    public function test_only_coordinacion_uploads_reads_or_downloads(): void
    {
        $this->seed(DatabaseSeeder::class);

        $batch = ImportBatch::create(['tipo' => 'estudiantes', 'archivo' => 'previa.xlsx', 'user_id' => User::where('email', 'coordinacion@unal.edu.co')->value('id')]);

        foreach ([Role::Estudiante, Role::Profesor] as $role) {
            $this->signInSeeded($role);
            $this->upload('estudiantes', $this->workbook([self::STUDENT_HEADERS, $this->studentRow()]))->assertForbidden();
            $this->get('/admin/cargas/plantilla/estudiantes')->assertForbidden();
            $this->get("/admin/cargas/{$batch->id}")->assertForbidden();
        }

        $this->signInSeededTutor();
        $this->upload('estudiantes', $this->workbook([self::STUDENT_HEADERS, $this->studentRow()]))->assertForbidden();
        $this->assertSame(1, ImportBatch::count());
        $this->assertDatabaseMissing('users', ['email' => 'laura.gomez@unal.edu.co']);
    }

    public function test_the_templates_download_with_the_expected_headers_and_an_instructions_sheet(): void
    {
        $this->signInCoordinator();

        foreach (['estudiantes' => self::STUDENT_HEADERS, 'saber-pro' => ['documento', 'fecha_presentacion', 'puntaje_global']] as $type => $expected) {
            $response = $this->get("/admin/cargas/plantilla/{$type}")->assertOk();
            $this->assertStringContainsString('spreadsheetml.sheet', $response->headers->get('Content-Type'));

            $path = tempnam(sys_get_temp_dir(), 'tpl').'.xlsx';
            $this->tempFiles[] = $path;
            file_put_contents($path, $response->streamedContent());
            $book = IOFactory::load($path);

            $this->assertSame('Datos', $book->getSheet(0)->getTitle());
            $headers = array_values(array_filter($book->getSheet(0)->toArray()[0]));
            $this->assertSame($expected, array_slice($headers, 0, count($expected)));
            $this->assertSame('Instrucciones', $book->getSheet(1)->getTitle());
            $instructions = collect($book->getSheet(1)->toArray())->flatten()->filter()->implode(' ');
            $this->assertStringContainsString('EJEMPLO con datos inventados', $instructions);
            $book->disconnectWorksheets();
        }

        $this->get('/admin/cargas/plantilla/inventado')->assertNotFound();
    }

    public function test_the_example_row_of_the_template_is_never_loaded_as_a_real_student(): void
    {
        $this->signInCoordinator();
        $users = User::count();
        $path = tempnam(sys_get_temp_dir(), 'tpl').'.xlsx';
        $this->tempFiles[] = $path;
        file_put_contents($path, $this->get('/admin/cargas/plantilla/estudiantes')->streamedContent());

        $this->upload('estudiantes', new UploadedFile($path, 'plantilla.xlsx', null, null, true))->assertRedirect();

        $batch = $this->lastBatch();
        $this->assertSame([0, 0, 1], [$batch->filas_insertadas, $batch->filas_actualizadas, $batch->filas_error], 'Se leyó, pero no se cargó.');
        $this->assertStringContainsString('fila de ejemplo', $batch->rejections()[0]['motivo']);
        $this->assertDatabaseMissing('students', ['documento' => '1088999001']);
        $this->assertDatabaseMissing('users', ['email' => 'laura.gomez@unal.edu.co']);
        $this->assertSame($users, User::count(), 'Ninguna cuenta nueva: la recuperación de contraseña no le escribe a una dirección inventada.');
    }

    public function test_the_example_row_is_refused_but_the_real_rows_around_it_are_loaded(): void
    {
        $this->signInCoordinator();
        $example = $this->studentRow(['documento' => '1088999001', 'codigo' => '2026001', 'nombre' => 'Laura Gómez Pardo', 'correo' => 'laura.gomez@unal.edu.co', 'cohorte' => '2026-1']);
        $file = $this->workbook([self::STUDENT_HEADERS, $example, $this->studentRow(['documento' => '1088000050', 'codigo' => '2026050', 'nombre' => 'Real Uno', 'correo' => 'real.uno@unal.edu.co'])]);

        $this->upload('estudiantes', $file)->assertRedirect();

        $batch = $this->lastBatch();
        $this->assertSame([1, 0, 1], [$batch->filas_insertadas, $batch->filas_actualizadas, $batch->filas_error]);
        $this->assertDatabaseHas('students', ['documento' => '1088000050']);
        $this->assertDatabaseMissing('students', ['documento' => '1088999001']);
    }

    public function test_changing_even_one_required_cell_of_the_example_makes_it_a_normal_row(): void
    {
        $this->signInCoordinator();
        $file = $this->workbook([self::STUDENT_HEADERS, $this->studentRow(['documento' => '1088999001', 'codigo' => '2026001', 'nombre' => 'Laura Gómez Pardo', 'correo' => 'otra.persona@unal.edu.co', 'cohorte' => '2026-1'])]);

        $this->upload('estudiantes', $file)->assertRedirect();

        $this->assertSame([1, 0], [$this->lastBatch()->filas_insertadas, $this->lastBatch()->filas_error]);
    }

    // --- estudiantes -----------------------------------------------------------------------------------------------

    public function test_new_students_are_inserted_with_an_unknown_password_and_the_report_shows_the_counts(): void
    {
        $coordinator = $this->signInCoordinator();
        $users = User::count();

        $file = $this->workbook([
            self::STUDENT_HEADERS,
            $this->studentRow(['telefono' => '3001234567', 'ciudad' => 'Manizales']),
            $this->studentRow(['documento' => 1088000002, 'codigo' => 2026002, 'nombre' => 'Camilo Ríos', 'correo' => 'CAMILO.RIOS@unal.edu.co', 'cohorte' => '2025-2', 'estado' => 'En riesgo']),
            $this->studentRow(['documento' => '1088000003', 'codigo' => '2026003', 'nombre' => 'Sofía Mejía', 'correo' => 'sofia.mejia@unal.edu.co', 'cohorte' => '2024-1', 'estado' => 'egresado', 'fecha_ingreso' => '15/01/2024']),
        ], 'estudiantes-2026-1.xlsx');

        $response = $this->upload('estudiantes', $file);
        $batch = $this->lastBatch();

        $response->assertRedirect("/admin/cargas/{$batch->id}");
        $this->assertSame([3, 0, 3, 0], [$batch->filas_insertadas, $batch->filas_actualizadas, $batch->filas_ok, $batch->filas_error]);
        $this->assertSame('estudiantes', $batch->tipo);
        $this->assertSame('estudiantes-2026-1.xlsx', $batch->archivo);
        $this->assertSame($coordinator->id, $batch->user_id);
        $this->assertSame($users + 3, User::count());

        $laura = Student::where('documento', '1088000001')->firstOrFail();
        $this->assertSame('laura.gomez@unal.edu.co', $laura->user->email);
        $this->assertSame(Role::Estudiante, $laura->user->role);
        $this->assertTrue($laura->user->active);
        $this->assertSame('activo', $laura->estado);
        $this->assertSame('2026-02-03', $laura->fecha_ingreso->format('Y-m-d'));
        $this->assertSame('Manizales', $laura->ciudad);
        $this->assertFalse(Hash::check('password', $laura->user->password));
        // Hash bcrypt válido de costo bajo (la contraseña se descarta: ver StudentImport::unusablePassword) y distinto en cada cuenta.
        $this->assertStringStartsWith('$2y$04$', $laura->user->password);
        $this->assertNotSame($laura->user->password, Student::where('documento', '1088000002')->firstOrFail()->user->password);

        $camilo = Student::where('documento', '1088000002')->firstOrFail();
        $this->assertSame('camilo.rios@unal.edu.co', $camilo->user->email);
        $this->assertSame('en_riesgo', $camilo->estado);
        // Una fecha escrita como DD/MM/AAAA se guarda como AAAA-MM-DD.
        $this->assertSame('2024-01-15', Student::where('documento', '1088000003')->firstOrFail()->fecha_ingreso->format('Y-m-d'));

        $this->assertSame(3, AuditLog::where('accion', 'estudiante_creado_por_carga')->count());
        $this->assertSame(1, AuditLog::where('accion', 'carga_realizada')->where('auditable_id', $batch->id)->count());

        $this->get("/admin/cargas/{$batch->id}")->assertOk()->assertSee('Insertadas')->assertSee('Ninguna fila fue rechazada.')->assertSee('estudiantes-2026-1.xlsx');
        $this->get('/admin/cargas')->assertSee('estudiantes-2026-1.xlsx')->assertSee('Ver detalle');
    }

    public function test_existing_students_are_updated_by_document_and_blank_cells_keep_the_old_data(): void
    {
        $coordinator = $this->signInCoordinator();
        $student = $this->makeStudent('3030123');
        $student->forceFill(['telefono' => '3109998877', 'ciudad' => 'Pereira'])->save();
        $userId = $student->user_id;
        $users = User::count();

        $this->upload('estudiantes', $this->workbook([
            self::STUDENT_HEADERS,
            $this->studentRow(['documento' => '103030123', 'codigo' => '3030123', 'nombre' => 'Nombre Corregido', 'correo' => 'nuevo.correo@unal.edu.co', 'cohorte' => '2020-2', 'estado' => 'intercambio']),
        ]))->assertRedirect();

        $batch = $this->lastBatch();
        $this->assertSame([0, 1, 0], [$batch->filas_insertadas, $batch->filas_actualizadas, $batch->filas_error]);
        $this->assertSame($users, User::count());

        $fresh = $student->fresh();
        $this->assertSame($userId, $fresh->user_id);
        $this->assertSame('2020-2', $fresh->cohorte);
        $this->assertSame('intercambio', $fresh->estado);
        $this->assertSame('3109998877', $fresh->telefono);
        $this->assertSame('Pereira', $fresh->ciudad);
        $this->assertSame('Nombre Corregido', $fresh->user->name);
        $this->assertSame('nuevo.correo@unal.edu.co', $fresh->user->email);

        $log = AuditLog::where('accion', 'estudiante_actualizado_por_carga')->firstOrFail();
        $this->assertSame($coordinator->id, $log->user_id);
        $this->assertSame('2020-1', $log->valores_anteriores['cohorte']);
        $this->assertSame('2020-2', $log->valores_nuevos['cohorte']);
        $this->assertTrue(AuditLog::where('accion', 'estudiante_cuenta_actualizada_por_carga')->exists());
    }

    /** @return iterable<string, array{0: mixed}> el documento 103030123 tal como suele venir en una hoja real */
    public static function spreadsheetDocuments(): iterable
    {
        yield 'número' => [103030123];
        yield 'puntos de miles' => ['103.030.123'];
        yield 'texto con .0' => ['103030123.0'];
        yield 'cero a la izquierda' => ['0103030123'];
        yield 'espacios' => ['103 030 123'];
        yield 'espacio de no separación' => ["103030123\u{00A0}"];
        yield 'prefijo de tipo' => ['CC 103030123'];
    }

    #[DataProvider('spreadsheetDocuments')]
    public function test_an_existing_student_is_updated_however_the_document_is_written(mixed $document): void
    {
        $this->signInCoordinator();
        $student = $this->makeStudent('3030123');
        $students = Student::count();

        $this->upload('estudiantes', $this->workbook([
            self::STUDENT_HEADERS,
            $this->studentRow(['documento' => $document, 'codigo' => '3030123', 'nombre' => $student->user->name, 'correo' => $student->user->email, 'cohorte' => '2020-1', 'ciudad' => 'Manizales']),
        ]))->assertRedirect();

        $batch = $this->lastBatch();
        $this->assertSame([0, 1, 0], [$batch->filas_insertadas, $batch->filas_actualizadas, $batch->filas_error], json_encode($batch->rejections(), JSON_UNESCAPED_UNICODE));
        $this->assertSame('Manizales', $student->fresh()->ciudad);
        $this->assertSame($students, Student::count());
    }

    public function test_a_student_stored_with_dots_is_found_by_the_plain_document_and_the_document_is_cleaned(): void
    {
        $this->signInCoordinator();
        $student = $this->makeStudent('3030123');
        $student->forceFill(['documento' => '103.030.123'])->save();

        $this->upload('estudiantes', $this->workbook([
            self::STUDENT_HEADERS,
            $this->studentRow(['documento' => '103030123', 'codigo' => '3030123', 'nombre' => $student->user->name, 'correo' => $student->user->email, 'cohorte' => '2020-1', 'ciudad' => 'Manizales']),
        ]))->assertRedirect();

        $this->assertSame([0, 1, 0], [$this->lastBatch()->filas_insertadas, $this->lastBatch()->filas_actualizadas, $this->lastBatch()->filas_error]);
        $this->assertSame(['103030123', 'Manizales'], [$student->fresh()->documento, $student->fresh()->ciudad]);
    }

    public function test_new_students_are_stored_with_the_canonical_document_and_written_twice_is_a_repeat(): void
    {
        $this->signInCoordinator();

        $this->upload('estudiantes', $this->workbook([
            self::STUDENT_HEADERS,
            $this->studentRow(['documento' => 'C.C. 1.088.000.001']),
            $this->studentRow(['documento' => '1088000001', 'codigo' => '2026002', 'correo' => 'otra@unal.edu.co']),
        ]))->assertRedirect();

        $batch = $this->lastBatch();
        $this->assertSame([1, 0, 1], [$batch->filas_insertadas, $batch->filas_actualizadas, $batch->filas_error]);
        $this->assertTrue(Student::where('documento', '1088000001')->exists());
        $this->assertSame('El documento 1088000001 ya aparece en la fila 2 de este archivo.', $batch->rejections()[0]['motivo']);
    }

    public function test_saber_pro_finds_the_student_however_the_document_is_written(): void
    {
        $this->signInCoordinator();
        $student = $this->makeStudent('3030123');

        $this->upload('saber-pro', $this->workbook([
            self::SABER_HEADERS,
            ['103.030.123', '2026-05-17', 165, null, null],
            ['0103030123', '2025-05-17', 150, null, null],
        ]))->assertRedirect();

        $this->assertSame([2, 0, 0], [$this->lastBatch()->filas_insertadas, $this->lastBatch()->filas_actualizadas, $this->lastBatch()->filas_error]);
        $this->assertSame(2, SaberProResult::where('student_id', $student->id)->count());
    }

    public function test_the_same_file_twice_does_not_duplicate_anyone(): void
    {
        $this->signInCoordinator();
        $rows = [self::STUDENT_HEADERS, $this->studentRow()];

        $this->upload('estudiantes', $this->workbook($rows));
        $this->upload('estudiantes', $this->workbook($rows));

        $this->assertSame(1, Student::where('documento', '1088000001')->count());
        $second = $this->lastBatch();
        $this->assertSame([0, 1, 0], [$second->filas_insertadas, $second->filas_actualizadas, $second->filas_error]);
    }

    public function test_bad_rows_are_rejected_with_their_reason_and_do_not_stop_the_good_ones(): void
    {
        $this->signInCoordinator();
        $this->makeStudent('3030123');
        $users = User::count();

        $this->upload('estudiantes', $this->workbook([
            self::STUDENT_HEADERS,
            $this->studentRow(),                                                                                                                           // 2 buena
            $this->studentRow(['documento' => '1088000003', 'codigo' => null, 'correo' => 'a3@unal.edu.co']),                                              // 3
            $this->studentRow(['documento' => '1088000004', 'codigo' => '2026004', 'correo' => 'no-es-correo']),                                           // 4
            $this->studentRow(['documento' => '1088000005', 'codigo' => '2026005', 'correo' => 'a5@unal.edu.co', 'cohorte' => '2026-3']),                  // 5
            $this->studentRow(['documento' => '1088000006', 'codigo' => '2026006', 'correo' => 'a6@unal.edu.co', 'estado' => 'graduado']),                // 6
            $this->studentRow(['codigo' => '2026007', 'correo' => 'a7@unal.edu.co']),                                                                       // 7 documento repetido
            $this->studentRow(['documento' => '1088000008', 'codigo' => '2026008', 'correo' => 'profesor@unal.edu.co']),                                   // 8 correo ajeno
            $this->studentRow(['documento' => '1088000009', 'codigo' => '3030123', 'correo' => 'a9@unal.edu.co']),                                         // 9 código ajeno
            $this->studentRow(['documento' => '1088000010', 'codigo' => '2026010', 'correo' => 'a10@unal.edu.co', 'nombre' => '=cmd|calc']),              // 10 fórmula
            $this->studentRow(['documento' => '1088000011', 'codigo' => '2026011', 'correo' => 'a11@unal.edu.co', 'fecha_ingreso' => 'ayer']),            // 11 fecha
            $this->studentRow(['documento' => '1088000012', 'codigo' => '2026012', 'correo' => 'a12@unal.edu.co', 'telefono' => 'llámeme']),              // 12 teléfono
        ]))->assertRedirect();

        $batch = $this->lastBatch();
        $this->assertSame([1, 0, 10], [$batch->filas_insertadas, $batch->filas_actualizadas, $batch->filas_error]);
        $this->assertSame($users + 1, User::count(), 'Una fila rechazada no deja cuentas a medias.');

        $reasons = collect($batch->rejections())->pluck('motivo', 'fila');
        $this->assertSame([3, 4, 5, 6, 7, 8, 9, 10, 11, 12], $reasons->keys()->all());
        $this->assertStringContainsString('Falta el código.', $reasons[3]);
        $this->assertStringContainsString('El correo no es un correo válido.', $reasons[4]);
        $this->assertStringContainsString('formato AAAA-1 o AAAA-2', $reasons[5]);
        $this->assertStringContainsString('El estado debe ser activo, en_riesgo, intercambio o egresado.', $reasons[6]);
        $this->assertSame('El documento 1088000001 ya aparece en la fila 2 de este archivo.', $reasons[7]);
        $this->assertSame('El correo profesor@unal.edu.co ya pertenece a otra cuenta.', $reasons[8]);
        $this->assertSame('El código 3030123 ya pertenece a otro estudiante.', $reasons[9]);
        $this->assertStringContainsString('El nombre no puede empezar por = ni @.', $reasons[10]);
        $this->assertStringContainsString('formato AAAA-MM-DD', $reasons[11]);
        $this->assertStringContainsString('El teléfono solo puede tener números', $reasons[12]);

        $this->get("/admin/cargas/{$batch->id}")->assertOk()
            ->assertSee('Filas rechazadas')
            ->assertSee('El código 3030123 ya pertenece a otro estudiante.')
            ->assertSee('Fila 12');
    }

    public function test_formula_cells_are_never_evaluated_and_unsafe_text_is_not_stored(): void
    {
        $this->signInCoordinator();
        $file = $this->workbook([self::STUDENT_HEADERS, $this->studentRow(['ciudad' => '=1+1'])]);

        $this->upload('estudiantes', $file)->assertRedirect();

        $this->assertSame(1, $this->lastBatch()->filas_error);
        $this->assertDatabaseMissing('students', ['documento' => '1088000001']);
        $this->assertStringContainsString('La ciudad no puede empezar por = ni @.', $this->lastBatch()->rejections()[0]['motivo']);
    }

    public function test_headers_accept_accents_capitals_and_the_usual_aliases(): void
    {
        $this->signInCoordinator();

        $this->upload('estudiantes', $this->workbook([
            ['Cédula', 'Código', 'Nombre completo', 'Correo institucional', 'COHORTE', 'Fecha de ingreso'],
            ['1088000001', '2026001', 'Laura Gómez Pardo', 'laura.gomez@unal.edu.co', '2026-2', '2026-08-10'],
        ]))->assertRedirect();

        $student = Student::where('documento', '1088000001')->firstOrFail();
        $this->assertSame('2026-2', $student->cohorte);
        $this->assertSame('2026-08-10', $student->fecha_ingreso->format('Y-m-d'));
    }

    public function test_excel_serial_dates_and_numeric_cells_are_understood(): void
    {
        $this->signInCoordinator();
        $serial = Date::PHPToExcel(new \DateTime('2026-02-17'));

        $this->upload('estudiantes', $this->workbook([
            self::STUDENT_HEADERS,
            $this->studentRow(['documento' => 1088000001, 'codigo' => 2026001, 'telefono' => 3001234567, 'fecha_ingreso' => $serial]),
        ]))->assertRedirect();

        $student = Student::where('documento', '1088000001')->firstOrFail();
        $this->assertSame('2026-02-17', $student->fecha_ingreso->format('Y-m-d'));
        $this->assertSame('3001234567', $student->telefono);
        $this->assertSame('2026001', $student->codigo);
    }

    public function test_a_file_without_the_required_columns_is_refused_whole(): void
    {
        $this->signInCoordinator();

        $this->from('/admin/cargas')
            ->upload('estudiantes', $this->workbook([['codigo', 'nombre', 'cohorte'], ['1', 'Ana', '2026-1']]))
            ->assertRedirect('/admin/cargas')
            ->assertSessionHasErrors('archivo');

        $this->assertStringContainsString('«documento», «correo»', session('errors')->first('archivo'));
        $this->assertSame(0, ImportBatch::count());
    }

    public function test_a_file_with_only_headers_or_too_many_rows_is_refused(): void
    {
        $this->signInCoordinator();

        $this->upload('estudiantes', $this->workbook([self::STUDENT_HEADERS]))->assertSessionHasErrors('archivo');
        $this->assertStringContainsString('no tiene filas de datos', session('errors')->first('archivo'));

        config(['program.import_max_rows' => 3]);
        $rows = [self::STUDENT_HEADERS];
        foreach (range(1, 4) as $n) {
            $rows[] = $this->studentRow(['documento' => "10880000{$n}", 'codigo' => "20260{$n}", 'correo' => "e{$n}@unal.edu.co"]);
        }
        $this->upload('estudiantes', $this->workbook($rows))->assertSessionHasErrors('archivo');
        $this->assertStringContainsString('más de 3 filas', session('errors')->first('archivo'));
        $this->assertSame(0, ImportBatch::count());
        $this->assertDatabaseMissing('students', ['documento' => '108800001']);
    }

    public function test_it_refuses_what_is_not_a_real_xlsx_or_is_missing_or_unknown(): void
    {
        $this->signInCoordinator();
        $fake = UploadedFile::fake()->createWithContent('carga.xlsx', 'esto no es un libro de Excel');
        $csv = UploadedFile::fake()->createWithContent('carga.csv', "documento,codigo\n1,2\n");

        $this->upload('estudiantes', $fake)->assertSessionHasErrors(['archivo' => 'El archivo debe ser un libro de Excel con extensión .xlsx.']);
        $this->upload('estudiantes', $csv)->assertSessionHasErrors('archivo');
        $this->post('/admin/cargas', ['tipo' => 'estudiantes'])->assertSessionHasErrors(['archivo' => 'Seleccione el archivo de Excel que va a cargar.']);
        $this->upload('inventado', $this->workbook([self::STUDENT_HEADERS, $this->studentRow()]))->assertSessionHasErrors(['tipo' => 'Seleccione un tipo de carga de la lista.']);
        $this->post('/admin/cargas', ['tipo' => ['x'], 'archivo' => 'texto'])->assertSessionHasErrors(['tipo', 'archivo']);
        $this->post('/admin/cargas', [])->assertSessionHasErrors(['tipo', 'archivo']);

        $this->assertSame(0, ImportBatch::count());
    }

    public function test_a_file_over_the_size_limit_is_refused(): void
    {
        $this->signInCoordinator();
        config(['program.import_max_kb' => 1]);

        $this->upload('estudiantes', $this->workbook([self::STUDENT_HEADERS, $this->studentRow()]))->assertSessionHasErrors('archivo');
        $this->assertSame(0, ImportBatch::count());
    }

    public function test_the_trail_lists_the_batch_and_its_students(): void
    {
        $this->signInCoordinator();
        $this->upload('estudiantes', $this->workbook([self::STUDENT_HEADERS, $this->studentRow()]));
        $batch = $this->lastBatch();

        $this->get('/admin/bitacora?tipo=carga&registro='.$batch->id)->assertOk()->assertSee('Carga desde Excel #'.$batch->id)->assertSee('Carga realizada')->assertSee('estudiantes');
        $this->get('/admin/bitacora?tipo=estudiante')->assertOk()->assertSee('Estudiante creado por carga');
    }

    // --- Saber Pro -------------------------------------------------------------------------------------------------

    public function test_saber_pro_results_are_matched_by_document_and_keep_the_date(): void
    {
        $this->signInCoordinator();
        $student = $this->makeStudent('3030123');

        $this->upload('saber-pro', $this->workbook([
            self::SABER_HEADERS,
            ['103030123', '2026-05-17', 165.5, 160, 170],
            ['999999999', '2026-05-17', 150, null, null],
            ['103030123', '2099-01-01', 100, null, null],
            ['103030123', '2026-05-17', 150, null, null],
            ['103030123', '2025-05-17', 301, null, null],
            ['103030123', '2025-05-18', 'alto', null, null],
            ['103030123', '2025-05-19', 150, 400, null],
        ]))->assertRedirect();

        $batch = $this->lastBatch();
        $this->assertSame('saber-pro', $batch->tipo);
        $this->assertSame([1, 0, 6], [$batch->filas_insertadas, $batch->filas_actualizadas, $batch->filas_error]);

        $result = SaberProResult::where('student_id', $student->id)->firstOrFail();
        $this->assertSame('2026-05-17', $result->fecha_presentacion->format('Y-m-d'));
        $this->assertEquals(165.5, (float) $result->puntaje_global);
        $this->assertEquals(['razonamiento_cuantitativo' => 160.0, 'lectura_critica' => 170.0], $result->resultados_json);

        $reasons = collect($batch->rejections())->pluck('motivo', 'fila');
        $this->assertSame('No existe un estudiante con el documento 999999999.', $reasons[3]);
        $this->assertStringContainsString('no puede ser futura', $reasons[4]);
        $this->assertSame('El documento 103030123 ya aparece con esa fecha en la fila 2 de este archivo.', $reasons[5]);
        $this->assertStringContainsString('El puntaje global debe estar entre 0 y 300.', $reasons[6]);
        $this->assertStringContainsString('El puntaje global debe ser un número.', $reasons[7]);
        $this->assertStringContainsString('El puntaje de razonamiento cuantitativo debe estar entre 0 y 300.', $reasons[8]);
        $this->assertTrue(AuditLog::where('accion', 'saber_pro_registrado')->exists());
    }

    public function test_reloading_the_same_exam_date_updates_instead_of_duplicating(): void
    {
        $this->signInCoordinator();
        $student = $this->makeStudent('3030123');

        $this->upload('saber-pro', $this->workbook([self::SABER_HEADERS, ['103030123', '2026-05-17', 165.5, 160, 170]]));
        $this->upload('saber-pro', $this->workbook([self::SABER_HEADERS, ['103030123', '2026-05-17', '170,5', 180, null]]));

        $this->assertSame(1, SaberProResult::where('student_id', $student->id)->count());
        $batch = $this->lastBatch();
        $this->assertSame([0, 1, 0], [$batch->filas_insertadas, $batch->filas_actualizadas, $batch->filas_error]);
        $result = SaberProResult::where('student_id', $student->id)->firstOrFail();
        $this->assertEquals(170.5, (float) $result->puntaje_global);
        $this->assertEquals(['razonamiento_cuantitativo' => 180.0], $result->resultados_json);

        $log = AuditLog::where('accion', 'saber_pro_actualizado')->firstOrFail();
        $this->assertEquals(165.5, (float) $log->valores_anteriores['puntaje_global']);
        $this->assertEquals(170.5, (float) $log->valores_nuevos['puntaje_global']);
    }

    public function test_two_exam_dates_for_one_student_are_both_kept_and_shown_in_the_ficha(): void
    {
        $this->signInCoordinator();
        $student = $this->makeStudent('3030123');

        $this->upload('saber-pro', $this->workbook([
            self::SABER_HEADERS,
            ['103030123', '2025-05-18', 150, null, null],
            ['103030123', '2026-05-17', 170, 160, 175],
        ]));

        $this->assertSame(2, SaberProResult::where('student_id', $student->id)->count());
        $this->main("/estudiantes/{$student->id}")
            ->assertSee('Resultados Saber Pro')
            ->assertSee('Presentada el 17/05/2026')
            ->assertSee('Presentada el 18/05/2025')
            ->assertSee('Razonamiento cuantitativo')
            ->assertSee('Lectura crítica');
    }

    public function test_the_ficha_says_when_there_are_no_saber_pro_results(): void
    {
        $this->signInCoordinator();
        $student = $this->makeStudent('3030123');

        $this->main("/estudiantes/{$student->id}")->assertSee('Resultados Saber Pro')->assertSee('Aún sin resultados registrados.');
    }

    // --- exportación del SIA («EstudiantesActivos.xlsx») ---------------------------------------------------------

    private const SIA_HEADERS = ['PERIODO', 'SEDE', 'FACULTAD', 'COD_PLAN', 'PLAN', 'CONVENIO_PLAN', 'NIVEL', 'NOMBRE_LEGAL', 'APELLIDO1_LEGAL',
        'APELLIDO2_LEGAL', 'T_DOCUMENTO', 'DOCUMENTO', 'EXPEDIENTE', 'CONVOCATORIA', 'APERTURA', 'ACCESO', 'SUBACCESO', 'MATRICULADO',
        'CAUSA_BLOQUEO', 'FECHA_BLOQUEO', 'PERIODO_BLOQUEO', 'EDAD', 'SEXO_LEGAL', 'GENERO', 'LOGIN', 'CORREO', 'ESTRATO', 'PBM', 'MATRICULAS',
        'TIPCOLEGIO', 'MODACADEMICA', 'ANO_TERMINACION_COLEGIO', 'NODO_INICIO', 'PROM_ACADEMICO_ACTUAL', 'PAPA', 'PERIODO_PAPA', 'AVANCE_CARRERA'];

    /** Una fila con la forma de la exportación del SIA: nombres en mayúsculas, cohorte «2024-1S» y los números como números. */
    private function siaRow(array $overrides = []): array
    {
        $row = $overrides + [
            'PERIODO' => '2026-2S', 'SEDE' => 'BOGOTÁ', 'FACULTAD' => 'FACULTAD DE CIENCIAS ECONÓMICAS', 'COD_PLAN' => '3951', 'PLAN' => 'CONTADURÍA PÚBLICA',
            'CONVENIO_PLAN' => 'NO', 'NIVEL' => 'PREGRADO', 'NOMBRE_LEGAL' => 'JORGE', 'APELLIDO1_LEGAL' => 'BELTRÁN', 'APELLIDO2_LEGAL' => 'ARIAS',
            'T_DOCUMENTO' => 'CC', 'DOCUMENTO' => '1078721495', 'EXPEDIENTE' => 562521, 'CONVOCATORIA' => '2024-1S', 'APERTURA' => '2024-1S',
            'ACCESO' => 'REGULAR DE PREGRADO', 'SUBACCESO' => 'ADMISIÓN REGULAR', 'MATRICULADO' => 'SI', 'CAUSA_BLOQUEO' => null,
            'FECHA_BLOQUEO' => null, 'PERIODO_BLOQUEO' => null, 'EDAD' => 21, 'SEXO_LEGAL' => 'H', 'GENERO' => 'MASCULINO', 'LOGIN' => 'jbeltrana',
            'CORREO' => 'jbeltrana@unal.edu.co', 'ESTRATO' => 1, 'PBM' => 58, 'MATRICULAS' => 6, 'TIPCOLEGIO' => 'OFICIAL', 'MODACADEMICA' => 'ACADÉMICO',
            'ANO_TERMINACION_COLEGIO' => 2022, 'NODO_INICIO' => 'BOGOTÁ', 'PROM_ACADEMICO_ACTUAL' => 4.4, 'PAPA' => 3.84, 'PERIODO_PAPA' => '2026-1S',
            'AVANCE_CARRERA' => 58.2,
        ];

        return array_map(fn (string $key) => $row[$key], self::SIA_HEADERS);
    }

    /** Como el archivo real: la primera fila está vacía y los encabezados van en la segunda. */
    private function siaWorkbook(array ...$rows): UploadedFile
    {
        return $this->workbook([[], self::SIA_HEADERS, ...$rows], 'EstudiantesActivos.xlsx');
    }

    public function test_the_sia_export_creates_the_students_with_their_academic_record(): void
    {
        Carbon::setTestNow('2026-11-20 10:00:00');
        $this->signInCoordinator();
        $term = AcademicTerm::where('codigo', '2026-2')->firstOrFail();

        $this->upload('estudiantes', $this->siaWorkbook($this->siaRow()))->assertRedirect();

        $batch = $this->lastBatch();
        $this->assertSame([1, 0, 0], [$batch->filas_insertadas, $batch->filas_actualizadas, $batch->filas_error], json_encode($batch->rejections(), JSON_UNESCAPED_UNICODE));

        $student = Student::where('documento', '1078721495')->firstOrFail();
        $this->assertSame(['562521', '2024-1', 'activo', '2024-02-03'], [$student->codigo, $student->cohorte, $student->estado, $student->fecha_ingreso->format('Y-m-d')]);
        $this->assertSame(['Jorge Beltrán Arias', 'jbeltrana@unal.edu.co'], [$student->user->name, $student->user->email]);

        $record = AcademicRecord::where('student_id', $student->id)->where('term_id', $term->id)->firstOrFail();
        $this->assertEquals([3.84, 4.4, 58.2, 6], [(float) $record->papa, (float) $record->promedio_periodo, (float) $record->porcentaje_avance, $record->numero_matricula]);
        $this->assertSame(93, $record->creditos_cursados, 'Los créditos se derivan del avance (58,2 % de 160).');
        $this->assertTrue(AuditLog::where('accion', 'historia_academica_cargada')->where('auditable_id', $record->id)->exists());
        Carbon::setTestNow();
    }

    public function test_reloading_the_sia_export_updates_the_record_of_the_same_period_instead_of_duplicating(): void
    {
        Carbon::setTestNow('2026-11-20 10:00:00');
        $this->signInCoordinator();

        $this->upload('estudiantes', $this->siaWorkbook($this->siaRow()));
        $this->upload('estudiantes', $this->siaWorkbook($this->siaRow(['PAPA' => 3.91, 'AVANCE_CARRERA' => 61])));

        $student = Student::where('documento', '1078721495')->firstOrFail();
        $this->assertSame([0, 1, 0], [$this->lastBatch()->filas_insertadas, $this->lastBatch()->filas_actualizadas, $this->lastBatch()->filas_error]);
        $this->assertSame(1, AcademicRecord::where('student_id', $student->id)->count());
        $this->assertEquals(3.91, (float) AcademicRecord::where('student_id', $student->id)->value('papa'));
        Carbon::setTestNow();
    }

    public function test_the_state_comes_from_enrolment_blocks_and_a_low_papa(): void
    {
        Carbon::setTestNow('2026-11-20 10:00:00');
        $this->signInCoordinator();

        $this->upload('estudiantes', $this->siaWorkbook(
            $this->siaRow(),
            $this->siaRow(['DOCUMENTO' => '2', 'EXPEDIENTE' => 2, 'CORREO' => 'b@unal.edu.co', 'MATRICULADO' => 'NO']),
            $this->siaRow(['DOCUMENTO' => '3', 'EXPEDIENTE' => 3, 'CORREO' => 'c@unal.edu.co', 'CAUSA_BLOQUEO' => 'DEUDA CON LA UNIVERSIDAD']),
            $this->siaRow(['DOCUMENTO' => '4', 'EXPEDIENTE' => 4, 'CORREO' => 'd@unal.edu.co', 'PAPA' => 2.9]),
        ))->assertRedirect();

        $this->assertSame(
            ['1078721495' => 'activo', '2' => 'en_riesgo', '3' => 'en_riesgo', '4' => 'en_riesgo'],
            Student::whereIn('documento', ['1078721495', '2', '3', '4'])->orderBy('id')->pluck('estado', 'documento')->all(),
        );
        Carbon::setTestNow();
    }

    public function test_the_upload_refreshes_the_charts_and_raises_the_alerts(): void
    {
        Carbon::setTestNow('2026-11-20 10:00:00');
        $this->signInCoordinator();
        $histogram = fn () => array_sum(array_column(app(ProgramMetrics::class)->indicators()['papaHistogram'], 'count'));
        $before = $histogram();
        $alerts = Alert::count();

        $response = $this->upload('estudiantes', $this->siaWorkbook(
            $this->siaRow(),
            $this->siaRow(['DOCUMENTO' => '4', 'EXPEDIENTE' => 4, 'CORREO' => 'd@unal.edu.co', 'PAPA' => 2.9]),
        ))->assertRedirect();

        // Las reglas se evalúan sobre todo el programa: también avisan de lo que ya les tocaba a otros estudiantes.
        $created = Alert::count() - $alerts;
        $this->assertGreaterThanOrEqual(1, $created);
        $response->assertSessionHas('status', fn (string $status) => str_contains($status, 'Historia académica del periodo 2026-2: 2 registros.')
            && str_contains($status, $created === 1 ? '1 alerta nueva.' : "{$created} alertas nuevas."));
        $this->assertSame(['Historia académica del periodo 2026-2: 2 registros.', $created === 1 ? '1 alerta nueva.' : "{$created} alertas nuevas."], $this->lastBatch()->notes());
        $this->get('/admin/cargas/'.$this->lastBatch()->id)->assertSee('Historia académica del periodo 2026-2: 2 registros.');

        $this->assertSame($before + 2, $histogram());
        $low = Student::where('documento', '4')->firstOrFail();
        $this->assertTrue(Alert::where('student_id', $low->id)->where('tipo', 'papa_bajo')->where('atendida', false)->exists());
        $this->get('/indicadores')->assertOk();
        $this->get('/panel')->assertOk();
        Carbon::setTestNow();
    }

    public function test_a_newly_admitted_student_without_papa_is_loaded_without_an_academic_record(): void
    {
        Carbon::setTestNow('2026-11-20 10:00:00');
        $this->signInCoordinator();

        $this->upload('estudiantes', $this->siaWorkbook($this->siaRow(['CONVOCATORIA' => '2026-2S', 'PAPA' => null, 'PROM_ACADEMICO_ACTUAL' => null, 'PERIODO_PAPA' => null, 'AVANCE_CARRERA' => 0, 'MATRICULAS' => 1])));

        $student = Student::where('documento', '1078721495')->firstOrFail();
        $this->assertSame([1, 0, 0], [$this->lastBatch()->filas_insertadas, $this->lastBatch()->filas_actualizadas, $this->lastBatch()->filas_error]);
        $this->assertSame(['2026-2', 'activo'], [$student->cohorte, $student->estado]);
        $this->assertFalse(AcademicRecord::where('student_id', $student->id)->exists());
        Carbon::setTestNow();
    }

    public function test_bad_academic_values_or_an_unknown_period_reject_only_that_row(): void
    {
        Carbon::setTestNow('2026-11-20 10:00:00');
        $this->signInCoordinator();

        $this->upload('estudiantes', $this->siaWorkbook(
            $this->siaRow(['PAPA' => 7.5]),
            $this->siaRow(['DOCUMENTO' => '2', 'EXPEDIENTE' => 2, 'CORREO' => 'b@unal.edu.co', 'PERIODO' => '2031-1S']),
            $this->siaRow(['DOCUMENTO' => '3', 'EXPEDIENTE' => 3, 'CORREO' => 'c@unal.edu.co']),
        ))->assertRedirect();

        $batch = $this->lastBatch();
        $this->assertSame([1, 0, 2], [$batch->filas_insertadas, $batch->filas_actualizadas, $batch->filas_error]);
        $reasons = collect($batch->rejections())->pluck('motivo', 'fila');
        $this->assertStringContainsString('El PAPA está fuera de rango', $reasons[3]);
        $this->assertSame('El periodo 2031-1 no existe: créelo en «Catálogos» antes de cargar.', $reasons[4]);
        $this->assertFalse(Student::where('documento', '1078721495')->exists(), 'Una fila rechazada no deja al estudiante a medias.');
        Carbon::setTestNow();
    }

    public function test_the_header_row_is_found_below_title_rows_and_far_columns_are_read(): void
    {
        $this->signInCoordinator();
        // 34 columnas ajenas delante: las de la carga quedan de la AI en adelante, más allá de la columna 30.
        $extra = array_map(fn (int $i) => 'extra_'.$i, range(1, 34));

        $this->upload('estudiantes', $this->workbook([
            ['Listado oficial de estudiantes'],
            [],
            [...$extra, ...self::STUDENT_HEADERS],
            [...array_fill(0, 34, 'x'), ...$this->studentRow()],
            [...array_fill(0, 34, 'x'), ...$this->studentRow(['documento' => 'malo!', 'codigo' => '2026002', 'correo' => 'otra@unal.edu.co'])],
        ]))->assertRedirect();

        $batch = $this->lastBatch();
        $this->assertSame([1, 0, 1], [$batch->filas_insertadas, $batch->filas_actualizadas, $batch->filas_error]);
        $this->assertTrue(Student::where('documento', '1088000001')->exists());
        $this->assertSame(5, $batch->rejections()[0]['fila'], 'La fila del reporte es la del archivo, contando las de título.');
    }

    public function test_an_unknown_batch_is_a_404(): void
    {
        $this->signInCoordinator();

        $this->get('/admin/cargas/999999')->assertNotFound();
        $this->get('/admin/cargas/99999999999999999999')->assertNotFound();
    }
}
