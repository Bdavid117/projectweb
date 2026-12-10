<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AcademicRecord;
use App\Models\AcademicTerm;
use App\Models\Student;
use App\Models\SyncLog;
use App\Models\SyncLogRow;
use App\Services\Sync\AcademicSync;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\CreatesStudents;
use Tests\TestCase;

/**
 * Lo que la API entrega se MUESTRA en el aplicativo: cada corrida guarda una fila por cada fila que la API trajo (documento y los valores
 * académicos tal como llegaron) con lo que se hizo con ella, y la pantalla de Sincronizaciones las muestra. El nombre que la API entrega
 * nunca se guarda: de quien está en el programa se muestra el del programa.
 */
class SyncConsumedDataTest extends TestCase
{
    use CreatesStudents;
    use RefreshDatabase;

    private const URL = 'https://api.test/historia_academica/{periodo}';

    private AcademicTerm $t252;

    private AcademicTerm $t261;

    private AcademicTerm $t262;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-20 10:00:00');
        Http::preventStrayRequests();
        config(['services.institutional_api' => ['url' => self::URL, 'token' => '', 'timeout' => 5, 'retries' => 0, 'retry_sleep_ms' => 0]]);

        $this->t252 = AcademicTerm::create(['codigo' => '2025-2', 'fecha_inicio' => '2025-08-04', 'fecha_fin' => '2025-12-13']);
        $this->t261 = AcademicTerm::create(['codigo' => '2026-1', 'fecha_inicio' => '2026-02-03', 'fecha_fin' => '2026-06-13']);
        $this->t262 = AcademicTerm::create(['codigo' => '2026-2', 'fecha_inicio' => '2026-08-03', 'fecha_fin' => '2026-12-12']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @return array<string, mixed> una fila con la forma del servicio real (nombres en MAYÚSCULAS, como los entrega) */
    private function row(string $document, array $overrides = []): array
    {
        return $overrides + [
            'NOMBRE_LEGAL' => 'ZULEMA', 'APELLIDO1_LEGAL' => 'QUINTERO', 'APELLIDO2_LEGAL' => 'PARDO', 'DOCUMENTO' => $document,
            'PAPA' => '3.85', 'PROMEDIO_ACTUAL' => '4.10', 'CUPO_CREDITOS' => 18, 'PORCENTAJE_AVANCE' => '60.00', 'CANTIDAD_MATRICULAS' => '6',
        ];
    }

    /** @param  array<string, list<array<string, mixed>>>  $periods  filas por periodo («2026_2») */
    private function api(array $periods): void
    {
        // Un segundo Http::fake() AÑADE reglas y gana la primera: se reinicia el cliente para que cada llamada parta de cero.
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake(function (Request $request) use ($periods) {
            return Http::response(['data' => $periods[basename((string) parse_url($request->url(), PHP_URL_PATH))] ?? []]);
        });
    }

    /** @return Collection<string, SyncLogRow> las filas de una corrida, por documento */
    private function rowsOf(SyncLog $log)
    {
        return SyncLogRow::where('sync_log_id', $log->id)->orderBy('id')->get()->keyBy('documento');
    }

    // --- qué se guarda ------------------------------------------------------------------------------------

    public function test_every_api_row_is_kept_with_what_was_done_with_it(): void
    {
        $new = $this->makeStudent('3030123');
        $same = $this->makeStudent('3030124');
        $changed = $this->makeStudent('3030125');
        $bad = $this->makeStudent('3030126');
        $graduate = $this->makeStudent('3030127');
        $graduate->update(['estado' => 'egresado']);
        AcademicRecord::create(['student_id' => $same->id, 'term_id' => $this->t262->id, 'papa' => 3.85, 'promedio_periodo' => 4.10, 'cupo_creditos' => 18, 'porcentaje_avance' => 60, 'creditos_cursados' => 96, 'numero_matricula' => 6]);
        AcademicRecord::create(['student_id' => $changed->id, 'term_id' => $this->t262->id, 'papa' => 3.00, 'porcentaje_avance' => 10, 'creditos_cursados' => 16]);
        $this->api(['2026_2' => [
            $this->row($new->documento), $this->row($same->documento), $this->row($changed->documento, ['PAPA' => '4.50']),
            $this->row($bad->documento, ['PAPA' => '7.50']), $this->row($graduate->documento), $this->row('1088000999'),
        ]]);

        $log = app(AcademicSync::class)->run();
        $rows = $this->rowsOf($log);

        $this->assertCount(6, $rows, 'Una por cada fila que entregó la API, en el orden en que llegaron.');
        $this->assertSame([
            $new->documento => 'creado', $same->documento => 'sin_cambios', $changed->documento => 'actualizado',
            $bad->documento => 'rechazado', $graduate->documento => 'omitido', '1088000999' => 'solo_api',
        ], $rows->map->resultado->all());
        $this->assertSame([$new->documento, $same->documento, $changed->documento, $bad->documento, $graduate->documento, '1088000999'], array_map('strval', $rows->keys()->all()), 'En el orden en que llegaron.');

        $first = $rows[$new->documento];
        $this->assertSame(['3.85', '4.10', '18', '60.00', '6'], [$first->papa, $first->promedio_periodo, $first->cupo_creditos, $first->porcentaje_avance, $first->numero_matricula], 'Los valores tal como llegaron.');
        $this->assertSame($new->id, $first->student_id);
        $this->assertNull($rows['1088000999']->student_id);
        $this->assertSame($graduate->id, $rows[$graduate->documento]->student_id);
        $this->assertSame('7.50', $rows[$bad->documento]->papa, 'Un valor rechazado también se muestra, con su motivo.');
        $this->assertStringContainsString('fuera de rango', $rows[$bad->documento]->mensaje);
        $this->assertStringContainsString('egresado', mb_strtolower($rows[$graduate->documento]->mensaje));
    }

    public function test_the_name_the_api_sends_is_never_stored_in_the_rows(): void
    {
        $student = $this->makeStudent('3030123');
        $this->api(['2026_2' => [$this->row($student->documento), $this->row('1088000999')]]);

        $log = app(AcademicSync::class)->run();

        $stored = json_encode(SyncLogRow::all()->toArray(), JSON_UNESCAPED_UNICODE);
        foreach (['ZULEMA', 'Zulema', 'QUINTERO', 'Quintero', 'PARDO'] as $name) {
            $this->assertStringNotContainsString($name, $stored);
        }
        $this->assertSame(['id', 'sync_log_id', 'documento', 'student_id', 'papa', 'promedio_periodo', 'cupo_creditos', 'porcentaje_avance', 'numero_matricula', 'resultado', 'mensaje'], array_keys(SyncLogRow::firstOrFail()->toArray()), 'Ni una columna para nombres.');
        $this->assertSame(2, SyncLogRow::where('sync_log_id', $log->id)->count());
    }

    public function test_running_it_again_reports_no_changes_and_a_new_value_as_updated(): void
    {
        $student = $this->makeStudent('3030123');
        $this->api(['2026_2' => [$this->row($student->documento)]]);
        $first = app(AcademicSync::class)->run();
        $second = app(AcademicSync::class)->run();

        $this->api(['2026_2' => [$this->row($student->documento, ['PAPA' => '4.20'])]]);
        $third = app(AcademicSync::class)->run();

        $this->assertSame('creado', $this->rowsOf($first)[$student->documento]->resultado);
        $this->assertSame('sin_cambios', $this->rowsOf($second)[$student->documento]->resultado);
        $this->assertSame('actualizado', $this->rowsOf($third)[$student->documento]->resultado);
        $this->assertSame('4.20', $this->rowsOf($third)[$student->documento]->papa);
    }

    public function test_a_closed_period_keeps_its_record_and_the_row_says_so(): void
    {
        $student = $this->makeStudent('3030123');
        AcademicRecord::create(['student_id' => $student->id, 'term_id' => $this->t261->id, 'papa' => 3.00, 'porcentaje_avance' => 10, 'creditos_cursados' => 16]);
        $this->api(['2026_1' => [$this->row($student->documento, ['PAPA' => '4.90'])]]);

        $log = app(AcademicSync::class)->run(period: $this->t261);

        $row = $this->rowsOf($log)[$student->documento];
        $this->assertSame('cerrado', $row->resultado);
        $this->assertSame('4.90', $row->papa, 'Se muestra lo que dijo la API aunque no se haya guardado.');
        $this->assertStringContainsString('periodo cerrado', mb_strtolower($row->mensaje));
    }

    public function test_a_chosen_period_marks_students_who_had_not_entered_yet_as_omitted(): void
    {
        $late = $this->makeStudent('3030123');
        $late->update(['cohorte' => '2026-2']);
        $this->api(['2026_1' => [$this->row($late->documento)]]);

        $log = app(AcademicSync::class)->run(period: $this->t261);

        $row = $this->rowsOf($log)[$late->documento];
        $this->assertSame('omitido', $row->resultado);
        $this->assertStringContainsString('ingresó después', mb_strtolower($row->mensaje));
        $this->assertSame($late->id, $row->student_id);
    }

    public function test_a_repeated_document_is_kept_once_with_the_first_row(): void
    {
        $student = $this->makeStudent('3030123');
        $this->api(['2026_2' => [$this->row($student->documento, ['PAPA' => '3.10']), $this->row($student->documento, ['PAPA' => '4.90'])]]);

        $log = app(AcademicSync::class)->run();

        $this->assertCount(1, $this->rowsOf($log));
        $this->assertSame('3.10', $this->rowsOf($log)[$student->documento]->papa);
    }

    public function test_a_single_student_run_keeps_only_that_students_row(): void
    {
        $one = $this->makeStudent('3030123');
        $this->makeStudent('3030124');
        $this->api(['2026_2' => [$this->row($one->documento), $this->row('1088000999')]]);

        $log = app(AcademicSync::class)->run($one);

        $this->assertSame([$one->documento], array_map('strval', $this->rowsOf($log)->keys()->all()));
    }

    public function test_a_dry_run_and_a_period_without_data_leave_no_rows(): void
    {
        $student = $this->makeStudent('3030123');
        $this->api(['2026_2' => [$this->row($student->documento)]]);

        app(AcademicSync::class)->run(dryRun: true);
        $this->assertSame(0, SyncLogRow::count());

        $this->api(['2026_2' => []]);
        app(AcademicSync::class)->run();
        $this->assertSame(0, SyncLogRow::count(), 'Una corrida con error no tiene datos que mostrar.');
    }

    public function test_all_periods_keep_each_periods_rows_apart_and_deleting_a_run_deletes_its_rows(): void
    {
        $student = $this->makeStudent('3030123');
        $this->api(['2025_2' => [$this->row($student->documento, ['PAPA' => '3.50'])], '2026_1' => [$this->row($student->documento, ['PAPA' => '3.70'])]]);

        $logs = app(AcademicSync::class)->runAll();

        $this->assertSame('3.50', $this->rowsOf($logs[0])[$student->documento]->papa);
        $this->assertSame('3.70', $this->rowsOf($logs[1])[$student->documento]->papa);
        $this->assertSame(2, SyncLogRow::count());

        $logs[0]->delete();
        $this->assertSame(1, SyncLogRow::count());
    }

    // --- cuánto tiempo se conserva el detalle ---------------------------------------------------------------------

    /** Una corrida completa del periodo de hoy, hecha en la fecha dada. */
    private function runOn(string $date, ?AcademicTerm $period = null): SyncLog
    {
        Carbon::setTestNow($date);

        return app(AcademicSync::class)->run(period: $period);
    }

    public function test_the_detail_of_old_runs_of_a_period_is_pruned_when_a_newer_run_saves_data_but_the_run_itself_stays(): void
    {
        $student = $this->makeStudent('3030123');
        $this->api(['2026_2' => [$this->row($student->documento)]]);

        $old = $this->runOn('2026-09-20 10:00:00');
        $this->assertSame(1, SyncLogRow::where('sync_log_id', $old->id)->count());

        $recent = $this->runOn('2026-10-25 10:00:00');
        $this->assertSame(0, SyncLogRow::where('sync_log_id', $old->id)->count(), 'Tenía 36 días: pasó de los 30.');
        $this->assertSame(1, SyncLogRow::where('sync_log_id', $recent->id)->count());

        $new = $this->runOn('2026-11-20 10:00:00');
        $this->assertSame(1, SyncLogRow::where('sync_log_id', $recent->id)->count(), 'Tenía 26 días: sigue dentro de la ventana.');
        $this->assertSame(1, SyncLogRow::where('sync_log_id', $new->id)->count());
        $this->assertSame(3, SyncLog::count(), 'El registro de cada corrida se conserva siempre: solo se depura su detalle.');
        $this->assertSame(3, SyncLog::whereNotNull('ejecutado_en')->count());
    }

    public function test_the_window_comes_from_the_configuration(): void
    {
        config(['program.sync_detail_days' => 90]);
        $student = $this->makeStudent('3030123');
        $this->api(['2026_2' => [$this->row($student->documento)]]);

        $old = $this->runOn('2026-09-20 10:00:00');
        $this->runOn('2026-11-20 10:00:00');

        $this->assertSame(1, SyncLogRow::where('sync_log_id', $old->id)->count(), 'Con 90 días, uno de 61 se conserva.');

        config(['program.sync_detail_days' => 30]);
        $this->runOn('2026-11-21 10:00:00');
        $this->assertSame(0, SyncLogRow::where('sync_log_id', $old->id)->count());
    }

    public function test_pruning_only_touches_the_period_of_the_run_that_just_saved(): void
    {
        $student = $this->makeStudent('3030123');
        $this->api(['2026_1' => [$this->row($student->documento)], '2026_2' => [$this->row($student->documento)]]);

        $otherPeriod = $this->runOn('2026-09-20 10:00:00', period: $this->t261);
        $this->runOn('2026-11-20 10:00:00');

        $this->assertSame(1, SyncLogRow::where('sync_log_id', $otherPeriod->id)->count(), 'El detalle de 2026-1 no se toca al sincronizar 2026-2.');
    }

    public function test_a_dry_run_a_failed_run_and_a_single_student_run_never_prune(): void
    {
        $student = $this->makeStudent('3030123');
        $this->makeStudent('3030124');
        $this->api(['2026_2' => [$this->row($student->documento)]]);
        $old = $this->runOn('2026-09-20 10:00:00');
        $oldRows = fn () => SyncLogRow::where('sync_log_id', $old->id)->count();

        Carbon::setTestNow('2026-11-20 10:00:00');
        app(AcademicSync::class)->run(dryRun: true);
        $this->assertSame(1, $oldRows(), 'Una simulación no guarda nada, tampoco borra.');

        $this->api(['2026_2' => []]);
        $failed = app(AcademicSync::class)->run();
        $this->assertSame('error', $failed->estado);
        $this->assertSame(1, $oldRows(), 'Una racha de errores (la API caída varias noches) no deja filas y nunca borra el último detalle bueno.');

        $this->api(['2026_2' => [$this->row($student->documento)]]);
        app(AcademicSync::class)->run($student);
        $this->assertSame(1, $oldRows(), 'Una corrida de un solo estudiante guarda una fila: no debe borrar el detalle de todos.');

        app(AcademicSync::class)->run();
        $this->assertSame(0, $oldRows(), 'Una corrida completa sí depura.');
    }

    public function test_a_pruned_run_explains_why_it_has_no_data_and_does_not_offer_to_open_it(): void
    {
        $this->seed(DatabaseSeeder::class);
        $student = $this->makeStudent('3030123');
        $this->api(['2026_2' => [$this->row($student->documento)]]);
        $old = $this->runOn('2026-09-20 10:00:00');
        $this->runOn('2026-11-20 10:00:00');
        $this->signInSeeded(Role::Coordinacion);

        $this->get("/admin/sincronizaciones/{$old->id}")->assertOk()->assertSee('no guardó los datos')->assertSee('de más de 30 días');
        $this->assertStringNotContainsString("/admin/sincronizaciones/{$old->id}\"", $this->get('/admin/sincronizaciones')->getContent(), 'El listado no ofrece «Ver datos» de una corrida sin filas.');
    }

    // --- la pantalla -----------------------------------------------------------------------------------------

    /** Una corrida con una fila de cada clase, sobre los estudiantes de demostración. */
    private function runWithDemoData(): SyncLog
    {
        $this->seed(DatabaseSeeder::class);
        AcademicRecord::query()->delete();
        $this->api(['2026_2' => [$this->row('102020123'), $this->row('1088000999', ['PAPA' => '3.4'])]]);
        $this->signInSeeded(Role::Coordinacion);

        return app(AcademicSync::class)->run();
    }

    public function test_the_detail_screen_shows_the_data_the_api_returned(): void
    {
        $log = $this->runWithDemoData();
        $student = Student::where('documento', '102020123')->firstOrFail();

        $this->get("/admin/sincronizaciones/{$log->id}")->assertOk()
            ->assertSee('Datos consumidos')
            ->assertSee('2026-2')
            ->assertSee('102020123')
            ->assertSee($student->user->name, false)
            ->assertSee(route('students.show', $student->id), false)
            ->assertSee('3,85')
            ->assertSee('4,10')
            ->assertSee('60,00')
            ->assertSee('Registro creado')
            ->assertSee('1088000999')
            ->assertSee('No está en el programa')
            ->assertSee('3,4')
            ->assertDontSee('ZULEMA')
            ->assertDontSee('Zulema');
    }

    public function test_the_detail_screen_filters_by_what_was_done_and_by_document(): void
    {
        $log = $this->runWithDemoData();

        $this->get("/admin/sincronizaciones/{$log->id}?resultado=solo_api")->assertOk()->assertSee('1088000999')->assertDontSee('102020123');
        $this->get("/admin/sincronizaciones/{$log->id}?q=2020")->assertOk()->assertSee('102020123')->assertDontSee('1088000999');
        $this->get("/admin/sincronizaciones/{$log->id}?resultado=inventado")->assertOk()->assertSee('102020123')->assertSee('1088000999');
    }

    public function test_the_detail_screen_pages_long_answers_and_says_how_many_there_are(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->api(['2026_2' => array_map(fn (int $i) => $this->row('9'.str_pad((string) $i, 9, '0', STR_PAD_LEFT)), range(1, 60))]);
        $this->signInSeeded(Role::Coordinacion);
        $log = app(AcademicSync::class)->run();

        $this->get("/admin/sincronizaciones/{$log->id}")->assertOk()->assertSee('60 filas')->assertSee('9000000025')->assertDontSee('9000000026');
        $this->get("/admin/sincronizaciones/{$log->id}?page=3")->assertOk()->assertSee('9000000060');
    }

    public function test_only_coordinacion_sees_the_detail_and_an_unknown_run_is_a_404(): void
    {
        $log = $this->runWithDemoData();

        foreach ([Role::Estudiante, Role::Profesor] as $role) {
            $this->signInSeeded($role);
            $this->get("/admin/sincronizaciones/{$log->id}")->assertForbidden();
        }
        $this->signInSeededTutor();
        $this->get("/admin/sincronizaciones/{$log->id}")->assertForbidden();

        $this->signInSeeded(Role::Coordinacion);
        $this->get('/admin/sincronizaciones/999999')->assertNotFound();
    }

    public function test_a_run_from_before_this_feature_says_it_has_no_stored_data(): void
    {
        $this->seed(DatabaseSeeder::class);
        $old = SyncLog::create(['fuente' => 'api institucional', 'estado' => 'ok', 'registros' => 3, 'ejecutado_en' => '2026-11-19 03:00:00']);
        $this->signInSeeded(Role::Coordinacion);

        $this->get("/admin/sincronizaciones/{$old->id}")->assertOk()->assertSee('no guardó los datos');
    }

    public function test_the_list_links_each_run_to_its_data_and_names_the_source(): void
    {
        $log = $this->runWithDemoData();
        $old = SyncLog::create(['fuente' => 'api institucional', 'estado' => 'ok', 'registros' => 3, 'ejecutado_en' => '2020-01-01 03:00:00']);

        $page = $this->get('/admin/sincronizaciones')->assertOk()->assertSee("/admin/sincronizaciones/{$log->id}", false)->assertSee('Ver datos');
        $page->assertDontSee("/admin/sincronizaciones/{$old->id}\"", false);
        $page->assertSee('api.test');

        config(['services.institutional_api.url' => 'mock://historia_academica/{periodo}']);
        $this->get('/admin/sincronizaciones')->assertOk()->assertSee('API de pruebas');
    }
}
