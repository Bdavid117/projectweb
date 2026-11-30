@php($editing = $record !== null)
<x-layouts.app :user="$user" :nav-groups="$navGroups" :title="$title.' · Trayectoria Estudiantil'">
    <x-page>
        <x-page-header :title="$title" :subtitle="$editing ? 'Cambie los datos de «'.($definition['label'])($record).'».' : 'Complete los datos. Los campos con * son obligatorios.'" :back="route('catalogos.index')" back-label="Catálogos" />

        <div class="grid grid-cols-1 items-start gap-x-20 gap-y-12 lg:grid-cols-[minmax(0,1fr)_420px]">
            <div class="flex flex-col gap-10">
                <form method="POST" action="{{ $action }}" class="flex flex-col gap-6">
                    @csrf
                    @if($editing)
                        @method('PUT')
                    @endif

                    @foreach($fields as $field)
                        @if($field['type'] === 'select')
                            <x-form-field :label="$field['label']" :name="$field['name']" type="select" :help="$field['help'] ?? null">
                                <option value="">Seleccione…</option>
                                @foreach($field['options'] as $value => $label)
                                    <option value="{{ $value }}" @selected((string) old($field['name'], $record?->{$field['name']}) === (string) $value)>{{ $label }}</option>
                                @endforeach
                            </x-form-field>
                        @elseif($field['type'] === 'date')
                            <x-form-field :label="$field['label']" :name="$field['name']" type="date" icon="calendar" :value="$record?->{$field['name']}?->format('Y-m-d')" :help="$field['help'] ?? null" />
                        @else
                            <x-form-field :label="$field['label']" :name="$field['name']" :type="$field['type']" :value="$record?->{$field['name']}" :help="$field['help'] ?? null" autocomplete="off" />
                        @endif
                    @endforeach

                    <div class="flex flex-wrap gap-3 pt-1">
                        <x-button variant="primary" type="submit" class="min-h-12">{{ $editing ? 'Guardar cambios' : 'Crear '.$definition['singular'] }}</x-button>
                        <x-button variant="secondary" :href="route('catalogos.index')" class="min-h-12">Cancelar</x-button>
                    </div>
                </form>

                @if($editing)
                    <div class="border-t border-[var(--trz-linea)] pt-6">
                        <x-confirm :title="'¿Eliminar '.$definition['singular'].'?'" :text="'Se borrará «'.($definition['label'])($record).'» del catálogo. Si ya se usa en otros registros, el sistema no lo permitirá. Esta acción no se puede deshacer.'" :confirm="'Eliminar '.$definition['singular']" :trigger="'Eliminar '.$definition['singular']" :action="route('catalogos.destroy', [request()->route('catalogo'), $record])" />
                    </div>
                @endif
            </div>

            <aside class="flex flex-col gap-8">
                <div class="flex items-start gap-3 rounded-[var(--radius-lg)] bg-[var(--trz-hilo-fondo)] p-4">
                    <x-ui-icon name="info" class="mt-0.5 h-5 w-5 shrink-0 text-[var(--trz-hilo-texto)]" />
                    <p class="text-[15px] leading-snug text-[var(--trz-tinta)]">Los catálogos alimentan los formularios del sistema. Cada alta, cambio o baja queda en la <span class="font-semibold">bitácora</span>. Un registro que ya se usa no se puede eliminar.</p>
                </div>
                @if($editing)
                    <x-link-arrow :href="route('bitacora.index', ['tipo' => $definition['audit'], 'registro' => $record->getKey()])">Ver historial de cambios</x-link-arrow>
                @endif
            </aside>
        </div>
    </x-page>
</x-layouts.app>
