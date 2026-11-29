<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AcademicRecord;
use App\Models\AcademicTerm;
use App\Models\Student;
use App\Models\SyncLog;
use App\Models\User;
use App\Services\AcademicHistory\AcademicHistoryClient;
use App\Services\AcademicHistory\AcademicHistorySync;
use App\Services\AcademicHistory\ApiResult;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** #54: sincronización con la API institucional de historia académica (RF-13, RF-17). */
class AcademicSyncTest extends TestCase
{
    use RefreshDatabase;

    private Student $student;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        config([
            'services.historia_academica.url' => 'https://api.test/v1',
            'services.historia_academica.token' => 'secreto',
            'services.historia_academica.simulada' => false,
            'services.historia_academica.reintentos' => 1,
        ]);
        $this->student = User::where('email', 'estudiante@unal.edu.co')->firstOrFail()->student;
    }

    private function url(?Student $student = null): string
    {
        return 'https://api.test/v1/estudiantes/'.($student ?? $this->student)->codigo.'/historia-academica';
    }

    private function latestTerm(): AcademicTerm
    {
        return AcademicTerm::whereHas('academicRecords', fn ($q) => $q->where('student_id', $this->student->id))->orderByDesc('fecha_inicio')->firstOrFail();
    }

    private function period(AcademicTerm $term, array $overrides = []): array
    {
        return $overrides + ['periodo' => $term->codigo, 'papa' => 3.9, 'promedio_periodo' => 4.2, 'cupo_creditos' => 20,
            'creditos_cursados' => 130, 'porcentaje_avance' => 81.25, 'numero_matricula' => 8];
    }

    public function test_the_client_sends_the_token_and_reads_the_periods(): void
    {
        Http::fake([$this->url() => Http::response(['codigo' => $this->student->codigo, 'periodos' => [$this->period($this->latestTerm())]])]);

        $result = app(AcademicHistoryClient::class)->fetch($this->student);

        $this->assertTrue($result->ok());
        $this->assertCount(1, $result->periods);
        Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Bearer secreto') && $request->url() === $this->url());
    }

    public function test_it_creates_new_periods_updates_the_latest_and_never_overwrites_closed_ones(): void
    {
        $latest = $this->latestTerm();
        $closed = AcademicRecord::where('student_id', $this->student->id)->where('term_id', '!=', $latest->id)->with('term')->firstOrFail();
        $closedPapa = $closed->papa;
        $new = AcademicTerm::create(['codigo' => '2099-1', 'fecha_inicio' => '2099-02-01', 'fecha_fin' => '2099-06-15']);

        Http::fake([$this->url() => Http::response(['codigo' => $this->student->codigo, 'periodos' => [
            $this->period($closed->term, ['papa' => 1.0]),
            $this->period($new, ['papa' => 4.5]),
        ]])]);

        $log = app(AcademicHistorySync::class)->run($this->student);

        $this->assertSame('ok', $log->estado);
        $this->assertSame(1, $log->registros);
        $this->assertSame($closedPapa, $closed->fresh()->papa, 'Un periodo cerrado no se sobrescribe.');
        $this->assertDatabaseHas('academic_records', ['student_id' => $this->student->id, 'term_id' => $new->id, 'papa' => 4.5]);
        $this->assertNotNull(AcademicRecord::where('student_id', $this->student->id)->where('term_id', $new->id)->value('sincronizado_en'));
    }

    public function test_syncing_twice_is_idempotent(): void
    {
        Http::fake([$this->url() => Http::response(['codigo' => $this->student->codigo, 'periodos' => [$this->period($this->latestTerm())]])]);
        $sync = app(AcademicHistorySync::class);

        $sync->run($this->student);
        $count = AcademicRecord::count();
        $second = $sync->run($this->student);

        $this->assertSame($count, AcademicRecord::count());
        $this->assertSame(0, $second->registros);
        $this->assertSame('ok', $second->estado);
    }

    public function test_incomplete_invalid_unknown_and_duplicated_periods_are_skipped_and_reported(): void
    {
        $latest = $this->latestTerm();
        Http::fake([$this->url() => Http::response(['codigo' => $this->student->codigo, 'periodos' => [
            $this->period($latest),
            $this->period($latest, ['papa' => 2.0]),
            ['periodo' => $latest->codigo],
            $this->period($latest, ['periodo' => '1990-1']),
            $this->period($latest, ['periodo' => '2099-2', 'papa' => 7]),
        ]])]);

        $log = app(AcademicHistorySync::class)->run($this->student);

        $this->assertSame('parcial', $log->estado);
        $this->assertStringContainsString('duplicado', $log->mensaje_error);
        $this->assertStringContainsString('datos incompletos o inválidos', $log->mensaje_error);
        $this->assertStringContainsString('no existe en el catálogo', $log->mensaje_error);
        $this->assertNotEquals('2.00', AcademicRecord::where('student_id', $this->student->id)->where('term_id', $latest->id)->value('papa'));
    }

    public function test_api_failures_are_reported_without_breaking(): void
    {
        config(['services.historia_academica.reintentos' => 0]);
        $responses = [
            [ApiResult::NOT_FOUND, fn () => Http::response(['mensaje' => 'no'], 404)],
            [ApiResult::EMPTY, fn () => Http::response(['codigo' => $this->student->codigo, 'periodos' => []])],
            [ApiResult::ERROR, fn () => Http::response('<html>caído</html>', 200)],
            [ApiResult::ERROR, fn () => Http::response(['codigo' => 'OTRO', 'periodos' => [['periodo' => 'x']]])],
            [ApiResult::UNAVAILABLE, fn () => Http::response(null, 503)],
            [ApiResult::UNAVAILABLE, fn () => throw new ConnectionException('timeout')],
        ];
        $current = null;
        Http::fake(function () use (&$current) {
            return $current();
        });

        foreach ($responses as [$expected, $response]) {
            $current = $response;
            $result = app(AcademicHistoryClient::class)->fetch($this->student);
            $this->assertSame($expected, $result->status);
            $this->assertNotEmpty($result->message);
        }
    }

    public function test_an_unreachable_api_stops_the_run_and_logs_an_error(): void
    {
        $attempts = 0;
        Http::fake(function () use (&$attempts) {
            $attempts++;
            throw new ConnectionException('timeout');
        });

        $log = app(AcademicHistorySync::class)->run();

        $this->assertSame('error', $log->estado);
        $this->assertSame(0, $log->registros);
        $this->assertStringContainsString('no está disponible', $log->mensaje_error);
        $this->assertSame(2, $attempts, '1 intento + 1 reintento con el primer estudiante; no insiste con los demás.');
    }

    public function test_without_configuration_nothing_is_requested(): void
    {
        config(['services.historia_academica.url' => null]);
        Http::fake();

        $this->assertSame(ApiResult::UNAVAILABLE, app(AcademicHistoryClient::class)->fetch($this->student)->status);
        Http::assertNothingSent();
    }

    public function test_the_simulator_answers_like_the_api_without_network(): void
    {
        config(['services.historia_academica.url' => null, 'services.historia_academica.simulada' => true]);
        Http::preventStrayRequests();

        $log = app(AcademicHistorySync::class)->run($this->student);

        $this->assertSame('ok', $log->estado);
        $this->assertNotNull(AcademicRecord::where('student_id', $this->student->id)->max('sincronizado_en'));
    }

    public function test_the_command_runs_and_is_scheduled(): void
    {
        Http::fake(['*' => Http::response(['periodos' => []])]);

        $this->artisan('historia:sincronizar --codigo='.$this->student->codigo)->assertFailed();
        $this->artisan('historia:sincronizar --codigo=NOEXISTE')->assertFailed();
        $this->assertDatabaseHas('sync_logs', ['fuente' => 'api_historia:'.$this->student->codigo, 'estado' => 'error']);

        $this->artisan('schedule:list')->expectsOutputToContain('historia:sincronizar');
    }

    public function test_coordination_sees_the_history_runs_and_retries(): void
    {
        $this->signInSeeded(Role::Coordinacion);
        $down = true;
        $body = ['codigo' => $this->student->codigo, 'periodos' => [$this->period($this->latestTerm())]];
        Http::fake(function ($request) use (&$down, $body) {
            if ($down) {
                throw new ConnectionException('timeout');
            }

            return $request->url() === $this->url() ? Http::response($body) : Http::response(['mensaje' => 'no'], 404);
        });

        $this->post('/admin/sincronizaciones')->assertRedirect('/admin/sincronizaciones')->assertSessionHas('sync_error');
        $failed = SyncLog::latest('id')->firstOrFail();
        $this->get('/admin/sincronizaciones')->assertOk()->assertSee('Fallida')->assertSee('Reintentar');

        $down = false;
        $this->post("/admin/sincronizaciones/{$failed->id}/reintentar")->assertRedirect('/admin/sincronizaciones');
        $this->assertSame(2, SyncLog::count());

        $this->post("/estudiantes/{$this->student->id}/sincronizar")->assertRedirect()->assertSessionHas('status');
        $this->get("/estudiantes/{$this->student->id}")->assertSee('Sincronizar con la API')->assertSee('Última sincronización');
    }

    public function test_other_roles_cannot_sync(): void
    {
        Http::fake();
        $this->signInSeededTutor();

        $this->get('/admin/sincronizaciones')->assertForbidden();
        $this->post('/admin/sincronizaciones')->assertForbidden();
        $this->post("/estudiantes/{$this->student->id}/sincronizar")->assertForbidden();
        Http::assertNothingSent();
    }
}
