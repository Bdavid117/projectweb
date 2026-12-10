<x-layouts.app :user="$user" :nav-groups="$navGroups" title="Datos consumidos · Trayectoria Estudiantil">
    <x-page>
        <div><x-back-link :href="route('sync.index')">Sincronizaciones</x-back-link></div>

        <x-page-header title="Datos consumidos" :subtitle="'Lo que la API institucional entregó en la sincronización del '.$log['when'].($log['term'] ? ' (periodo '.$log['term'].')' : '').', con lo que se hizo con cada fila.'">
            <x-slot:actions>
                <x-status-badge :text="$log['state']" :tone="$log['tone']" />
            </x-slot:actions>
        </x-page-header>

        @if($total === 0)
            <x-empty-state kind="cargas" title="Esta corrida no guardó los datos que recibió." :text="'Las sincronizaciones que fallaron antes de recibir datos, las anteriores a esta pantalla y las de más de '.(int) config('program.sync_detail_days').' días (el detalle se depura al guardar una corrida nueva del mismo periodo) no tienen filas que mostrar.'" />
        @else
            <div class="flex flex-col gap-3">
                <x-frase>La API entregó {{ $total }} {{ $total === 1 ? 'fila' : 'filas' }}{{ $log['term'] ? ' del periodo '.$log['term'] : '' }}.</x-frase>
                <p class="text-[15px] text-[var(--trz-texto-2)]">
                    @foreach($counts as $item)
                        <span class="whitespace-nowrap"><span class="font-semibold text-[var(--trz-tinta)]">{{ $item['total'] }}</span> {{ $item['label'] }}</span>@if(! $loop->last) · @endif
                    @endforeach
                </p>
            </div>

            <x-filter-bar :action="route('sync.show', $log['id'])" class="items-end">
                <div class="w-full sm:w-[230px]"><x-filter-select name="resultado" all="Resultado: todos" :options="$resultOptions" :selected="$filters['resultado'] ?: null" /></div>
                <x-search-field name="q" :value="$filters['q']" placeholder="Documento" />
                <x-button variant="secondary" type="submit">Filtrar</x-button>
            </x-filter-bar>

            @if($rows->isEmpty())
                <x-empty-state kind="cargas" title="Ninguna fila coincide con ese filtro." text="Quite el filtro o busque otro documento." />
            @else
                <div class="hidden overflow-x-auto md:block">
                <table class="w-full text-[15px]">
                    <caption class="sr-only">Datos que entregó la API en esta sincronización</caption>
                    <thead>
                        <tr class="border-b-[1.5px] border-[var(--trz-linea)] text-[13px] font-semibold text-[var(--trz-texto-2)]">
                            <th scope="col" class="py-2.5 pr-4 text-left font-semibold">Documento</th>
                            <th scope="col" class="px-4 py-2.5 text-left font-semibold">Estudiante</th>
                            <th scope="col" class="px-4 py-2.5 text-right font-semibold">PAPA</th>
                            <th scope="col" class="px-4 py-2.5 text-right font-semibold">Promedio</th>
                            <th scope="col" class="px-4 py-2.5 text-right font-semibold">Cupo de créditos</th>
                            <th scope="col" class="px-4 py-2.5 text-right font-semibold">Avance (%)</th>
                            <th scope="col" class="px-4 py-2.5 text-right font-semibold">Matrículas</th>
                            <th scope="col" class="py-2.5 pl-4 text-left font-semibold">Qué se hizo</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($rows as $row)
                            <tr class="border-b border-[var(--trz-linea)] align-top">
                                <td class="whitespace-nowrap py-3.5 pr-4 text-[var(--trz-tinta)]">{{ $row['document'] }}</td>
                                <td class="px-4 py-3.5 [overflow-wrap:anywhere]">
                                    @if($row['student'])
                                        <a href="{{ $row['student']['url'] }}" class="font-semibold text-[var(--trz-hilo-texto)] hover:underline">{{ $row['student']['name'] }}</a>
                                    @else
                                        <span class="text-[var(--trz-texto-3)]">—</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3.5 text-right tabular-nums">{{ $row['papa'] }}</td>
                                <td class="px-4 py-3.5 text-right tabular-nums">{{ $row['average'] }}</td>
                                <td class="px-4 py-3.5 text-right tabular-nums">{{ $row['credits'] }}</td>
                                <td class="px-4 py-3.5 text-right tabular-nums">{{ $row['advance'] }}</td>
                                <td class="px-4 py-3.5 text-right tabular-nums">{{ $row['enrollments'] }}</td>
                                <td class="py-3.5 pl-4">
                                    <x-status-badge :text="$row['result']" :tone="$row['tone']" />
                                    @if($row['message'])
                                        <span class="mt-1.5 block max-w-[34ch] text-sm text-[var(--trz-texto-2)] [overflow-wrap:anywhere]">{{ $row['message'] }}</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                </div>

                <ul class="flex flex-col md:hidden">
                    @foreach($rows as $row)
                        <li class="flex flex-col gap-1.5 border-b border-[var(--trz-linea)] py-3.5 first:border-t">
                            <span class="flex items-center justify-between gap-3">
                                <span class="text-base font-semibold text-[var(--trz-tinta)] [overflow-wrap:anywhere]">{{ $row['document'] }}</span>
                                <x-status-badge :text="$row['result']" :tone="$row['tone']" />
                            </span>
                            @if($row['student'])
                                <a href="{{ $row['student']['url'] }}" class="inline-flex min-h-11 items-center text-[15px] font-semibold text-[var(--trz-hilo-texto)] hover:underline max-md:-my-2.5 [overflow-wrap:anywhere]">{{ $row['student']['name'] }}</a>
                            @endif
                            <span class="text-[13px] text-[var(--trz-texto-2)]">PAPA {{ $row['papa'] }} · promedio {{ $row['average'] }} · cupo {{ $row['credits'] }} · avance {{ $row['advance'] }} % · matrículas {{ $row['enrollments'] }}</span>
                            @if($row['message'])
                                <span class="text-[13px] text-[var(--trz-texto-2)] [overflow-wrap:anywhere]">{{ $row['message'] }}</span>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif

            <x-pagination :paginator="$rows" noun="filas" />
        @endif
    </x-page>
</x-layouts.app>
