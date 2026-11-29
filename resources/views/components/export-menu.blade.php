@props(['excel', 'pdf', 'label' => 'Exportar'])

<div class="relative" x-data="{ open: false }" @keydown.escape.window="open = false" @click.outside="open = false">
    <x-button variant="subtle" icon="download" aria-haspopup="true" ::aria-expanded="open" @click="open = !open">{{ $label }}</x-button>
    <div x-show="open" x-cloak x-transition.origin.top.right class="absolute right-0 top-full z-20 mt-1 flex min-w-[190px] flex-col overflow-hidden rounded-[var(--radius-md)] border border-[var(--trz-linea)] bg-[var(--trz-superficie)] shadow-lg">
        <a href="{{ $excel }}" class="flex items-center gap-2.5 px-4 py-2.5 text-sm text-[var(--trz-tinta)] hover:bg-[var(--trz-hilo-fondo)]">
            <x-ui-icon name="file-spreadsheet" class="h-4 w-4 text-[var(--trz-texto-2)]" />Excel (.xlsx)
        </a>
        <a href="{{ $pdf }}" class="flex items-center gap-2.5 px-4 py-2.5 text-sm text-[var(--trz-tinta)] hover:bg-[var(--trz-hilo-fondo)]">
            <x-ui-icon name="file-text" class="h-4 w-4 text-[var(--trz-texto-2)]" />PDF
        </a>
    </div>
</div>
