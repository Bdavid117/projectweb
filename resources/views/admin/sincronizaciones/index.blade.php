<x-layouts.app :user="$user" :nav-groups="$navGroups" title="Sincronizaciones · Trayectoria Estudiantil">
    <x-page>
        <x-page-header title="Sincronizaciones" subtitle="Cada vez que se trae la historia académica de la API institucional queda aquí, con su fecha, su estado y el mensaje de error si lo hubo.">
            <x-slot:actions>
                @if($configured)
                    <form method="POST" action="{{ route('sync.run') }}" class="flex flex-wrap items-end gap-3">
                        @csrf
                        @if($usesPeriod)
                            <div class="w-full min-w-56 sm:w-64">
                                <x-form-field label="Periodo" name="periodo" type="select" help="La API guarda una foto distinta por periodo.">
                                    <option value="">Periodo de hoy{{ $todayTerm ? " ({$todayTerm})" : '' }}</option>
                                    <option value="todos" @selected(old('periodo') === 'todos')>Todos los periodos</option>
                                    @foreach($periods as $code)
                                        <option value="{{ $code }}" @selected(old('periodo') === $code)>{{ $code }}</option>
                                    @endforeach
                                </x-form-field>
                            </div>
                        @endif
                        <x-button variant="primary" type="submit" icon="rotate-ccw" data-busy-label="Sincronizando…">Sincronizar ahora</x-button>
                    </form>
                @endif
            </x-slot:actions>
        </x-page-header>

        @if($configured && $source)
            <p class="text-[15px] text-[var(--trz-texto-2)]">Fuente de los datos: <span class="font-semibold text-[var(--trz-tinta)]">{{ $source }}</span></p>
        @endif

        @unless($configured)
            <div class="flex items-start gap-3 rounded-[var(--radius-lg)] bg-[var(--trz-hilo-fondo)] px-4 py-3.5">
                <x-ui-icon name="info" class="mt-0.5 h-5 w-5 shrink-0 text-[var(--trz-hilo-texto)]" />
                <p class="text-[15px] leading-snug text-[var(--trz-tinta)]">La API institucional no está configurada. Defina <span class="font-semibold">INSTITUTIONAL_API_URL</span> (y <span class="font-semibold">INSTITUTIONAL_API_TOKEN</span>) en el archivo <span class="font-semibold">.env</span> para poder sincronizar; mientras tanto la sincronización automática de cada madrugada no corre.</p>
            </div>
        @endunless

        @if($configured && ! $usesPeriod)
            <div class="flex items-start gap-3 rounded-[var(--radius-lg)] bg-[var(--trz-hilo-fondo)] px-4 py-3.5">
                <x-ui-icon name="info" class="mt-0.5 h-5 w-5 shrink-0 text-[var(--trz-hilo-texto)]" />
                <p class="text-[15px] leading-snug text-[var(--trz-tinta)]">La dirección de la API no lleva <span class="font-semibold">{periodo}</span>, así que siempre se trae la misma foto (la de hoy). Para poder elegir un periodo o sincronizar todos, termine <span class="font-semibold">INSTITUTIONAL_API_URL</span> en <span class="font-semibold">/{periodo}</span>.</p>
            </div>
        @endif

        @if($logs->isEmpty())
            <x-empty-state kind="cargas" title="Aún no se ha sincronizado nada." text="Cuando corra la primera sincronización, aparecerá aquí con su resultado." />
        @else
            <div class="hidden overflow-x-auto md:block">
            <table class="w-full text-[15px]">
                <caption class="sr-only">Sincronizaciones con la API institucional</caption>
                <thead>
                    <tr class="border-b-[1.5px] border-[var(--trz-linea)] text-[13px] font-semibold text-[var(--trz-texto-2)]">
                        <th scope="col" class="py-2.5 pr-4 text-left font-semibold">Fecha</th>
                        <th scope="col" class="px-4 py-2.5 text-left font-semibold">Periodo</th>
                        <th scope="col" class="px-4 py-2.5 text-left font-semibold">Estado</th>
                        <th scope="col" class="px-4 py-2.5 text-right font-semibold">Registros</th>
                        <th scope="col" class="px-4 py-2.5 text-left font-semibold">Mensaje</th>
                        <th scope="col" class="py-2.5 pl-4 text-right font-semibold"><span class="sr-only">Acciones</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($logs as $log)
                        <tr class="border-b border-[var(--trz-linea)] align-top">
                            <td class="whitespace-nowrap py-3.5 pr-4 text-[var(--trz-texto-2)]">{{ $log['when'] }}</td>
                            <td class="whitespace-nowrap px-4 py-3.5 text-[var(--trz-tinta)]">{{ $log['term'] }}</td>
                            <td class="px-4 py-3.5"><x-status-badge :text="$log['state']" :tone="$log['tone']" /></td>
                            <td class="px-4 py-3.5 text-right text-[var(--trz-tinta)]">{{ $log['records'] }}</td>
                            <td class="px-4 py-3.5 text-sm text-[var(--trz-texto-2)] [overflow-wrap:anywhere]"><span class="whitespace-pre-line">{{ $log['message'] ?? '—' }}</span></td>
                            <td class="py-3.5 pl-4 text-right">
                                <div class="flex flex-col items-end gap-1.5">
                                @if($log['rows'] > 0)
                                    <a href="{{ route('sync.show', $log['id']) }}" class="whitespace-nowrap font-semibold text-[var(--trz-hilo-texto)] hover:underline">Ver datos ({{ $log['rows'] }})<span class="sr-only"> de la sincronización del {{ $log['when'] }}</span></a>
                                @endif
                                @if($log['canRetry'])
                                    <form method="POST" action="{{ route('sync.retry', $log['id']) }}">
                                        @csrf
                                        <button type="submit" class="font-semibold text-[var(--trz-hilo-texto)] hover:underline" data-busy-label="Reintentando…">Reintentar<span class="sr-only"> la sincronización del {{ $log['when'] }}</span></button>
                                    </form>
                                @endif
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            </div>

            <ul class="flex flex-col md:hidden">
                @foreach($logs as $log)
                    <li class="flex flex-col gap-1.5 border-b border-[var(--trz-linea)] py-3.5 first:border-t">
                        <span class="flex items-center justify-between gap-3">
                            <span class="text-base font-semibold text-[var(--trz-tinta)]">{{ $log['when'] }}</span>
                            <x-status-badge :text="$log['state']" :tone="$log['tone']" />
                        </span>
                        <span class="text-[13px] text-[var(--trz-texto-2)]">Periodo {{ $log['term'] }} · {{ $log['records'] }} registros</span>
                        @if($log['message'])
                            <span class="whitespace-pre-line text-[13px] text-[var(--trz-texto-2)]">{{ $log['message'] }}</span>
                        @endif
                        @if($log['rows'] > 0)
                            <a href="{{ route('sync.show', $log['id']) }}" class="inline-flex min-h-11 items-center text-[15px] font-semibold text-[var(--trz-hilo-texto)] hover:underline max-md:-my-2.5">Ver datos ({{ $log['rows'] }})<span class="sr-only"> de la sincronización del {{ $log['when'] }}</span></a>
                        @endif
                        @if($log['canRetry'])
                            <form method="POST" action="{{ route('sync.retry', $log['id']) }}">
                                @csrf
                                <button type="submit" class="inline-flex min-h-11 items-center text-[15px] font-semibold text-[var(--trz-hilo-texto)] hover:underline max-md:-my-2.5" data-busy-label="Reintentando…">Reintentar<span class="sr-only"> la sincronización del {{ $log['when'] }}</span></button>
                            </form>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif

        <x-pagination :paginator="$logs" noun="sincronizaciones" />
    </x-page>
</x-layouts.app>
