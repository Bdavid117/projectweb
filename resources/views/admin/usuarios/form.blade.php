@php($isEditing = $editing !== null)
<x-layouts.app :user="$user" :nav-groups="$navGroups" title="{{ $isEditing ? 'Editar usuario' : 'Crear usuario' }} · Trayectoria Estudiantil">
    <x-page>
        <x-page-header :title="$isEditing ? 'Editar usuario' : 'Crear usuario'" :subtitle="$isEditing ? 'Los cambios de rol y de estado se aplican en la siguiente acción del usuario; desactivar la cuenta cierra su sesión.' : 'La cuenta queda lista para iniciar sesión con el correo y la contraseña inicial que defina.'" :back="route('users.index')" back-label="Usuarios y roles" />

        <div class="grid grid-cols-1 items-start gap-x-20 gap-y-12 lg:grid-cols-[minmax(0,1fr)_380px]">
            <form method="POST" action="{{ $isEditing ? route('users.update', $editing) : route('users.store') }}" class="flex flex-col gap-6">
                @csrf
                @if($isEditing)
                    @method('PUT')
                @endif

                <x-form-field label="Nombre completo *" name="name" :value="$editing?->name" placeholder="Ej. Ana María Gómez" autocomplete="off" />
                <x-form-field label="Correo institucional *" name="email" type="email" :value="$editing?->email" placeholder="usuario@unal.edu.co" autocomplete="off" />

                <x-form-field label="Rol *" name="role" type="select" :help="$isSelf ? 'No puede quitarse a sí mismo el rol de Coordinación.' : null">
                    <option value="">Seleccione el rol</option>
                    @foreach($roleOptions as $value => $label)
                        <option value="{{ $value }}" @selected(old('role', $editing?->role?->value) === $value)>{{ $label }}</option>
                    @endforeach
                </x-form-field>

                <div class="flex flex-col gap-1.5">
                    <label class="inline-flex items-center gap-3 text-[15px] font-semibold text-[var(--trz-tinta)]">
                        <input type="hidden" name="active" value="0">
                        <input type="checkbox" name="active" value="1" class="h-5 w-5 accent-[var(--trz-hilo)]" @checked(old('active', $editing?->active ?? true))>
                        Cuenta activa
                    </label>
                    <p class="text-[13px] text-[var(--trz-texto-2)]">Una cuenta inactiva no puede iniciar sesión y pierde la sesión que tenga abierta.</p>
                    @error('active')
                        <p class="flex items-center gap-1.5 text-[13px] font-semibold text-[var(--trz-alerta)]"><x-ui-icon name="circle-alert" class="h-3.5 w-3.5 shrink-0" />{{ $message }}</p>
                    @enderror
                </div>

                <div class="grid grid-cols-1 gap-5 border-t border-[var(--trz-linea)] pt-6 sm:grid-cols-2">
                    <x-form-field :label="$isEditing ? 'Nueva contraseña' : 'Contraseña inicial *'" name="password" type="password" autocomplete="new-password" :help="$isEditing ? 'Déjela vacía para conservar la actual.' : 'Mínimo 8 caracteres, con letras y números.'" />
                    <x-form-field label="Confirmar contraseña" name="password_confirmation" type="password" autocomplete="new-password" />
                </div>

                <div class="flex flex-wrap gap-3 pt-1">
                    <x-button variant="primary" type="submit" class="min-h-12">{{ $isEditing ? 'Guardar cambios' : 'Crear usuario' }}</x-button>
                    <x-button variant="secondary" :href="route('users.index')" class="min-h-12">Cancelar</x-button>
                </div>
            </form>

            <aside class="flex flex-col gap-4" aria-labelledby="roles-ayuda">
                <h2 id="roles-ayuda" class="text-[22px] font-semibold text-[var(--trz-tinta)]">Qué puede hacer cada rol</h2>
                @foreach([
                    ['Estudiante', 'Consulta su trayectoria, radica solicitudes, registra experiencias y decide quién es su tutor.'],
                    ['Profesor', 'Acompaña como tutor a los estudiantes que aceptaron su solicitud y registra tutorías e intervenciones.'],
                    ['Coordinación', 'Ve a todos los estudiantes, decide solicitudes, valida experiencias y administra el sistema.'],
                ] as [$label, $detail])
                    <div class="flex flex-col gap-1 border-b border-[var(--trz-linea)] pb-3.5">
                        <p class="text-[15px] font-semibold text-[var(--trz-tinta)]">{{ $label }}</p>
                        <p class="text-[15px] leading-snug text-[var(--trz-texto-2)]">{{ $detail }}</p>
                    </div>
                @endforeach
            </aside>
        </div>
    </x-page>
</x-layouts.app>
