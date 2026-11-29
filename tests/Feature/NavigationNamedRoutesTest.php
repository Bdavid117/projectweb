<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Support\Navigation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class NavigationNamedRoutesTest extends TestCase
{
    public function test_every_menu_link_of_every_role_resolves_to_a_get_route(): void
    {
        foreach (Role::cases() as $role) {
            foreach (Navigation::forRole($role, 'panel') as $group) {
                foreach ($group['items'] as $item) {
                    $this->assertStringStartsWith('/', $item['href'], 'Enlace relativo, sin depender de APP_URL.');

                    $route = Route::getRoutes()->match(Request::create($item['href'], 'GET'));
                    $this->assertNotNull($route->getName(), "{$role->value}: {$item['href']} no tiene ruta con nombre");
                }
            }
        }
    }

    public function test_links_follow_the_route_when_its_path_changes(): void
    {
        $hrefs = collect(Navigation::forRole(Role::Coordinacion, 'panel'))->pluck('items')->flatten(1)->pluck('href', 'key');

        $this->assertSame(route('students.index', [], false), $hrefs['estudiantes']);
        $this->assertSame(route('bitacora.index', [], false), $hrefs['bitacora']);
    }
}
