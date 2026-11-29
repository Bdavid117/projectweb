{{-- RF-20: traza de estados del trabajo de grado (del más reciente al alta). La usan la pantalla del trabajo, la ficha y «Mi trabajo de grado». --}}
@forelse($history as $entry)
    @if($loop->first)<ol class="flex flex-col border-t border-[var(--trz-linea)]">@endif
    <li class="flex items-start gap-4 border-b border-[var(--trz-linea)] py-3.5">
        <x-stream-mark :filled="$loop->first" class="mt-1.5" />
        <div class="flex min-w-0 flex-1 flex-col gap-1">
            <div class="flex flex-wrap items-center gap-2">
                <x-status-badge :text="$entry['to']" :tone="$entry['tone']" />
                <span class="text-sm text-[var(--trz-texto-2)]">{{ $entry['from'] ? 'desde '.$entry['from'] : 'Registro del trabajo de grado' }}</span>
            </div>
            <p class="text-sm text-[var(--trz-texto-2)]">{{ $entry['date'] }} · {{ $entry['author'] }}</p>
        </div>
    </li>
    @if($loop->last)</ol>@endif
@empty
    <p class="text-[15px] text-[var(--trz-texto-2)]">Sin cambios de estado registrados.</p>
@endforelse
