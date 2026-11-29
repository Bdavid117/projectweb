<x-layouts.app :user="$user" :nav-groups="$navGroups" title="Mis trabajos de grado · Trayectoria Estudiantil">
    <x-page>
        <x-page-header title="Mis trabajos de grado" subtitle="Los trabajos que usted dirige o codirige, con su estado y su traza. La ficha completa del estudiante solo la ve si aceptó su tutoría." />

        @if($theses->isEmpty())
            <x-empty-state kind="tesis" title="No dirige ningún trabajo de grado." text="Coordinación le asigna los trabajos al registrarlos." />
        @else
            <ul class="flex flex-col border-t border-[var(--trz-linea)]">
                @foreach($theses as $item)
                    <li class="flex flex-wrap items-center justify-between gap-4 border-b border-[var(--trz-linea)] py-4">
                        <div class="flex min-w-0 flex-col gap-0.5">
                            <a href="{{ route('theses.manage', $item['id']) }}" class="text-base font-semibold text-[var(--trz-tinta)] hover:text-[var(--trz-hilo-texto)] hover:underline">{{ $item['student'] }}</a>
                            <p class="text-sm text-[var(--trz-texto-2)]">{{ $item['code'] }} · {{ $item['modality'] }} · {{ $item['term'] }} · {{ $item['role'] }}</p>
                            <p class="text-sm text-[var(--trz-texto-2)]">{{ $item['title'] }}</p>
                        </div>
                        <div class="flex shrink-0 items-center gap-4">
                            <x-status-badge :text="$item['status']" :tone="$item['tone']" />
                            <x-link-arrow :href="route('theses.manage', $item['id'])">Abrir<span class="sr-only"> el trabajo de grado de {{ $item['student'] }}</span></x-link-arrow>
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
    </x-page>
</x-layouts.app>
