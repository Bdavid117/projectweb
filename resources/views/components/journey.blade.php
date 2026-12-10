@props(['steps', 'history' => [], 'camps' => [], 'flags' => [], 'next' => null])

{{-- Recorrido del estudiante: la montaña (avance real por periodo, ver x-mountain) y, al lado o debajo, los hitos del plan en orden y
     «Lo que sigue». La práctica y el trabajo de grado no tienen un punto fijo en el plan: van en la lista y, sobre la montaña, como
     campamentos que se instalan donde iba el estudiante cuando los empezó (App\Support\Mountain::placeCamps); los logros, como banderines.
     Nada de aquí supone cuántos semestres dura el plan: cada persona se mide contra su propio paso (Mountain::rhythm). --}}
<div {{ $attributes->merge(['class' => 'grid grid-cols-1 items-center gap-8 lg:grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)] lg:gap-14']) }}>
    <x-mountain :view="\App\Support\Mountain::build($history, $camps, $flags)" />

    <div class="flex min-w-0 flex-col gap-10">
        <x-thread :steps="collect($steps)->map(fn ($s) => ['title' => $s['title'], 'detail' => $s['detail'], 'done' => $s['state'] !== 'pending'])->all()" />

        @if($next !== null)
            <x-next-steps :items="$next" />
        @endif
    </div>
</div>
