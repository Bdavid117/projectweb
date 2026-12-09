<x-layouts.app :user="$user" :nav-groups="$navGroups" title="Detalle de la carga · Trayectoria Estudiantil">
    <x-page>
        <x-page-header title="Detalle de la carga" :subtitle="$typeLabel.' · '.$batch->archivo.' · '.$batch->created_at->format('d/m/Y H:i').' · '.$batch->user->name" :back="route('cargas.index')" back-label="Cargas desde Excel" />

        @php
            $cards = [['Insertadas', $batch->filas_insertadas, 'Cuentas o registros nuevos.'], ['Actualizadas', $batch->filas_actualizadas, 'Ya existían y se completaron.'], ['Rechazadas', $batch->filas_error, 'No se guardaron: ver el motivo abajo.']];
            if ($batch->skipped() > 0) {
                $cards[] = ['Omitidas', $batch->skipped(), 'De otro plan: no son errores y no se guardaron.'];
            }
        @endphp
        <dl class="grid grid-cols-1 gap-4 {{ count($cards) > 3 ? 'sm:grid-cols-2 lg:grid-cols-4' : 'sm:grid-cols-3' }}">
            @foreach($cards as [$label, $value, $note])
                <div class="flex flex-col gap-1 rounded-[var(--radius-lg)] border border-[var(--trz-linea)] bg-[var(--trz-superficie)] p-5">
                    <dt class="text-sm font-semibold text-[var(--trz-texto-2)]">{{ $label }}</dt>
                    <dd class="font-display text-[34px] font-semibold leading-none {{ $label === 'Rechazadas' && $value > 0 ? 'text-[var(--trz-alerta)]' : 'text-[var(--trz-tinta)]' }}">{{ $value }}</dd>
                    <dd class="text-[13px] text-[var(--trz-texto-2)]">{{ $note }}</dd>
                </div>
            @endforeach
        </dl>

        @if($notes !== [])
            <ul class="flex flex-col gap-1.5 rounded-[var(--radius-lg)] border border-[var(--trz-linea)] bg-[var(--trz-superficie)] p-5 text-[15px] text-[var(--trz-tinta)]">
                @foreach($notes as $note)
                    <li class="flex items-start gap-2"><x-ui-icon name="circle-check" class="mt-0.5 h-4 w-4 shrink-0 text-[var(--trz-texto-2)]" />{{ $note }}</li>
                @endforeach
            </ul>
        @endif

        <x-section title="Filas rechazadas" note="El número es la fila del archivo de Excel. Corrija esas filas y vuelva a cargar solo ellas: las que ya se guardaron no se duplican.">
            @if(count($rejections) === 0)
                <x-empty-state kind="cargas" title="Ninguna fila fue rechazada." text="Todas las filas del archivo se guardaron." />
            @else
                <div class="hidden overflow-x-auto md:block">
                <table class="w-full text-[15px]">
                    <caption class="sr-only">Filas rechazadas y su motivo</caption>
                    <thead>
                        <tr class="border-b-[1.5px] border-[var(--trz-linea)] text-[13px] font-semibold text-[var(--trz-texto-2)]">
                            <th scope="col" class="w-24 py-2.5 pr-4 text-left font-semibold">Fila</th>
                            <th scope="col" class="py-2.5 pl-4 text-left font-semibold">Motivo</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($rejections as $rejection)
                            <tr class="border-b border-[var(--trz-linea)] align-top">
                                <th scope="row" class="py-3.5 pr-4 text-left font-semibold text-[var(--trz-tinta)]">{{ $rejection['fila'] }}</th>
                                <td class="py-3.5 pl-4 text-[var(--trz-tinta)] [overflow-wrap:anywhere]">{{ $rejection['motivo'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                </div>

                <ul class="flex flex-col md:hidden">
                    @foreach($rejections as $rejection)
                        <li class="flex flex-col gap-1 border-b border-[var(--trz-linea)] py-3.5 first:border-t">
                            <span class="text-[15px] font-semibold text-[var(--trz-tinta)]">Fila {{ $rejection['fila'] }}</span>
                            <span class="text-[15px] text-[var(--trz-tinta)]">{{ $rejection['motivo'] }}</span>
                        </li>
                    @endforeach
                </ul>

                @if($truncated)
                    <p class="text-[15px] text-[var(--trz-texto-2)]">Se muestran los primeros {{ count($rejections) }} rechazos de {{ $batch->filas_error }}. Corrija esos y vuelva a cargar para ver el resto.</p>
                @endif
            @endif
        </x-section>

        <x-link-arrow :href="route('bitacora.index', ['tipo' => 'carga', 'registro' => $batch->id])">Ver este lote en la bitácora</x-link-arrow>
    </x-page>
</x-layouts.app>
