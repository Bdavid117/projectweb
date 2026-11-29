<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Http\Requests\SaveUserRequest;
use App\Models\User;
use App\Support\Audit;
use App\Support\Navigation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Alta y edición de cuentas (RF-02, #37). Cambiar el rol surte efecto en la siguiente petición (el menú y los
 * permisos se calculan con el rol guardado) y desactivar corta la sesión abierta (middleware Authenticate).
 */
class AdminUserController extends Controller
{
    public function create(Request $request): View
    {
        return $this->form($request, null);
    }

    public function store(SaveUserRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $created = DB::transaction(function () use ($request, $data) {
            $user = User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'role' => $data['role'],
                'active' => $data['active'],
                'password' => $data['password'],
            ]);

            Audit::log($request, $user, 'usuario.creado', [], $user->only(['name', 'email', 'role', 'active']));

            return $user;
        });

        return redirect()->route('users.index')->with('status', "Se creó la cuenta de {$created->name}.");
    }

    public function edit(Request $request, User $usuario): View
    {
        return $this->form($request, $usuario);
    }

    public function update(SaveUserRequest $request, User $usuario): RedirectResponse
    {
        $data = $request->validated();

        DB::transaction(function () use ($request, $usuario, $data) {
            Audit::update($request, $usuario, [
                'name' => $data['name'],
                'email' => $data['email'],
                'role' => $data['role'],
                'active' => $data['active'],
            ], 'usuario.actualizado');

            if (! empty($data['password'])) {
                $usuario->forceFill(['password' => $data['password'], 'remember_token' => null])->save();
                Audit::log($request, $usuario, 'usuario.contrasena_restablecida');
            }
        });

        return redirect()->route('users.index')->with('status', "Se guardaron los cambios de {$usuario->name}.");
    }

    private function form(Request $request, ?User $editing): View
    {
        $user = $request->user();

        return view('admin.usuarios.form', [
            'user' => $user->viewData(),
            'navGroups' => Navigation::forRole($user->role, 'usuarios'),
            'editing' => $editing,
            'isSelf' => $editing?->id === $user->id,
            'roleOptions' => collect(Role::cases())->mapWithKeys(fn (Role $role) => [$role->value => $role->label()]),
        ]);
    }
}
