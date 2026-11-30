<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AcademicTerm;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\ExperienceType;
use App\Models\RequestType;
use App\Models\School;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Catálogos editables (periodos, tipos de solicitud y de experiencia, colegios y empresas): alta, edición y baja con bitácora. */
class CatalogManagementTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->signInSeeded(Role::Coordinacion);
    }

    public function test_the_index_offers_new_and_edit_actions_for_every_catalog(): void
    {
        $this->admin();
        $school = School::firstOrFail();

        $this->get('/admin/catalogos')->assertOk()
            ->assertDontSee('Solo lectura por ahora')
            ->assertSee('/admin/catalogos/periodos/crear', false)
            ->assertSee('/admin/catalogos/tipos-solicitud/crear', false)
            ->assertSee('/admin/catalogos/tipos-experiencia/crear', false)
            ->assertSee('/admin/catalogos/colegios/crear', false)
            ->assertSee('/admin/catalogos/empresas/crear', false)
            ->assertSee("/admin/catalogos/colegios/{$school->id}/editar", false);
    }

    public function test_only_coordinacion_manages_catalogs(): void
    {
        $this->seed(DatabaseSeeder::class);
        $school = School::firstOrFail();

        foreach ([Role::Estudiante, Role::Profesor] as $role) {
            $this->signInSeeded($role);
            $this->get('/admin/catalogos/colegios/crear')->assertForbidden();
            $this->post('/admin/catalogos/colegios', ['nombre' => 'X', 'caracter' => 'publico'])->assertForbidden();
            $this->get("/admin/catalogos/colegios/{$school->id}/editar")->assertForbidden();
            $this->put("/admin/catalogos/colegios/{$school->id}", ['nombre' => 'X', 'caracter' => 'publico'])->assertForbidden();
            $this->delete("/admin/catalogos/colegios/{$school->id}")->assertForbidden();
        }

        $this->assertDatabaseMissing('schools', ['nombre' => 'X']);
        $this->assertDatabaseHas('schools', ['id' => $school->id]);
    }

    public function test_an_unknown_catalog_or_record_is_a_404(): void
    {
        $this->admin();

        $this->get('/admin/catalogos/inventado/crear')->assertNotFound();
        $this->get('/admin/catalogos/colegios/999999/editar')->assertNotFound();
        $this->get('/admin/catalogos/colegios/99999999999999999999/editar')->assertNotFound();
        $this->delete('/admin/catalogos/colegios/999999')->assertNotFound();
    }

    public function test_a_school_is_created_edited_and_deleted_with_its_trail(): void
    {
        $this->admin();

        $this->get('/admin/catalogos/colegios/crear')->assertOk()->assertSee('Nuevo colegio');
        $this->post('/admin/catalogos/colegios', ['nombre' => 'Colegio San Luis', 'caracter' => 'privado', 'municipio' => 'Chinchiná'])->assertRedirect('/admin/catalogos');

        $school = School::where('nombre', 'Colegio San Luis')->firstOrFail();
        $this->assertSame('privado', $school->caracter);
        $this->assertSame(1, AuditLog::where('accion', 'catalogo_creado')->where('auditable_id', $school->id)->count());

        $this->get("/admin/catalogos/colegios/{$school->id}/editar")->assertOk()->assertSee('Colegio San Luis');
        $this->put("/admin/catalogos/colegios/{$school->id}", ['nombre' => 'Colegio San Luis Gonzaga', 'caracter' => 'publico', 'municipio' => 'Chinchiná'])->assertRedirect('/admin/catalogos');
        $log = AuditLog::where('accion', 'catalogo_actualizado')->firstOrFail();
        $this->assertSame('Colegio San Luis', $log->valores_anteriores['nombre']);
        $this->assertSame('Colegio San Luis Gonzaga', $log->valores_nuevos['nombre']);
        $this->assertSame('publico', $log->valores_nuevos['caracter']);

        $this->delete("/admin/catalogos/colegios/{$school->id}")->assertRedirect('/admin/catalogos')->assertSessionHas('status');
        $this->assertDatabaseMissing('schools', ['id' => $school->id]);
        $this->assertSame(1, AuditLog::where('accion', 'catalogo_eliminado')->count());
    }

    public function test_a_term_needs_its_code_in_format_and_a_valid_range_and_no_duplicates(): void
    {
        $this->admin();

        $this->post('/admin/catalogos/periodos', ['codigo' => '2031-1', 'fecha_inicio' => '2031-02-01', 'fecha_fin' => '2031-06-15'])->assertRedirect('/admin/catalogos');
        $this->assertDatabaseHas('academic_terms', ['codigo' => '2031-1']);

        $this->from('/admin/catalogos/periodos/crear')->post('/admin/catalogos/periodos', ['codigo' => '2031-1', 'fecha_inicio' => '2031-02-01', 'fecha_fin' => '2031-06-15'])
            ->assertSessionHasErrors(['codigo' => 'Ya existe un registro con el código indicado.']);
        $this->from('/admin/catalogos/periodos/crear')->post('/admin/catalogos/periodos', ['codigo' => '2031-3', 'fecha_inicio' => '2031-08-01', 'fecha_fin' => '2031-07-01'])
            ->assertSessionHasErrors(['codigo', 'fecha_fin']);
        $this->from('/admin/catalogos/periodos/crear')->post('/admin/catalogos/periodos', [])->assertSessionHasErrors(['codigo', 'fecha_inicio', 'fecha_fin']);
        $this->from('/admin/catalogos/periodos/crear')->post('/admin/catalogos/periodos', ['codigo' => ['x'], 'fecha_inicio' => 'ayer', 'fecha_fin' => ['y']])->assertSessionHasErrors(['codigo', 'fecha_inicio', 'fecha_fin']);

        $term = AcademicTerm::where('codigo', '2031-1')->firstOrFail();
        $this->put("/admin/catalogos/periodos/{$term->id}", ['codigo' => '2031-1', 'fecha_inicio' => '2031-02-02', 'fecha_fin' => '2031-06-15'])->assertRedirect('/admin/catalogos');
        $this->assertSame('2031-02-02', $term->fresh()->fecha_inicio->format('Y-m-d'));
    }

    public function test_request_and_experience_types_keep_their_names_unique(): void
    {
        $this->admin();

        $this->post('/admin/catalogos/tipos-solicitud', ['nombre' => 'Aplazamiento de matrícula', 'descripcion' => 'Pide aplazar la matrícula.'])->assertRedirect('/admin/catalogos');
        $this->assertDatabaseHas('request_types', ['nombre' => 'Aplazamiento de matrícula']);
        $this->from('/admin/catalogos/tipos-solicitud/crear')->post('/admin/catalogos/tipos-solicitud', ['nombre' => 'Aplazamiento de matrícula'])->assertSessionHasErrors('nombre');

        $this->post('/admin/catalogos/tipos-experiencia', ['nombre' => 'Hackathon', 'categoria' => 'Eventos y publicaciones'])->assertRedirect('/admin/catalogos');
        $this->assertDatabaseHas('experience_types', ['nombre' => 'Hackathon', 'categoria' => 'Eventos y publicaciones']);
        $this->from('/admin/catalogos/tipos-experiencia/crear')->post('/admin/catalogos/tipos-experiencia', ['nombre' => 'Otro', 'categoria' => 'Inventada'])->assertSessionHasErrors('categoria');
    }

    public function test_a_company_keeps_its_tax_id_unique_and_its_size_from_the_list(): void
    {
        $this->admin();

        $this->post('/admin/catalogos/empresas', ['nombre' => 'Nube Andina S.A.S.', 'nit' => '900777888-1', 'sector' => 'Tecnología', 'tamano' => 'Pequeña', 'ciudad' => 'Manizales'])->assertRedirect('/admin/catalogos');
        $this->from('/admin/catalogos/empresas/crear')->post('/admin/catalogos/empresas', ['nombre' => 'Otra', 'nit' => '900777888-1'])->assertSessionHasErrors('nit');
        $this->from('/admin/catalogos/empresas/crear')->post('/admin/catalogos/empresas', ['nombre' => 'Otra', 'tamano' => 'Gigante'])->assertSessionHasErrors('tamano');

        $company = Company::where('nit', '900777888-1')->firstOrFail();
        $this->put("/admin/catalogos/empresas/{$company->id}", ['nombre' => 'Nube Andina S.A.S.', 'nit' => '900777888-1', 'tamano' => 'Mediana'])->assertRedirect('/admin/catalogos');
        $this->assertSame('Mediana', $company->fresh()->tamano);
    }

    public function test_a_record_in_use_cannot_be_deleted_and_nothing_breaks(): void
    {
        $this->admin();
        $used = RequestType::whereHas('requests')->firstOrFail();
        $count = RequestType::count();

        $this->delete("/admin/catalogos/tipos-solicitud/{$used->id}")
            ->assertRedirect('/admin/catalogos')
            ->assertSessionHas('error', 'No se puede eliminar «'.$used->nombre.'» porque ya se usa en otros registros.');

        $this->assertSame($count, RequestType::count());
        $this->assertSame(0, AuditLog::where('accion', 'catalogo_eliminado')->count());
        $this->get('/admin/catalogos')->assertOk()->assertSee('No se puede eliminar');
    }

    public function test_an_unused_record_can_be_deleted(): void
    {
        $this->admin();
        $type = ExperienceType::create(['nombre' => 'Tipo sin uso', 'categoria' => 'Programa']);

        $this->delete("/admin/catalogos/tipos-experiencia/{$type->id}")->assertRedirect('/admin/catalogos');

        $this->assertDatabaseMissing('experience_types', ['id' => $type->id]);
    }

    public function test_text_is_escaped_and_long_text_is_rejected(): void
    {
        $this->admin();

        $this->post('/admin/catalogos/colegios', ['nombre' => '<script>alert(1)</script>', 'caracter' => 'publico'])->assertRedirect('/admin/catalogos');
        $this->get('/admin/catalogos')->assertDontSee('<script>alert(1)</script>', false)->assertSee('&lt;script&gt;', false);

        $this->from('/admin/catalogos/colegios/crear')->post('/admin/catalogos/colegios', ['nombre' => str_repeat('a', 256), 'caracter' => 'publico'])->assertSessionHasErrors('nombre');
    }

    public function test_the_trail_names_catalog_records(): void
    {
        $this->admin();
        $this->post('/admin/catalogos/colegios', ['nombre' => 'Colegio Bitácora', 'caracter' => 'publico']);
        $school = School::where('nombre', 'Colegio Bitácora')->firstOrFail();

        $this->get('/admin/bitacora?tipo=colegio&registro='.$school->id)->assertOk()->assertSee('Colegio #'.$school->id)->assertSee('Catálogo creado');
    }
}
