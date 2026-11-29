<x-layouts.app :user="$user" :nav-groups="$navGroups" title="Registrar práctica · Trayectoria Estudiantil">
    <x-page>
        <x-page-header title="Registrar práctica" subtitle="La práctica empresarial del estudiante, con su empresa, periodo y profesor asesor." :back="route('students.show', $student['id'])" back-label="{{ $student['name'] }}" />

        <div class="grid grid-cols-1 items-start gap-x-20 gap-y-12 lg:grid-cols-[minmax(0,1fr)_420px]">
            <form method="POST" action="{{ route('internships.store', $student['id']) }}" class="flex flex-col gap-8">
                @csrf

                <div class="flex items-center gap-4 border-b border-[var(--trz-linea)] pb-5">
                    <span class="flex h-[52px] w-[52px] shrink-0 items-center justify-center rounded-full bg-[var(--trz-hilo-fondo)] text-base font-bold text-[var(--trz-hilo-texto)]" aria-hidden="true">{{ $student['initials'] }}</span>
                    <div class="flex min-w-0 flex-col gap-0.5">
                        <span class="font-display text-[22px] font-semibold leading-tight text-[var(--trz-tinta)]">{{ $student['name'] }}</span>
                        <span class="text-[15px] text-[var(--trz-texto-2)]">{{ $student['code'] }} · {{ $student['cohort'] }}</span>
                    </div>
                </div>

                <fieldset class="flex flex-col gap-5">
                    <legend class="mb-4 text-lg font-semibold text-[var(--trz-tinta)]">Empresa</legend>
                    <x-form-field label="Empresa del catálogo" name="company_id" type="select" help="Si no está en la lista, déjela sin seleccionar y regístrela abajo">
                        <option value="">Seleccione una empresa</option>
                        @foreach($companies as $company)
                            <option value="{{ $company->id }}" @selected((string) old('company_id') === (string) $company->id)>{{ $company->nombre }}{{ $company->sector ? ' · '.$company->sector : '' }}{{ $company->tamano ? ' · '.$company->tamano : '' }}</option>
                        @endforeach
                    </x-form-field>

                    <div class="flex flex-col gap-5 rounded-[var(--radius-lg)] border border-[var(--trz-linea)] p-5">
                        <p class="text-[15px] font-semibold text-[var(--trz-tinta)]">¿No está en el catálogo? Regístrela aquí</p>
                        <x-form-field label="Nombre de la empresa" name="empresa_nombre" />
                        <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
                            <x-form-field label="NIT" name="empresa_nit" placeholder="900123456-1" />
                            <x-form-field label="Ciudad" name="empresa_ciudad" />
                            <x-form-field label="Sector" name="empresa_sector" placeholder="Tecnología, salud, educación…" />
                            <x-form-field label="Tamaño" name="empresa_tamano" type="select">
                                <option value="">Seleccione el tamaño</option>
                                @foreach($sizes as $size)
                                    <option value="{{ $size }}" @selected(old('empresa_tamano') === $size)>{{ $size }}</option>
                                @endforeach
                            </x-form-field>
                        </div>
                    </div>
                </fieldset>

                <fieldset class="flex flex-col gap-5">
                    <legend class="mb-4 text-lg font-semibold text-[var(--trz-tinta)]">Periodo y asesoría</legend>
                    <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
                        <x-form-field label="Periodo académico *" name="term_id" type="select">
                            @foreach($terms as $id => $codigo)
                                <option value="{{ $id }}" @selected((string) old('term_id', $currentTermId) === (string) $id)>{{ $codigo }}</option>
                            @endforeach
                        </x-form-field>
                        <x-form-field label="Profesor asesor *" name="asesor_id" type="select">
                            <option value="">Seleccione el asesor</option>
                            @foreach($advisers as $id => $name)
                                <option value="{{ $id }}" @selected((string) old('asesor_id') === (string) $id)>{{ $name }}</option>
                            @endforeach
                        </x-form-field>
                        <x-form-field label="Fecha de inicio *" name="fecha_inicio" type="date" icon="calendar" />
                        <x-form-field label="Fecha de fin" name="fecha_fin" type="date" icon="calendar" help="Déjela vacía si aún no se conoce" />
                        <x-form-field label="Jefe inmediato" name="jefe_nombre" help="El estudiante puede actualizarlo después" />
                        <x-form-field label="Cargo del jefe" name="jefe_cargo" />
                    </div>
                </fieldset>

                <div class="flex flex-wrap gap-3 pt-1">
                    <x-button variant="primary" type="submit" class="min-h-12">Registrar práctica</x-button>
                    <x-button variant="secondary" :href="route('students.show', $student['id'])" class="min-h-12">Cancelar</x-button>
                </div>
            </form>

            <aside class="flex flex-col gap-8">
                <div class="flex items-start gap-3 rounded-[var(--radius-lg)] bg-[var(--trz-hilo-fondo)] p-4">
                    <x-ui-icon name="briefcase" class="mt-0.5 h-5 w-5 shrink-0 text-[var(--trz-hilo-texto)]" />
                    <p class="text-[15px] leading-snug text-[var(--trz-tinta)]">El asesor verá esta práctica en <span class="font-semibold">Mis prácticas</span> para registrar sus seguimientos y su apreciación final. La ficha completa del estudiante solo la ve si el estudiante aceptó su tutoría.</p>
                </div>
            </aside>
        </div>
    </x-page>
</x-layouts.app>
