<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\CommitteeRequest;
use App\Models\RequestType;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** RNF-07: radicar, pasar a revisión y decidir una solicitud son escrituras de datos del estudiante y deben quedar en la bitácora, con su autor. */
class RequestAuditTest extends TestCase
{
    use RefreshDatabase;

    private function entries(string $accion)
    {
        return AuditLog::where('accion', $accion)->where('auditable_type', (new CommitteeRequest)->getMorphClass())->get();
    }

    public function test_filing_reviewing_and_deciding_a_request_are_all_in_the_audit_log_with_their_author(): void
    {
        $this->seed(DatabaseSeeder::class);
        $student = $this->signInSeeded(Role::Estudiante);

        $this->post('/solicitudes', [
            'tipo' => RequestType::where('nombre', 'Homologación de créditos')->firstOrFail()->id,
            'descripcion' => str_repeat('Solicito la homologación de créditos cursados. ', 3),
        ])->assertRedirect();
        $request = CommitteeRequest::latest('id')->firstOrFail();

        $filed = $this->entries('solicitud_radicada');
        $this->assertCount(1, $filed);
        $this->assertSame($student->id, $filed->first()->user_id);
        $this->assertSame($request->id, $filed->first()->auditable_id);
        $this->assertSame('Homologación de créditos', $filed->first()->valores_nuevos['tipo']);

        $coordination = $this->signInSeeded(Role::Coordinacion);
        $this->post("/solicitudes/{$request->id}/revision")->assertRedirect();
        $this->post("/solicitudes/{$request->id}/decision", ['decision' => 'aprobada', 'numero_acta' => '45-2026', 'observaciones' => 'Procede la homologación.'])->assertRedirect();

        $review = $this->entries('solicitud_en_revision');
        $this->assertCount(1, $review);
        $this->assertSame($coordination->id, $review->first()->user_id);
        $this->assertSame(['estado' => 'radicada'], $review->first()->valores_anteriores);
        $this->assertSame(['estado' => 'en_revision'], $review->first()->valores_nuevos);

        $decided = $this->entries('solicitud_decidida');
        $this->assertCount(1, $decided);
        $this->assertSame($coordination->id, $decided->first()->user_id);
        $this->assertSame('aprobada', $decided->first()->valores_nuevos['decision']);
        $this->assertSame('45-2026', $decided->first()->valores_nuevos['acta']);
    }

    public function test_a_refused_step_leaves_no_audit_entry(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->signInSeeded(Role::Coordinacion);
        $request = CommitteeRequest::where('estado', 'radicada')->orderBy('id')->firstOrFail();

        // Decidir sin haber pasado a revisión se rechaza: nada se escribió, nada se asienta.
        $this->post("/solicitudes/{$request->id}/decision", ['decision' => 'aprobada', 'numero_acta' => '1-2026']);

        $this->assertCount(0, $this->entries('solicitud_decidida'));
    }

    public function test_the_trail_screen_can_filter_and_names_the_request_actions(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->signInSeeded(Role::Coordinacion);
        $request = CommitteeRequest::where('estado', 'radicada')->orderBy('id')->firstOrFail();
        $this->post("/solicitudes/{$request->id}/revision")->assertRedirect();

        $this->get('/admin/bitacora?tipo=solicitud')->assertOk()->assertSee('Solicitud pasada a revisión');
    }
}
