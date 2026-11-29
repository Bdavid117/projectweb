<x-layouts.app :user="$user" :nav-groups="$navGroups" title="Bitácora · Trayectoria Estudiantil">
    <x-page>
        <x-page-header title="Bitácora" subtitle="Quién hizo qué y cuándo: cambios de cuentas, catálogos, datos del estudiante, tutorías y solicitudes." />

        <nav aria-label="Fuente de la bitácora" class="flex gap-2 border-b border-[var(--trz-linea)]">
            @foreach(['acciones' => 'Acciones del sistema', 'solicitudes' => 'Estados de solicitudes'] as $key => $label)
                <a href="{{ route('bitacora.index', $key === 'acciones' ? [] : ['fuente' => $key]) }}" @if($source === $key) aria-current="page" @endif
                   class="-mb-px border-b-[3px] px-3 py-2.5 text-[15px] font-semibold {{ $source === $key ? 'border-[var(--trz-hilo)] text-[var(--trz-tinta)]' : 'border-transparent text-[var(--trz-texto-2)] hover:text-[var(--trz-tinta)]' }}">{{ $label }}</a>
            @endforeach
        </nav>

        @if($source === 'acciones')
            <x-filter-bar :action="route('bitacora.index')">
                <x-search-field name="q" :value="$filters['q']" placeholder="Buscar por usuario" />
                <div class="w-full sm:w-[220px]"><x-filter-select name="grupo" all="Tipo: todos" :options="$groupOptions" :selected="$filters['grupo']" /></div>
                <x-button variant="secondary" type="submit">Filtrar</x-button>
            </x-filter-bar>

            @if($entries->isEmpty())
                <x-empty-state kind="bitacora" title="No hay acciones registradas con esos filtros." text="Cada alta, edición o baja queda aquí con su responsable, la fecha y los valores que cambiaron." />
            @else
                <ul class="flex flex-col">
                    @foreach($entries as $entry)
                        <li class="flex flex-col gap-1.5 border-b border-[var(--trz-linea)] py-4 first:border-t">
                            <div class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
                                <p class="text-[15px] text-[var(--trz-tinta)]"><span class="font-semibold">{{ $entry['who'] }}</span> · {{ $entry['what'] }} <span class="text-[var(--trz-texto-2)]">({{ $entry['subject'] }})</span></p>
                                <span class="text-[13px] text-[var(--trz-texto-2)]">{{ $entry['when'] }}</span>
                            </div>
                            @if($entry['changes'] !== [])
                                <dl class="grid grid-cols-[minmax(110px,auto)_1fr] gap-x-4 gap-y-0.5 text-[13px]">
                                    @foreach($entry['changes'] as $change)
                                        <dt class="text-[var(--trz-texto-2)]">{{ $change['field'] }}</dt>
                                        <dd class="inline-flex flex-wrap items-center gap-1.5 text-[var(--trz-tinta)]">
                                            <span class="text-[var(--trz-texto-2)]">{{ $change['from'] }}</span>
                                            <x-ui-icon name="arrow-right" class="h-3 w-3 text-[var(--trz-texto-3)]" />
                                            <span class="font-semibold">{{ $change['to'] }}</span>
                                        </dd>
                                    @endforeach
                                </dl>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
        @elseif($entries->isEmpty())
            <x-empty-state kind="bitacora" title="Aún no hay actividad registrada." text="Los cambios de estado de las solicitudes aparecerán aquí con responsable y fecha." />
        @else
            <table class="hidden w-full text-[15px] md:table">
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
