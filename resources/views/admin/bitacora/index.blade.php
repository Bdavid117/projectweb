@php
    $isData = $source === 'datos';
    $hasFilters = $isData && collect($filters)->filter(fn ($v) => $v !== '' && $v !== 0)->isNotEmpty();
    $recordScope = $isData && $filters['tipo'] !== '' && $filters['registro'] > 0
        ? ($typeOptions[$filters['tipo']] ?? 'Registro').' #'.$filters['registro']
        : null;
@endphp
<x-layouts.app :user="$user" :nav-groups="$navGroups" title="Bitácora · Trayectoria Estudiantil">
    <x-page>
        <x-page-header title="Bitácora" :subtitle="$isData ? 'Qué cambió, quién lo hizo y cuándo, con el valor anterior y el nuevo.' : 'Registro de cambios de estado en solicitudes, con responsable y fecha.'" />

        <nav aria-label="Origen de la bitácora" class="flex flex-wrap gap-2">
            <a href="{{ route('bitacora.index') }}" @if($isData) aria-current="page" @endif class="inline-flex min-h-[var(--control-height)] items-center rounded-[var(--radius-md)] border-[1.5px] px-4 text-[15px] font-semibold {{ $isData ? 'border-[var(--trz-hilo)] bg-[var(--trz-hilo-fondo)] text-[var(--trz-hilo-texto)]' : 'border-[var(--trz-borde-control)] text-[var(--trz-tinta)] hover:border-[var(--trz-tinta)]' }}">Cambios de datos</a>
            <a href="{{ route('bitacora.index', ['origen' => 'solicitudes']) }}" @if(! $isData) aria-current="page" @endif class="inline-flex min-h-[var(--control-height)] items-center rounded-[var(--radius-md)] border-[1.5px] px-4 text-[15px] font-semibold {{ ! $isData ? 'border-[var(--trz-hilo)] bg-[var(--trz-hilo-fondo)] text-[var(--trz-hilo-texto)]' : 'border-[var(--trz-borde-control)] text-[var(--trz-tinta)] hover:border-[var(--trz-tinta)]' }}">Estados de solicitudes</a>
        </nav>

        @if($isData)
            @if($recordScope)
                <div class="flex flex-wrap items-center justify-between gap-3 rounded-[var(--radius-lg)] bg-[var(--trz-hilo-fondo)] px-4 py-3.5">
                    <p class="text-[15px] leading-snug text-[var(--trz-tinta)]">Historial de cambios de <span class="font-semibold">{{ $recordScope }}</span>.</p>
                    <a href="{{ route('bitacora.index') }}" class="text-[15px] font-semibold text-[var(--trz-hilo-texto)] hover:underline max-md:-my-2.5 max-md:inline-flex max-md:min-h-11 max-md:items-center">Ver toda la bitácora</a>
                </div>
            @endif

            <x-filter-bar :action="route('bitacora.index')" class="items-end">
                <div class="w-full sm:w-[210px]"><x-filter-select name="tipo" all="Tipo de registro: todos" :options="$typeOptions" :selected="$filters['tipo']" /></div>
                <div class="w-full sm:w-[200px]"><x-filter-select name="autor" all="Autor: todos" :options="$authorOptions" :selected="$filters['autor'] ?: null" /></div>
                <x-search-field name="registro" :value="$filters['registro'] ?: ''" placeholder="N.º de registro" />
                <div class="w-full sm:w-[165px]"><x-form-field label="Desde" name="desde" type="date" icon="calendar" :value="$filters['desde']" /></div>
                <div class="w-full sm:w-[165px]"><x-form-field label="Hasta" name="hasta" type="date" icon="calendar" :value="$filters['hasta']" /></div>
                <x-button variant="secondary" type="submit">Filtrar</x-button>
            </x-filter-bar>
        @endif

        @if($entries->isEmpty())
            @if($hasFilters)
                <x-empty-state kind="bitacora" title="No hay cambios que coincidan con los filtros." />
            @elseif($isData)
                <x-empty-state kind="bitacora" title="Aún no hay cambios registrados." text="Las altas, ediciones y bajas de datos aparecerán aquí con su autor y fecha." />
            @else
                <x-empty-state kind="bitacora" title="Aún no hay actividad registrada." text="Los cambios de estado de las solicitudes aparecerán aquí con responsable y fecha." />
            @endif
        @elseif($isData)
            <div class="hidden overflow-x-auto md:block">
            <table class="w-full text-[15px]">
                <caption class="sr-only">Cambios de datos registrados</caption>
                <thead>
                    <tr class="border-b-[1.5px] border-[var(--trz-linea)] text-[13px] font-semibold text-[var(--trz-texto-2)]">
                        <th scope="col" class="py-2.5 pr-4 text-left font-semibold">Fecha</th>
                        <th scope="col" class="px-4 py-2.5 text-left font-semibold">Usuario</th>
                        <th scope="col" class="px-4 py-2.5 text-left font-semibold">Registro</th>
                        <th scope="col" class="px-4 py-2.5 text-left font-semibold">Acción</th>
                        <th scope="col" class="py-2.5 pl-4 text-left font-semibold">Cambios</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($entries as $entry)
                        <tr class="border-b border-[var(--trz-linea)] align-top">
                            <td class="whitespace-nowrap py-3.5 pr-4 text-[var(--trz-texto-2)]">{{ $entry['when'] }}</td>
                            <td class="px-4 py-3.5 text-[var(--trz-texto-2)] [overflow-wrap:anywhere]">{{ $entry['who'] }}</td>
                            <td class="px-4 py-3.5 [overflow-wrap:anywhere]">
                                @if($entry['history'])
                                    <a href="{{ $entry['history'] }}" class="font-semibold text-[var(--trz-tinta)] hover:text-[var(--trz-hilo-texto)] hover:underline">{{ $entry['record'] }}<span class="sr-only">: ver su historial de cambios</span></a>
                                @else
                                    <span class="font-semibold text-[var(--trz-tinta)]">{{ $entry['record'] }}</span>
                                @endif
                            </td>
                            <td class="px-4 py-3.5 text-[var(--trz-tinta)]">{{ $entry['action'] }}</td>
                            <td class="py-3.5 pl-4 [overflow-wrap:anywhere]">
                                @forelse($entry['changes'] as $change)
                                    <p class="text-sm leading-snug"><span class="font-semibold text-[var(--trz-tinta)]">{{ $change['field'] }}:</span> <span class="text-[var(--trz-texto-2)]">{{ $change['from'] ?? '—' }}</span> <span aria-hidden="true">→</span><span class="sr-only">a</span> <span class="font-semibold text-[var(--trz-tinta)]">{{ $change['to'] ?? '—' }}</span></p>
                                @empty
                                    <span class="text-sm text-[var(--trz-texto-2)]">—</span>
                                @endforelse
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            </div>

            <ul class="flex flex-col md:hidden">
                @foreach($entries as $entry)
                    <li class="flex flex-col gap-1.5 border-b border-[var(--trz-linea)] py-3.5 first:border-t">
                        <span class="text-[15px] font-semibold text-[var(--trz-tinta)]">{{ $entry['action'] }}</span>
                        @if($entry['history'])
                            <a href="{{ $entry['history'] }}" class="text-[15px] font-semibold text-[var(--trz-hilo-texto)] hover:underline max-md:-my-2.5 max-md:inline-flex max-md:min-h-11 max-md:items-center">{{ $entry['record'] }}<span class="sr-only">: ver su historial de cambios</span></a>
                        @else
                            <span class="text-[15px] text-[var(--trz-tinta)]">{{ $entry['record'] }}</span>
                        @endif
                        <span class="text-[13px] text-[var(--trz-texto-2)]">{{ $entry['when'] }} · {{ $entry['who'] }}</span>
                        @foreach($entry['changes'] as $change)
                            <p class="text-[13px] leading-snug"><span class="font-semibold text-[var(--trz-tinta)]">{{ $change['field'] }}:</span> <span class="text-[var(--trz-texto-2)]">{{ $change['from'] ?? '—' }}</span> <span aria-hidden="true">→</span><span class="sr-only">a</span> <span class="font-semibold text-[var(--trz-tinta)]">{{ $change['to'] ?? '—' }}</span></p>
                        @endforeach
                    </li>
                @endforeach
            </ul>
        @else
            <div class="hidden overflow-x-auto md:block">
            <table class="w-full text-[15px]">
                <caption class="sr-only">Bitácora de cambios de estado</caption>
                <thead>
                    <tr class="border-b-[1.5px] border-[var(--trz-linea)] text-[13px] font-semibold text-[var(--trz-texto-2)]">
                        <th scope="col" class="py-2.5 pr-4 text-left font-semibold">Fecha</th>
                        <th scope="col" class="px-4 py-2.5 text-left font-semibold">Usuario</th>
                        <th scope="col" class="px-4 py-2.5 text-left font-semibold">Registro</th>
                        <th scope="col" class="py-2.5 pl-4 text-left font-semibold">Cambio</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($entries as $entry)
                        <tr class="border-b border-[var(--trz-linea)]">
                            <td class="py-3.5 pr-4 text-[var(--trz-texto-2)]">{{ $entry['when'] }}</td>
                            <td class="px-4 py-3.5 text-[var(--trz-texto-2)]">{{ $entry['who'] }}</td>
                            <td class="px-4 py-3.5"><a href="{{ $entry['url'] }}" class="font-semibold text-[var(--trz-tinta)] hover:text-[var(--trz-hilo-texto)] hover:underline">{{ $entry['what'] }}</a></td>
                            <td class="py-3.5 pl-4">
                                <span class="inline-flex items-center gap-2 text-sm"><span class="text-[var(--trz-texto-2)]">{{ $entry['from'] }}</span><x-ui-icon name="arrow-right" class="h-3.5 w-3.5 text-[var(--trz-texto-3)]" /><span class="font-semibold text-[var(--trz-tinta)]">{{ $entry['to'] }}</span></span>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            </div>

            <ul class="flex flex-col md:hidden">
                @foreach($entries as $entry)
                    <li class="flex flex-col gap-1 border-b border-[var(--trz-linea)] py-3.5 first:border-t">
                        <a href="{{ $entry['url'] }}" class="text-[15px] font-semibold text-[var(--trz-tinta)] hover:underline max-md:-my-3 max-md:py-3">{{ $entry['what'] }}</a>
                        <span class="text-[13px] text-[var(--trz-texto-2)]">{{ $entry['when'] }} · {{ $entry['who'] }}</span>
                        <span class="inline-flex items-center gap-2 text-[13px]"><span class="text-[var(--trz-texto-2)]">{{ $entry['from'] }}</span><x-ui-icon name="arrow-right" class="h-3.5 w-3.5 text-[var(--trz-texto-3)]" /><span class="font-bold text-[var(--trz-tinta)]">{{ $entry['to'] }}</span></span>
                    </li>
                @endforeach
            </ul>
        @endif

        <x-pagination :paginator="$entries" noun="registros" />
    </x-page>
</x-layouts.app>
