<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\Student;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** RF-02: Coordinación crea usuarios, cambia su rol y activa o desactiva cuentas; todo queda en la bitácora. */
class AdminUserManagementTest extends TestCase
{
    use RefreshDatabase;

    private function newProfessor(array $overrides = []): array
    {
        return $overrides + [
            'name' => 'Marta Jiménez Ríos',
            'email' => 'marta.jimenez@unal.edu.co',
            'role' => 'profesor',
            'password' => 'clave-segura-1',
        ];
    }

    public function test_only_coordinacion_reaches_the_user_forms(): void
    {
        $this->seed(DatabaseSeeder::class);
        $target = User::where('email', 'profesor@unal.edu.co')->firstOrFail();

        foreach ([fn () => $this->signInSeeded(Role::Estudiante), fn () => $this->signInSeeded(Role::Profesor)] as $signIn) {
            $signIn();
            $this->get('/admin/usuarios/crear')->assertForbidden();
            $this->post('/admin/usuarios', $this->newProfessor())->assertForbidden();
            $this->get("/admin/usuarios/{$target->id}/editar")->assertForbidden();
            $this->put("/admin/usuarios/{$target->id}", ['role' => 'coordinacion'])->assertForbidden();
        }

        $this->assertSame(Role::Profesor, $target->fresh()->role);
        $this->assertDatabaseMissing('users', ['email' => 'marta.jimenez@unal.edu.co']);
    }

    public function test_the_list_offers_new_user_and_edit_links(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->signInSeeded(Role::Coordinacion);

        $this->get('/admin/usuarios')->assertOk()
            ->assertSee('Nuevo usuario')
            ->assertSee('/admin/usuarios/crear', false)
            ->assertDontSee('solo lectura');
    }

    public function test_coordinacion_creates_a_professor_with_a_hashed_password_and_audit(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = $this->signInSeeded(Role::Coordinacion);

        $this->get('/admin/usuarios/crear')->assertOk()->assertSee('Nuevo usuario');
        $this->post('/admin/usuarios', $this->newProfessor())->assertRedirect('/admin/usuarios');

        $user = User::where('email', 'marta.jimenez@unal.edu.co')->firstOrFail();
        $this->assertSame(Role::Profesor, $user->role);
        $this->assertTrue($user->active);
        $this->assertTrue(Hash::check('clave-segura-1', $user->password));
        $this->assertNotSame('clave-segura-1', $user->password);

        $log = AuditLog::where('accion', 'usuario_creado')->firstOrFail();
        $this->assertSame($admin->id, $log->user_id);
        $this->assertSame($user->id, $log->auditable_id);
        $this->assertSame('profesor', $log->valores_nuevos['role']);
        $this->assertStringNotContainsString('clave-segura-1', json_encode($log->valores_nuevos));
        $this->assertArrayNotHasKey('password', $log->valores_nuevos);

        $this->get('/admin/usuarios')->assertSee('Usuario creado correctamente.')->assertSee('marta.jimenez@unal.edu.co');
    }

    public function test_creating_a_student_also_creates_the_student_record(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->signInSeeded(Role::Coordinacion);

        $this->post('/admin/usuarios', $this->newProfessor([
            'name' => 'Laura Gómez Pardo',
            'email' => 'laura.gomez@unal.edu.co',
            'role' => 'estudiante',
            'codigo' => '1088999001',
            'documento' => '1088999001',
            'cohorte' => '2026-2',
        ]))->assertRedirect('/admin/usuarios');

        $user = User::where('email', 'laura.gomez@unal.edu.co')->firstOrFail();
        $student = Student::where('user_id', $user->id)->firstOrFail();
        $this->assertSame('1088999001', $student->codigo);
        $this->assertSame('2026-2', $student->cohorte);
        $this->assertSame('activo', $student->estado);
    }

    public function test_the_document_is_stored_canonical_and_another_format_of_a_taken_one_is_refused(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->signInSeeded(Role::Coordinacion);
        $student = ['role' => 'estudiante', 'cohorte' => '2026-2'];

        $this->post('/admin/usuarios', $this->newProfessor($student + ['email' => 'a@unal.edu.co', 'codigo' => '9000001', 'documento' => 'C.C. 1.088.999.001']))
            ->assertRedirect('/admin/usuarios');
        $this->assertSame('1088999001', Student::where('codigo', '9000001')->value('documento'));

        $this->from('/admin/usuarios/crear')
            ->post('/admin/usuarios', $this->newProfessor($student + ['email' => 'b@unal.edu.co', 'codigo' => '9000002', 'documento' => '1088999001']))
            ->assertSessionHasErrors(['documento' => 'Ya hay un estudiante con ese documento.']);
    }

    public function test_a_student_needs_code_document_and_cohort(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->signInSeeded(Role::Coordinacion);

        $this->from('/admin/usuarios/crear')
            ->post('/admin/usuarios', $this->newProfessor(['email' => 'sin.datos@unal.edu.co', 'role' => 'estudiante']))
            ->assertRedirect('/admin/usuarios/crear')
            ->assertSessionHasErrors(['codigo', 'documento', 'cohorte']);

        $this->assertDatabaseMissing('users', ['email' => 'sin.datos@unal.edu.co']);
    }

    public function test_invalid_input_keeps_what_was_typed_and_points_at_each_field(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->signInSeeded(Role::Coordinacion);
        $before = User::count();

        $this->from('/admin/usuarios/crear')
            ->post('/admin/usuarios', ['name' => '', 'email' => 'no-es-correo', 'role' => 'rector', 'password' => 'corta'])
            ->assertRedirect('/admin/usuarios/crear')
            ->assertSessionHasErrors(['name', 'email', 'role', 'password']);

        $this->from('/admin/usuarios/crear')
            ->post('/admin/usuarios', $this->newProfessor(['email' => 'COORDINACION@unal.edu.co']))
            ->assertSessionHasErrors(['email']);

        $this->get('/admin/usuarios/crear')->assertOk();
        $this->assertSame($before, User::count());
    }

    public function test_an_unknown_or_out_of_range_user_id_is_a_404(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->signInSeeded(Role::Coordinacion);

        $this->get('/admin/usuarios/999999/editar')->assertNotFound();
        $this->get('/admin/usuarios/99999999999999999999/editar')->assertNotFound();
    }

    public function test_a_role_change_is_audited_and_applies_on_the_next_request(): void
    {
        $this->seed(DatabaseSeeder::class);
        $target = User::where('email', 'profesor@unal.edu.co')->firstOrFail();
        $admin = $this->signInSeeded(Role::Coordinacion);

        $this->get("/admin/usuarios/{$target->id}/editar")->assertOk()->assertSee($target->email);
        $this->put("/admin/usuarios/{$target->id}", [
            'name' => $target->name, 'email' => $target->email, 'role' => 'coordinacion', 'active' => '1',
        ])->assertRedirect('/admin/usuarios');

        $log = AuditLog::where('accion', 'usuario_actualizado')->firstOrFail();
        $this->assertSame($admin->id, $log->user_id);
        $this->assertSame('profesor', $log->valores_anteriores['role']);
        $this->assertSame('coordinacion', $log->valores_nuevos['role']);

        // Con la sesión del propio usuario la autorización se lee de la base en cada petición.
        $this->actingAs($target->fresh())->get('/admin/usuarios')->assertOk();
    }

    public function test_a_downgraded_user_loses_admin_access_on_the_next_request(): void
    {
        $this->seed(DatabaseSeeder::class);
        $second = User::factory()->create(['role' => Role::Coordinacion, 'email' => 'otra.coordinacion@unal.edu.co']);
        $this->signInSeeded(Role::Coordinacion);

        $this->put("/admin/usuarios/{$second->id}", [
            'name' => $second->name, 'email' => $second->email, 'role' => 'profesor', 'active' => '1',
        ])->assertRedirect('/admin/usuarios');

        $this->actingAs($second->fresh())->get('/admin/usuarios')->assertForbidden();
    }

    public function test_deactivating_blocks_the_open_session_and_the_next_login(): void
    {
        $this->seed(DatabaseSeeder::class);
        $target = User::where('email', 'profesor@unal.edu.co')->firstOrFail();
        $this->signInSeeded(Role::Coordinacion);

        $this->put("/admin/usuarios/{$target->id}", [
            'name' => $target->name, 'email' => $target->email, 'role' => 'profesor',
        ])->assertRedirect('/admin/usuarios');

        $this->assertFalse($target->fresh()->active);
        $this->assertDatabaseHas('audit_logs', ['accion' => 'usuario_actualizado', 'auditable_id' => $target->id]);

        // La sesión que ya estaba abierta se cierra en la siguiente petición.
        auth()->logout();
        $this->actingAs($target->fresh())->get('/panel')->assertRedirect('/login');
        $this->assertGuest();

        $this->post('/login', ['email' => $target->email, 'password' => 'password'])->assertSessionHasErrors('email');
    }

    public function test_reactivating_lets_the_user_in_again(): void
    {
        $this->seed(DatabaseSeeder::class);
        $target = User::where('email', 'profesor@unal.edu.co')->firstOrFail();
        $target->forceFill(['active' => false])->save();
        $this->signInSeeded(Role::Coordinacion);

        $this->put("/admin/usuarios/{$target->id}", [
            'name' => $target->name, 'email' => $target->email, 'role' => 'profesor', 'active' => '1',
        ])->assertRedirect('/admin/usuarios');
        auth()->logout();

        $this->post('/login', ['email' => $target->email, 'password' => 'password'])->assertRedirect('/panel');
    }

    public function test_a_blank_password_keeps_the_old_one_and_a_new_one_is_hashed_and_audited_without_its_value(): void
    {
        $this->seed(DatabaseSeeder::class);
        $target = User::where('email', 'profesor@unal.edu.co')->firstOrFail();
        $before = $target->password;
        $this->signInSeeded(Role::Coordinacion);
        $payload = ['name' => $target->name, 'email' => $target->email, 'role' => 'profesor', 'active' => '1'];

        $this->put("/admin/usuarios/{$target->id}", $payload + ['password' => ''])->assertRedirect('/admin/usuarios');
        $this->assertSame($before, $target->fresh()->password);

        $this->put("/admin/usuarios/{$target->id}", $payload + ['password' => 'nueva-clave-77'])->assertRedirect('/admin/usuarios');
        $this->assertTrue(Hash::check('nueva-clave-77', $target->fresh()->password));
        $log = AuditLog::where('accion', 'usuario_contrasena_restablecida')->firstOrFail();
        $this->assertStringNotContainsString('nueva-clave-77', json_encode([$log->valores_anteriores, $log->valores_nuevos]));
    }

    public function test_nobody_can_change_their_own_role_or_deactivate_themselves(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = $this->signInSeeded(Role::Coordinacion);

        $this->from("/admin/usuarios/{$admin->id}/editar")
            ->put("/admin/usuarios/{$admin->id}", ['name' => $admin->name, 'email' => $admin->email, 'role' => 'profesor', 'active' => '1'])
            ->assertSessionHasErrors('role');
        $this->from("/admin/usuarios/{$admin->id}/editar")
            ->put("/admin/usuarios/{$admin->id}", ['name' => $admin->name, 'email' => $admin->email, 'role' => 'coordinacion'])
            ->assertSessionHasErrors('active');

        $fresh = $admin->fresh();
        $this->assertSame(Role::Coordinacion, $fresh->role);
        $this->assertTrue($fresh->active);
    }

    public function test_the_own_name_and_email_can_still_be_edited(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = $this->signInSeeded(Role::Coordinacion);

        $this->put("/admin/usuarios/{$admin->id}", ['name' => 'Ana Ruiz Castaño', 'email' => $admin->email, 'role' => 'coordinacion', 'active' => '1'])
            ->assertRedirect('/admin/usuarios');
        $this->assertSame('Ana Ruiz Castaño', $admin->fresh()->name);
    }

    public function test_switching_to_student_needs_an_existing_student_record(): void
    {
        $this->seed(DatabaseSeeder::class);
        $target = User::where('email', 'profesor@unal.edu.co')->firstOrFail();
        $this->signInSeeded(Role::Coordinacion);

        $this->from("/admin/usuarios/{$target->id}/editar")
            ->put("/admin/usuarios/{$target->id}", ['name' => $target->name, 'email' => $target->email, 'role' => 'estudiante', 'active' => '1'])
            ->assertSessionHasErrors('role');
        $this->assertSame(Role::Profesor, $target->fresh()->role);
    }

    public function test_the_email_can_be_kept_but_not_taken_from_another_account(): void
    {
        $this->seed(DatabaseSeeder::class);
        $target = User::where('email', 'profesor@unal.edu.co')->firstOrFail();
        $this->signInSeeded(Role::Coordinacion);

        $this->from("/admin/usuarios/{$target->id}/editar")
            ->put("/admin/usuarios/{$target->id}", ['name' => $target->name, 'email' => 'estudiante@unal.edu.co', 'role' => 'profesor', 'active' => '1'])
            ->assertSessionHasErrors('email');
    }
}
