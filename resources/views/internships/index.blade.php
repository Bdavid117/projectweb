<x-layouts.app :user="$user" :nav-groups="$navGroups" title="Mis prácticas · Trayectoria Estudiantil">
    <x-page>
        <x-page-header title="Mis prácticas" subtitle="Las prácticas empresariales que usted asesora. Aquí registra los seguimientos y su apreciación final; la ficha completa del estudiante solo la ve si aceptó su tutoría." />

        @if($internships->isEmpty())
            <x-empty-state kind="practica" title="No asesora ninguna práctica." text="Coordinación le asigna las prácticas al registrarlas." />
        @else
            <ul class="flex flex-col border-t border-[var(--trz-linea)]">
                @foreach($internships as $item)
                    <li class="flex flex-wrap items-center justify-between gap-4 border-b border-[var(--trz-linea)] py-4">
                        <div class="flex min-w-0 flex-col gap-0.5">
                            <a href="{{ route('internships.manage', $item['id']) }}" class="text-base font-semibold text-[var(--trz-tinta)] hover:text-[var(--trz-hilo-texto)] hover:underline">{{ $item['student'] }}</a>
                            <p class="text-sm text-[var(--trz-texto-2)]">{{ $item['code'] }} · {{ $item['company'] }} · {{ $item['term'] }} · {{ $item['dates'] }}</p>
                            <p class="text-sm text-[var(--trz-texto-2)]">{{ $item['followUpCount'] === 1 ? '1 seguimiento' : $item['followUpCount'].' seguimientos' }}</p>
                        </div>
                        <div class="flex shrink-0 items-center gap-4">
                            <x-status-badge :text="$item['status']" :tone="$item['tone']" />
                            <x-link-arrow :href="route('internships.manage', $item['id'])">Abrir<span class="sr-only"> la práctica de {{ $item['student'] }}</span></x-link-arrow>
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
    </x-page>
</x-layouts.app>
