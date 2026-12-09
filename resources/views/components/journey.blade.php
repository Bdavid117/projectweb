@props(['steps', 'history' => [], 'camps' => []])

{{-- Recorrido del estudiante: la montaña (avance real por periodo, ver x-mountain) y, al lado o debajo, los hitos del plan en orden.
     La práctica y el trabajo de grado no tienen un punto fijo en el plan: van en la lista y, sobre la montaña, como campamentos que se
     instalan donde iba el estudiante cuando los empezó (App\Support\Mountain::placeCamps). --}}
<div {{ $attributes->merge(['class' => 'grid grid-cols-1 items-center gap-8 lg:grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)] lg:gap-14']) }}>
    <x-mountain :view="\App\Support\Mountain::build($history, 100 / max(1, (int) config('program.plan_semesters')), $camps)" />

    <x-thread :steps="collect($steps)->map(fn ($s) => ['title' => $s['title'], 'detail' => $s['detail'], 'done' => $s['state'] !== 'pending'])->all()" />
</div>
