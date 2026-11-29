<x-layouts.app :user="$user" :nav-groups="$navGroups" title="Editar seguimiento · Trayectoria Estudiantil">
    <x-page>
        <x-page-header title="Editar seguimiento" :subtitle="'Práctica de '.$student['name'].'. Puede corregirlo durante '.$hours.' horas desde que lo registró.'" :back="route('internships.manage', $followUp->internship_id)" back-label="Volver a la práctica" />

        <div class="flex max-w-[720px] flex-col gap-6">
            <form method="POST" action="{{ route('internship-follow-ups.update', $followUp) }}" class="flex flex-col gap-6">
                @csrf
                @method('PUT')
                <x-form-field label="Fecha del seguimiento *" name="fecha" type="date" icon="calendar" :value="$followUp->fecha->format('Y-m-d')" help="No puede ser posterior a hoy" />
                <x-form-field label="Observación *" name="observacion" type="textarea" :rows="6" :value="$followUp->observacion" help="Mínimo 10 caracteres" />
                <div class="flex flex-wrap gap-3 pt-1">
                    <x-button variant="primary" type="submit" class="min-h-12">Guardar cambios</x-button>
                    <x-button variant="secondary" :href="route('internships.manage', $followUp->internship_id)" class="min-h-12">Cancelar</x-button>
                </div>
            </form>

            <div class="border-t border-[var(--trz-linea)] pt-6">
                <x-confirm title="¿Eliminar este seguimiento?" :text="'Se borrará el seguimiento del '.$followUp->fecha->format('d/m/Y').'. Esta acción no se puede deshacer.'" confirm="Eliminar seguimiento" trigger="Eliminar seguimiento" :action="route('internship-follow-ups.destroy', $followUp)" />
            </div>
        </div>
    </x-page>
</x-layouts.app>
