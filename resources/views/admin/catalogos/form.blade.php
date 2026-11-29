@php
    $isEditing = $record !== null;
    $title = ($isEditing ? 'Editar ' : 'Agregar ').$catalog['singular'];
    $valueOf = function (string $field) use ($record) {
        $value = $record?->getAttribute($field);

        return $value instanceof \DateTimeInterface ? $value->format('Y-m-d') : $value;
    };
@endphp
<x-layouts.app :user="$user" :nav-groups="$navGroups" title="{{ \Illuminate\Support\Str::ucfirst($title) }} · Trayectoria Estudiantil">
    <x-page>
        <x-page-header :title="\Illuminate\Support\Str::ucfirst($title)" :subtitle="'Catálogo: '.$catalog['title'].'. Los campos marcados con * son obligatorios.'" :back="route('catalogos.index').'#'.$catalog['slug']" back-label="Catálogos" />

        <div class="flex max-w-[640px] flex-col gap-6">
            <form method="POST" action="{{ $isEditing ? route('catalogos.update', [$catalog['slug'], $record->getKey()]) : route('catalogos.store', $catalog['slug']) }}" class="flex flex-col gap-6">
                @csrf
                @if($isEditing)
                    @method('PUT')
                @endif

                @foreach($catalog['fields'] as $field)
                    @if($field['type'] === 'select')
                        <x-form-field :label="$field['label']" :name="$field['name']" type="select">
                            <option value="">Seleccione una opción</option>
                            @foreach($field['options'] as $value => $label)
                                <option value="{{ $value }}" @selected(\App\Support\Input::old($field['name'], $valueOf($field['name'])) === (string) $value)>{{ $label }}</option>
                            @endforeach
                        </x-form-field>
                    @else
                        <x-form-field :label="$field['label']" :name="$field['name']" :type="$field['type']" :value="$valueOf($field['name'])" :placeholder="$field['placeholder'] ?? ''" />
                    @endif
                @endforeach

                <div class="flex flex-wrap gap-3 pt-1">
                    <x-button variant="primary" type="submit" class="min-h-12">{{ $isEditing ? 'Guardar cambios' : 'Agregar' }}</x-button>
                    <x-button variant="secondary" :href="route('catalogos.index').'#'.$catalog['slug']" class="min-h-12">Cancelar</x-button>
                </div>
            </form>

            @if($isEditing)
                <div class="border-t border-[var(--trz-linea)] pt-6">
                    <x-confirm :title="'¿Eliminar «'.($catalog['label'])($record).'»?'" :text="'Se borrará «'.($catalog['label'])($record).'» del catálogo. Si algún registro lo usa, no se podrá eliminar.'" confirm="Eliminar" :trigger="'Eliminar '.$catalog['singular']" :action="route('catalogos.destroy', [$catalog['slug'], $record->getKey()])" />
                </div>
            @endif
        </div>
    </x-page>
</x-layouts.app>
