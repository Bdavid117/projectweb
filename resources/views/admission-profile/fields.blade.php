{{-- Campos del perfil de ingreso (RF-09, RF-11), compartidos por «Mi perfil» y la edición desde la ficha. --}}
@php
    $score = fn ($value) => $value === null ? null : rtrim(rtrim((string) $value, '0'), '.');
@endphp
<x-form-field label="Colegio de egreso *" name="school_id" type="select" help="Si su colegio no aparece, pida a Coordinación que lo agregue al catálogo.">
    <option value="">Seleccione el colegio</option>
    @foreach($schools as $id => $label)
        <option value="{{ $id }}" @selected(\App\Support\Input::old('school_id', $admission?->school_id) === (string) $id)>{{ $label }}</option>
    @endforeach
</x-form-field>
<div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
    <x-form-field label="Puntaje Saber 11 *" name="puntaje_saber11" :value="$score($admission?->puntaje_saber11)" placeholder="0 a 500" help="Puntaje global, entre 0 y 500." />
    <x-form-field label="Puntaje de admisión *" name="puntaje_admision" :value="$score($admission?->puntaje_admision)" placeholder="0 a 100" help="Entre 0 y 100." />
</div>
<x-form-field label="Hobby formal" name="hobby_formal" :value="$admission?->hobby_formal" placeholder="Ej. Ajedrez federado, música en banda sinfónica" help="Opcional." />
