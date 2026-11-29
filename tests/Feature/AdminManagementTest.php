<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\School;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** #37: gestión de usuarios y roles, catálogos y bitácora desde Administración. */
class AdminManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_coordinacion_creates_a_user_and_it_is_audited(): void
    {
        $this->signInSeeded(Role::Coordinacion);

        $this->get('/admin/usuarios/crear')->assertOk()->assertSee('Crear usuario');

        $this->post('/admin/usuarios', [
            'name' => 'Laura Restrepo',
            'email' => '  LRestrepo@unal.edu.co ',
            'role' => 'profesor',
            'active' => '1',
            'password' => 'clave1234',
            'password_confirmation' => 'clave1234',
        ])->assertRedirect('/admin/usuarios')->assertSessionHasNoErrors();

        $created = User::where('email', 'lrestrepo@unal.edu.co')->firstOrFail();
        $this->assertSame(Role::Profesor, $created->role);
        $this->assertTrue($created->active);
        $this->assertTrue(Hash::check('clave1234', $created->password));
        $this->assertDatabaseHas('audit_logs', ['accion' => 'usuario.creado', 'auditable_id' => $created->id]);
    }

    public function test_user_creation_is_validated_on_the_server(): void
    {
        $this->signInSeeded(Role::Coordinacion);

        $this->post('/admin/usuarios', [
            'name' => 'A',
            'email' => 'estudiante@unal.edu.co',
            'role' => 'superadmin',
            'password' => 'corta',
            'password_confirmation' => 'otra',
        ])->assertSessionHasErrors(['name', 'email', 'role', 'password']);

        $this->assertDatabaseMissing('users', ['name' => 'A']);
    }

    public function test_changing_the_role_applies_on_the_next_request(): void
    {
        $this->signInSeeded(Role::Coordinacion);
        $student = User::where('email', 'estudiante@unal.edu.co')->firstOrFail();

        $this->put("/admin/usuarios/{$student->id}", [
            'name' => $student->name,
            'email' => $student->email,
            'role' => 'profesor',
            'active' => '1',
        ])->assertRedirect('/admin/usuarios')->assertSessionHasNoErrors();

        $this->assertSame(Role::Profesor, $student->fresh()->role);
        $this->assertDatabaseHas('audit_logs', ['accion' => 'usuario.actualizado', 'auditable_id' => $student->id]);

        $this->actingAs($student->fresh());
        $this->get('/mis-asesorias')->assertOk();
        $this->get('/perfil')->assertForbidden();
    }

    public function test_deactivating_a_user_ends_their_open_session(): void
    {
        $professor = User::where('email', 'profesor@unal.edu.co')->firstOrFail();
        $this->actingAs($professor)->get('/panel')->assertOk();

        $professor->update(['active' => false]);

        $this->actingAs($professor->fresh())->get('/panel')
            ->assertRedirect(route('login.show'))
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_coordinacion_cannot_demote_or_deactivate_itself(): void
    {
        $me = $this->signInSeeded(Role::Coordinacion);

        $this->put("/admin/usuarios/{$me->id}", [
            'name' => $me->name,
            'email' => $me->email,
            'role' => 'profesor',
            'active' => '0',
        ])->assertSessionHasErrors(['role', 'active']);

        $this->assertSame(Role::Coordinacion, $me->fresh()->role);
        $this->assertTrue($me->fresh()->active);
    }

    public function test_other_roles_cannot_manage_users_or_catalogs(): void
    {
        $this->signInSeeded(Role::Profesor);
        $target = User::where('email', 'estudiante@unal.edu.co')->firstOrFail();

        $this->get('/admin/usuarios/crear')->assertForbidden();
        $this->post('/admin/usuarios', ['name' => 'X'])->assertForbidden();
        $this->put("/admin/usuarios/{$target->id}", ['role' => 'coordinacion'])->assertForbidden();
        $this->post('/admin/catalogos/colegios', ['nombre' => 'X', 'caracter' => 'publico'])->assertForbidden();
        $this->assertSame(Role::Estudiante, $target->fresh()->role);
    }

    public function test_catalog_crud_with_validation_and_audit(): void
    {
        $this->signInSeeded(Role::Coordinacion);

        $this->get('/admin/catalogos/colegios/crear')->assertOk();
        $this->post('/admin/catalogos/colegios', ['nombre' => 'Colegio Santa Inés', 'caracter' => 'privado', 'municipio' => 'Villamaría'])
            ->assertSessionHasNoErrors();
        $school = School::where('nombre', 'Colegio Santa Inés')->firstOrFail();
        $this->assertDatabaseHas('audit_logs', ['accion' => 'catalogo.creado', 'auditable_id' => $school->id]);

        $this->post('/admin/catalogos/colegios', ['nombre' => '', 'caracter' => 'mixto'])->assertSessionHasErrors(['nombre', 'caracter']);
        $this->post('/admin/catalogos/periodos', ['codigo' => '2027-3', 'fecha_inicio' => '2027-08-01', 'fecha_fin' => '2027-07-01'])
            ->assertSessionHasErrors(['codigo', 'fecha_fin']);
        $this->post('/admin/catalogos/empresas', ['nombre' => 'Otra', 'nit' => '900123456-1'])->assertSessionHasErrors('nit');

        $this->get("/admin/catalogos/colegios/{$school->id}/editar")->assertOk()->assertSee('Colegio Santa Inés');
        $this->put("/admin/catalogos/colegios/{$school->id}", ['nombre' => 'Colegio Santa Inés', 'caracter' => 'publico', 'municipio' => ''])
            ->assertSessionHasNoErrors();
        $this->assertSame('publico', $school->fresh()->caracter);
        $this->assertNull($school->fresh()->municipio);

        $this->delete("/admin/catalogos/colegios/{$school->id}")->assertSessionHasNoErrors();
        $this->assertModelMissing($school);
        $this->assertDatabaseHas('audit_logs', ['accion' => 'catalogo.eliminado', 'auditable_id' => $school->id]);
    }

    public function test_a_catalog_entry_in_use_cannot_be_deleted(): void
    {
        $this->signInSeeded(Role::Coordinacion);
        $company = Company::whereHas('internships')->first() ?? Company::firstOrFail();
        $school = School::whereHas('admissionProfiles')->firstOrFail();

        $this->delete("/admin/catalogos/colegios/{$school->id}")->assertSessionHasErrors('catalogo');
        $this->assertModelExists($school);

        if ($company->internships()->exists()) {
            $this->delete("/admin/catalogos/empresas/{$company->id}")->assertSessionHasErrors('catalogo');
            $this->assertModelExists($company);
        }
    }

    public function test_unknown_catalog_is_not_found(): void
    {
        $this->signInSeeded(Role::Coordinacion);

        $this->get('/admin/catalogos/usuarios/crear')->assertNotFound();
    }

    public function test_audit_screen_lists_audit_logs_and_filters_them(): void
    {
        $this->signInSeeded(Role::Coordinacion);
        $this->post('/admin/catalogos/colegios', ['nombre' => 'Colegio Bitácora', 'caracter' => 'publico']);

        $this->get('/admin/bitacora')->assertOk()->assertSee('Agregó al catálogo')->assertSee('Colegio Bitácora');
        $this->get('/admin/bitacora?grupo=usuario')->assertOk()->assertDontSee('Agregó al catálogo');
        $this->get('/admin/bitacora?fuente=solicitudes')->assertOk()->assertSee('Estados de solicitudes');
        $this->get('/admin/bitacora?grupo[]=x&q[]=y')->assertOk();
        $this->assertGreaterThan(0, AuditLog::count());
    }
}
