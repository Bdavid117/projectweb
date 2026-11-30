<x-layouts.app :user="$user" :nav-groups="$navGroups" title="Registrar trabajo de grado · Trayectoria Estudiantil">
    <x-page>
        <x-page-header title="Registrar trabajo de grado" :subtitle="'Al aprobarse la propuesta: modalidad, periodo y director. Queda en estado «'.($initialStatus).'».'" :back="route('students.show', $student['id'])" :back-label="($student['name'])" />

        <div class="grid grid-cols-1 items-start gap-x-20 gap-y-12 lg:grid-cols-[minmax(0,1fr)_420px]">
            <form method="POST" action="{{ route('theses.store', $student['id']) }}" class="flex flex-col gap-6">
                @csrf

                <div class="flex items-center gap-4 border-b border-[var(--trz-linea)] pb-5">
                    <span class="flex h-[52px] w-[52px] shrink-0 items-center justify-center rounded-full bg-[var(--trz-hilo-fondo)] text-base font-bold text-[var(--trz-hilo-texto)]" aria-hidden="true">{{ $student['initials'] }}</span>
                    <div class="flex min-w-0 flex-col gap-0.5">
                        <span class="font-display text-[22px] font-semibold leading-tight text-[var(--trz-tinta)]">{{ $student['name'] }}</span>
                        <span class="text-[15px] text-[var(--trz-texto-2)]">{{ $student['code'] }} · {{ $student['cohort'] }}</span>
                    </div>
                </div>

                <x-form-field label="Modalidad *" name="modalidad" type="select">
                    <option value="">Seleccione la modalidad</option>
                    @foreach($modalities as $value => $label)
                        <option value="{{ $value }}" @selected(old('modalidad') === $value)>{{ $label }}</option>
                    @endforeach
                </x-form-field>

                <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
                    <x-form-field label="Periodo académico *" name="term_id" type="select">
                        @foreach($terms as $id => $codigo)
                            <option value="{{ $id }}" @selected((string) old('term_id', $currentTermId) === (string) $id)>{{ $codigo }}</option>
                        @endforeach
                    </x-form-field>
                    <x-form-field label="Director *" name="director_id" type="select">
                        <option value="">Seleccione el director</option>
                        @foreach($teachers as $id => $name)
                            <option value="{{ $id }}" @selected((string) old('director_id') === (string) $id)>{{ $name }}</option>
                        @endforeach
                    </x-form-field>
                    <x-form-field label="Codirector" name="codirector_id" type="select">
                        <option value="">Sin codirector</option>
                        @foreach($teachers as $id => $name)
                            <option value="{{ $id }}" @selected((string) old('codirector_id') === (string) $id)>{{ $name }}</option>
                        @endforeach
                    </x-form-field>
                </div>

                <x-form-field label="Título" name="titulo" help="Opcional: el estudiante puede escribirlo o cambiarlo después" />

                <div class="flex flex-wrap gap-3 pt-1">
                    <x-button variant="primary" type="submit" class="min-h-12">Registrar trabajo de grado</x-button>
                    <x-button variant="secondary" :href="route('students.show', $student['id'])" class="min-h-12">Cancelar</x-button>
                </div>
            </form>

            <aside class="flex flex-col gap-8">
                <div class="flex items-start gap-3 rounded-[var(--radius-lg)] bg-[var(--trz-hilo-fondo)] p-4">
                    <x-ui-icon name="graduation-cap" class="mt-0.5 h-5 w-5 shrink-0 text-[var(--trz-hilo-texto)]" />
                    <p class="text-[15px] leading-snug text-[var(--trz-tinta)]">El director verá el trabajo en <span class="font-semibold">Mis trabajos de grado</span> y podrá pasarlo a evaluación. La ficha completa del estudiante solo la ve si el estudiante aceptó su tutoría. Cada cambio de estado queda en la traza con fecha y autor.</p>
                </div>
            </aside>
        </div>
    </x-page>
</x-layouts.app>
