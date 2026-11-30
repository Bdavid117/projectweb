<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\CommitteeRequest;
use App\Support\Notifications;
use Carbon\Carbon;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NotificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_sent_to_login(): void
    {
        $this->getJson('/notificaciones')->assertUnauthorized();
    }

    public function test_coordination_gets_pending_requests_and_experiences(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->signInSeeded(Role::Coordinacion);

        $response = $this->getJson('/notificaciones')->assertOk();

        $this->assertGreaterThan(0, $response->json('count'));
        $this->assertStringContainsString('sin decisión', $response->json('html'));
    }

    public function test_a_professor_gets_open_alerts_of_tutored_students_only(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->signInSeededTutor();

        $this->getJson('/notificaciones')->assertOk()->assertJsonPath('count', fn ($count) => $count > 0);
    }

    public function test_student_sees_the_state_of_their_own_requests_and_a_professor_without_tutored_students_gets_none(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->signInSeeded(Role::Estudiante);
        $this->getJson('/notificaciones')->assertOk()->assertJsonPath('count', 1);

        $this->signInSeeded(Role::Profesor);
        $this->getJson('/notificaciones')->assertOk()->assertJsonPath('count', 0)
            ->assertJsonPath('html', fn ($html) => str_contains($html, 'No tiene notificaciones pendientes.'));
    }

    public function test_the_bell_arrives_already_filled_so_no_page_has_to_ask_for_it(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->signInSeeded(Role::Estudiante);

        $list = trim($this->getJson('/notificaciones')->json('html'));
        $page = $this->get('/perfil')->getContent();

        // El número y la lista viajan en la propia página; el navegador ya no pide /notificaciones al cargar.
        $this->assertMatchesRegularExpression("/x-data=\"notifications\\('[^']*\\/notificaciones', 1\\)\"/", $page);
        $this->assertStringContainsString($list, $page);
        $this->assertStringNotContainsString('Cargando…', $page);
    }

    /** El número era `count($lista)` y la lista tiene tope 5: con 40 solicitudes sin decisión la campana decía «5». */
    public function test_the_badge_counts_everything_pending_not_just_the_five_shown(): void
    {
        $this->seed(DatabaseSeeder::class);
        $template = CommitteeRequest::where('estado', '!=', 'con_decision')->orderBy('id')->firstOrFail();
        for ($i = 0; $i < 9; $i++) {
            $template->replicate()->save();
        }
        $coordination = $this->signInSeeded(Role::Coordinacion);
        $total = Notifications::total($coordination);

        $this->assertGreaterThanOrEqual(10, $total);
        $this->assertCount(5, Notifications::for($coordination));

        $page = $this->get('/panel')->getContent();
        $this->assertMatchesRegularExpression("/x-data=\"notifications\\('[^']*\\/notificaciones', {$total}\\)\"/", $page);
        $this->assertStringContainsString('más pendientes', $page, 'La lista dice cuántos faltan por mostrar.');
        $this->getJson('/notificaciones')->assertOk()->assertJsonPath('count', $total);
    }

    /** Sin «leído/no leído», cada solicitud ya decidida mantenía la campana del estudiante encendida para siempre. */
    public function test_the_student_bell_keeps_what_needs_attention_or_is_recent_and_drops_old_decided_requests(): void
    {
        $this->seed(DatabaseSeeder::class);
        Carbon::setTestNow('2026-11-20 10:00:00');
        $student = $this->signInSeeded(Role::Estudiante);
        $mine = CommitteeRequest::where('student_id', $student->student->id)->get();
        $this->assertGreaterThan(0, $mine->count());
        $decided = $mine->firstWhere('estado', 'con_decision') ?? $mine->first()->forceFill(['estado' => 'con_decision', 'decision' => 'aprobada']);
        $decided->save();

        CommitteeRequest::whereKey($decided->id)->update(['updated_at' => '2026-09-01 10:00:00']);
        $old = collect(Notifications::for($student))->pluck('url');
        $this->assertFalse($old->contains(route('requests.show', $decided)), 'Decidida hace casi tres meses: ya no es una novedad.');

        CommitteeRequest::whereKey($decided->id)->update(['updated_at' => '2026-11-18 10:00:00']);
        $recent = collect(Notifications::for($student))->pluck('url');
        $this->assertTrue($recent->contains(route('requests.show', $decided)), 'Decidida hace dos días: se avisa.');
        Carbon::setTestNow();
    }

    public function test_the_bell_hides_its_badge_when_there_is_nothing_pending(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->signInSeeded(Role::Profesor);

        $page = $this->get('/panel')->getContent();

        $this->assertMatchesRegularExpression("/x-data=\"notifications\\('[^']*\\/notificaciones', 0\\)\"/", $page);
        $this->assertStringContainsString('No tiene notificaciones pendientes.', $page);
        $this->assertMatchesRegularExpression('/x-text="count"\s+style="display: none"/', $page);
    }

    public function test_topbar_exposes_working_menus_and_the_brand_logo(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->signInSeeded(Role::Estudiante);

        $this->get('/perfil')
            ->assertSee('aria-label="Abrir el menú de navegación"', false)
            ->assertSee('<span class="sr-only">Notificaciones</span>', false)
            ->assertSee('<span class="sr-only">Menú de usuario de</span>', false)
            ->assertDontSee('aria-label="Notificaciones"', false)
            ->assertDontSee('aria-label="Menú de usuario"', false)
            ->assertSee('Mi perfil')
            ->assertSee('href="/favicon.svg"', false);
    }
}
