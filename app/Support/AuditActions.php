<?php

namespace App\Support;

/** Nombres legibles de las acciones que se guardan en `audit_logs` y los grupos por los que se filtra la bitácora (RF-40). */
class AuditActions
{
    public const GROUPS = [
        'usuario' => 'Usuarios',
        'catalogo' => 'Catálogos',
        'perfil' => 'Perfil del estudiante',
        'trabajo_grado' => 'Trabajo de grado',
        'practica' => 'Práctica',
        'experiencia' => 'Experiencias',
        'tutoria' => 'Tutorías',
        'alerta' => 'Alertas',
        'intervencion' => 'Intervenciones',
        'sincronizacion' => 'Sincronización',
        'carga' => 'Cargas desde Excel',
        'auth' => 'Acceso',
    ];

    private const LABELS = [
        'usuario.creado' => 'Creó la cuenta',
        'usuario.actualizado' => 'Editó la cuenta',
        'usuario.contrasena_restablecida' => 'Restableció la contraseña',
        'catalogo.creado' => 'Agregó al catálogo',
        'catalogo.actualizado' => 'Editó el catálogo',
        'catalogo.eliminado' => 'Eliminó del catálogo',
        'perfil.cuenta_actualizada' => 'Actualizó los datos de la cuenta',
        'perfil.contacto_actualizado' => 'Actualizó los datos de contacto',
        'perfil.ingreso_actualizado' => 'Actualizó el perfil de ingreso',
        'perfil.salud_consultado' => 'Consultó el perfil psicosocial y de salud',
        'perfil.salud_actualizado' => 'Actualizó el perfil psicosocial y de salud',
        'trabajo_grado.actualizado' => 'Actualizó el trabajo de grado',
        'practica.actualizada' => 'Actualizó la práctica',
        'experiencia.registrada' => 'Registró una experiencia',
        'experiencia.actualizada' => 'Editó una experiencia',
        'experiencia.eliminada' => 'Eliminó una experiencia',
        'experiencia.validada' => 'Validó una experiencia',
        'experiencia.rechazada' => 'Rechazó una experiencia',
        'tutoria.registrada' => 'Registró una tutoría',
        'tutoria.actualizada' => 'Editó una tutoría',
        'tutoria.eliminada' => 'Eliminó una tutoría',
        'tutoria.solicitud_enviada' => 'Envió una solicitud de tutoría',
        'tutoria.solicitud_aceptada' => 'Aceptó una solicitud de tutoría',
        'tutoria.solicitud_rechazada' => 'Rechazó una solicitud de tutoría',
        'tutoria.solicitud_cancelada' => 'Canceló una solicitud de tutoría',
        'tutoria.solicitud_revocada' => 'Se revocó una solicitud de tutoría',
        'tutoria.vinculo_creado' => 'Se creó el vínculo de tutoría',
        'tutoria.vinculo_revocado' => 'Revocó el vínculo de tutoría',
        'alerta_atendida' => 'Atendió una alerta',
        'intervencion_registrada' => 'Registró una intervención',
        'intervencion_cerrada' => 'Cerró una intervención',
        'carga.procesada' => 'Procesó una carga desde Excel',
        'auth.contrasena_restablecida' => 'Restableció su contraseña',
    ];

    /** Nombres legibles del tipo de registro afectado (`auditable_type`). */
    private const SUBJECTS = [
        'App\Models\User' => 'Usuario',
        'App\Models\Student' => 'Estudiante',
        'App\Models\Thesis' => 'Trabajo de grado',
        'App\Models\Internship' => 'Práctica',
        'App\Models\AdmissionProfile' => 'Perfil de ingreso',
        'App\Models\HealthProfile' => 'Perfil psicosocial y de salud',
        'App\Models\Experience' => 'Experiencia',
        'App\Models\Tutorship' => 'Tutoría',
        'App\Models\TutorRequest' => 'Solicitud de tutoría',
        'App\Models\TutorAssignment' => 'Vínculo de tutoría',
        'App\Models\Alert' => 'Alerta',
        'App\Models\Intervention' => 'Intervención',
        'App\Models\AcademicTerm' => 'Periodo académico',
        'App\Models\RequestType' => 'Tipo de solicitud',
        'App\Models\ExperienceType' => 'Tipo de experiencia',
        'App\Models\School' => 'Colegio',
        'App\Models\Company' => 'Empresa',
        'App\Models\SyncLog' => 'Sincronización',
        'App\Models\ImportBatch' => 'Carga desde Excel',
    ];

    public static function label(string $accion): string
    {
        return self::LABELS[$accion] ?? ucfirst(str_replace(['.', '_'], ' ', $accion));
    }

    public static function subject(string $type, int|string $id): string
    {
        return (self::SUBJECTS[$type] ?? class_basename($type)).' #'.$id;
    }

    /** Patrón LIKE para filtrar por grupo: «alerta» cubre `alerta_atendida`; «tutoria», `tutoria.*`. */
    public static function pattern(string $group): string
    {
        return $group.'%';
    }

    /** Lista de los campos que cambiaron, con su valor anterior y el nuevo, para mostrarla en la bitácora. */
    public static function changes(?array $old, ?array $new): array
    {
        $old ??= [];
        $new ??= [];
        $hidden = ['password', 'remember_token'];

        return collect(array_unique([...array_keys($old), ...array_keys($new)]))
            ->reject(fn (string $field) => in_array($field, $hidden, true))
            ->map(fn (string $field) => [
                'field' => str_replace('_', ' ', $field),
                'from' => self::scalar($old[$field] ?? null),
                'to' => self::scalar($new[$field] ?? null),
            ])
            ->values()
            ->all();
    }

    private static function scalar(mixed $value): string
    {
        return match (true) {
            $value === null || $value === '' => '—',
            is_bool($value) => $value ? 'sí' : 'no',
            is_array($value) => json_encode($value, JSON_UNESCAPED_UNICODE),
            default => \Illuminate\Support\Str::limit((string) $value, 80),
        };
    }
}
