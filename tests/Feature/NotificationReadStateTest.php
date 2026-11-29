<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Alert;
use App\Models\Student;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** #47: estado de lectura de la campana, alertas para cada rol y atención desde la ficha. */
class NotificationReadStateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_opening_the_bell_marks_its_items_as_read_and_clears_the_counter(): void
    {
        $user = $this->signInSeeded(Role::Coordinacion);

        $before = $this->getJson('/notificaciones')->assertOk()->json('count');
        $this->assertGreaterThan(0, $before);

        $this->postJson('/notificaciones/leidas')->assertOk()->assertJsonPath('count', 0);
        $this->getJson('/notificaciones')->assertJsonPath('count', 0);
        $this->assertDatabaseHas('notification_reads', ['user_id' => $user->id]);

        // Leídas no desaparecen: siguen en la lista, solo sin la marca de nuevas.
        $html = $this->getJson('/notificaciones')->json('html');
        $this->assertStringNotContainsString('data-unread', $html);
        $this->assertStringContainsString('sin decisión', $html);
    }

    public function test_a_new_item_after_reading_counts_again(): void
    {
        $this->signInSeeded(Role::Coordinacion);
        $this->postJson('/notificaciones/leidas');

        $student = Student::firstOrFail();
        Alert::create(['student_id' => $student->id, 'tipo' => 'papa_bajo', 'detalle' => 'Alerta de prueba nueva', 'fecha_deteccion' => now(), 'atendida' => false]);

        $response = $this->getJson('/notificaciones')->assertJsonPath('count', 1);
        $this->assertStringContainsString('Alerta de prueba nueva', $response->json('html'));
    }

    public function test_read_state_is_per_user(): void
    {
        $this->signInSeeded(Role::Coordinacion);
        $this->postJson('/notificaciones/leidas');

        $this->signInSeededTutor();
        $this->assertGreaterThan(0, $this->getJson('/notificaciones')->json('count'));
    }

    public function test_coordination_and_the_student_also_get_open_alerts(): void
    {
        $student = User::where('email', 'estudiante@unal.edu.co')->firstOrFail()->student;
        Alert::where('student_id', $student->id)->update(['atendida' => true]);
        Alert::create(['student_id' => $student->id, 'tipo' => 'papa_bajo', 'detalle' => 'PAPA de 2,9', 'fecha_deteccion' => now(), 'atendida' => false]);

        $this->signInSeeded(Role::Coordinacion);
        $this->assertStringContainsString('PAPA de 2,9', $this->getJson('/notificaciones')->json('html'));

        $this->signInSeeded(Role::Estudiante);
        $html = $this->getJson('/notificaciones')->json('html');
        $this->assertStringContainsString('Coordinación le hará seguimiento: su promedio académico', $html);
        $this->assertStringNotContainsString('PAPA de 2,9', $html);
    }

    public function test_the_bell_badge_counts_only_unread_items(): void
    {
        $this->signInSeeded(Role::Coordinacion);
        $this->postJson('/notificaciones/leidas');

        $page = $this->get('/panel')->getContent();
        $this->assertMatchesRegularExpression("/x-data=\"notifications\\('[^']*\\/notificaciones', 0, /", $page);
        $this->assertStringContainsString('name="csrf-token"', $page);
    }

    public function test_guests_cannot_mark_notifications(): void
    {
        $this->postJson('/notificaciones/leidas')->assertUnauthorized();
    }

    public function test_alerts_are_listed_and_attended_from_the_student_file(): void
    {
        $this->signInSeeded(Role::Coordinacion);
        $alert = Alert::where('atendida', false)->firstOrFail();

        $this->get("/estudiantes/{$alert->student_id}")->assertOk()
            ->assertSee('Alertas tempranas')->assertSee('Marcar atendida')->assertSee('Registrar intervención');

        $this->from("/estudiantes/{$alert->student_id}")->post("/alertas/{$alert->id}/atender")
            ->assertRedirect("/estudiantes/{$alert->student_id}");

        $this->assertTrue($alert->fresh()->atendida);
        $this->assertDatabaseHas('audit_logs', ['accion' => 'alerta_atendida', 'auditable_id' => $alert->id]);
    }

    public function test_a_professor_without_link_cannot_attend_from_the_file(): void
    {
        $alert = Alert::where('atendida', false)->firstOrFail();
        $this->signInSeeded(Role::Profesor);

        $this->get("/estudiantes/{$alert->student_id}")->assertForbidden();
        $this->post("/alertas/{$alert->id}/atender")->assertForbidden();
        $this->assertFalse($alert->fresh()->atendida);
    }
}
