@props([
    'label',
    'name',
    'accept' => null,
    'multiple' => false,
    'hint' => null,
    'prompt' => null,
])

{{-- Carga de archivos reutilizable (#38): zona amplia para tocar o soltar, lista de los archivos elegidos con su peso y
     errores de validación del campo y de cada archivo (`campo.*`). Con `multiple`, el nombre del control lleva []. --}}
@php
    $inputName = $multiple ? $name.'[]' : $name;
    $messages = isset($errors)
        ? collect($errors->get($name.'.*'))->flatten()->merge($errors->get($name))->unique()->values()
        : collect();
@endphp
<div class="flex flex-col gap-2" x-data="{ files: [] }">
    <label for="{{ $name }}" class="text-sm font-semibold text-[var(--trz-tinta)]">{{ $label }}</label>
    <label for="{{ $name }}" class="relative flex cursor-pointer flex-col items-center gap-1.5 rounded-[var(--radius-lg)] border-[1.5px] {{ $messages->isNotEmpty() ? 'border-[var(--trz-alerta)]' : 'border-[var(--trz-borde-control)]' }} bg-[var(--trz-superficie)] px-5 py-8 text-center hover:border-[var(--trz-tinta)] focus-within:border-[var(--trz-hilo)] has-[input:focus-visible]:outline-2 has-[input:focus-visible]:outline-offset-2 has-[input:focus-visible]:outline-[color:var(--trz-foco)]">
        <x-ui-icon name="cloud-upload" class="h-7 w-7 text-[var(--trz-hilo-texto)]" />
        <span class="text-base font-semibold text-[var(--trz-tinta)]">{{ $prompt ?? ($multiple ? 'Seleccione los archivos' : 'Seleccione el archivo') }}</span>
        <input id="{{ $name }}" name="{{ $inputName }}" type="file" @if($multiple) multiple @endif @if($accept) accept="{{ $accept }}" @endif
            @if($messages->isNotEmpty()) aria-invalid="true" aria-describedby="{{ $name }}-error" @endif
            {{ $attributes->merge(['class' => 'absolute inset-0 h-full w-full cursor-pointer opacity-0']) }}
            @change="files = [...$event.target.files].map(f => ({ name: f.name, size: f.size < 1048576 ? Math.max(1, Math.round(f.size / 1024)) + ' KB' : (f.size / 1048576).toFixed(1).replace('.', ',') + ' MB' }))" />
        @if($hint)
            <span class="text-sm text-[var(--trz-texto-2)]">{{ $hint }}</span>
        @endif
    </label>
    <ul x-show="files.length" x-cloak class="flex flex-col border-t border-[var(--trz-linea)]" aria-live="polite">
        <template x-for="file in files" :key="file.name">
            <li class="flex items-center gap-3 border-b border-[var(--trz-linea)] py-2.5">
                <x-ui-icon name="file-text" class="h-5 w-5 shrink-0 text-[var(--trz-texto-2)]" />
                <span class="min-w-0 flex-1 truncate text-[15px] font-semibold text-[var(--trz-tinta)]" x-text="file.name"></span>
                <span class="text-[13px] text-[var(--trz-texto-2)]" x-text="file.size"></span>
            </li>
        </template>
    </ul>
    @if($messages->isNotEmpty())
        <div id="{{ $name }}-error" class="flex flex-col gap-1">
            @foreach($messages as $message)
                <p class="flex items-center gap-1.5 text-[13px] font-semibold text-[var(--trz-alerta)]"><x-ui-icon name="circle-alert" class="h-3.5 w-3.5 shrink-0" />{{ $message }}</p>
            @endforeach
        </div>
    @endif
</div>
