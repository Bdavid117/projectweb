<x-layouts.app :user="$user" :nav-groups="$navGroups" title="Perfil psicosocial y de salud · {{ $student['name'] }} · Trayectoria Estudiantil">
    <x-page>
        <x-page-header title="Perfil psicosocial y de salud" :subtitle="$student['name'].' · '.$student['code']" :back="route('students.show', $studentModel)" back-label="Ficha del estudiante">
            <x-slot:actions>
                <x-button variant="primary" icon="pencil" :href="route('health-profile.edit', $studentModel)">{{ $profile ? 'Editar' : 'Registrar' }}</x-button>
            </x-slot:actions>
        </x-page-header>

        <div class="flex max-w-[720px] items-start gap-3.5 rounded-[var(--radius-lg)] bg-[var(--trz-brote-fondo)] p-4" role="note">
            <x-ui-icon name="lock" class="mt-0.5 h-5 w-5 shrink-0 text-[var(--trz-brote)]" />
            <p class="text-sm leading-relaxed text-[var(--trz-texto-2)]">Información reservada, visible solo para Coordinación. Esta consulta quedó registrada en la bitácora con su usuario, la fecha y la IP.</p>
        </div>

        @if($profile)
            <x-section title="Resultados" :note="$updatedAt ? 'Última actualización: '.$updatedAt.'.' : null" class="max-w-[720px]">
                <dl class="flex flex-col border-t border-[var(--trz-linea)]">
                    @foreach($fields as $field)
                        <div class="flex flex-col gap-1 border-b border-[var(--trz-linea)] py-3">
                            <dt class="text-sm text-[var(--trz-texto-2)]">{{ $field['label'] }}</dt>
                            <dd class="whitespace-pre-line text-[15px] text-[var(--trz-tinta)]">{{ $field['value'] ?? 'Sin registrar' }}</dd>
                        </div>
                    @endforeach
                </dl>
            </x-section>
        @else
            <x-empty-state kind="historia" title="Sin perfil psicosocial y de salud." text="Aún no se ha registrado ninguna valoración para este estudiante." />
        @endif
    </x-page>
</x-layouts.app>
