<x-layouts.app :user="$user" :nav-groups="$navGroups" title="Perfil psicosocial y de salud · {{ $student['name'] }} · Trayectoria Estudiantil">
    <x-page>
        <x-page-header title="Perfil psicosocial y de salud" :subtitle="$student['name'].' · '.$student['code'].'. Información reservada: la bitácora registra qué campos cambian, no su contenido.'" :back="route('health-profile.show', $studentModel)" back-label="Perfil psicosocial y de salud" />

        <form method="POST" action="{{ route('health-profile.update', $studentModel) }}" class="flex max-w-[720px] flex-col gap-6">
            @csrf
            @method('PUT')
            @foreach($labels as $name => $label)
                <x-form-field :label="$label" :name="$name" type="textarea" :value="$profile?->{$name}" help="Opcional." />
            @endforeach
            <div class="flex flex-wrap gap-3 pt-1">
                <x-button variant="primary" type="submit" class="min-h-12">Guardar perfil</x-button>
                <x-button variant="secondary" :href="route('health-profile.show', $studentModel)" class="min-h-12">Cancelar</x-button>
            </div>
        </form>
    </x-page>
</x-layouts.app>
