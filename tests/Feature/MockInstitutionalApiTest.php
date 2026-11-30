<?php

namespace Tests\Feature;

use App\Models\AcademicRecord;
use App\Models\AcademicTerm;
use App\Services\Sync\AcademicSync;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use MockInstitutionalApi;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesStudents;
use Tests\TestCase;

require_once __DIR__.'/../../tools/mock-api/MockInstitutionalApi.php';

/** La API de pruebas (tools/mock-api) debe cumplir el contrato que espera el cliente real: si uno cambia y el otro no, esto falla. */
class MockInstitutionalApiTest extends TestCase
{
    use CreatesStudents;
    use RefreshDatabase;

    private const URL = 'https://api.test/estudiantes';

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-20 10:00:00');
        Http::preventStrayRequests();
        config(['services.institutional_api' => ['url' => self::URL, 'token' => '', 'timeout' => 5, 'retries' => 0, 'retry_sleep_ms' => 0]]);
        AcademicTerm::create(['codigo' => '2026-2', 'fecha_inicio' => '2026-08-01', 'fecha_fin' => '2026-12-15']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /**
     * Hace que las llamadas HTTP del proyecto las conteste la API de pruebas, tal como lo haría el servidor de tools/mock-api.
     *
     * @param  list<string>  $documents
     */
    private function routeToTheMock(string $mockToken = '', array $documents = MockInstitutionalApi::DEFAULT_DOCUMENTS): void
    {
        $api = new MockInstitutionalApi($mockToken, $documents);

        // Un segundo Http::fake() AÑADE reglas y gana la primera: se reinicia el cliente para que cada llamada parta de cero.
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake(function (Request $request) use ($api) {
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
            $result = $api->handle($request->method(), ['Authorization' => $request->header('Authorization')[0] ?? ''], $query);

            return Http::response($result['body'], $result['status']);
        });
    }

    public function test_the_mock_answers_with_the_real_services_shape(): void
    {
        $body = (new MockInstitutionalApi)->handle('GET')['body'];

        $this->assertSame(['data'], array_keys($body));
        $this->assertCount(count(MockInstitutionalApi::DEFAULT_DOCUMENTS), $body['data']);
        foreach ($body['data'] as $row) {
            $this->assertSame(['NOMBRE_LEGAL', 'APELLIDO1_LEGAL', 'APELLIDO2_LEGAL', 'DOCUMENTO', 'PAPA', 'PROMEDIO_ACTUAL', 'CUPO_CREDITOS', 'PORCENTAJE_AVANCE', 'CANTIDAD_MATRICULAS'], array_keys($row));
            $this->assertIsString($row['PAPA'], 'El servicio real entrega los números como texto.');
            $this->assertMatchesRegularExpression('/^\d\.\d{2}$/', $row['PAPA']);
            $this->assertIsInt($row['CUPO_CREDITOS']);
        }
    }

    public function test_the_project_receives_and_stores_what_the_mock_api_sends(): void
    {
        $students = array_map(fn (string $code) => $this->makeStudent($code), ['3030123', '3030124']);
        $this->routeToTheMock(documents: array_map(fn ($s) => $s->documento, $students));

        $log = app(AcademicSync::class)->run();

        $this->assertSame('ok', $log->estado, (string) $log->mensaje_error);
        $this->assertSame(2, $log->registros);
        foreach ($students as $student) {
            $record = AcademicRecord::where('student_id', $student->id)->firstOrFail();
            $this->assertGreaterThanOrEqual(3.0, (float) $record->papa);
            $this->assertLessThanOrEqual(5.0, (float) $record->papa);
            $this->assertNotNull($record->sincronizado_en);
            $this->assertSame(round($record->porcentaje_avance / 100 * 160), (float) $record->creditos_cursados);
        }
    }

    public function test_the_mock_gives_the_same_answer_for_the_same_document_so_syncing_twice_changes_nothing(): void
    {
        $student = $this->makeStudent('3030123');
        $this->routeToTheMock(documents: [$student->documento]);

        $first = app(AcademicSync::class)->run();
        $second = app(AcademicSync::class)->run();

        $this->assertSame(1, $first->registros);
        $this->assertSame(0, $second->registros);
        $this->assertSame('ok', $second->estado);
    }

    public function test_two_documents_get_different_but_valid_values(): void
    {
        $one = $this->makeStudent('3030123');
        $two = $this->makeStudent('3030124');
        $this->routeToTheMock(documents: [$one->documento, $two->documento]);

        app(AcademicSync::class)->run();

        $this->assertNotSame(
            AcademicRecord::where('student_id', $one->id)->value('papa').AcademicRecord::where('student_id', $one->id)->value('porcentaje_avance'),
            AcademicRecord::where('student_id', $two->id)->value('papa').AcademicRecord::where('student_id', $two->id)->value('porcentaje_avance'),
        );
    }

    public function test_the_mock_only_asks_for_a_token_when_started_with_one(): void
    {
        $student = $this->makeStudent('3030123');

        $this->routeToTheMock(documents: [$student->documento]);
        $this->assertSame('ok', app(AcademicSync::class)->run()->estado);

        // Con token en la API de pruebas y sin token en el proyecto: 401, como el servicio real si lo exigiera.
        $this->routeToTheMock(mockToken: 'secreto', documents: [$student->documento]);
        $this->assertStringContainsString('credenciales', mb_strtolower(app(AcademicSync::class)->run()->mensaje_error));

        config(['services.institutional_api.token' => 'secreto']);
        $this->assertSame('ok', app(AcademicSync::class)->run()->estado);
    }

    /** @return iterable<string, array{0: string, 1: string, 2: string}> escenario, estado esperado y texto del mensaje */
    public static function scenarios(): iterable
    {
        yield 'vacio' => ['vacio', 'error', 'sin estudiantes'];
        yield 'formato' => ['formato', 'error', 'formato inesperado'];
        yield '500' => ['500', 'error', 'HTTP 500'];
        yield '401' => ['401', 'error', 'credenciales'];
    }

    #[DataProvider('scenarios')]
    public function test_the_error_scenarios_of_the_mock_are_reported_as_the_project_expects(string $scenario, string $state, string $text): void
    {
        $student = $this->makeStudent('3030123');
        config(['services.institutional_api.url' => self::URL.'?escenario='.$scenario]);
        $this->routeToTheMock(documents: [$student->documento]);

        $log = app(AcademicSync::class)->run();

        $this->assertSame($state, $log->estado);
        $this->assertStringContainsStringIgnoringCase($text, $log->mensaje_error);
        $this->assertSame(0, AcademicRecord::count());
    }

    public function test_the_invalid_scenario_saves_the_good_row_and_reports_the_bad_ones(): void
    {
        $students = array_map(fn (string $code) => $this->makeStudent($code), ['3030123', '3030124', '3030125']);
        config(['services.institutional_api.url' => self::URL.'?escenario=invalido']);
        $this->routeToTheMock(documents: array_map(fn ($s) => $s->documento, $students));

        $log = app(AcademicSync::class)->run();

        $this->assertSame('parcial', $log->estado);
        $this->assertSame(1, $log->registros);
        $this->assertStringContainsString('PAPA', $log->mensaje_error);
        $this->assertStringContainsString('porcentaje de avance', $log->mensaje_error);
        $this->assertStringContainsString('no traen documento', $log->mensaje_error);
    }

    public function test_the_mock_rejects_other_methods_and_flags_the_slow_scenario(): void
    {
        $api = new MockInstitutionalApi;

        $this->assertSame(405, $api->handle('POST')['status']);
        $this->assertSame(200, $api->handle('GET')['status']);
        $this->assertTrue(MockInstitutionalApi::isSlow(['escenario' => 'lento']));
        $this->assertFalse(MockInstitutionalApi::isSlow([]));
    }
}
