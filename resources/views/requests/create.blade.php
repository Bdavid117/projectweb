<x-layouts.app :user="$user" :nav-groups="$navGroups" title="Nueva solicitud · Trayectoria Estudiantil">
    <x-page>
        <x-page-header title="Nueva solicitud al comité asesor" subtitle="Los campos marcados con * son obligatorios." :back="route('requests.index')" back-label="{{ $isStaff ? 'Solicitudes' : 'Mis solicitudes' }}" />

        @if($errors->any())
            <div role="alert" class="flex items-start gap-3.5 rounded-[var(--radius-lg)] border-[1.5px] border-[var(--trz-alerta)] bg-[var(--trz-alerta-fondo)] px-[18px] py-4">
                <x-ui-icon name="circle-alert" class="mt-0.5 h-[22px] w-[22px] shrink-0 text-[var(--trz-alerta)]" />
                <div class="flex flex-col gap-1">
                    <p class="text-base font-bold text-[var(--trz-alerta)]">Revise los campos marcados</p>
                    <ul class="flex flex-col gap-0.5 text-[15px] text-[var(--trz-tinta)]">
                        @foreach($errors->all() as $message)
                            <li>{{ $message }}</li>
                        @endforeach
                    </ul>
                    <p class="text-sm text-[var(--trz-texto-2)]">Los datos escritos se conservan.</p>
                </div>
            </div>
        @endif

        <div class="grid grid-cols-1 items-start gap-x-20 gap-y-12 lg:grid-cols-[minmax(0,1fr)_420px]">
            <form method="POST" action="{{ route('requests.store') }}" enctype="multipart/form-data" class="flex flex-col gap-6">
                @csrf
                @if($isStaff)
                    <x-form-field label="Código del estudiante *" name="codigo_estudiante" icon="user" placeholder="p. ej. 2020123" help="La solicitud se radica a nombre de este estudiante." />
                @endif

                <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
                    <div class="flex flex-col gap-2">
                        <x-form-field label="Tipo de solicitud *" name="tipo" type="select" help="Cancelación de asignatura, reingreso, homologación, cupo de créditos…">
                            <option value="">Seleccione…</option>
                            @foreach($requestTypes as $id => $nombre)
                                <option value="{{ $id }}" @selected(\App\Support\Input::old('tipo') === (string) $id)>{{ $nombre }}</option>
                            @endforeach
                        </x-form-field>
                        @if(count($existing))
                            <p class="flex items-start gap-2 text-[13px] font-semibold text-[var(--trz-hito-texto)]"><x-ui-icon name="triangle-alert" class="mt-0.5 h-3.5 w-3.5 shrink-0" />Ya radicó este periodo: {{ implode(', ', $existing) }}</p>
                        @endif
                    </div>
                    <x-form-field label="Periodo académico *" name="periodo" :value="$termLabel" :readonly="true" help="Se toma del periodo activo." />
                </div>

                <div x-data="{ chars: {{ mb_strlen(\App\Support\Input::old('descripcion', '')) }} }" class="flex flex-col gap-1.5">
                    <div @input="chars = $event.target.value.length">
                        <x-form-field label="Descripción y justificación *" name="descripcion" type="textarea" :rows="6" placeholder="Describa el motivo de la solicitud y los hechos que la sustentan…" help="Mínimo 50 caracteres." />
                    </div>
                    <p class="text-right text-[13px] text-[var(--trz-texto-2)]"><span x-text="chars">0</span> / 1000</p>
                </div>

                <x-file-field label="Soportes" name="soportes" multiple accept=".pdf,.jpg,.jpeg,.png" prompt="Seleccione los archivos de soporte" hint="PDF, JPG o PNG · máximo 5 MB por archivo · hasta 5 archivos" />

                <div class="flex flex-wrap gap-3 pt-1">
                    <x-button variant="primary" type="submit" class="min-h-12" data-busy-label="Radicando…">Radicar solicitud</x-button>
                    <x-button variant="secondary" :href="route('requests.index')" class="min-h-12">Cancelar</x-button>
                </div>
            </form>

            <aside class="flex flex-col gap-6" aria-labelledby="despues">
                <h2 id="despues" class="text-[22px] font-semibold text-[var(--trz-tinta)] sm:text-[26px]">¿Qué pasa después?</h2>
                <x-thread :steps="collect($steps)->values()->map(fn ($s, $i) => ['title' => $s['number'].'. '.$s['title'], 'detail' => $s['detail'], 'done' => $i === 0])->all()" />
                <p class="text-sm leading-relaxed text-[var(--trz-texto-2)]">Cada cambio de estado queda registrado con autor y fecha, de modo que la solicitud conserva su traza completa.</p>
            </aside>
        </div>
    </x-page>
</x-layouts.app>
