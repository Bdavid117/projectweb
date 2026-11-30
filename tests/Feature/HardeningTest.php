<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\CommitteeMinute;
use App\Models\CommitteeRequest;
use App\Models\RequestType;
use App\Models\User;
use App\Services\RequestWorkflow;
use App\Support\Audit;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\Concerns\CreatesStudents;
use Tests\TestCase;

/** Endurecimientos menores de la issue #38: carreras, entradas raras, nombres largos, contraseña al cambiar el correo y bitácora atómica. */
class HardeningTest extends TestCase
{
    use CreatesStudents;
    use RefreshDatabase;

    /**
     * Guarda de regresión. Laravel 10.50 ya hace que `firstOrCreate` delegue en `createOrFirst` (a prueba de carreras); la issue #38
     * lo describía contra una versión anterior. Esta prueba impide perder esa protección si algún día se cambia por «buscar y luego
     * insertar» o se actualiza el framework de una forma que la quite.
     */
    public function test_two_decisions_racing_for_the_same_new_minute_do_not_crash_the_second(): void
    {
        $student = $this->makeStudent();
        $type = RequestType::create(['nombre' => 'Reingreso al programa']);
        $coordinator = User::factory()->create(['role' => Role::Coordinacion]);
        $workflow = new RequestWorkflow;
        $request = $workflow->file($student, $type, $this->makeTerm(), str_repeat('Motivo. ', 10), [], $student->user);
        $workflow->startReview($request, $coordinator);

        // La otra decisión «gana la carrera»: justo después de la búsqueda de esta, y antes de que intente crearla, la otra ya
        // dejó la misma acta (fuera del savepoint de createOrFirst, como una transacción ajena ya confirmada).
        $raced = false;
        DB::listen(function ($query) use (&$raced) {
            if (! $raced && str_starts_with($query->sql, 'select') && str_contains($query->sql, 'from "committee_minutes"')) {
                $raced = true;
                DB::table('committee_minutes')->insert(['numero_acta' => '77-2026', 'fecha' => now()->toDateString(), 'instancia' => 'Comité asesor', 'created_at' => now(), 'updated_at' => now()]);
            }
        });

        $workflow->decide($request, 'aprobada', '77-2026', 'Procede.', $coordinator);

        $this->assertTrue($raced, 'La prueba debe haber provocado la colisión.');
        $this->assertSame(1, CommitteeMinute::where('numero_acta', '77-2026')->count());
        $this->assertSame('con_decision', $request->fresh()->estado);
        $this->assertSame(CommitteeMinute::where('numero_acta', '77-2026')->value('id'), $request->fresh()->minute_id);
    }

    public function test_an_existing_minute_is_reused_without_provoking_a_collision(): void
    {
        $student = $this->makeStudent();
        $type = RequestType::create(['nombre' => 'Reingreso al programa']);
        $coordinator = User::factory()->create(['role' => Role::Coordinacion]);
        $workflow = new RequestWorkflow;
        $minute = CommitteeMinute::create(['numero_acta' => '5-2026', 'fecha' => today(), 'instancia' => 'Comité asesor']);
        $request = $workflow->file($student, $type, $this->makeTerm(), str_repeat('Motivo. ', 10), [], $student->user);
        $workflow->startReview($request, $coordinator);

        $workflow->decide($request, 'rechazada', '5-2026', null, $coordinator);

        $this->assertSame($minute->id, $request->fresh()->minute_id);
        $this->assertSame(1, CommitteeMinute::count());
    }

    public function test_a_value_sent_as_an_array_does_not_break_the_next_screen(): void
    {
        $this->seed(DatabaseSeeder::class);
        Storage::fake();
        $this->signInSeeded(Role::Estudiante);

        $this->from('/solicitudes/nueva')->post('/solicitudes', ['tipo' => ['1'], 'descripcion' => ['x']])
            ->assertRedirect('/solicitudes/nueva')->assertSessionHasErrors(['tipo', 'descripcion']);
        $this->get('/solicitudes/nueva')->assertOk();

        $this->from('/perfil')->put('/perfil/ingreso', ['school_id' => ['1'], 'puntaje_saber11' => ['a'], 'hobby_formal' => ['b']])
            ->assertRedirect('/perfil');
        $this->get('/perfil')->assertOk();

        $this->from('/perfil')->put('/perfil', ['name' => ['x'], 'email' => ['y'], 'telefono' => ['3']])->assertRedirect('/perfil');
        $this->get('/perfil')->assertOk();
    }

    public function test_arrays_in_admin_forms_do_not_break_them_either(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->signInSeeded(Role::Coordinacion);

        $this->from('/admin/usuarios/crear')->post('/admin/usuarios', ['name' => ['a'], 'email' => ['b'], 'role' => ['c'], 'password' => ['d']])->assertRedirect('/admin/usuarios/crear');
        $this->get('/admin/usuarios/crear')->assertOk();

        $this->from('/admin/catalogos/colegios/crear')->post('/admin/catalogos/colegios', ['nombre' => ['a'], 'caracter' => ['b']])->assertRedirect('/admin/catalogos/colegios/crear');
        $this->get('/admin/catalogos/colegios/crear')->assertOk();
    }

    public function test_a_very_long_file_name_is_shortened_keeping_its_extension(): void
    {
        $this->assertSame('documento.pdf', RequestWorkflow::storedName('documento.pdf'));
        $this->assertSame('soporte.pdf', RequestWorkflow::storedName('C:\\Users\\yo\\Desktop\\soporte.pdf'));

        $long = str_repeat('a', 400).'.pdf';
        $short = RequestWorkflow::storedName($long);
        $this->assertSame(255, mb_strlen($short));
        $this->assertStringEndsWith('.pdf', $short);

        $this->assertSame(255, mb_strlen(RequestWorkflow::storedName(str_repeat('ñ', 300).'.png')));
        $this->assertLessThanOrEqual(255, mb_strlen(RequestWorkflow::storedName(str_repeat('b', 300))));
    }

    public function test_filing_with_a_300_character_file_name_works(): void
    {
        $this->seed(DatabaseSeeder::class);
        Storage::fake();
        $this->signInSeeded(Role::Estudiante);
        $type = RequestType::where('nombre', 'Homologación de créditos')->firstOrFail();

        $this->post('/solicitudes', [
            'tipo' => $type->id,
            'descripcion' => str_repeat('Solicito la homologación de créditos cursados. ', 3),
            'soportes' => [UploadedFile::fake()->create(str_repeat('s', 296).'.pdf', 50, 'application/pdf')],
        ])->assertSessionHasNoErrors();

        $request = CommitteeRequest::latest('id')->firstOrFail();
        $this->assertLessThanOrEqual(255, mb_strlen($request->attachments->first()->nombre_original));
        $this->assertStringEndsWith('.pdf', $request->attachments->first()->nombre_original);
    }

    public function test_changing_the_email_requires_the_current_password(): void
    {
        $this->seed(DatabaseSeeder::class);
        $user = $this->signInSeeded(Role::Estudiante);
        $payload = ['name' => $user->name, 'email' => 'nuevo.correo@unal.edu.co'];

        $this->get('/perfil')->assertOk()->assertSee('Contraseña actual');

        $this->from('/perfil')->put('/perfil', $payload)->assertSessionHasErrors(['current_password' => 'Para cambiar su correo escriba su contraseña actual.']);
        $this->from('/perfil')->put('/perfil', $payload + ['current_password' => 'incorrecta'])->assertSessionHasErrors(['current_password' => 'La contraseña actual no es correcta.']);
        $this->assertSame('estudiante@unal.edu.co', $user->fresh()->email);

        $this->put('/perfil', $payload + ['current_password' => 'password'])->assertRedirect('/perfil')->assertSessionHasNoErrors();
        $this->assertSame('nuevo.correo@unal.edu.co', $user->fresh()->email);
        $this->assertTrue(AuditLog::where('accion', 'perfil.cuenta_actualizada')->exists());
        $this->assertStringNotContainsString('password', json_encode(AuditLog::where('accion', 'perfil.cuenta_actualizada')->get()->toArray()));
    }

    public function test_the_password_is_not_asked_for_when_the_email_does_not_change_and_is_never_sent_back(): void
    {
        $this->seed(DatabaseSeeder::class);
        $user = $this->signInSeeded(Role::Estudiante);

        $this->put('/perfil', ['name' => 'Nombre Nuevo Apellido', 'email' => $user->email])->assertRedirect('/perfil')->assertSessionHasNoErrors();
        $this->assertSame('Nombre Nuevo Apellido', $user->fresh()->name);

        // Mayúsculas y espacios en el mismo correo no cuentan como un cambio.
        $this->put('/perfil', ['name' => 'Nombre Nuevo Apellido', 'email' => '  ESTUDIANTE@unal.edu.co '])->assertSessionHasNoErrors();

        $this->from('/perfil')->put('/perfil', ['name' => 'X Y', 'email' => 'otro.correo@unal.edu.co', 'current_password' => 'incorrecta']);
        $this->get('/perfil')->assertDontSee('value="incorrecta"', false);
    }

    public function test_a_failing_audit_rolls_back_the_change_it_describes(): void
    {
        $this->seed(DatabaseSeeder::class);
        $user = $this->signInSeeded(Role::Estudiante);
        $student = $user->student;
        $request = Request::create('/perfil', 'PUT');
        $request->setUserResolver(fn () => $user);

        AuditLog::creating(function () {
            throw new RuntimeException('falló la bitácora');
        });

        try {
            Audit::update($request, $student, ['ciudad' => 'Ciudad que no debe quedar'], 'perfil.actualizado');
            $this->fail('Debía propagar el fallo de la bitácora.');
        } catch (RuntimeException $e) {
            $this->assertSame('falló la bitácora', $e->getMessage());
        }

        $this->assertNotSame('Ciudad que no debe quedar', $student->fresh()->ciudad);
        $this->assertSame(0, AuditLog::count());
    }

    public function test_the_excel_upload_buttons_now_lead_to_the_imports_screen(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->signInSeeded(Role::Coordinacion);

        $this->main('/estudiantes')->assertSee('Cargar Excel')->assertSee('/admin/cargas', false)->assertDontSee('Aún no disponible');
        $this->main('/panel')->assertSee('Cargar Excel')->assertSee('/admin/cargas', false)->assertDontSee('Aún no disponible');

        $this->signInSeededTutor();
        $this->main('/estudiantes')->assertDontSee('Aún no disponible')->assertDontSee('/admin/cargas', false);
    }
}
