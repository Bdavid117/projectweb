@props(['name'])

@if(in_array($name, config('animated-icons.names'), true))
    <span {{ $attributes->merge(['class' => 'inline-flex shrink-0 [&>*]:h-full [&>*]:w-full']) }} aria-hidden="true"><{{ 'animated-lucide-' . $name }} size="100%" data-animated-icon></{{ 'animated-lucide-' . $name }}></span>
@else
    {{-- Reserva estática: también decorativa, el texto o el aria-label del control la nombra (#18). --}}
    <x-dynamic-component :component="'lucide-' . $name" {{ $attributes->merge(['aria-hidden' => 'true']) }} />
@endif
