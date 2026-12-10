@props(['items'])

{{-- «Lo que sigue»: lo que la persona tiene por delante, con hechos que ya están en sus pantallas (trámites abiertos, fechas de su práctica,
     su trabajo de grado, lo que espera validación y cuánto del plan le falta). Cada fila lleva a su pantalla. No hay calendario de
     semestres ni estimación de cuándo terminaría (ver App\Support\StudentDashboard::next). --}}
<section aria-labelledby="lo-que-sigue" class="flex min-w-0 flex-col gap-3">
    <h3 id="lo-que-sigue" class="font-display text-xl font-semibold leading-tight text-[var(--trz-tinta)]">Lo que sigue</h3>

    @if($items === [])
        <p class="text-[15px] leading-relaxed text-[var(--trz-texto-2)]">Por ahora no tiene nada pendiente.</p>
    @else
        <ul class="flex flex-col border-t border-[var(--trz-linea)]">
            @foreach($items as $item)
                <li class="border-b border-[var(--trz-linea)]">
                    <a href="{{ $item['href'] }}" class="flex items-center gap-3 py-3 hover:bg-[var(--trz-hilo-fondo)]">
                        <x-ui-icon :name="$item['icon']" class="h-5 w-5 shrink-0 text-[var(--trz-hilo-texto)]" />
                        <span class="flex min-w-0 flex-1 flex-col">
                            <span class="text-base font-semibold text-[var(--trz-tinta)] [overflow-wrap:anywhere]">{{ $item['title'] }}</span>
                            <span class="text-sm text-[var(--trz-texto-2)] [overflow-wrap:anywhere]">{{ $item['detail'] }}</span>
                        </span>
                        <x-ui-icon name="arrow-right" class="h-4 w-4 shrink-0 text-[var(--trz-hilo-texto)]" />
                    </a>
                </li>
            @endforeach
        </ul>
    @endif
</section>
