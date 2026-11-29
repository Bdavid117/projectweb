<x-layouts.app :user="$user" :nav-groups="$navGroups" title="Sincronización · Trayectoria Estudiantil">
    <x-page>
        <x-page-header title="Sincronización con la API institucional" subtitle="La historia académica (PAPA, promedio, créditos, avance y matrículas) llega del sistema institucional cada madrugada. No se edita a mano: los periodos cerrados se conservan y solo se actualiza el más reciente.">
            <x-slot:actions>
                <form method="POST" action="{{ route('sincronizaciones.run') }}">
                    @csrf
                    <x-button variant="primary" type="submit" icon="refresh-cw" :disabled="! $configured" data-busy-label="Sincronizando…">Sincronizar ahora</x-button>
                </form>
            </x-slot:actions>
        </x-page-header>

        @if(! $configured)
            <x-flash tone="danger" message="La API institucional no está configurada: defina HISTORIA_API_URL (y HISTORIA_API_TOKEN si aplica) en el archivo .env." />
        @elseif($simulated)
            <div class="flex items-center gap-3 rounded-[var(--radius-lg)] bg-[var(--trz-hilo-fondo)] px-4 py-3.5">
                <x-ui-icon name="info" class="h-5 w-5 shrink-0 text-[var(--trz-hilo-texto)]" />
                <p class="text-[15px] leading-snug text-[var(--trz-tinta)]">Modo simulado (HISTORIA_API_SIMULADA=true): las respuestas las da un simulador local con el mismo formato de la API. Configure HISTORIA_API_URL para usar el servicio real.</p>
            </div>
        @endif

        @if($logs->isEmpty())
            <x-empty-state kind="historia" title="Aún no se ha sincronizado." text="Cada ejecución, automática o manual, quedará aquí con su estado, los registros guardados y los problemas encontrados." />
        @else
            <ul class="flex flex-col">
                @foreach($logs as $log)
                    <li class="flex flex-col gap-2 border-b border-[var(--trz-linea)] py-4 first:border-t">
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <div class="flex flex-wrap items-center gap-3">
                                <x-status-badge :text="$log['state'][0]" :tone="$log['state'][1]" />
                                <span class="text-[15px] font-semibold text-[var(--trz-tinta)]">{{ $log['scope'] }}</span>
                                <span class="text-sm text-[var(--trz-texto-2)]">{{ $log['when'] }} · periodo {{ $log['term'] }} · {{ $log['records'] }} {{ $log['records'] === 1 ? 'registro guardado' : 'registros guardados' }}</span>
                            </div>
                            @if($log['retryable'])
                                <form method="POST" action="{{ route('sincronizaciones.retry', $log['id']) }}">
                                    @csrf
                                    <x-button variant="secondary" type="submit" icon="rotate-ccw" :disabled="! $configured">Reintentar</x-button>
                                </form>
                            @endif
                        </div>
                        @if($log['message'])
                            <pre class="whitespace-pre-wrap rounded-[var(--radius-md)] bg-[var(--trz-papel)] px-3.5 py-2.5 font-sans text-[13px] leading-relaxed text-[var(--trz-texto-2)]">{{ $log['message'] }}</pre>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif

        <x-pagination :paginator="$logs" noun="sincronizaciones" />
    </x-page>
</x-layouts.app>
