<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\CommitteeMinute;
use App\Models\CommitteeRequest;
use App\Models\RequestAttachment;
use App\Models\RequestType;
use App\Models\User;
use App\Services\RequestWorkflow;
use App\Support\Audit;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

/** #38: menores diferidos de la revisión del CRUD de solicitudes, tutorías y perfil. */
class HardeningTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_an_existing_minute_number_is_reused_instead_of_failing(): void
    {
        $coordinator = User::where('email', 'coordinacion@unal.edu.co')->firstOrFail();
        CommitteeMinute::create(['numero_acta' => '77-2026', 'fecha' => today(), 'instancia' => 'Comité asesor']);
        $request = CommitteeRequest::where('estado', 'radicada')->firstOrFail();
        $workflow = app(RequestWorkflow::class);

        $workflow->startReview($request, $coordinator);
        $workflow->decide($request->fresh(), 'aprobada', '77-2026', null, $coordinator);

        $this->assertSame(1, CommitteeMinute::where('numero_acta', '77-2026')->count());
        $this->assertSame('77-2026', $request->fresh()->minute->numero_acta);
    }

    public function test_an_array_value_that_fails_validation_does_not_break_the_next_screen(): void
    {
        $this->signInSeeded(Role::Estudiante);

        $this->from('/solicitudes/nueva')->post('/solicitudes', ['descripcion' => ['x'], 'tipo' => ['1']])
            ->assertRedirect('/solicitudes/nueva');

        $this->get('/solicitudes/nueva')->assertOk();

        $this->from('/experiencias/crear')->post('/experiencias', ['experience_type_id' => ['1'], 'nombre' => ['x']]);
        $this->get('/experiencias/crear')->assertOk();
    }

    public function test_a_very_long_file_name_is_trimmed_keeping_its_extension(): void
    {
        $this->signInSeeded(Role::Estudiante);
        $name = str_repeat('a', 300).'.pdf';

        $this->post('/solicitudes', [
            'tipo' => RequestType::where('nombre', 'Homologación de créditos')->firstOrFail()->id,
            'descripcion' => str_repeat('Solicito la homologación de créditos cursados. ', 3),
            'soportes' => [UploadedFile::fake()->create($name, 10, 'application/pdf')],
        ])->assertSessionHasNoErrors();

        $stored = RequestAttachment::latest('id')->firstOrFail()->nombre_original;
        $this->assertSame(255, mb_strlen($stored));
        $this->assertStringEndsWith('.pdf', $stored);
    }

    public function test_the_request_form_uses_the_reusable_file_component(): void
    {
        $this->signInSeeded(Role::Estudiante);

        $this->get('/solicitudes/nueva')->assertSee('name="soportes[]"', false)->assertSee('Seleccione los archivos de soporte');
    }

    public function test_changing_the_login_email_requires_the_current_password(): void
    {
        $user = $this->signInSeeded(Role::Estudiante);
        $base = ['name' => $user->name, 'telefono' => '', 'direccion' => '', 'ciudad' => ''];

        $this->put('/perfil', $base + ['email' => 'nuevo@unal.edu.co'])->assertSessionHasErrors('current_password');
        $this->put('/perfil', $base + ['email' => 'nuevo@unal.edu.co', 'current_password' => 'incorrecta'])->assertSessionHasErrors('current_password');
        $this->assertNotSame('nuevo@unal.edu.co', $user->fresh()->email);

        $this->put('/perfil', $base + ['email' => 'nuevo@unal.edu.co', 'current_password' => 'password'])->assertSessionHasNoErrors();
        $this->assertSame('nuevo@unal.edu.co', $user->fresh()->email);

        // Sin cambiar el correo no se pide la contraseña.
        $this->put('/perfil', $base + ['email' => 'nuevo@unal.edu.co', 'name' => 'Nombre Nuevo'])->assertSessionHasNoErrors();
    }

    public function test_audit_update_rolls_back_the_change_if_the_log_cannot_be_written(): void
    {
        $user = User::where('email', 'estudiante@unal.edu.co')->firstOrFail();
        $request = Request::create('/perfil', 'PUT');
        $request->setUserResolver(fn () => $user);
        $original = $user->name;

        AuditLog::creating(fn () => throw new RuntimeException('bitácora caída'));

        try {
            Audit::update($request, $user, ['name' => 'Cambio sin rastro'], 'perfil.cuenta_actualizada');
            $this->fail('Se esperaba la excepción de la bitácora.');
        } catch (RuntimeException) {
        }

        $this->assertSame($original, $user->fresh()->name);
    }

    public function test_orphan_attachments_are_cleaned_up(): void
    {
        Storage::put('soportes/999/huerfano.pdf', 'x');
        Storage::put('soportes/999/reciente.pdf', 'x');
        touch(Storage::path('soportes/999/huerfano.pdf'), now()->subDays(2)->getTimestamp());
        $kept = RequestAttachment::first()?->ruta;

        $this->artisan('soportes:limpiar --simular')->expectsOutputToContain('huerfano.pdf')->assertSuccessful();
        Storage::assertExists('soportes/999/huerfano.pdf');

        $this->artisan('soportes:limpiar')->assertSuccessful();
        Storage::assertMissing('soportes/999/huerfano.pdf');
        Storage::assertExists('soportes/999/reciente.pdf');
        if ($kept) {
            $this->assertDatabaseHas('request_attachments', ['ruta' => $kept]);
        }
    }
}
