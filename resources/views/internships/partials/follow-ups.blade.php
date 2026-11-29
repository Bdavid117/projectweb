{{-- RF-23: seguimientos de la práctica, del más reciente al más antiguo. Lo usan la pantalla de la práctica, la ficha y «Mi práctica». --}}
@forelse($followUps as $followUp)
    @if($loop->first)<ul class="flex flex-col border-t border-[var(--trz-linea)]">@endif
    <li class="flex items-start gap-4 border-b border-[var(--trz-linea)] py-4">
        <x-stream-mark kind="acompanamiento" class="mt-1.5" />
        <div class="flex min-w-0 flex-1 flex-col gap-1">
            <p class="text-sm text-[var(--trz-texto-2)]"><span class="font-semibold text-[var(--trz-tinta)]">{{ $followUp['date'] }}</span> · {{ $followUp['author'] }}</p>
            <p class="text-[15px] leading-relaxed text-[var(--trz-tinta)]">{{ $followUp['observation'] }}</p>
        </div>
        @if($followUp['editUrl'] ?? null)
            <x-link-arrow :href="$followUp['editUrl']" icon="pencil" class="shrink-0 print:hidden">Editar<span class="sr-only"> el seguimiento del {{ $followUp['date'] }}</span></x-link-arrow>
        @endif
    </li>
    @if($loop->last)</ul>@endif
@empty
    <x-empty-state kind="practica" title="Sin seguimientos registrados." />
@endforelse
