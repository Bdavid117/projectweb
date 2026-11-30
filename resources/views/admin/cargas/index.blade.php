<x-layouts.app :user="$user" :nav-groups="$navGroups" title="Cargas desde Excel · Trayectoria Estudiantil">
    <x-page>
        <x-page-header title="Cargas desde Excel" subtitle="Cargue estudiantes o resultados de Saber Pro desde un libro de Excel y consulte el historial de cada lote." />

        <section class="flex flex-col gap-5 rounded-[var(--radius-xl)] border border-[var(--trz-linea)] bg-[var(--trz-superficie)] p-5 sm:p-7" aria-labelledby="nueva-carga">
            <h2 id="nueva-carga" class="text-[22px] font-semibold text-[var(--trz-tinta)] sm:text-[26px]">Nueva carga</h2>

            <form method="POST" action="{{ route('cargas.store') }}" enctype="multipart/form-data" class="flex flex-col gap-5" x-data="{ file: null }">
                @csrf

                <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
                    <x-form-field label="Qué va a cargar *" name="tipo" type="select">
                        <option value="">Seleccione el tipo de carga</option>
                        @foreach($typeOptions as $value => $label)
                            <option value="{{ $value }}" @selected(old('tipo') === $value)>{{ $label }}</option>
                        @endforeach
                    </x-form-field>

                    <div class="flex flex-col gap-1.5">
                        <span class="text-sm font-semibold text-[var(--trz-tinta)]">Plantillas</span>
                        <div class="flex min-h-[var(--control-height)] flex-wrap items-center gap-x-5 gap-y-1">
                            @foreach($typeOptions as $value => $label)
                                <x-link-arrow :href="route('cargas.template', $value)" icon="download">{{ $label }}<span class="sr-only"> (plantilla de Excel)</span></x-link-arrow>
                            @endforeach
                        </div>
                    </div>
                </div>

                <div class="flex flex-col gap-1.5">
                    <label for="archivo" class="text-sm font-semibold text-[var(--trz-tinta)]">Archivo de Excel *</label>
                    <div class="relative flex flex-col items-center gap-1.5 rounded-[var(--radius-lg)] border-[1.5px] px-5 py-8 text-center hover:border-[var(--trz-tinta)] focus-within:border-[var(--trz-hilo)] has-[input:focus-visible]:outline has-[input:focus-visible]:outline-2 has-[input:focus-visible]:outline-offset-2 has-[input:focus-visible]:outline-[color:var(--trz-hilo)] {{ $errors->has('archivo') ? 'border-[var(--trz-alerta)]' : 'border-[var(--trz-borde-control)]' }} bg-[var(--trz-superficie)]">
                        <x-ui-icon name="file-spreadsheet" class="h-7 w-7 text-[var(--trz-hilo-texto)]" />
                        <span class="text-base font-semibold text-[var(--trz-tinta)]" x-text="file ? file : 'Seleccione el archivo .xlsx'">Seleccione el archivo .xlsx</span>
                        <input id="archivo" name="archivo" type="file" accept=".xlsx" class="absolute inset-0 h-full w-full cursor-pointer opacity-0" @if($errors->has('archivo')) aria-invalid="true" aria-describedby="archivo-error" @endif
                            @change="file = $event.target.files[0] ? $event.target.files[0].name : null" />
                        <span class="text-sm text-[var(--trz-texto-2)]">Libro de Excel (.xlsx) · máximo {{ $maxMb }} MB · hasta {{ $maxRows }} filas</span>
                    </div>
                    @error('archivo')
                        <p id="archivo-error" class="flex items-center gap-1.5 text-[13px] font-semibold text-[var(--trz-alerta)]"><x-ui-icon name="circle-alert" class="h-3.5 w-3.5 shrink-0" />{{ $message }}</p>
                    @enderror
                </div>

                <p class="text-[15px] leading-snug text-[var(--trz-texto-2)]">Use la plantilla o suba el reporte institucional «Estudiantes activos» tal como se descarga, con su fila de título: se detectan los encabezados y las columnas que el programa no usa se ignoran. Cada fila se valida por separado: las correctas se guardan y las que tengan errores se rechazan con su motivo, sin afectar a las demás.</p>

                <div><x-button variant="primary" type="submit" icon="upload" class="min-h-12 w-full sm:w-auto" data-busy-label="Procesando…">Cargar archivo</x-button></div>
            </form>
        </section>

        @if($batches->isEmpty())
            <x-empty-state kind="cargas" title="Aún no se ha importado ningún archivo." text="Cada lote que cargue aparecerá aquí con sus filas insertadas, actualizadas y rechazadas." />
        @else
            <div class="hidden overflow-x-auto md:block">
            <table class="w-full text-[15px]">
                <caption class="sr-only">Cargas desde Excel</caption>
                <thead>
                    <tr class="border-b-[1.5px] border-[var(--trz-linea)] text-[13px] font-semibold text-[var(--trz-texto-2)]">
                        <th scope="col" class="py-2.5 pr-4 text-left font-semibold">Fecha</th>
                        <th scope="col" class="px-4 py-2.5 text-left font-semibold">Tipo</th>
                        <th scope="col" class="px-4 py-2.5 text-left font-semibold">Archivo</th>
                        <th scope="col" class="px-4 py-2.5 text-left font-semibold">Responsable</th>
                        <th scope="col" class="px-4 py-2.5 text-right font-semibold">Insertadas</th>
                        <th scope="col" class="px-4 py-2.5 text-right font-semibold">Actualizadas</th>
                        <th scope="col" class="px-4 py-2.5 text-right font-semibold">Rechazadas</th>
                        <th scope="col" class="py-2.5 pl-4 text-right font-semibold"><span class="sr-only">Detalle</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($batches as $batch)
                        <tr class="border-b border-[var(--trz-linea)]">
                            <td class="py-3.5 pr-4 text-[var(--trz-texto-2)]">{{ $batch->created_at->format('d/m/Y H:i') }}</td>
                            <td class="px-4 py-3.5 text-[var(--trz-tinta)]">{{ \App\Services\Import\ImportTypes::label($batch->tipo) }}</td>
                            <th scope="row" class="px-4 py-3.5 text-left font-semibold text-[var(--trz-tinta)] [overflow-wrap:anywhere]">{{ $batch->archivo }}</th>
                            <td class="px-4 py-3.5 text-[var(--trz-texto-2)] [overflow-wrap:anywhere]">{{ $batch->user->name }}</td>
                            <td class="px-4 py-3.5 text-right text-[var(--trz-tinta)]">{{ $batch->filas_insertadas }}</td>
                            <td class="px-4 py-3.5 text-right text-[var(--trz-tinta)]">{{ $batch->filas_actualizadas }}</td>
                            <td class="px-4 py-3.5 text-right">
                                @if($batch->filas_error > 0)
                                    <span class="inline-flex items-center justify-end gap-1.5 font-bold text-[var(--trz-alerta)]"><x-ui-icon name="triangle-alert" class="h-[15px] w-[15px]" />{{ $batch->filas_error }}</span>
                                @else
                                    <span class="text-[var(--trz-texto-2)]">0</span>
                                @endif
                            </td>
                            <td class="py-3.5 pl-4 text-right"><a href="{{ route('cargas.show', $batch) }}" class="font-semibold text-[var(--trz-hilo-texto)] hover:underline">Ver detalle<span class="sr-only"> de {{ $batch->archivo }}</span></a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            </div>

            <ul class="flex flex-col md:hidden">
                @foreach($batches as $batch)
                    <li class="flex flex-col gap-1.5 border-b border-[var(--trz-linea)] py-3.5 first:border-t">
                        <span class="text-base font-semibold text-[var(--trz-tinta)]">{{ $batch->archivo }}</span>
                        <span class="text-[13px] text-[var(--trz-texto-2)]">{{ $batch->created_at->format('d/m/Y H:i') }} · {{ \App\Services\Import\ImportTypes::label($batch->tipo) }} · {{ $batch->user->name }}</span>
                        <span class="flex flex-wrap items-center gap-x-4 gap-y-1 text-[13px]">
                            <span class="text-[var(--trz-tinta)]">{{ $batch->filas_insertadas }} insertadas</span>
                            <span class="text-[var(--trz-tinta)]">{{ $batch->filas_actualizadas }} actualizadas</span>
                            @if($batch->filas_error > 0)
                                <span class="inline-flex items-center gap-1.5 font-bold text-[var(--trz-alerta)]"><x-ui-icon name="triangle-alert" class="h-3.5 w-3.5" />{{ $batch->filas_error }} rechazadas</span>
                            @else
                                <span class="text-[var(--trz-texto-2)]">0 rechazadas</span>
                            @endif
                        </span>
                        <a href="{{ route('cargas.show', $batch) }}" class="inline-flex w-fit text-[15px] font-semibold text-[var(--trz-hilo-texto)] hover:underline max-md:-my-2.5 max-md:min-h-11 max-md:items-center">Ver detalle<span class="sr-only"> de {{ $batch->archivo }}</span></a>
                    </li>
                @endforeach
            </ul>
        @endif

        <x-pagination :paginator="$batches" noun="cargas" />
    </x-page>
</x-layouts.app>
