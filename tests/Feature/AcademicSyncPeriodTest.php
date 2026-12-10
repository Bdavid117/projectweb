<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AcademicRecord;
use App\Models\AcademicTerm;
use App\Models\AuditLog;
use App\Models\Student;
use App\Models\SyncLog;
use App\Services\Sync\AcademicSync;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\CreatesStudents;
use Tests\TestCase;

/**
 * La API real entrega datos DISTINTOS por periodo (…/historia_academica/2026_1, …/2026_2): una dirección con «{periodo}» permite pedir el
 * de hoy (lo habitual), uno en particular o todos los que ya empezaron, y cada foto se guarda en el periodo al que pertenece.
 */
class AcademicSyncPeriodTest extends TestCase
{
    use CreatesStudents;
    use RefreshDatabase;

    private const URL = 'https://api.test/historia_academica/{periodo}';

    private AcademicTerm $t252;

    private AcademicTerm $t261;

    private AcademicTerm $t262;

    private AcademicTerm $t271;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-20 10:00:00');
        Http::preventStrayRequests();
        config(['services.institutional_api' => ['url' => self::URL, 'token' => '', 'timeout' => 5, 'retries' => 0, 'retry_sleep_ms' => 0]]);

        $this->t252 = AcademicTerm::create(['codigo' => '2025-2', 'fecha_inicio' => '2025-08-04', 'fecha_fin' => '2025-12-13']);
        $this->t261 = AcademicTerm::create(['codigo' => '2026-1', 'fecha_inicio' => '2026-02-03', 'fecha_fin' => '2026-06-13']);
        $this->t262 = AcademicTerm::create(['codigo' => '2026-2', 'fecha_inicio' => '2026-08-03', 'fecha_fin' => '2026-12-12']);
        $this->t271 = AcademicTerm::create(['codigo' => '2027-1', 'fecha_inicio' => '2027-02-01', 'fecha_fin' => '2027-06-12']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @return array<string, mixed> una fila con la forma del servicio real */
    private function row(string $document, string $papa = '3.85'): array
    {
        return [
            'NOMBRE_LEGAL' => 'Nombre', 'APELLIDO1_LEGAL' => 'Apellido', 'APELLIDO2_LEGAL' => 'Segundo', 'DOCUMENTO' => $document,
            'PAPA' => $papa, 'PROMEDIO_ACTUAL' => '4.10', 'CUPO_CREDITOS' => 18, 'PORCENTAJE_AVANCE' => '60.00', 'CANTIDAD_MATRICULAS' => '6',
        ];
    }

    /**
     * La API contesta según el periodo que lleva la dirección («2026_1»): sus filas, un código HTTP de error, o vacío si no se lo nombra.
     *
     * @param  array<string, list<array<string, mixed>>|int>  $periods
     */
    private function api(array $periods): void
    {
        Http::fake(function (Request $request) use ($periods) {
            $answer = $periods[basename((string) parse_url($request->url(), PHP_URL_PATH))] ?? [];

            return is_int($answer) ? Http::response('', $answer) : Http::response(['data' => $answer]);
        });
    }

    /** @return list<string> los periodos que se le pidieron a la API, en orden */
    private function requested(): array
    {
        return Http::recorded()->map(fn ($pair) => basename((string) parse_url($pair[0]->url(), PHP_URL_PATH)))->values()->all();
    }

    private function record(Student $student, AcademicTerm $term): ?AcademicRecord
    {
        return AcademicRecord::where('student_id', $student->id)->where('term_id', $term->id)->first();
    }

    // --- un periodo ----------------------------------------------------------------------------------------

    public function test_the_default_run_asks_the_api_for_the_period_that_covers_today(): void
    {
        $student = $this->makeStudent('3030123');
        $this->api(['2026_2' => [$this->row($student->documento)]]);

        $log = app(AcademicSync::class)->run();

        $this->assertSame('ok', $log->estado, (string) $log->mensaje_error);
        $this->assertSame(['2026_2'], $this->requested());
        $this->assertSame($this->t262->id, $log->term_id);
        $this->assertNotNull($this->record($student, $this->t262));
    }

    public function test_a_chosen_period_is_requested_and_saved_in_that_period(): void
    {
        $student = $this->makeStudent('3030123');
        $this->api(['2026_1' => [$this->row($student->documento, '4.25')]]);

        $log = app(AcademicSync::class)->run(period: $this->t261);

        $this->assertSame('ok', $log->estado, (string) $log->mensaje_error);
        $this->assertSame(['2026_1'], $this->requested());
        $this->assertSame($this->t261->id, $log->term_id);
        $this->assertEquals(4.25, (float) $this->record($student, $this->t261)->papa);
        $this->assertNull($this->record($student, $this->t262), 'Lo de un periodo no se mezcla con el de hoy.');
    }

    public function test_a_closed_chosen_period_gets_missing_records_but_existing_ones_are_never_overwritten(): void
    {
        $kept = $this->makeStudent('3030123');
        $new = $this->makeStudent('3030124');
        AcademicRecord::create(['student_id' => $kept->id, 'term_id' => $this->t261->id, 'papa' => 3.00, 'porcentaje_avance' => 10, 'creditos_cursados' => 16]);
        $this->api(['2026_1' => [$this->row($kept->documento, '4.90'), $this->row($new->documento, '4.50')]]);

        $log = app(AcademicSync::class)->run(period: $this->t261);

        $this->assertSame(1, $log->registros);
        $this->assertEquals(3.00, (float) $this->record($kept, $this->t261)->papa, 'Un periodo cerrado es historia: no se toca.');
        $this->assertEquals(4.50, (float) $this->record($new, $this->t261)->papa);
    }

    public function test_a_period_that_has_not_started_is_refused_without_calling_the_api(): void
    {
        $this->makeStudent('3030123');
        $this->api([]);

        $log = app(AcademicSync::class)->run(period: $this->t271);

        $this->assertSame('error', $log->estado);
        $this->assertStringContainsString('2027-1', $log->mensaje_error);
        $this->assertStringContainsString('no ha empezado', $log->mensaje_error);
        Http::assertNothingSent();
        $this->assertSame(1, SyncLog::count());
    }

    public function test_choosing_a_period_needs_the_period_marker_in_the_address(): void
    {
        config(['services.institutional_api.url' => 'https://api.test/estudiantes']);
        $this->makeStudent('3030123');
        $this->api([]);

        $log = app(AcademicSync::class)->run(period: $this->t261);

        $this->assertSame('error', $log->estado);
        $this->assertStringContainsString('{periodo}', $log->mensaje_error);
        Http::assertNothingSent();
    }

    public function test_a_period_the_api_has_no_data_for_is_an_error_that_names_the_period(): void
    {
        $this->makeStudent('3030123');
        $this->api(['2026_1' => [], '2025_2' => 404]);

        $empty = app(AcademicSync::class)->run(period: $this->t261);
        $this->assertSame('error', $empty->estado);
        $this->assertStringContainsString('2026-1', $empty->mensaje_error);
        $this->assertStringContainsString('sin datos', mb_strtolower($empty->mensaje_error));

        $missing = app(AcademicSync::class)->run(period: $this->t252);
        $this->assertSame('error', $missing->estado);
        $this->assertStringContainsString('2025-2', $missing->mensaje_error);
        $this->assertSame(0, AcademicRecord::count());
    }

    public function test_choosing_a_closed_period_on_purpose_does_not_warn_that_it_ended(): void
    {
        AcademicTerm::query()->where('codigo', '2027-1')->delete();   // sin periodo próximo: con la foto de hoy habría aviso
        $student = $this->makeStudent('3030123');
        $this->api(['2026_1' => [$this->row($student->documento)]]);

        $log = app(AcademicSync::class)->run(period: $this->t261);

        $this->assertSame('ok', $log->estado, (string) $log->mensaje_error);
        $this->assertStringNotContainsString('terminó', $log->mensaje_error);
    }

    public function test_a_chosen_period_does_not_expect_students_who_had_not_entered_yet(): void
    {
        $early = $this->makeStudent('3030123');                                        // cohorte 2020-1
        $late = $this->makeStudent('3030124');
        $late->update(['cohorte' => '2026-2']);                                       // ingresó después de 2026-1
        $this->api(['2026_1' => [$this->row($early->documento)]]);

        $log = app(AcademicSync::class)->run(period: $this->t261);

        $this->assertSame('ok', $log->estado, (string) $log->mensaje_error);
        $this->assertStringContainsString('Programa: 1', $log->mensaje_error);
        $this->assertStringNotContainsString($late->documento, $log->mensaje_error, 'No se lo echa de menos: aún no existía.');
        $this->assertNull($this->record($late, $this->t261));
    }

    public function test_the_default_run_still_reports_every_current_student_who_is_missing_from_the_api(): void
    {
        $listed = $this->makeStudent('3030123');
        $missing = $this->makeStudent('3030124');
        $missing->update(['cohorte' => '2030-1']);                                    // un dato raro: igual debe notarse
        $this->api(['2026_2' => [$this->row($listed->documento)]]);

        $log = app(AcademicSync::class)->run();

        $this->assertSame('parcial', $log->estado);
        $this->assertStringContainsString($missing->documento, $log->mensaje_error);
    }

    // --- todos los periodos --------------------------------------------------------------------------------

    public function test_all_periods_asks_each_started_period_oldest_first_and_skips_the_ones_without_data(): void
    {
        $student = $this->makeStudent('3030123');
        $this->api(['2025_2' => [$this->row($student->documento, '3.50')], '2026_1' => [$this->row($student->documento, '3.70')]]);

        $logs = app(AcademicSync::class)->runAll();

        $this->assertSame(['2025_2', '2026_1', '2026_2'], $this->requested(), 'Del más antiguo al de hoy, y no el que aún no empieza (2027-1).');
        $this->assertSame(['ok', 'ok', AcademicSync::NO_DATA], array_map(fn (SyncLog $log) => $log->estado, $logs));
        $this->assertSame(2, SyncLog::count(), 'Un periodo sin datos no deja una corrida con error.');
        $this->assertEquals(3.50, (float) $this->record($student, $this->t252)->papa);
        $this->assertEquals(3.70, (float) $this->record($student, $this->t261)->papa);
        $this->assertNull($this->record($student, $this->t262));
    }

    public function test_all_periods_keeps_going_when_one_period_fails(): void
    {
        $student = $this->makeStudent('3030123');
        $this->api(['2025_2' => 500, '2026_1' => [$this->row($student->documento)], '2026_2' => [$this->row($student->documento)]]);

        $logs = app(AcademicSync::class)->runAll();

        $this->assertSame(['error', 'ok', 'ok'], array_map(fn (SyncLog $log) => $log->estado, $logs));
        $this->assertSame(3, SyncLog::count());
        $this->assertSame($this->t252->id, $logs[0]->term_id);
        $this->assertNotNull($this->record($student, $this->t261));
        $this->assertNotNull($this->record($student, $this->t262));
    }

    public function test_all_periods_stops_at_the_first_connection_failure_instead_of_logging_one_error_per_period(): void
    {
        $this->makeStudent('3030123');
        $attempts = 0;
        Http::fake(function () use (&$attempts) {
            $attempts++;

            throw new ConnectionException('sin red');
        });

        $logs = app(AcademicSync::class)->runAll();

        $this->assertCount(1, $logs, 'Si no hay conexión, dieciséis errores iguales no dicen nada más que uno.');
        $this->assertSame(1, SyncLog::count());
        $this->assertSame('error', $logs[0]->estado);
        $this->assertStringContainsString('No se pudo conectar', $logs[0]->mensaje_error);
        $this->assertSame(1, $attempts, 'Y no insiste con los demás periodos.');
    }

    public function test_all_periods_stops_when_the_api_rejects_the_credentials(): void
    {
        $this->makeStudent('3030123');
        $this->api(['2025_2' => 401]);

        $logs = app(AcademicSync::class)->runAll();

        $this->assertCount(1, $logs);
        $this->assertStringContainsString('rechazó las credenciales', $logs[0]->mensaje_error);
    }

    public function test_a_local_api_that_is_not_running_says_how_to_start_it(): void
    {
        config(['services.institutional_api.url' => 'http://127.0.0.1:8002/historia_academica/{periodo}']);
        $this->makeStudent('3030123');
        Http::fake(fn () => throw new ConnectionException('Connection refused'));

        $log = app(AcademicSync::class)->run();

        $this->assertStringContainsString('php -S 127.0.0.1:8002 tools/mock-api/server.php', $log->mensaje_error);
        $this->assertStringContainsString('mock://', $log->mensaje_error);
    }

    public function test_all_periods_needs_the_period_marker_in_the_address(): void
    {
        config(['services.institutional_api.url' => 'https://api.test/estudiantes']);
        $this->makeStudent('3030123');
        $this->api([]);

        $logs = app(AcademicSync::class)->runAll();

        $this->assertCount(1, $logs);
        $this->assertSame('error', $logs[0]->estado);
        $this->assertStringContainsString('{periodo}', $logs[0]->mensaje_error);
        Http::assertNothingSent();
    }

    public function test_a_dry_run_over_all_periods_writes_nothing_but_still_asks_the_api(): void
    {
        $student = $this->makeStudent('3030123');
        $this->api(['2025_2' => [$this->row($student->documento)], '2026_1' => [$this->row($student->documento)]]);

        $logs = app(AcademicSync::class)->runAll(dryRun: true);

        $this->assertCount(3, $logs);
        $this->assertSame(0, AcademicRecord::count());
        $this->assertSame(0, SyncLog::count());
        $this->assertSame(['2025_2', '2026_1', '2026_2'], $this->requested());
    }

    // --- comando -------------------------------------------------------------------------------------------

    public function test_the_command_takes_one_period(): void
    {
        $student = $this->makeStudent('3030123');
        $this->api(['2026_1' => [$this->row($student->documento)]]);

        $this->artisan('academico:sincronizar', ['--periodo' => '2026-1'])
            ->expectsOutputToContain('Periodo 2026-1')
            ->expectsOutputToContain('Registros creados o actualizados: 1')
            ->assertExitCode(0);

        $this->assertNotNull($this->record($student, $this->t261));
    }

    public function test_the_command_rejects_an_unknown_period_and_mixing_options(): void
    {
        $this->makeStudent('3030123');
        $this->api([]);

        $this->artisan('academico:sincronizar', ['--periodo' => '1999-1'])->expectsOutputToContain('No existe el periodo «1999-1»')->assertExitCode(1);
        $this->artisan('academico:sincronizar', ['--periodo' => '2026-1', '--todos' => true])->expectsOutputToContain('no se pueden usar juntas')->assertExitCode(1);
        Http::assertNothingSent();
    }

    public function test_the_command_syncs_all_periods_and_reports_each_one(): void
    {
        $student = $this->makeStudent('3030123');
        $this->api(['2025_2' => [$this->row($student->documento)], '2026_1' => [$this->row($student->documento)]]);

        $this->artisan('academico:sincronizar', ['--todos' => true])
            ->expectsOutputToContain('Periodo 2025-2')
            ->expectsOutputToContain('Periodo 2026-1')
            ->expectsOutputToContain('Periodo 2026-2: la API no tiene datos')
            ->assertExitCode(0);

        $this->assertSame(2, AcademicRecord::count());
    }

    public function test_the_command_fails_when_the_api_has_no_data_for_any_period_even_when_only_simulating(): void
    {
        $this->makeStudent('3030123');
        $this->api([]);

        $this->artisan('academico:sincronizar', ['--todos' => true])
            ->expectsOutputToContain('La API no tiene datos de ningún periodo.')
            ->assertExitCode(1);
        $this->artisan('academico:sincronizar', ['--todos' => true, '--simular' => true])->assertExitCode(1);

        $this->assertSame(0, SyncLog::count(), 'Los periodos sin datos no dejan registro.');
    }

    // --- pantalla ------------------------------------------------------------------------------------------

    public function test_the_screen_offers_the_period_choice_only_when_the_address_has_the_marker(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->signInSeeded(Role::Coordinacion);

        $this->get('/admin/sincronizaciones')->assertOk()
            ->assertSee('Periodo de hoy (2026-2)')
            ->assertSee('Todos los periodos')
            ->assertSee('2026-1')
            ->assertDontSee('2027-1');

        config(['services.institutional_api.url' => 'https://api.test/estudiantes']);
        $this->get('/admin/sincronizaciones')->assertOk()->assertDontSee('Todos los periodos')->assertSee('{periodo}')->assertSee('Sincronizar ahora');
    }

    public function test_the_screen_runs_a_chosen_period_and_all_periods(): void
    {
        $this->seed(DatabaseSeeder::class);
        AcademicRecord::query()->delete();
        Student::query()->where('documento', '!=', '102020123')->update(['estado' => 'egresado']);
        $this->api(['2026_1' => [$this->row('102020123')], '2026_2' => [$this->row('102020123')]]);
        $admin = $this->signInSeeded(Role::Coordinacion);
        $t261 = AcademicTerm::where('codigo', '2026-1')->firstOrFail();

        $this->post('/admin/sincronizaciones', ['periodo' => '2026-1'])->assertRedirect('/admin/sincronizaciones')
            ->assertSessionHas('status', fn (string $text) => str_contains($text, '2026-1') && str_contains($text, 'correcta'));
        $this->assertSame(['2026_1'], $this->requested());
        $this->assertSame($t261->id, SyncLog::latest('id')->firstOrFail()->term_id);
        $this->assertTrue(AuditLog::where('accion', 'sincronizacion_manual')->where('user_id', $admin->id)->exists());

        $this->post('/admin/sincronizaciones', ['periodo' => 'todos'])->assertRedirect('/admin/sincronizaciones')
            ->assertSessionHas('status', fn (string $text) => str_contains($text, 'todos los periodos') && str_contains($text, 'sin datos'));
        $this->assertGreaterThan(10, count($this->requested()), 'Pidió cada periodo que ya empezó.');

        $this->post('/admin/sincronizaciones', ['periodo' => ''])->assertRedirect('/admin/sincronizaciones');
        $this->assertSame('2026_2', last($this->requested()));
    }

    public function test_the_screen_refuses_unknown_or_future_periods(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->api([]);
        $this->signInSeeded(Role::Coordinacion);

        foreach (['1999-1', '2027-1', 'hoy', '2026-1; drop'] as $bad) {
            $this->from('/admin/sincronizaciones')->post('/admin/sincronizaciones', ['periodo' => $bad])
                ->assertRedirect('/admin/sincronizaciones')->assertSessionHasErrors('periodo');
        }
        $this->post('/admin/sincronizaciones', ['periodo' => ['2026-1']])->assertSessionHasErrors('periodo');
        Http::assertNothingSent();
    }

    public function test_retrying_a_failed_run_repeats_its_own_period(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->api(['2026_1' => [$this->row('102020123')]]);
        $this->signInSeeded(Role::Coordinacion);
        $t261 = AcademicTerm::where('codigo', '2026-1')->firstOrFail();
        $failed = SyncLog::create(['fuente' => 'api institucional', 'term_id' => $t261->id, 'estado' => 'error', 'mensaje_error' => 'x', 'registros' => 0, 'ejecutado_en' => now()]);

        $this->post("/admin/sincronizaciones/{$failed->id}/reintentar")->assertRedirect('/admin/sincronizaciones');

        $this->assertSame(['2026_1'], $this->requested());
        $this->assertSame($t261->id, SyncLog::latest('id')->firstOrFail()->term_id);
    }

    // --- API de pruebas incluida en la aplicación («mock://», sin un segundo servidor) ----------------------------

    private function useTheBuiltInMock(string $address = 'mock://historia_academica/{periodo}'): void
    {
        config(['services.institutional_api.url' => $address]);
        Http::fake(fn () => throw new \LogicException('Con mock:// no debe salir ninguna petición HTTP.'));
    }

    public function test_the_built_in_mock_needs_no_server_and_syncs_the_demo_students(): void
    {
        $this->useTheBuiltInMock();
        $student = $this->makeStudent('2019087');          // documento 102019087, uno de los de la demostración
        $student->update(['cohorte' => '2019-2']);

        $log = app(AcademicSync::class)->run();

        $this->assertSame('ok', $log->estado, (string) $log->mensaje_error);
        $this->assertNotNull($this->record($student, $this->t262));
        Http::assertNothingSent();
    }

    public function test_the_built_in_mock_answers_each_period_and_all_periods_work_with_it(): void
    {
        $this->useTheBuiltInMock();
        $student = $this->makeStudent('2019087');
        $student->update(['cohorte' => '2019-2']);

        $logs = app(AcademicSync::class)->runAll();

        $this->assertSame(['ok', 'ok', 'ok'], array_map(fn (SyncLog $log) => $log->estado, $logs), implode(' | ', array_map(fn ($log) => (string) $log->mensaje_error, $logs)));
        $this->assertSame(3, AcademicRecord::where('student_id', $student->id)->count());
        $this->assertTrue($this->t252->is(AcademicTerm::find($logs[0]->term_id)));
    }

    public function test_the_built_in_mock_accepts_the_same_scenarios_as_the_server(): void
    {
        $this->useTheBuiltInMock('mock://historia_academica/{periodo}?escenario=vacio');
        $this->makeStudent('2019087');

        $log = app(AcademicSync::class)->run();

        $this->assertSame('error', $log->estado);
        $this->assertStringContainsString('sin datos del periodo 2026-2', $log->mensaje_error);
    }

    public function test_the_built_in_mock_is_refused_outside_development(): void
    {
        $this->useTheBuiltInMock();
        $this->makeStudent('2019087');
        $this->app->detectEnvironment(fn () => 'production');

        $log = app(AcademicSync::class)->run();

        $this->assertSame('error', $log->estado);
        $this->assertStringContainsString('solo funciona en desarrollo', $log->mensaje_error);
    }

    public function test_the_screen_runs_all_periods_with_the_built_in_mock_without_any_server(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->useTheBuiltInMock();
        AcademicRecord::query()->delete();
        $this->signInSeeded(Role::Coordinacion);

        $this->post('/admin/sincronizaciones', ['periodo' => 'todos'])->assertRedirect('/admin/sincronizaciones')
            ->assertSessionHas('status', fn (string $text) => str_contains($text, 'todos los periodos') && ! str_contains($text, 'con error'));

        $this->assertGreaterThan(8, AcademicRecord::count(), 'Cada estudiante de la demostración recibe un registro por cada periodo desde su ingreso.');
        $this->assertSame(0, SyncLog::where('estado', 'error')->count());
    }
}
