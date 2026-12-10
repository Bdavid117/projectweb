<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AcademicRecord;
use App\Models\AcademicTerm;
use App\Models\Alert;
use App\Models\CommitteeRequest;
use App\Models\ImportBatch;
use App\Models\RequestType;
use App\Models\Student;
use App\Models\SyncLog;
use App\Models\SyncLogRow;
use App\Models\TutorAssignment;
use App\Models\User;
use App\Services\Sync\AcademicSync;
use App\Support\AlertRules;
use App\Support\ProgramMetrics;
use App\Support\StudentRoster;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

/**
 * Quien entra por «Cargas desde Excel» o recibe datos de la sincronización con la API debe verse donde se muestran datos estudiantiles:
 * panel, mapa de cohortes, indicadores, listado, ficha, exportaciones, usuarios, solicitudes, alertas y «Mi panel». La prueba arma la
 * situación como ocurre de verdad: un reporte institucional («Estudiantes activos») cargado por la pantalla de cargas, y después la
 * sincronización con la API (que NO crea estudiantes: solo trae datos de quien ya fue cargado). Todos los datos son inventados.
 *
 * Lo que NO debe verse está dicho en CLAUDE.md y también se vigila: sin PAPA no hay registro (queda fuera del mapa y de los promedios
 * pero sí en el listado), un egresado o uno en intercambio no se mide, y un documento que solo trae la API no crea a nadie.
 */
class ImportedStudentsVisibilityTest extends TestCase
{
    use RefreshDatabase;

    private const URL = 'https://api.test/historia_academica/{periodo}';

    private const HEADERS = [
        'PERIODO', 'SEDE', 'FACULTAD', 'COD_PLAN', 'PLAN', 'NOMBRE_LEGAL', 'APELLIDO1_LEGAL', 'APELLIDO2_LEGAL', 'DOCUMENTO', 'EXPEDIENTE',
        'CONVOCATORIA', 'MATRICULADO', 'CAUSA_BLOQUEO', 'CORREO', 'MATRICULAS', 'PROM_ACADEMICO_ACTUAL', 'PAPA', 'PERIODO_PAPA', 'AVANCE_CARRERA',
    ];

    /** @var list<string> */
    private array $tempFiles = [];

    private User $coordination;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-20 10:00:00');
        Http::preventStrayRequests();
        config([
            'services.institutional_api' => ['url' => self::URL, 'token' => '', 'timeout' => 5, 'retries' => 0, 'retry_sleep_ms' => 0],
            'program.page_size' => 100,
        ]);

        $this->seed(CatalogSeeder::class);
        $this->coordination = User::factory()->create(['role' => Role::Coordinacion, 'email' => 'coord@unal.edu.co']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        foreach ($this->tempFiles as $path) {
            @unlink($path);
        }
        parent::tearDown();
    }

    // --- armado: el reporte y la API ------------------------------------------------------------------------------------

    /** @return array<string, mixed> */
    private function row(string $name, string $surname, int|string $document, int $code, array $overrides = []): array
    {
        return $overrides + [
            'PERIODO' => '2026-2', 'SEDE' => 'Manizales', 'FACULTAD' => 'Administración', 'COD_PLAN' => '3068',
            'PLAN' => 'Administración de Sistemas Informáticos', 'NOMBRE_LEGAL' => $name, 'APELLIDO1_LEGAL' => $surname, 'APELLIDO2_LEGAL' => 'PRUEBA',
            'DOCUMENTO' => $document, 'EXPEDIENTE' => $code, 'CONVOCATORIA' => '2022-1', 'MATRICULADO' => 'SI', 'CAUSA_BLOQUEO' => null,
            'CORREO' => strtolower($name.'.'.$surname).'@example.test', 'MATRICULAS' => 8, 'PROM_ACADEMICO_ACTUAL' => 3.9, 'PAPA' => 3.85,
            'PERIODO_PAPA' => '2026-2', 'AVANCE_CARRERA' => 60.5,
        ];
    }

    /** Hoja con el diseño del reporte: título combinado y vacío en la fila 1, encabezados en la 2. */
    private function report(array $rows): UploadedFile
    {
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet();
        $sheet->mergeCells('A1:S1');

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

        $path = tempnam(sys_get_temp_dir(), 'vis').'.xlsx';
        (new Xlsx($book))->save($path);
        $book->disconnectWorksheets();
        $this->tempFiles[] = $path;

        return new UploadedFile($path, 'EstudiantesActivos.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    /** @param  array<string, list<array<string, mixed>>>  $periods */
    private function api(array $periods): void
    {
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake(function (Request $request) use ($periods) {
            return Http::response(['data' => $periods[basename((string) parse_url($request->url(), PHP_URL_PATH))] ?? []]);
        });
    }

    private function apiRow(string $document, array $overrides = []): array
    {
        return $overrides + [
            'NOMBRE_LEGAL' => 'NOMBRE DE LA API', 'APELLIDO1_LEGAL' => 'API', 'APELLIDO2_LEGAL' => 'API', 'DOCUMENTO' => $document,
            'PAPA' => '3.60', 'PROMEDIO_ACTUAL' => '3.70', 'CUPO_CREDITOS' => 18, 'PORCENTAJE_AVANCE' => '45.00', 'CANTIDAD_MATRICULAS' => '5',
        ];
    }

    /** Las filas del reporte: seis perfiles distintos de estudiante, más un rechazo y uno de otro plan. */
    private function loadReport(): void
    {
        config(['program.import_plan_codes' => ['3068']]);

        $rows = [
            // cinco con PAPA y avance en el periodo vigente (una cohorte con referencia, que pide cinco activos)
            $this->row('ANA', 'ALVAREZ', 1088000101, 2022101, ['AVANCE_CARRERA' => 70.0]),
            $this->row('BEATRIZ', 'BENITEZ', 1088000102, 2022102, ['AVANCE_CARRERA' => 62.0, 'PAPA' => 3.5]),
            $this->row('CARLOS', 'CARDONA', 1088000103, 2022103, ['AVANCE_CARRERA' => 58.0, 'PAPA' => 4.2]),
            $this->row('DIANA', 'DUQUE', 1088000104, 2022104, ['AVANCE_CARRERA' => 66.0, 'PAPA' => 3.9]),
            $this->row('ELENA', 'ECHEVERRI', 1088000105, 2022105, ['AVANCE_CARRERA' => 60.0, 'PAPA' => 3.1]),
            // PAPA por debajo del mínimo: el reporte la deja «en riesgo»
            $this->row('FABIO', 'FRANCO', 1088000106, 2022106, ['PAPA' => 2.8, 'AVANCE_CARRERA' => 30.0]),
            // sin matrícula: «en riesgo»
            $this->row('GLORIA', 'GIRALDO', 1088000107, 2021107, ['MATRICULADO' => 'NO', 'CONVOCATORIA' => '2021-2', 'AVANCE_CARRERA' => 80.0]),
            // sin PAPA todavía: se carga, pero sin historia académica (la trae después la API)
            $this->row('HUGO', 'HENAO', 1088000108, 2023108, ['PAPA' => null, 'PROM_ACADEMICO_ACTUAL' => null, 'AVANCE_CARRERA' => null, 'PERIODO_PAPA' => null, 'CONVOCATORIA' => '2023-1']),
            // documento escrito con puntos (la API lo entrega sin ellos); también sin PAPA
            $this->row('IRENE', 'IBARRA', '1.088.000.109', 2023109, ['PAPA' => null, 'PROM_ACADEMICO_ACTUAL' => null, 'AVANCE_CARRERA' => null, 'PERIODO_PAPA' => null, 'CONVOCATORIA' => '2023-1']),
            // su historia académica es del periodo anterior (el reporte la guarda en PERIODO, como la API)
            $this->row('JORGE', 'JARAMILLO', 1088000110, 2022110, ['PERIODO' => '2026-1', 'PAPA' => 3.7, 'AVANCE_CARRERA' => 55.0]),
            // se rechaza (correo inválido) y otro plan se omite: no cuentan como estudiantes cargados
            $this->row('KARLA', 'KLINGER', 1088000111, 2022111, ['CORREO' => 'no-es-un-correo']),
            $this->row('LUIS', 'LONDOÑO', 1088000112, 2022112, ['COD_PLAN' => '9999']),
        ];

        $this->actingAs($this->coordination);
        $this->post('/admin/cargas', ['tipo' => 'estudiantes', 'archivo' => $this->report($rows)])->assertSessionHasNoErrors();
    }

    private function student(string $code): Student
    {
        return Student::where('codigo', $code)->firstOrFail();
    }

    // --- la carga -------------------------------------------------------------------------------------------------------

    public function test_the_report_creates_one_student_and_one_account_per_valid_row_and_says_what_it_left_out(): void
    {
        $this->loadReport();

        $batch = ImportBatch::latest('id')->firstOrFail();
        $this->assertSame(10, Student::count(), 'Diez filas válidas; la de correo inválido y la de otro plan no crean a nadie.');
        $this->assertSame(10, User::where('role', Role::Estudiante->value)->count());
        $this->assertSame(1, $batch->filas_error, 'La fila del correo inválido queda rechazada con su motivo.');
        $this->assertCount(1, $batch->rejections());
        $this->assertSame(1, json_decode((string) $batch->log, true)['omitidas'] ?? null, 'La de otro plan se omite y se cuenta aparte.');

        $this->assertSame('en_riesgo', $this->student('2022106')->estado, 'PAPA 2,8 < 3,0.');
        $this->assertSame('en_riesgo', $this->student('2021107')->estado, 'Sin matrícula.');
        $this->assertSame('activo', $this->student('2022101')->estado);
        $this->assertSame(0, $this->student('2023108')->academicRecords()->count(), 'Sin PAPA no hay registro académico.');
        $this->assertSame('1088000109', $this->student('2023109')->documento, 'El documento con puntos queda en su forma canónica.');
    }

    // --- el cruce con la API --------------------------------------------------------------------------------------------

    public function test_the_api_data_reaches_the_students_already_loaded_by_document_and_creates_nobody(): void
    {
        $this->loadReport();
        $before = Student::count();
        $this->api(['2026_2' => [
            $this->apiRow('1088000108'),
            $this->apiRow('1088000109', ['PAPA' => '4.10', 'PORCENTAJE_AVANCE' => '35.00']),
            $this->apiRow('1088999999'), // alguien que la API conoce y el programa no
        ]]);

        $log = app(AcademicSync::class)->run();

        $this->assertSame($before, Student::count(), 'La API no crea estudiantes.');
        $this->assertSame(1, SyncLogRow::where('sync_log_id', $log->id)->where('resultado', 'solo_api')->count(), 'El desconocido queda a la vista como «solo_api».');
        $this->assertSame(2, SyncLogRow::where('sync_log_id', $log->id)->where('resultado', 'creado')->count());

        $hugo = $this->student('2023108')->academicRecords()->firstOrFail();
        $this->assertSame('3.60', (string) $hugo->papa);
        $irene = $this->student('2023109')->academicRecords()->firstOrFail();
        $this->assertSame('4.10', (string) $irene->papa, 'El documento con puntos se cruza con el que entrega la API.');
    }

    // --- cada pantalla --------------------------------------------------------------------------------------------------

    /** El estado completo: el reporte cargado y después la sincronización con la API. */
    private function loadEverything(): void
    {
        $this->loadReport();
        $this->api(['2026_2' => [$this->apiRow('1088000108'), $this->apiRow('1088000109', ['PAPA' => '4.10', 'PORCENTAJE_AVANCE' => '35.00'])]]);
        app(AcademicSync::class)->run();
        $this->actingAs($this->coordination);
    }

    public function test_the_roster_lists_every_loaded_student_with_their_period_papa_and_the_filters_find_them(): void
    {
        $this->loadEverything();

        $main = $this->main('/estudiantes');
        foreach (Student::with('user')->get() as $student) {
            $main->assertSee($student->user->name);
        }

        $this->main('/estudiantes?q=2023108')->assertSee('Hugo Henao')->assertDontSee('Ana Alvarez');
        $this->main('/estudiantes?q=1088000109')->assertSee('Irene Ibarra');
        $this->main('/estudiantes?q=Giraldo')->assertSee('Gloria Giraldo');
        $this->main('/estudiantes?estado=en_riesgo')->assertSee('Fabio Franco')->assertSee('Gloria Giraldo')->assertDontSee('Ana Alvarez');
        $this->main('/estudiantes?cohorte=2021-2')->assertSee('Gloria Giraldo')->assertDontSee('Ana Alvarez');
    }

    public function test_every_loaded_student_has_a_working_file_and_the_pages_of_the_file_open(): void
    {
        $this->loadEverything();

        foreach (Student::all() as $student) {
            $this->get('/estudiantes/'.$student->id)->assertOk();
            $this->get('/estudiantes/'.$student->id.'/exportar')->assertOk();
        }
    }

    public function test_the_exports_carry_the_same_students_as_the_roster(): void
    {
        $this->loadEverything();
        $term = AcademicTerm::current();

        $rows = StudentRoster::rows(StudentRoster::query($this->coordination, StudentRoster::filters(request()), $term), $term);
        $this->assertCount(Student::count(), $rows);
        $this->assertEqualsCanonicalizing(Student::pluck('codigo')->all(), array_column($rows, 'codigo'));

        $this->get('/estudiantes/exportar')->assertOk();
        $this->get('/estudiantes/exportar?formato=pdf')->assertOk();
    }

    public function test_the_user_admin_screen_lists_the_accounts_created_by_the_load(): void
    {
        $this->loadEverything();

        $main = $this->main('/admin/usuarios');
        foreach (User::where('role', Role::Estudiante->value)->get() as $user) {
            $main->assertSee($user->email);
        }
    }

    public function test_a_loaded_student_can_be_found_by_code_when_filing_a_request(): void
    {
        $this->loadEverything();

        $this->get('/solicitudes/nueva')->assertOk();
        $type = RequestType::firstOrCreate(['nombre' => 'Cancelación de asignatura']);
        $this->post('/solicitudes', [
            'codigo_estudiante' => '2023108', 'tipo' => $type->id,
            'descripcion' => str_repeat('Solicito la cancelación de la asignatura. ', 3),
        ])->assertSessionHasNoErrors();

        $this->assertSame(1, CommitteeRequest::where('student_id', $this->student('2023108')->id)->count());
    }

    public function test_the_panel_counts_and_maps_the_students_the_load_and_the_api_put_in_the_period(): void
    {
        $this->loadEverything();
        $term = AcademicTerm::current();
        $this->assertSame('2026-2', $term->codigo);

        $panel = app(ProgramMetrics::class)->panel($this->coordination);
        $dots = collect($panel['cohortMap']['rows'])->pluck('dots')->flatten(1);
        $withRecord = Student::whereHas('academicRecords', fn ($q) => $q->where('term_id', $term->id))->pluck('id');

        // Cada estudiante con registro del periodo vigente es un punto del mapa (el cargado por el reporte y el que trajo la API)…
        $this->assertEqualsCanonicalizing($withRecord->all(), $dots->pluck('id')->all());
        // … y quien no tiene registro de este periodo (HUGO e IRENE ya lo tienen por la API; JORGE solo tiene el del anterior) no está.
        $this->assertFalse($dots->pluck('id')->contains($this->student('2022110')->id));
        $this->assertTrue($dots->pluck('id')->contains($this->student('2023108')->id));
        $this->assertTrue($dots->pluck('id')->contains($this->student('2023109')->id));

        $html = $this->main('/panel');
        foreach ($withRecord as $id) {
            $html->assertSee('/estudiantes/'.$id, false);
        }
    }

    public function test_the_students_the_load_leaves_at_risk_are_in_the_map_with_their_state(): void
    {
        $this->loadEverything();

        $dots = collect(app(ProgramMetrics::class)->panel($this->coordination)['cohortMap']['rows'])->pluck('dots')->flatten(1)->keyBy('id');

        foreach (['2022106', '2021107'] as $code) {
            $this->assertSame('en_riesgo', $dots[$this->student($code)->id]['state'], 'Quien queda «en riesgo» al cargar está en el mapa, con ese estado.');
        }
    }

    public function test_the_active_students_of_every_screen_include_those_the_load_leaves_at_risk(): void
    {
        $this->loadEverything();
        $inProgram = Student::whereIn('estado', ['activo', 'en_riesgo'])->count();
        $this->assertSame(10, $inProgram, 'Los diez cargados siguen en el programa; dos de ellos quedaron «en riesgo».');

        $this->assertSame($inProgram, app(ProgramMetrics::class)->panel($this->coordination)['headline']['active']);
        $this->assertSame($inProgram, app(ProgramMetrics::class)->indicators()['headline']['active']);
        $this->main('/estudiantes')->assertSee('10 estudiantes activos en el programa');
        $this->main('/panel')->assertSee('10 estudiantes activos');

        Student::where('codigo', '2022101')->update(['estado' => 'egresado']);
        Student::where('codigo', '2022102')->update(['estado' => 'intercambio']);
        $this->assertSame(8, app(ProgramMetrics::class)->indicators()['headline']['active'], 'Un egresado y uno de intercambio ya no cuentan.');
    }

    public function test_the_panel_and_the_indicators_say_who_the_averages_leave_out(): void
    {
        $this->loadEverything();
        // 9 de los 10 tienen registro de 2026-2 (los dos sin PAPA lo recibieron de la API); Jorge solo tiene el de 2026-1.

        $headline = app(ProgramMetrics::class)->panel($this->coordination)['headline'];
        $this->assertSame(9, $headline['recorded']);
        $this->assertSame(1, $headline['unrecorded']);
        $this->assertSame(['recorded' => 9, 'unrecorded' => 1], array_intersect_key(app(ProgramMetrics::class)->indicators()['headline'], ['recorded' => 1, 'unrecorded' => 1]));

        $this->main('/panel')->assertSee('El mapa y los promedios son de los 9 estudiantes con registro de 2026-2; 1 más no lo tiene todavía')
            ->assertSee('listado de estudiantes');
        $this->main('/indicadores')->assertSee('Son los 9 estudiantes con registro de 2026-2; 1 más no lo tiene todavía y no entra aquí.');
    }

    public function test_when_everyone_has_a_record_of_the_period_nothing_is_added(): void
    {
        $this->loadEverything();
        AcademicRecord::create(['student_id' => $this->student('2022110')->id, 'term_id' => AcademicTerm::current()->id, 'papa' => 3.7, 'porcentaje_avance' => 56, 'creditos_cursados' => 90]);

        $this->main('/panel')->assertDontSee('más no lo tiene')->assertDontSee('más no lo tienen');
        $this->main('/indicadores')->assertDontSee('no entra aquí')->assertDontSee('no entran aquí');
    }

    public function test_a_student_loaded_without_papa_is_counted_as_not_covered_until_the_api_brings_a_record(): void
    {
        $this->loadReport();

        $headline = app(ProgramMetrics::class)->panel($this->coordination)['headline'];

        $this->assertSame(3, $headline['unrecorded'], 'Hugo e Irene (sin PAPA) y Jorge (solo 2026-1) no tienen registro del periodo vigente.');
        $this->assertSame(7, $headline['recorded']);
    }

    public function test_a_professor_only_hears_about_their_own_tutees(): void
    {
        $this->loadEverything();
        $professor = User::factory()->create(['role' => Role::Profesor]);
        $term = AcademicTerm::current();
        foreach (['2022101', '2022110'] as $code) {
            TutorAssignment::create(['student_id' => $this->student($code)->id, 'tutor_id' => $professor->id, 'term_id' => $term->id]);
        }

        $headline = app(ProgramMetrics::class)->panel($professor)['headline'];

        $this->assertSame(1, $headline['recorded'], 'Ana tiene registro del periodo; los demás estudiantes del programa no son de este profesor.');
        $this->assertSame(1, $headline['unrecorded'], 'Jorge, su otro tutorado, solo tiene el de 2026-1.');
        $this->actingAs($professor);
        $this->main('/panel')->assertSee('El mapa y los promedios son del estudiante con registro de 2026-2; 1 más no lo tiene todavía');
    }

    public function test_the_indicators_use_the_period_records_of_the_loaded_students(): void
    {
        $this->loadEverything();
        $term = AcademicTerm::current();

        $indicators = app(ProgramMetrics::class)->indicators();

        $this->assertSame(
            AcademicRecord::where('term_id', $term->id)->count(),
            array_sum(array_column($indicators['papaHistogram'], 'count')),
            'Cada registro del periodo cuenta una vez en la distribución del PAPA.'
        );
        $this->main('/indicadores')->assertOk();
    }

    public function test_the_alert_engine_looks_at_the_loaded_students_that_are_at_risk(): void
    {
        $this->loadEverything();

        app(AlertRules::class)->run();

        $low = Alert::where('student_id', $this->student('2022106')->id)->where('tipo', 'papa_bajo')->exists();
        $this->assertTrue($low, 'El estudiante cargado con PAPA 2,8 recibe su alerta de PAPA bajo.');
        $this->assertFalse(Alert::where('student_id', $this->student('2022101')->id)->where('tipo', 'papa_bajo')->exists());
    }

    public function test_the_sync_screen_shows_what_the_api_delivered_for_the_loaded_students(): void
    {
        $this->loadEverything();
        $log = SyncLog::latest('id')->firstOrFail();

        $main = $this->main('/admin/sincronizaciones/'.$log->id);
        $main->assertSee('Hugo Henao')->assertSee('Irene Ibarra');
        $main->assertDontSee('NOMBRE DE LA API');
    }

    public function test_the_student_sees_their_own_history_in_my_panel_after_the_load_and_the_api(): void
    {
        $this->loadEverything();

        foreach (['2022101' => '70', '2023108' => '45', '2023109' => '35'] as $code => $advance) {
            $student = $this->student($code);
            $this->actingAs($student->user);

            $this->main('/panel')->assertSee($advance.' %', false);
            $this->get('/historia-academica')->assertOk();
        }
    }
}
