<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Http\Requests\StoreUserRequest;
use App\Http\Requests\UpdateUserRequest;
use App\Models\Student;
use App\Models\User;
use App\Support\Audit;
use App\Support\Navigation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * RF-02: alta de cuentas, cambio de rol y activar o desactivar. Solo Coordinación (middleware `role` y FormRequest).
 * La contraseña nunca se escribe en la bitácora: solo queda el hecho de que se definió o restableció.
 */
class UserAdminController extends Controller
{
    public function create(Request $request): View
    {
        return view('admin.usuarios.form', $this->screen($request, null));
    }

    public function store(StoreUserRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $role = Role::from($data['role']);

        $user = DB::transaction(function () use ($data, $role, $request) {
            $user = User::create([
                'name' => trim($data['name']),
                'email' => $data['email'],
                'role' => $role,
                'password' => $data['password'],
                'active' => $request->has('active') ? $request->boolean('active') : true,
            ]);

            $new = ['name' => $user->name, 'email' => $user->email, 'role' => $role->value, 'active' => $user->active];

            if ($role === Role::Estudiante) {
                $student = Student::create([
                    'user_id' => $user->id,
                    'codigo' => $data['codigo'],
                    'documento' => $data['documento'],
                    'cohorte' => $data['cohorte'],
                    'estado' => 'activo',
                    'fecha_ingreso' => $this->entryDate($data['cohorte']),
                ]);
                $new += ['codigo' => $student->codigo, 'documento' => $student->documento, 'cohorte' => $student->cohorte];
            }

            Audit::log($request, $user, 'usuario_creado', [], $new);

            return $user;
        });

        return redirect()->route('users.index')->with('status', 'Usuario creado correctamente.');
    }

    public function edit(Request $request, User $usuario): View
    {
        return view('admin.usuarios.form', $this->screen($request, $usuario));
    }

    public function update(UpdateUserRequest $request, User $usuario): RedirectResponse
    {
        $data = $request->validated();

        DB::transaction(function () use ($request, $usuario, $data) {
            Audit::update($request, $usuario, [
                'name' => trim($data['name']),
                'email' => $data['email'],
                'role' => $data['role'],
                'active' => $request->boolean('active'),
            ], 'usuario_actualizado');

            if (isset($data['password'])) {
                $usuario->forceFill(['password' => $data['password']])->save();
                Audit::log($request, $usuario, 'usuario_contrasena_restablecida');
            }
        });

        // Si cambia su propia contraseña, su sesión se actualiza con el nuevo sello: las de cualquier otro dispositivo (que ya no valen) se cierran.
        if (isset($data['password']) && $usuario->is($request->user())) {
            $request->session()->put('password_hash_'.Auth::getDefaultDriver(), $usuario->fresh()->getAuthPassword());
        }

        return redirect()->route('users.index')->with('status', 'Usuario actualizado correctamente.');
    }

    /** La fecha de ingreso se deriva de la cohorte: el primer semestre empieza en febrero y el segundo en agosto. */
    private function entryDate(string $cohort): string
    {
        return substr($cohort, 0, 4).(str_ends_with($cohort, '-1') ? '-02-03' : '-08-03');
    }

    /** @return array<string, mixed> */
    private function screen(Request $request, ?User $target): array
    {
        $user = $request->user();

        return [
            'user' => $user->viewData(),
            'navGroups' => Navigation::forRole($user->role, 'usuarios'),
            'target' => $target,
            'isSelf' => $target?->is($user) ?? false,
            'roleOptions' => collect(Role::cases())->mapWithKeys(fn (Role $role) => [$role->value => $role->label()]),
        ];
    }
}
