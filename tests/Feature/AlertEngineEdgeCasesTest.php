<?php

namespace Tests\Feature;

use App\Models\AcademicTerm;
use App\Models\Alert;
use App\Models\CommitteeRequest;
use App\Models\RequestType;
use App\Models\Student;
use App\Support\AlertRules;
use Carbon\Carbon;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Dos fallas del motor de alertas: una alerta atendida en el periodo nuevo volvía al día siguiente, y un estudiante con dos tipos de solicitud repetidos recibía dos alertas. */
class AlertEngineEdgeCasesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-20 06:00:00');
        $this->seed(DatabaseSeeder::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function mateo(): Student
    {
        return Student::where('codigo', '2021098')->firstOrFail();
    }

    public function test_an_alert_detected_last_term_but_attended_in_this_one_does_not_come_back_the_next_morning(): void
    {
        $alert = Alert::create(['student_id' => $this->mateo()->id, 'tipo' => 'papa_bajo', 'detalle' => 'x', 'fecha_deteccion' => '2026-05-10', 'atendida' => false]);
        // Se atendió el 15/09/2026, ya dentro del periodo 2026-2 (empezó el 01/08).
        Alert::whereKey($alert->id)->update(['atendida' => true, 'updated_at' => '2026-09-15 10:00:00']);

        $created = (new AlertRules)->run(AcademicTerm::where('codigo', '2026-2')->first());

        $this->assertSame([], array_values(array_filter($created, fn ($a) => $a['tipo'] === 'papa_bajo' && $a['code'] === '2021098')), 'Ya se atendió en este periodo: no vuelve.');
        $this->assertSame(1, Alert::where('student_id', $this->mateo()->id)->where('tipo', 'papa_bajo')->count());
    }

    public function test_an_alert_attended_in_a_previous_term_is_raised_again_in_the_new_one(): void
    {
        $alert = Alert::create(['student_id' => $this->mateo()->id, 'tipo' => 'papa_bajo', 'detalle' => 'x', 'fecha_deteccion' => '2026-02-10', 'atendida' => false]);
        Alert::whereKey($alert->id)->update(['atendida' => true, 'updated_at' => '2026-03-01 10:00:00']);

        $created = (new AlertRules)->run(AcademicTerm::where('codigo', '2026-2')->first());

        $this->assertCount(1, array_filter($created, fn ($a) => $a['tipo'] === 'papa_bajo' && $a['code'] === '2021098'), 'Atendida en 2026-1 y el PAPA sigue bajo: en 2026-2 se avisa de nuevo.');
    }

    public function test_a_student_with_two_repeated_request_types_gets_one_recurring_alert_not_two(): void
    {
        $student = $this->mateo();
        $term = AcademicTerm::where('codigo', '2026-2')->firstOrFail();
        $template = CommitteeRequest::orderBy('id')->firstOrFail();
        [$typeA, $typeB] = RequestType::orderBy('id')->limit(2)->pluck('id')->all();
        foreach ([$typeA, $typeB] as $typeId) {
            for ($i = 0; $i < 3; $i++) {
                $copy = $template->replicate();
                $copy->forceFill(['student_id' => $student->id, 'term_id' => $term->id, 'request_type_id' => $typeId])->save();
            }
        }

        (new AlertRules)->run($term);

        $this->assertSame(1, Alert::where('student_id', $student->id)->where('tipo', 'solicitudes_recurrentes')->where('atendida', false)->count(), 'Una alerta abierta del mismo tipo por estudiante.');
    }
}
