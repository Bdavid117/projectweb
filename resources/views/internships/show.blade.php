<x-layouts.app :user="$user" :nav-groups="$navGroups" :title="'Práctica de '.($student['name']).' · Trayectoria Estudiantil'">
    <x-page>
        <x-page-header :title="'Práctica de '.$student['name']" :subtitle="$student['code'].' · '.$internship['company'].' · '.$internship['term']" :back="$back" :back-label="$backLabel" />

        <div class="grid grid-cols-1 items-start gap-x-20 gap-y-12 lg:grid-cols-[minmax(0,1fr)_420px]">
            <div class="flex flex-col gap-10">
                <x-section title="Detalles de la práctica">
                    <dl class="flex flex-col border-t border-[var(--trz-linea)]">
                        @foreach([['Empresa', $internship['company']], ['Sector y tamaño', $internship['companyMeta'] ?: 'No registrado'], ['Periodo', $internship['term']], ['Asesor', $internship['adviser']], ['Fechas', $internship['dates']], ['Jefe inmediato', $internship['supervisor']], ['Actividades', $internship['activities'] ?? 'Sin actividades registradas.']] as [$label, $value])
                            <div class="flex flex-col gap-1 border-b border-[var(--trz-linea)] py-3.5 sm:flex-row sm:items-start sm:gap-6">
                                <dt class="text-sm text-[var(--trz-texto-2)] sm:w-[190px] sm:shrink-0 sm:pt-0.5">{{ $label }}</dt>
                                <dd class="text-base font-semibold text-[var(--trz-tinta)]">{{ $value }}</dd>
                            </div>
                        @endforeach
                        <div class="flex flex-col gap-1 border-b border-[var(--trz-linea)] py-3 sm:flex-row sm:items-center sm:gap-6">
                            <dt class="text-sm text-[var(--trz-texto-2)] sm:w-[190px] sm:shrink-0">Estado</dt>
                            <dd><x-status-badge :text="$internship['status']" :tone="$internship['tone']" /></dd>
                        </div>
                    </dl>
                </x-section>

                <x-section title="Seguimientos" note="Registrados por el asesor durante la práctica; se conservan todos.">
                    @if($canFollowUp)
                        <form method="POST" action="{{ route('internship-follow-ups.store', $internship['id']) }}" class="flex flex-col gap-5 rounded-[var(--radius-xl)] border border-[var(--trz-linea)] bg-[var(--trz-superficie)] p-6">
                            @csrf
                            <h3 class="text-lg font-semibold text-[var(--trz-tinta)]">Registrar seguimiento</h3>
                            <x-form-field label="Fecha *" name="fecha" type="date" icon="calendar" :value="now()->format('Y-m-d')" help="No puede ser posterior a hoy" />
                            <x-form-field label="Observación *" name="observacion" type="textarea" :rows="4" placeholder="Avance, dificultades, acuerdos con el jefe…" :help="'Mínimo 10 caracteres. Podrá corregirlo durante '.$hours.' horas.'" />
                            <x-button variant="primary" type="submit" class="min-h-12 self-start">Registrar seguimiento</x-button>
                        </form>
                    @endif
                    @include('internships.partials.follow-ups', ['followUps' => $followUps])
                </x-section>
            </div>

            <aside class="flex flex-col gap-8">
                <x-section title="Apreciaciones finales" note="La del jefe inmediato y la del asesor, independientes y cada una con su fecha.">
                    @if($canAppraise)
                        @foreach($appraisals as $key => $appraisal)
                            <form method="POST" action="{{ route('internships.appraise', [$internship['id'], $key]) }}" class="flex flex-col gap-4 rounded-[var(--radius-xl)] border border-[var(--trz-linea)] bg-[var(--trz-superficie)] p-6">
                                @csrf
                                @method('PUT')
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <h3 class="text-lg font-semibold text-[var(--trz-tinta)]">{{ $appraisal['label'] }}</h3>
                                    @if($appraisal['text'] === null)
                                        <x-status-badge text="Pendiente" tone="warning" />
                                    @endif
                                </div>
                                <x-form-field :label="$appraisal['label'].' *'" :name="'apreciacion_'.$key" type="textarea" :rows="4" :value="$appraisal['text']" help="Mínimo 10 caracteres" />
                                <x-form-field label="Fecha *" :name="'apreciacion_'.$key.'_fecha'" type="date" icon="calendar" :value="$appraisal['dateValue'] ?? now()->format('Y-m-d')" />
                                <x-button variant="secondary" type="submit" class="min-h-12 self-start">Guardar apreciación</x-button>
                            </form>
                        @endforeach
                    @else
                        @include('internships.partials.appraisals', ['appraisals' => $appraisals])
                    @endif
                </x-section>
            </aside>
        </div>
    </x-page>
</x-layouts.app>
