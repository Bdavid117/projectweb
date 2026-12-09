<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AcademicRecord;
use App\Models\AcademicTerm;
use App\Models\AuditLog;
use App\Models\Student;
use App\Models\SyncLog;
use App\Models\User;
use App\Services\Sync\AcademicSync;
use App\Services\Sync\InstitutionalApiClient;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesStudents;
use Tests\TestCase;

/**
 * RF-13 y RF-17: la API institucional entrega a todos los estudiantes en una sola consulta y sin periodo; el proyecto guarda la foto
 * de hoy en el periodo que cubre hoy, cruza por documento, no toca lo cerrado y deja el resultado de cada corrida en un registro.
 */
class AcademicSyncTest extends TestCase
{
    use CreatesStudents;
    use RefreshDatabase;

    private const URL = 'https://api.test/estudiantes/historia';

    private AcademicTerm $closed;

    private AcademicTerm $open;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-20 10:00:00');
        Http::preventStrayRequests();
        config(['services.institutional_api' => ['url' => self::URL, 'token' => '', 'timeout' => 5, 'retries' => 2, 'retry_sleep_ms' => 0]]);

        $this->closed = AcademicTerm::create(['codigo' => '2026-1', 'fecha_inicio' => '2026-02-03', 'fecha_fin' => '2026-06-13']);
        $this->open = AcademicTerm::create(['codigo' => '2026-2', 'fecha_inicio' => '2026-08-03', 'fecha_fin' => '2026-12-12']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** Una fila con la forma del servicio real: números como texto y sin periodo. */
    private function row(string $document, array $overrides = []): array
    {
        return $overrides + [
            'NOMBRE_LEGAL' => 'Nombre', 'APELLIDO1_LEGAL' => 'Apellido', 'APELLIDO2_LEGAL' => 'Segundo', 'DOCUMENTO' => $document,
            'PAPA' => '3.85', 'PROMEDIO_ACTUAL' => '4.10', 'CUPO_CREDITOS' => 18, 'PORCENTAJE_AVANCE' => '60.00', 'CANTIDAD_MATRICULAS' => '6',
        ];
    }

    /** @param  list<array<string, mixed>>  $rows */
    private function api(array $rows): void
    {
        Http::fake(['api.test/*' => Http::response(['data' => $rows])]);
    }

    private function sync(): SyncLog
    {
        return app(AcademicSync::class)->run();
    }

    private function student(string $code = '3030123'): Student
    {
        return $this->makeStudent($code);
    }

    private function record(Student $student, AcademicTerm $term): ?AcademicRecord
    {
        return AcademicRecord::where('student_id', $student->id)->where('term_id', $term->id)->first();
    }

    public function test_it_stores_the_snapshot_in_the_term_that_covers_today_with_every_field(): void
    {
        $student = $this->student();
        $this->api([$this->row($student->documento)]);

        $log = $this->sync();

        $this->assertSame('ok', $log->estado, (string) $log->mensaje_error);
        $this->assertSame(1, $log->registros);
        $this->assertSame($this->open->id, $log->term_id);
        $this->assertSame('api institucional', $log->fuente);
        $this->assertNotNull($log->fresh()->ejecutado_en);
        $this->assertStringContainsString('Coinciden: 1', $log->mensaje_error);

        $record = $this->record($student, $this->open);
        $this->assertEquals(3.85, (float) $record->papa);
        $this->assertEquals(4.10, (float) $record->promedio_periodo);
        $this->assertSame(18, $record->cupo_creditos);
        $this->assertEquals(60, (float) $record->porcentaje_avance);
        $this->assertSame(96, $record->creditos_cursados, 'Los créditos se derivan del avance (60 % de 160).');
        $this->assertSame(6, $record->numero_matricula);
        $this->assertNotNull($record->sincronizado_en);
        $this->assertNull($this->record($student, $this->closed));
    }

    public function test_documents_match_ignoring_dots_spaces_hyphens_and_case(): void
    {
        $student = $this->student();
        $student->forceFill(['documento' => 'ab 12.345-6'])->save();
        $this->api([$this->row(' AB123456 ')]);

        $log = $this->sync();

        $this->assertSame('ok', $log->estado, (string) $log->mensaje_error);
        $this->assertNotNull($this->record($student, $this->open));
    }

    /** @return iterable<string, array{0: mixed}> el documento 103030123 tal como podría llegar de la API */
    public static function apiDocuments(): iterable
    {
        yield 'número JSON' => [103030123];
        yield 'número JSON con decimales' => [103030123.0];
        yield 'texto con .0' => ['103030123.0'];
        yield 'espacio de no separación' => ["103030123\u{00A0}"];
        yield 'cero a la izquierda' => ['0103030123'];
        yield 'prefijo de tipo' => ['CC103030123'];
        yield 'puntos de miles' => ['103.030.123'];
    }

    #[DataProvider('apiDocuments')]
    public function test_the_api_document_is_recognized_however_it_is_written(mixed $document): void
    {
        $student = $this->student();
        $this->api([$this->row('x', ['DOCUMENTO' => $document])]);

        $log = $this->sync();

        $this->assertSame('ok', $log->estado, (string) $log->mensaje_error);
        $this->assertStringContainsString('Coinciden: 1', $log->mensaje_error);
        $this->assertNotNull($this->record($student, $this->open));
    }

    public function test_the_command_finds_the_student_however_the_document_is_typed(): void
    {
        $student = $this->student();
        $this->api([$this->row($student->documento)]);

        $this->artisan('academico:sincronizar', ['--estudiante' => '103.030.123'])->assertSuccessful();

        $this->assertNotNull($this->record($student, $this->open));
    }

    public function test_an_earlier_period_is_never_touched(): void
    {
        $student = $this->student();
        AcademicRecord::create(['student_id' => $student->id, 'term_id' => $this->closed->id, 'papa' => 3.00, 'creditos_cursados' => 60, 'porcentaje_avance' => 40]);
        $this->api([$this->row($student->documento, ['PAPA' => '4.90'])]);

        $this->sync();

        $this->assertEquals(3.00, (float) $this->record($student, $this->closed)->papa);
        $this->assertSame(60, $this->record($student, $this->closed)->creditos_cursados);
        $this->assertEquals(4.90, (float) $this->record($student, $this->open)->papa);
        $this->assertSame(2, AcademicRecord::where('student_id', $student->id)->count());
    }

    public function test_the_open_period_is_refreshed_and_the_change_is_audited_without_an_author(): void
    {
        $student = $this->student();
        AcademicRecord::create(['student_id' => $student->id, 'term_id' => $this->open->id, 'papa' => 3.10, 'creditos_cursados' => 70, 'porcentaje_avance' => 44]);
        $this->api([$this->row($student->documento)]);

        $log = $this->sync();

        $this->assertSame(1, $log->registros);
        $this->assertEquals(3.85, (float) $this->record($student, $this->open)->papa);
        $audit = AuditLog::where('accion', 'historia_academica_sincronizada')->firstOrFail();
        $this->assertNull($audit->user_id);
        $this->assertEquals(3.10, (float) $audit->valores_anteriores['papa']);
        $this->assertEquals(3.85, (float) $audit->valores_nuevos['papa']);
    }

    public function test_running_twice_changes_nothing(): void
    {
        $student = $this->student();
        $this->api([$this->row($student->documento)]);

        $first = $this->sync();
        $second = $this->sync();

        $this->assertSame(1, $first->registros);
        $this->assertSame(0, $second->registros);
        $this->assertSame('ok', $second->estado);
        $this->assertSame(1, AcademicRecord::count());
        $this->assertSame(1, AuditLog::where('accion', 'historia_academica_sincronizada')->count(), 'La segunda corrida no deja rastro de cambios inexistentes.');
        $this->assertSame(2, SyncLog::count());
    }

    public function test_between_terms_the_last_started_one_is_used_and_if_it_is_closed_existing_records_are_not_overwritten(): void
    {
        Carbon::setTestNow('2026-12-20 10:00:00');
        $has = $this->student('3030123');
        $new = $this->student('3030124');
        AcademicRecord::create(['student_id' => $has->id, 'term_id' => $this->open->id, 'papa' => 3.10, 'creditos_cursados' => 70, 'porcentaje_avance' => 44]);
        $this->api([$this->row($has->documento), $this->row($new->documento)]);

        $log = $this->sync();

        $this->assertSame($this->open->id, $log->term_id);
        $this->assertEquals(3.10, (float) $this->record($has, $this->open)->papa, 'El periodo ya cerró: no se sobrescribe.');
        $this->assertNotNull($this->record($new, $this->open), 'Pero un estudiante sin registro sí lo recibe.');
        $this->assertSame(1, $log->registros);
    }

    public function test_when_no_term_covers_today_and_none_is_coming_the_run_warns_instead_of_ending_ok(): void
    {
        // Pasó todo el 2026-2 y nadie creó el 2027-1: la foto de hoy no tiene a dónde ir y el periodo cerrado no se toca.
        Carbon::setTestNow('2027-03-01 10:00:00');
        $student = $this->student('3030125');
        AcademicRecord::create(['student_id' => $student->id, 'term_id' => $this->open->id, 'papa' => 3.10, 'creditos_cursados' => 70, 'porcentaje_avance' => 44]);
        $this->api([$this->row($student->documento)]);

        $log = $this->sync();

        $this->assertSame('parcial', $log->estado, 'Antes terminaba en «ok» sin haber actualizado nada.');
        $this->assertStringContainsString('2026-2', $log->mensaje_error);
        $this->assertStringContainsString('Catálogos', $log->mensaje_error);
        $this->assertStringContainsString('12/12/2026', $log->mensaje_error);
        $this->assertEquals(3.10, (float) $this->record($student, $this->open)->papa, 'Y lo cerrado sigue sin modificarse.');
    }

    public function test_during_a_recess_with_the_next_term_already_in_the_catalog_there_is_nothing_to_warn_about(): void
    {
        Carbon::setTestNow('2026-12-20 10:00:00');
        AcademicTerm::create(['codigo' => '2027-1', 'fecha_inicio' => '2027-02-01', 'fecha_fin' => '2027-06-15']);
        $student = $this->student('3030126');
        AcademicRecord::create(['student_id' => $student->id, 'term_id' => $this->open->id, 'papa' => 3.10, 'creditos_cursados' => 70, 'porcentaje_avance' => 44]);
        $this->api([$this->row($student->documento)]);

        $this->assertSame('ok', $this->sync()->estado);
    }

    public function test_the_current_term_is_not_warned_about(): void
    {
        $student = $this->student('3030127');
        $this->api([$this->row($student->documento)]);

        $log = $this->sync();

        $this->assertSame('ok', $log->estado);
        $this->assertStringNotContainsString('Catálogos', $log->mensaje_error);
    }

    /** Solo se atrapaba SyncException: cualquier otro fallo (base de datos, memoria) dejaba una corrida a medias, sin registro y con un 500. */
    public function test_an_unexpected_failure_still_leaves_a_sync_log_and_does_not_blow_up_the_caller(): void
    {
        $failing = new class extends InstitutionalApiClient
        {
            public function snapshot(?AcademicTerm $term = null): array
            {
                throw new \RuntimeException('conexión a la base cortada: detalle interno que no debe verse');
            }
        };

        $log = (new AcademicSync($failing))->run();

        $this->assertSame('error', $log->estado);
        $this->assertStringContainsString('error inesperado', mb_strtolower($log->mensaje_error));
        $this->assertStringNotContainsString('detalle interno', $log->mensaje_error, 'El detalle técnico va al registro de la aplicación, no a la pantalla.');
        $this->assertSame(1, SyncLog::count(), 'La corrida queda registrada.');
        $this->assertSame(0, $log->registros);
    }

    public function test_students_only_in_the_api_are_counted_but_never_created(): void
    {
        $student = $this->student();
        $users = User::count();
        $this->api([$this->row($student->documento), $this->row('99900011122'), $this->row('99900011133')]);

        $log = $this->sync();

        $this->assertSame('ok', $log->estado);
        $this->assertStringContainsString('API: 3 estudiantes', $log->mensaje_error);
        $this->assertStringContainsString('Solo en la API: 2', $log->mensaje_error);
        $this->assertSame(1, Student::count());
        $this->assertSame($users, User::count());
    }

    public function test_students_only_in_the_program_are_listed_and_make_the_run_partial(): void
    {
        $in = $this->student('3030123');
        $out = $this->student('3030124');
        $this->api([$this->row($in->documento)]);

        $log = $this->sync();

        $this->assertSame('parcial', $log->estado);
        $this->assertSame(1, $log->registros);
        $this->assertStringContainsString("Documento {$out->documento}: no aparece en la API institucional.", $log->mensaje_error);
        $this->assertStringContainsString('Solo en el programa: 1', $log->mensaje_error);
    }

    public function test_when_no_document_matches_the_run_is_an_error(): void
    {
        $this->student();
        $this->api([$this->row('99900011122'), $this->row('99900011133')]);

        $log = $this->sync();

        $this->assertSame('error', $log->estado);
        $this->assertSame(0, $log->registros);
        $this->assertStringContainsString('Ningún documento de la API coincide', $log->mensaje_error);
        $this->assertSame(0, AcademicRecord::count());
    }

    public function test_invalid_values_for_a_matched_student_are_reported_and_the_others_are_saved(): void
    {
        $good = $this->student('3030123');
        $badPapa = $this->student('3030124');
        $badAdvance = $this->student('3030125');
        $this->api([
            $this->row($good->documento),
            $this->row($badPapa->documento, ['PAPA' => '7.5']),
            $this->row($badAdvance->documento, ['PORCENTAJE_AVANCE' => '140.00']),
        ]);

        $log = $this->sync();

        $this->assertSame('parcial', $log->estado);
        $this->assertSame(1, $log->registros);
        $this->assertStringContainsString("Documento {$badPapa->documento}: el PAPA está fuera de rango (0 a 5).", $log->mensaje_error);
        $this->assertStringContainsString("Documento {$badAdvance->documento}: el porcentaje de avance está fuera de rango (0 a 100).", $log->mensaje_error);
        $this->assertSame(1, AcademicRecord::count());
    }

    public function test_missing_required_values_are_reported_and_optional_ones_may_be_empty(): void
    {
        $noPapa = $this->student('3030123');
        $optional = $this->student('3030124');
        $this->api([
            $this->row($noPapa->documento, ['PAPA' => '']),
            $this->row($optional->documento, ['PAPA' => '3,85', 'PROMEDIO_ACTUAL' => null, 'CUPO_CREDITOS' => null, 'CANTIDAD_MATRICULAS' => '']),
        ]);

        $log = $this->sync();

        $this->assertSame('parcial', $log->estado);
        $this->assertStringContainsString('falta el PAPA', $log->mensaje_error);
        $record = $this->record($optional, $this->open);
        $this->assertEquals(3.85, (float) $record->papa, 'La coma decimal se acepta.');
        $this->assertNull($record->promedio_periodo);
        $this->assertNull($record->cupo_creditos);
        $this->assertNull($record->numero_matricula);
    }

    public function test_rows_without_a_document_and_repeated_documents_are_reported(): void
    {
        $student = $this->student();
        $this->api([
            $this->row($student->documento, ['PAPA' => '3.50']),
            $this->row($student->documento, ['PAPA' => '4.90']),
            $this->row(''),
            ['NOMBRE_LEGAL' => 'Sin documento'],
        ]);

        $log = $this->sync();

        $this->assertSame('parcial', $log->estado);
        $this->assertStringContainsString('aparece más de una vez en la API; se usó la primera fila', $log->mensaje_error);
        $this->assertStringContainsString('2 filas de la API no traen documento', $log->mensaje_error);
        $this->assertEquals(3.50, (float) $this->record($student, $this->open)->papa);
    }

    public function test_no_name_from_the_api_reaches_the_database_the_trail_or_the_log(): void
    {
        $student = $this->student();
        $users = User::count();
        $this->api([$this->row($student->documento, ['NOMBRE_LEGAL' => 'NOMBRE-SECRETO-XYZ', 'APELLIDO1_LEGAL' => 'APELLIDO-SECRETO-XYZ']), $this->row('99900011122', ['NOMBRE_LEGAL' => 'AJENO-SECRETO-XYZ'])]);

        $this->sync();

        $dump = json_encode([SyncLog::all()->toArray(), AuditLog::all()->toArray(), AcademicRecord::all()->toArray(), Student::all()->toArray(), User::all()->toArray()]);
        $this->assertStringNotContainsString('SECRETO-XYZ', $dump);
        $this->assertSame($users, User::count());
    }

    /** @return iterable<string, array{0: mixed, 1: string}> */
    public static function badAnswers(): iterable
    {
        yield 'sin estudiantes' => [['data' => []], 'sin estudiantes'];
        yield 'sin la clave data' => [['resultado' => 'ok'], 'formato inesperado'];
        yield 'data no es una lista' => [['data' => ['a' => 1]], 'formato inesperado'];
        yield 'data no es un arreglo' => [['data' => 'texto'], 'formato inesperado'];
        yield 'no es JSON' => ['<html>no soy json</html>', 'formato inesperado'];
    }

    #[DataProvider('badAnswers')]
    public function test_empty_or_malformed_answers_are_an_error_and_save_nothing(mixed $body, string $text): void
    {
        $this->student();
        Http::fake(['api.test/*' => Http::response($body, 200)]);

        $log = $this->sync();

        $this->assertSame('error', $log->estado);
        $this->assertStringContainsString($text, $log->mensaje_error);
        $this->assertSame(0, AcademicRecord::count());
    }

    public function test_an_unreachable_api_is_an_error_after_three_attempts(): void
    {
        $this->student();
        $attempts = 0;
        Http::fake(function () use (&$attempts) {
            $attempts++;

            throw new ConnectionException('cURL error 7: Failed to connect');
        });

        $log = $this->sync();

        $this->assertSame('error', $log->estado);
        $this->assertStringContainsString('No se pudo conectar con la API institucional', $log->mensaje_error);
        $this->assertSame(3, $attempts, '1 intento + 2 reintentos.');
    }

    public function test_server_errors_are_retried_and_a_later_success_is_used(): void
    {
        $student = $this->student();
        Http::fake(['api.test/*' => Http::sequence()->push('error', 500)->push('error', 502)->push(['data' => [$this->row($student->documento)]])]);

        $log = $this->sync();

        $this->assertSame('ok', $log->estado, (string) $log->mensaje_error);
        $this->assertSame(1, $log->registros);
        Http::assertSentCount(3);
    }

    public function test_a_server_that_keeps_failing_is_reported_as_unavailable(): void
    {
        $this->student();
        Http::fake(['api.test/*' => Http::response('error', 503)]);

        $log = $this->sync();

        $this->assertSame('error', $log->estado);
        $this->assertStringContainsString('HTTP 503', $log->mensaje_error);
        Http::assertSentCount(3);
    }

    public function test_bad_credentials_are_not_retried(): void
    {
        $this->student();
        Http::fake(['api.test/*' => Http::response('no', 401)]);

        $log = $this->sync();

        $this->assertSame('error', $log->estado);
        $this->assertStringContainsString('credenciales', mb_strtolower($log->mensaje_error));
        Http::assertSentCount(1);
    }

    public function test_a_wrong_address_is_not_retried_and_says_so(): void
    {
        $this->student();
        Http::fake(['api.test/*' => Http::response('no', 404)]);

        $log = $this->sync();

        $this->assertSame('error', $log->estado);
        $this->assertStringContainsString('La dirección de la API institucional no existe', $log->mensaje_error);
        Http::assertSentCount(1);
    }

    public function test_the_token_is_sent_only_when_it_is_defined(): void
    {
        $student = $this->student();
        $this->api([$this->row($student->documento)]);

        $this->sync();
        Http::assertSent(fn (Request $request) => ! $request->hasHeader('Authorization') && $request->hasHeader('Accept', 'application/json') && $request->url() === self::URL);

        config(['services.institutional_api.token' => 'secreto-de-prueba']);
        $this->sync();
        Http::assertSent(fn (Request $request) => $request->hasHeader('Authorization', 'Bearer secreto-de-prueba'));
    }

    public function test_without_configuration_the_attempt_is_logged_as_an_error(): void
    {
        config(['services.institutional_api.url' => null]);
        $this->student();

        $log = $this->sync();

        $this->assertSame('error', $log->estado);
        $this->assertStringContainsString('no está configurada', $log->mensaje_error);
        Http::assertNothingSent();
    }

    public function test_without_a_term_that_has_started_the_run_says_so_and_does_not_call_the_api(): void
    {
        Carbon::setTestNow('2020-01-10 10:00:00');
        $this->student();
        Http::fake();

        $log = $this->sync();

        $this->assertSame('error', $log->estado);
        $this->assertStringContainsString('No hay un periodo académico que cubra la fecha de hoy', $log->mensaje_error);
        $this->assertNull($log->term_id);
        Http::assertNothingSent();
    }

    public function test_graduates_are_not_synced_nor_counted_as_missing(): void
    {
        $active = $this->student('3030123');
        $graduate = $this->student('3030124');
        $graduate->forceFill(['estado' => 'egresado'])->save();
        $this->api([$this->row($active->documento), $this->row($graduate->documento)]);

        $log = $this->sync();

        $this->assertSame('ok', $log->estado);
        $this->assertNull($this->record($graduate, $this->open));
        $this->assertStringContainsString('Programa: 1', $log->mensaje_error);
        // El egresado está cargado en el programa: no es «solo de la API».
        $this->assertStringContainsString('Solo en la API: 0', $log->mensaje_error);
    }

    public function test_a_dry_run_writes_nothing_but_reports_what_it_would_do(): void
    {
        $student = $this->student();
        $this->api([$this->row($student->documento)]);

        $log = app(AcademicSync::class)->run(dryRun: true);

        $this->assertSame(1, $log->registros);
        $this->assertFalse($log->exists);
        $this->assertSame(0, SyncLog::count());
        $this->assertSame(0, AcademicRecord::count());
        $this->assertSame(0, AuditLog::count());
    }

    public function test_a_single_student_can_be_synced_even_if_the_api_has_many(): void
    {
        $one = $this->student('3030123');
        $two = $this->student('3030124');
        $this->api([$this->row($one->documento), $this->row($two->documento)]);

        $log = app(AcademicSync::class)->run($one);

        $this->assertSame('ok', $log->estado);
        $this->assertNotNull($this->record($one, $this->open));
        $this->assertNull($this->record($two, $this->open));
        $this->assertStringContainsString('Solo en la API: 0', $log->mensaje_error);
    }

    public function test_a_single_student_missing_from_the_api_is_an_error(): void
    {
        $one = $this->student('3030123');
        $this->api([$this->row('99900011122')]);

        $log = app(AcademicSync::class)->run($one);

        $this->assertSame('error', $log->estado);
    }

    public function test_a_long_list_of_missing_students_is_cut_in_the_message(): void
    {
        $match = $this->student('3030100');
        foreach (range(1, 14) as $n) {
            $this->student((string) (4040100 + $n));
        }
        $this->api([$this->row($match->documento)]);

        $log = $this->sync();

        $this->assertSame('parcial', $log->estado);
        $this->assertStringContainsString('y 4 estudiantes más del programa que no aparecen en la API', $log->mensaje_error);
        $this->assertLessThan(2600, mb_strlen($log->mensaje_error));
    }

    // --- comando -----------------------------------------------------------------------------------------------

    public function test_the_command_syncs_everyone_and_reports(): void
    {
        $student = $this->student();
        $this->api([$this->row($student->documento)]);

        $this->artisan('academico:sincronizar')
            ->expectsOutputToContain('Sincronización terminada')
            ->expectsOutputToContain('Registros creados o actualizados: 1')
            ->assertExitCode(0);

        $this->assertSame(1, AcademicRecord::count());
        $this->assertSame(1, SyncLog::count());
    }

    public function test_the_command_takes_one_document_and_has_a_simulation_mode(): void
    {
        $one = $this->student('3030123');
        $this->student('3030124');
        $this->api([$this->row($one->documento)]);

        $this->artisan('academico:sincronizar', ['--estudiante' => $one->documento, '--simular' => true])
            ->expectsOutputToContain('Simulación')
            ->assertExitCode(0);
        $this->assertSame(0, AcademicRecord::count());

        $this->artisan('academico:sincronizar', ['--estudiante' => 'no-existe'])->expectsOutputToContain('No hay un estudiante')->assertExitCode(1);
    }

    public function test_the_command_fails_with_a_non_zero_code_when_it_cannot_sync(): void
    {
        $this->student();
        Http::fake(fn () => throw new ConnectionException('sin red'));

        $this->artisan('academico:sincronizar')->expectsOutputToContain('No se pudo conectar')->assertExitCode(1);
    }

    public function test_the_command_is_scheduled_daily_only_when_the_api_is_configured(): void
    {
        $events = collect(app(Schedule::class)->events())
            ->filter(fn ($event) => str_contains($event->command, 'academico:sincronizar'));

        $this->assertCount(1, $events);
        $this->assertTrue($events->first()->filtersPass(app()));

        config(['services.institutional_api.url' => null]);
        $this->assertFalse($events->first()->filtersPass(app()));
    }

    // --- pantalla de Coordinación (RF-17) ----------------------------------------------------------------------

    public function test_the_screen_lists_runs_with_date_state_and_message_and_only_coordinacion_sees_it(): void
    {
        $this->seed(DatabaseSeeder::class);
        SyncLog::create(['fuente' => 'api institucional', 'estado' => 'error', 'mensaje_error' => 'MENSAJE-DE-FALLO-UNICO', 'registros' => 0, 'ejecutado_en' => '2026-11-19 03:00:00']);
        SyncLog::create(['fuente' => 'api institucional', 'estado' => 'ok', 'registros' => 42, 'ejecutado_en' => '2026-11-18 03:00:00']);

        $this->signInSeeded(Role::Coordinacion);
        $this->get('/admin/sincronizaciones')->assertOk()
            ->assertSee('Sincronizaciones')
            ->assertSee('19/11/2026 03:00')
            ->assertSee('MENSAJE-DE-FALLO-UNICO')
            ->assertSee('42')
            ->assertSee('Sincronizar ahora')
            ->assertSee('Reintentar');

        foreach ([Role::Estudiante, Role::Profesor] as $role) {
            $this->signInSeeded($role);
            $this->get('/admin/sincronizaciones')->assertForbidden();
            $this->post('/admin/sincronizaciones')->assertForbidden();
        }
        $this->signInSeededTutor();
        $this->get('/admin/sincronizaciones')->assertForbidden();
    }

    public function test_the_screen_says_when_the_api_is_not_configured_and_offers_no_run(): void
    {
        $this->seed(DatabaseSeeder::class);
        config(['services.institutional_api.url' => null]);
        $this->signInSeeded(Role::Coordinacion);

        $this->get('/admin/sincronizaciones')->assertOk()->assertSee('INSTITUTIONAL_API_URL')->assertDontSee('Sincronizar ahora');
    }

    public function test_the_screen_runs_a_sync_and_retries_only_failed_runs(): void
    {
        $this->seed(DatabaseSeeder::class);
        AcademicRecord::query()->delete();
        Student::query()->where('documento', '!=', '102020123')->update(['estado' => 'egresado']);
        $this->api([$this->row('102020123')]);
        $admin = $this->signInSeeded(Role::Coordinacion);

        $this->post('/admin/sincronizaciones')->assertRedirect('/admin/sincronizaciones');
        $ok = SyncLog::latest('id')->firstOrFail();
        $this->assertSame('ok', $ok->estado, (string) $ok->mensaje_error);
        $this->assertTrue(AuditLog::where('accion', 'sincronizacion_manual')->where('user_id', $admin->id)->exists());

        $failed = SyncLog::create(['fuente' => 'api institucional', 'estado' => 'error', 'mensaje_error' => 'x', 'registros' => 0, 'ejecutado_en' => now()]);
        $this->post("/admin/sincronizaciones/{$failed->id}/reintentar")->assertRedirect('/admin/sincronizaciones')->assertSessionHas('status');
        $this->assertSame(3, SyncLog::count());

        $this->post("/admin/sincronizaciones/{$ok->id}/reintentar")->assertRedirect('/admin/sincronizaciones')->assertSessionHas('status', 'Solo se pueden reintentar las sincronizaciones que fallaron.');
        $this->assertSame(3, SyncLog::count());
        $this->post('/admin/sincronizaciones/999999/reintentar')->assertNotFound();
    }

    public function test_manual_runs_report_a_dead_api_without_a_server_error(): void
    {
        $this->seed(DatabaseSeeder::class);
        Http::fake(fn () => throw new ConnectionException('sin red'));
        $this->signInSeeded(Role::Coordinacion);

        $this->post('/admin/sincronizaciones')->assertRedirect('/admin/sincronizaciones');
        $this->get('/admin/sincronizaciones')->assertOk()->assertSee('No se pudo conectar con la API institucional');
    }

    public function test_the_admin_menu_links_the_screen(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->signInSeeded(Role::Coordinacion);

        $this->get('/admin/usuarios')->assertSee('/admin/sincronizaciones', false)->assertSee('Sincronizaciones');
    }
}
