@php
    $editing = $target !== null;
    $title = $editing ? 'Editar usuario' : 'Nuevo usuario';
    $initialRole = old('role', $target?->role->value ?? 'profesor');
    $initialActive = (string) old('active', ($target?->active ?? true) ? '1' : '0');
@endphp
<x-layouts.app :user="$user" :nav-groups="$navGroups" :title="$title.' · Trayectoria Estudiantil'">
    <x-page>
        <x-page-header :title="$title" :subtitle="$editing ? 'Cambie los datos, el rol o el estado de la cuenta de '.$target->name.'.' : 'Cree la cuenta con la que la persona entrará al sistema.'" :back="route('users.index')" back-label="Usuarios y roles" />

        <div class="grid grid-cols-1 items-start gap-x-20 gap-y-12 lg:grid-cols-[minmax(0,1fr)_420px]">
            <form method="POST" action="{{ $editing ? route('users.update', $target) : route('users.store') }}" class="flex flex-col gap-6" x-data="{ role: @js($initialRole) }" @change="if ($event.target.name === 'role') role = $event.target.value">
                @csrf
                @if($editing)
                    @method('PUT')
                @endif

                <x-form-field label="Nombre completo *" name="name" :value="$target?->name" autocomplete="off" />
                <x-form-field label="Correo institucional *" name="email" type="email" :value="$target?->email" autocomplete="off" />

                <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
                    <x-form-field label="Rol *" name="role" type="select" :help="$isSelf ? 'No puede cambiar su propio rol.' : null">
                        @foreach($roleOptions as $value => $label)
                            <option value="{{ $value }}" @selected($initialRole === $value)>{{ $label }}</option>
                        @endforeach
                    </x-form-field>
                    <x-form-field label="Estado de la cuenta *" name="active" type="select" :help="$isSelf ? 'No puede desactivar su propia cuenta.' : 'Una cuenta desactivada pierde su sesión en la siguiente petición.'">
                        <option value="1" @selected($initialActive === '1')>Activa</option>
                        <option value="0" @selected($initialActive === '0')>Desactivada</option>
                    </x-form-field>
                </div>

                @unless($editing)
                    <div class="flex flex-col gap-5 rounded-[var(--radius-lg)] border border-[var(--trz-linea)] p-5" x-show="role === 'estudiante'" x-cloak>
                        <p class="text-[15px] font-semibold text-[var(--trz-tinta)]">Datos del estudiante</p>
                        <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
                            <x-form-field label="Código *" name="codigo" autocomplete="off" />
                            <x-form-field label="Documento *" name="documento" autocomplete="off" />
                        </div>
                        <x-form-field label="Cohorte *" name="cohorte" placeholder="2026-1" help="Año y semestre de ingreso: AAAA-1 o AAAA-2." autocomplete="off" />
                    </div>
                @endunless

                <x-form-field :label="$editing ? 'Nueva contraseña' : 'Contraseña inicial *'" name="password" type="password" autocomplete="new-password" :help="$editing ? 'Déjela en blanco para conservar la actual. Mínimo 8 caracteres.' : 'Mínimo 8 caracteres. La persona puede cambiarla con «¿Olvidó su contraseña?».'" />

                <div class="flex flex-wrap gap-3 pt-1">
                    <x-button variant="primary" type="submit" class="min-h-12">{{ $editing ? 'Guardar cambios' : 'Crear usuario' }}</x-button>
                    <x-button variant="secondary" :href="route('users.index')" class="min-h-12">Cancelar</x-button>
                </div>
            </form>

            <aside class="flex flex-col gap-8">
                <div class="flex items-start gap-3 rounded-[var(--radius-lg)] bg-[var(--trz-hilo-fondo)] p-4">
                    <x-ui-icon name="shield" class="mt-0.5 h-5 w-5 shrink-0 text-[var(--trz-hilo-texto)]" />
                    <p class="text-[15px] leading-snug text-[var(--trz-tinta)]">El rol define el menú y los permisos de la persona; el cambio se aplica en su siguiente petición. Cada alta, cambio de rol o de estado queda en la <span class="font-semibold">bitácora</span> con su autor y fecha. La contraseña nunca se registra.</p>
                </div>
                @if($editing)
                    <x-link-arrow :href="route('bitacora.index', ['tipo' => 'usuario', 'registro' => $target->id])">Ver historial de cambios</x-link-arrow>
                @endif
            </aside>
        </div>
    </x-page>
</x-layouts.app>
