{{-- Campos del perfil de ingreso (RF-09, RF-11), compartidos por «Mi perfil» y la pantalla de Coordinación. Requiere $profile (o null) y $schools. --}}
<x-form-field label="Colegio" name="school_id" type="select" help="Se elige del catálogo; el colegio define si es público o privado.">
    <option value="">Sin registrar</option>
    @foreach($schools as $school)
        <option value="{{ $school->id }}" @selected((string) old('school_id', $profile?->school_id) === (string) $school->id)>{{ $school->nombre }} · {{ $school->caracterLabel() }}@if($school->municipio), {{ $school->municipio }}@endif</option>
    @endforeach
</x-form-field>

<div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
    <x-form-field label="Puntaje Saber 11" name="puntaje_saber11" :value="\App\Support\Labels::decimalInput($profile?->puntaje_saber11)" placeholder="Ej. 340,5" help="Entre 0 y {{ \App\Models\AdmissionProfile::SABER11_MAX }}." inputmode="decimal" autocomplete="off" />
    <x-form-field label="Puntaje de admisión" name="puntaje_admision" :value="\App\Support\Labels::decimalInput($profile?->puntaje_admision)" placeholder="Ej. 78,4" help="Entre 0 y {{ \App\Models\AdmissionProfile::ADMISSION_MAX }}." inputmode="decimal" autocomplete="off" />
</div>

<x-form-field label="Hobby formal" name="hobby_formal" :value="$profile?->hobby_formal" help="Opcional: una actividad que practica de manera organizada, como un club o una liga." autocomplete="off" />
