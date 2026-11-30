<x-layouts.app :user="$user" :nav-groups="$navGroups" :title="'Trabajo de grado de '.($student['name']).' · Trayectoria Estudiantil'">
    <x-page>
        <x-page-header :title="'Trabajo de grado de '.$student['name']" :subtitle="$student['code'].' · '.$thesis['modality'].' · '.$thesis['term']" :back="$back" :back-label="$backLabel" />

        <div class="grid grid-cols-1 items-start gap-x-20 gap-y-12 lg:grid-cols-[minmax(0,1fr)_420px]">
            <div class="flex flex-col gap-10">
                <x-section title="Detalles del trabajo de grado">
                    <dl class="flex flex-col border-t border-[var(--trz-linea)]">
                        @foreach([['Título', $thesis['title']], ['Modalidad', $thesis['modality']], ['Periodo', $thesis['term']], ['Director', $thesis['director']], ['Codirector', $thesis['codirector']]] as [$label, $value])
                            <div class="flex flex-col gap-1 border-b border-[var(--trz-linea)] py-3.5 sm:flex-row sm:items-start sm:gap-6">
                                <dt class="text-sm text-[var(--trz-texto-2)] sm:w-[170px] sm:shrink-0 sm:pt-0.5">{{ $label }}</dt>
                                <dd class="text-base font-semibold text-[var(--trz-tinta)]">{{ $value }}</dd>
                            </div>
                        @endforeach
                        <div class="flex flex-col gap-1 border-b border-[var(--trz-linea)] py-3.5 sm:flex-row sm:items-start sm:gap-6">
                            <dt class="text-sm text-[var(--trz-texto-2)] sm:w-[170px] sm:shrink-0 sm:pt-0.5">Repositorio</dt>
                            <dd class="min-w-0 text-base">
                                @if($thesis['repository'])
                                    <a href="{{ $thesis['repository'] }}" rel="noopener noreferrer" target="_blank" class="break-all font-semibold text-[var(--trz-hilo-texto)] hover:underline">{{ $thesis['repository'] }}</a>
                                @else
                                    <span class="text-[var(--trz-texto-2)]">Sin repositorio registrado.</span>
                                @endif
                            </dd>
                        </div>
                        <div class="flex flex-col gap-1 border-b border-[var(--trz-linea)] py-3 sm:flex-row sm:items-center sm:gap-6">
                            <dt class="text-sm text-[var(--trz-texto-2)] sm:w-[170px] sm:shrink-0">Estado</dt>
                            <dd><x-status-badge :text="$thesis['status']" :tone="$thesis['tone']" /></dd>
                        </div>
                    </dl>
                </x-section>
            </div>

            <aside class="flex flex-col gap-8">
                @if($canChangeStatus)
                    <form method="POST" action="{{ route('theses.status', $thesis['id']) }}" class="flex flex-col gap-4 rounded-[var(--radius-xl)] border border-[var(--trz-linea)] bg-[var(--trz-superficie)] p-6">
                        @csrf
                        @method('PUT')
                        <div class="flex flex-col gap-1">
                            <h2 class="text-lg font-semibold text-[var(--trz-tinta)]">Cambiar estado</h2>
                            <p class="text-sm leading-snug text-[var(--trz-texto-2)]">Estado actual: <span class="font-semibold text-[var(--trz-tinta)]">{{ $thesis['status'] }}</span>.</p>
                        </div>
                        @if($nextStatuses === [])
                            <p class="text-[15px] leading-snug text-[var(--trz-texto-2)]">{{ $isFinal ? 'Es un estado final: el trabajo ya no cambia de estado.' : 'Desde este estado solo Coordinación puede finalizar o cancelar el trabajo.' }}</p>
                            @error('estado')
                                <p class="text-[13px] font-semibold text-[var(--trz-alerta)]">{{ $message }}</p>
                            @enderror
                        @else
                            <x-form-field label="Nuevo estado *" name="estado" type="select">
                                <option value="">Seleccione el nuevo estado</option>
                                @foreach($nextStatuses as $value => $label)
                                    <option value="{{ $value }}" @selected(old('estado') === $value)>{{ $label }}</option>
                                @endforeach
                            </x-form-field>
                            <x-button variant="primary" type="submit" class="min-h-12 self-start">Guardar estado</x-button>
                        @endif
                    </form>
                @endif
                <x-section title="Traza de estados" note="Cada cambio con su fecha y su autor; los estados anteriores se conservan.">
                    @include('theses.partials.history', ['history' => $history])
                </x-section>
            </aside>
        </div>
    </x-page>
</x-layouts.app>
