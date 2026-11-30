<x-layouts.app :user="$user" :nav-groups="$navGroups" title="Perfil psicosocial y de salud · Trayectoria Estudiantil">
    <x-page>
        <x-page-header title="Perfil psicosocial y de salud" subtitle="Resultados reservados de {{ $student['name'] }}. Solo Coordinación puede verlos." :back="route('students.show', $student['id'])" back-label="{{ $student['name'] }}" />

        <div class="grid grid-cols-1 items-start gap-x-20 gap-y-12 lg:grid-cols-[minmax(0,1fr)_420px]">
            <form method="POST" action="{{ route('health.update', $student['id']) }}" class="flex flex-col gap-6">
                @csrf
                @method('PUT')

                <div class="flex items-center gap-4 border-b border-[var(--trz-linea)] pb-5">
                    <span class="flex h-[52px] w-[52px] shrink-0 items-center justify-center rounded-full bg-[var(--trz-hilo-fondo)] text-base font-bold text-[var(--trz-hilo-texto)]" aria-hidden="true">{{ $student['initials'] }}</span>
                    <div class="flex min-w-0 flex-col gap-0.5">
                        <span class="font-display text-[22px] font-semibold leading-tight text-[var(--trz-tinta)]">{{ $student['name'] }}</span>
                        <span class="text-[15px] text-[var(--trz-texto-2)]">{{ $student['code'] }} · {{ $student['cohort'] }}</span>
                    </div>
                </div>

                <x-form-field label="Pruebas psicosociales" name="resultado_oso" type="textarea" :rows="5" :value="$profile?->resultado_oso" :help="'Hasta '.$maxLength.' caracteres.'" />
                <x-form-field label="Salud mental" name="resultado_salud_mental" type="textarea" :rows="5" :value="$profile?->resultado_salud_mental" :help="'Hasta '.$maxLength.' caracteres.'" />
                <x-form-field label="Salud física" name="resultado_salud_fisica" type="textarea" :rows="5" :value="$profile?->resultado_salud_fisica" :help="'Hasta '.$maxLength.' caracteres.'" />
                <x-form-field label="Observaciones" name="observaciones" type="textarea" :rows="4" :value="$profile?->observaciones" :help="'Hasta '.$maxLength.' caracteres.'" />

                <div class="flex flex-wrap gap-3 pt-1">
                    <x-button variant="primary" type="submit" class="min-h-12">Guardar perfil</x-button>
                    <x-button variant="secondary" :href="route('students.show', $student['id'])" class="min-h-12">Volver a la ficha</x-button>
                </div>
            </form>

            <aside class="flex flex-col gap-8">
                <div class="flex items-start gap-3.5 rounded-[var(--radius-lg)] bg-[var(--trz-brote-fondo)] p-4">
                    <x-ui-icon name="lock" class="mt-0.5 h-5 w-5 shrink-0 text-[var(--trz-brote)]" />
                    <div class="flex flex-col gap-1">
                        <p class="text-[15px] font-bold text-[var(--trz-tinta)]">Información restringida</p>
                        <p class="text-sm leading-relaxed text-[var(--trz-texto-2)]">Solo Coordinación ve estos datos: ni el profesor ni el propio estudiante. Cada consulta y cada cambio queda en la bitácora; allí consta quién y cuándo, pero nunca el contenido. Estos datos no se incluyen en las exportaciones.</p>
                    </div>
                </div>
            </aside>
        </div>
    </x-page>
</x-layouts.app>
