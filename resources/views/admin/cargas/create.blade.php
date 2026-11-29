<x-layouts.app :user="$user" :nav-groups="$navGroups" title="Nueva carga desde Excel · Trayectoria Estudiantil">
    <x-page>
        <x-page-header title="Nueva carga desde Excel" subtitle="Suba el archivo y revise fila por fila qué se va a guardar antes de confirmar." :back="route('cargas.index')" back-label="Cargas desde Excel" />

        <form method="POST" action="{{ route('cargas.preview') }}" enctype="multipart/form-data" class="flex max-w-[720px] flex-col gap-6">
            @csrf
            <fieldset class="flex flex-col gap-3">
                <legend class="mb-3 text-[15px] font-semibold text-[var(--trz-tinta)]">¿Qué va a cargar? *</legend>
                @php($current = \App\Support\Input::old('tipo', $selected ?? 'estudiantes'))
                @foreach($types as $key => $type)
                    <div class="flex flex-col gap-2 rounded-[var(--radius-lg)] border border-[var(--trz-linea)] p-4 has-[:checked]:border-[var(--trz-hilo)] has-[:checked]:bg-[var(--trz-hilo-fondo)]">
                        <label class="flex min-h-11 cursor-pointer items-center gap-3 text-[15px] font-semibold text-[var(--trz-tinta)]">
                            <input type="radio" name="tipo" value="{{ $key }}" @checked($current === $key) class="h-5 w-5 accent-[var(--trz-hilo)]" />
                            {{ $type->label() }}
                        </label>
                        <p class="text-sm leading-relaxed text-[var(--trz-texto-2)]">Columnas: {{ implode(', ', array_keys($type->columns())) }}.</p>
                        <div><x-link-arrow :href="route('cargas.template', $key)">Descargar plantilla de {{ Str::lower($type->label()) }}</x-link-arrow></div>
                    </div>
                @endforeach
                @error('tipo')<p class="text-sm font-semibold text-[var(--trz-alerta)]">{{ $message }}</p>@enderror
            </fieldset>

            <x-file-field label="Archivo de Excel *" name="archivo" accept=".xlsx" prompt="Seleccione el archivo .xlsx" hint="Libro de Excel (.xlsx) · máximo 5 MB · hasta {{ number_format(\App\Services\Import\SpreadsheetImporter::MAX_ROWS, 0, ',', '.') }} filas · encabezados en la fila 1" />

            <div class="flex flex-wrap gap-3 pt-1">
                <x-button variant="primary" type="submit" icon="upload" class="min-h-12" data-busy-label="Revisando…">Revisar archivo</x-button>
                <x-button variant="secondary" :href="route('cargas.index')" class="min-h-12">Cancelar</x-button>
            </div>
        </form>
    </x-page>
</x-layouts.app>
