<x-layouts.app :user="$user" :nav-groups="$navGroups" title="Revisar carga · Trayectoria Estudiantil">
    <x-page>
        <x-page-header title="Revisar carga" :subtitle="$type->label().' · '.$fileName" :back="route('cargas.create', ['tipo' => $type->key()])" back-label="Elegir otro archivo" />

        <div class="flex flex-wrap items-center gap-x-6 gap-y-2 border-y border-[var(--trz-linea)] py-4 text-[15px]" role="status">
            <span class="inline-flex items-center gap-2 font-semibold text-[var(--trz-tinta)]"><x-ui-icon name="circle-check" class="h-[18px] w-[18px] text-[var(--trz-logro)]" />{{ $analysis['ok'] }} {{ $analysis['ok'] === 1 ? 'fila lista' : 'filas listas' }} para guardar</span>
            @if($analysis['failed'] > 0)
                <span class="inline-flex items-center gap-2 font-bold text-[var(--trz-alerta)]"><x-ui-icon name="triangle-alert" class="h-[18px] w-[18px]" />{{ $analysis['failed'] }} con errores, no se guardarán</span>
            @endif
        </div>

        @if($analysis['failed'] > 0)
            <x-section title="Filas con errores" note="Corrija el archivo y vuelva a subirlo, o confirme para guardar solo las filas válidas.">
                <ul class="flex flex-col border-t border-[var(--trz-linea)]">
                    @foreach($analysis['rows'] as $row)
                        @continue($row['errors'] === [])
                        <li class="flex flex-col gap-1 border-b border-[var(--trz-linea)] py-3 sm:flex-row sm:gap-4">
                            <span class="w-20 shrink-0 font-semibold text-[var(--trz-tinta)]">Fila {{ $row['line'] }}</span>
                            <ul class="flex flex-col gap-0.5 text-[15px] text-[var(--trz-alerta)]">
                                @foreach($row['errors'] as $error)<li>{{ $error }}</li>@endforeach
                            </ul>
                        </li>
                    @endforeach
                </ul>
            </x-section>
        @endif

        @if($analysis['ok'] > 0)
            @php($columns = array_keys($type->columns()))
            <x-section title="Filas que se guardarán" :note="$analysis['ok'] > 50 ? 'Se muestran las primeras 50.' : null">
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[640px] text-[14px]">
                        <thead>
                            <tr class="border-b-[1.5px] border-[var(--trz-linea)] text-[13px] font-semibold text-[var(--trz-texto-2)]">
                                <th scope="col" class="py-2.5 pr-3 text-left font-semibold">Fila</th>
                                @foreach($columns as $column)<th scope="col" class="px-3 py-2.5 text-left font-semibold">{{ $column }}</th>@endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach(collect($analysis['rows'])->where('errors', [])->take(50) as $row)
                                <tr class="border-b border-[var(--trz-linea)]">
                                    <th scope="row" class="py-2.5 pr-3 text-left font-semibold text-[var(--trz-tinta)]">{{ $row['line'] }}</th>
                                    @foreach($columns as $column)<td class="px-3 py-2.5 text-[var(--trz-tinta)]">{{ $row['data'][$column] ?? '—' }}</td>@endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-section>

            <form method="POST" action="{{ route('cargas.store') }}" class="flex flex-wrap gap-3">
                @csrf
                <input type="hidden" name="token" value="{{ $token }}" />
                <x-button variant="primary" type="submit" icon="circle-check" class="min-h-12" data-busy-label="Guardando…">Confirmar y guardar {{ $analysis['ok'] }} {{ $analysis['ok'] === 1 ? 'fila' : 'filas' }}</x-button>
                <x-button variant="secondary" :href="route('cargas.create', ['tipo' => $type->key()])" class="min-h-12">Cancelar</x-button>
            </form>
        @else
            <x-empty-state kind="cargas" title="Ninguna fila es válida." text="Corrija los errores en el archivo y vuelva a subirlo.">
                <x-slot:body><x-link-arrow :href="route('cargas.create', ['tipo' => $type->key()])">Subir otro archivo</x-link-arrow></x-slot:body>
            </x-empty-state>
        @endif
    </x-page>
</x-layouts.app>
