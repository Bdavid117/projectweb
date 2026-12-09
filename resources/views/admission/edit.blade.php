<x-layouts.app :user="$user" :nav-groups="$navGroups" title="Perfil de ingreso · Trayectoria Estudiantil">
    <x-page>
        <x-page-header title="Perfil de ingreso" :subtitle="'Colegio de procedencia, puntajes de ingreso y hobby de '.($student['name']).'.'" :back="route('students.show', $student['id'])" :back-label="($student['name'])" />

        <div class="grid grid-cols-1 items-start gap-x-20 gap-y-12 lg:grid-cols-[minmax(0,1fr)_420px]">
            <form method="POST" action="{{ route('admission.update', $student['id']) }}" class="flex flex-col gap-6">
                @csrf
                @method('PUT')

                <div class="flex items-center gap-4 border-b border-[var(--trz-linea)] pb-5">
                    <span class="flex h-[52px] w-[52px] shrink-0 items-center justify-center rounded-full bg-[var(--trz-hilo-fondo)] text-base font-bold text-[var(--trz-hilo-texto)]" aria-hidden="true">{{ $student['initials'] }}</span>
                    <div class="flex min-w-0 flex-col gap-0.5">
                        <span class="font-display text-[22px] font-semibold leading-tight text-[var(--trz-tinta)]">{{ $student['name'] }}</span>
                        <span class="text-[15px] text-[var(--trz-texto-2)]">{{ $student['code'] }} · {{ $student['cohort'] }}</span>
                    </div>
                </div>

                @include('admission.fields')

                <div class="flex flex-wrap gap-3 pt-1">
                    <x-button variant="primary" type="submit" class="min-h-12">Guardar perfil de ingreso</x-button>
                    <x-button variant="secondary" :href="route('students.show', $student['id'])" class="min-h-12">Cancelar</x-button>
                </div>
            </form>

            <aside class="flex flex-col gap-8">
                <div class="flex items-start gap-3 rounded-[var(--radius-lg)] bg-[var(--trz-hilo-fondo)] p-4">
                    <x-ui-icon name="info" class="mt-0.5 h-5 w-5 shrink-0 text-[var(--trz-hilo-texto)]" />
                    <p class="text-[15px] leading-snug text-[var(--trz-tinta)]">El estudiante también puede completar estos datos desde <span class="font-semibold">Mi perfil</span>. Cada cambio queda en la bitácora con su autor y fecha.</p>
                </div>
            </aside>
        </div>
    </x-page>
</x-layouts.app>
