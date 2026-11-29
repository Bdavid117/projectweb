<x-layouts.app :user="$user" :nav-groups="$navGroups" title="Perfil de ingreso · {{ $student['name'] }} · Trayectoria Estudiantil">
    <x-page>
        <x-page-header title="Perfil de ingreso" :subtitle="$student['name'].' · '.$student['code'].'. Cada cambio queda registrado en la bitácora.'" :back="route('students.show', $studentModel)" back-label="Ficha del estudiante" />

        <form method="POST" action="{{ route('admission-profile.update', $studentModel) }}" class="flex max-w-[640px] flex-col gap-6">
            @csrf
            @method('PUT')
            @include('admission-profile.fields')
            <div class="flex flex-wrap gap-3 pt-1">
                <x-button variant="primary" type="submit" class="min-h-12">Guardar perfil de ingreso</x-button>
                <x-button variant="secondary" :href="route('students.show', $studentModel)" class="min-h-12">Cancelar</x-button>
            </div>
        </form>
    </x-page>
</x-layouts.app>
