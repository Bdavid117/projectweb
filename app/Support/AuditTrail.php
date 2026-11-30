<?php

namespace App\Support;

use App\Models\AcademicRecord;
use App\Models\AcademicTerm;
use App\Models\AdmissionProfile;
use App\Models\Alert;
use App\Models\AuditLog;
use App\Models\CommitteeRequest;
use App\Models\Company;
use App\Models\Experience;
use App\Models\ExperienceType;
use App\Models\HealthProfile;
use App\Models\ImportBatch;
use App\Models\Internship;
use App\Models\InternshipFollowUp;
use App\Models\Intervention;
use App\Models\RequestType;
use App\Models\SaberProResult;
use App\Models\School;
use App\Models\Student;
use App\Models\SyncLog;
use App\Models\Thesis;
use App\Models\TutorAssignment;
use App\Models\TutorRequest;
use App\Models\Tutorship;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * Presentación y filtros de la bitácora (RF-40, RNF-07): qué cambió, quién lo hizo y cuándo, y el historial de un registro.
 * Los valores se recortan para que un texto largo no ensanche la pantalla; nunca se interpretan como HTML.
 */
class AuditTrail
{
    /** Clave de la dirección => [modelo, etiqueta]. */
    public const TYPES = [
        'usuario' => [User::class, 'Usuario'],
        'estudiante' => [Student::class, 'Estudiante'],
        'solicitud' => [CommitteeRequest::class, 'Solicitud'],
        'trabajo-de-grado' => [Thesis::class, 'Trabajo de grado'],
        'practica' => [Internship::class, 'Práctica'],
        'seguimiento' => [InternshipFollowUp::class, 'Seguimiento de práctica'],
        'intervencion' => [Intervention::class, 'Intervención'],
        'experiencia' => [Experience::class, 'Experiencia'],
        'tutoria' => [Tutorship::class, 'Tutoría'],
        'vinculo' => [TutorAssignment::class, 'Vínculo de tutoría'],
        'solicitud-tutoria' => [TutorRequest::class, 'Solicitud de tutoría'],
        'alerta' => [Alert::class, 'Alerta'],
        'perfil-ingreso' => [AdmissionProfile::class, 'Perfil de ingreso'],
        'perfil-salud' => [HealthProfile::class, 'Perfil psicosocial y de salud'],
        'saber-pro' => [SaberProResult::class, 'Resultado Saber Pro'],
        'carga' => [ImportBatch::class, 'Carga desde Excel'],
        'registro-academico' => [AcademicRecord::class, 'Registro académico'],
        'sincronizacion' => [SyncLog::class, 'Sincronización'],
        'periodo' => [AcademicTerm::class, 'Periodo académico'],
        'tipo-solicitud' => [RequestType::class, 'Tipo de solicitud'],
        'tipo-experiencia' => [ExperienceType::class, 'Tipo de experiencia'],
        'colegio' => [School::class, 'Colegio'],
        'empresa' => [Company::class, 'Empresa'],
    ];

    private const ACTIONS = [
        'usuario_creado' => 'Usuario creado',
        'usuario_actualizado' => 'Usuario actualizado',
        'usuario_contrasena_restablecida' => 'Contraseña restablecida',
        'perfil.actualizado' => 'Perfil actualizado',
        'perfil.cuenta_actualizada' => 'Cuenta actualizada',
        'tutoria.vinculo_creado' => 'Vínculo de tutoría creado',
        'tutoria.vinculo_revocado' => 'Vínculo de tutoría revocado',
        'tutoria.solicitud_enviada' => 'Solicitud de tutoría enviada',
        'tutoria.solicitud_aceptada' => 'Solicitud de tutoría aceptada',
        'tutoria.solicitud_rechazada' => 'Solicitud de tutoría rechazada',
        'tutoria.solicitud_cancelada' => 'Solicitud de tutoría cancelada',
        'tutoria.solicitud_revocada' => 'Solicitud de tutoría revocada',
        'alerta_atendida' => 'Alerta atendida',
        'catalogo_creado' => 'Catálogo creado',
        'catalogo_actualizado' => 'Catálogo actualizado',
        'catalogo_eliminado' => 'Catálogo eliminado',
        'historia_academica_sincronizada' => 'Historia académica sincronizada',
        'historia_academica_cargada' => 'Historia académica cargada desde Excel',
        'solicitud_radicada' => 'Solicitud radicada',
        'solicitud_en_revision' => 'Solicitud pasada a revisión',
        'solicitud_decidida' => 'Solicitud decidida',
        'sincronizacion_manual' => 'Sincronización manual',
        'sincronizacion_reintentada' => 'Sincronización reintentada',
        'contrasena_recuperacion_solicitada' => 'Recuperación de contraseña solicitada',
        'contrasena_restablecida' => 'Contraseña restablecida',
    ];

    private const FIELDS = [
        'name' => 'Nombre', 'email' => 'Correo', 'role' => 'Rol', 'active' => 'Cuenta activa',
        'telefono' => 'Teléfono', 'direccion' => 'Dirección', 'ciudad' => 'Ciudad',
        'codigo' => 'Código', 'documento' => 'Documento', 'cohorte' => 'Cohorte', 'estado' => 'Estado',
        'titulo' => 'Título', 'modalidad' => 'Modalidad', 'fecha_inicio' => 'Inicio', 'fecha_fin' => 'Fin',
    ];

    private const VALUE_LIMIT = 120;

    public static function typeLabel(string $class): string
    {
        foreach (self::TYPES as [$model, $label]) {
            if ($model === $class) {
                return $label;
            }
        }

        return class_basename($class);
    }

    public static function typeKey(string $class): ?string
    {
        foreach (self::TYPES as $key => [$model]) {
            if ($model === $class) {
                return $key;
            }
        }

        return null;
    }

    public static function actionLabel(string $action): string
    {
        return self::ACTIONS[$action] ?? ucfirst(str_replace(['.', '_'], ' ', $action));
    }

    /** @return array<string, string> clave => etiqueta, para el selector de tipo de registro */
    public static function typeOptions(): array
    {
        return array_map(fn (array $type) => $type[1], self::TYPES);
    }

    /** @return array<string, mixed> */
    public static function entry(AuditLog $log): array
    {
        $key = self::typeKey($log->auditable_type);
        $old = (array) $log->valores_anteriores;
        $new = (array) $log->valores_nuevos;

        $changes = [];
        foreach (array_unique([...array_keys($new), ...array_keys($old)]) as $field) {
            $changes[] = [
                'field' => self::FIELDS[$field] ?? ucfirst(str_replace('_', ' ', (string) $field)),
                'from' => array_key_exists($field, $old) ? self::value($old[$field]) : null,
                'to' => array_key_exists($field, $new) ? self::value($new[$field]) : null,
            ];
        }

        return [
            'when' => $log->created_at->format('d/m/Y H:i'),
            'who' => $log->user?->name ?? 'Sistema',
            'action' => self::actionLabel($log->accion),
            'record' => self::typeLabel($log->auditable_type).' #'.$log->auditable_id,
            'changes' => $changes,
            'history' => $key ? route('bitacora.index', ['tipo' => $key, 'registro' => $log->auditable_id]) : null,
        ];
    }

    /** Aplica los filtros de la dirección; ignora lo que no tenga el formato esperado. */
    public static function filter(Builder $query, Request $request): array
    {
        $filters = [
            'tipo' => Input::text($request, 'tipo'),
            'registro' => Input::id($request, 'registro'),
            'autor' => Input::id($request, 'autor'),
            'desde' => self::date(Input::text($request, 'desde')),
            'hasta' => self::date(Input::text($request, 'hasta')),
        ];

        if (isset(self::TYPES[$filters['tipo']])) {
            $query->where('auditable_type', self::TYPES[$filters['tipo']][0]);
        } else {
            $filters['tipo'] = '';
        }

        $query
            ->when($filters['registro'] > 0, fn (Builder $q) => $q->where('auditable_id', $filters['registro']))
            ->when($filters['autor'] > 0, fn (Builder $q) => $q->where('user_id', $filters['autor']))
            ->when($filters['desde'], fn (Builder $q, string $date) => $q->where('created_at', '>=', Carbon::parse($date)->startOfDay()))
            ->when($filters['hasta'], fn (Builder $q, string $date) => $q->where('created_at', '<=', Carbon::parse($date)->endOfDay()));

        return $filters;
    }

    /** Fecha con el formato del programa (dd/mm/aaaa); null si el valor no parece una fecha. La hora solo se muestra si no es medianoche. */
    private static function asDate(string $value): ?string
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}([T ]\d{2}:\d{2}:\d{2}(\.\d+)?Z?)?$/', $value)) {
            return null;
        }

        $date = Carbon::parse($value)->timezone(config('app.timezone'));

        return $date->format('H:i:s') === '00:00:00' ? $date->format('d/m/Y') : $date->format('d/m/Y H:i');
    }

    private static function date(string $value): string
    {
        $parsed = Carbon::hasFormat($value, 'Y-m-d') ? Carbon::createFromFormat('Y-m-d', $value) : false;

        return $parsed && $parsed->format('Y-m-d') === $value ? $value : '';
    }

    private static function value(mixed $value): string
    {
        $text = match (true) {
            $value === null || $value === '' => '—',
            is_bool($value) => $value ? 'Sí' : 'No',
            is_array($value) => json_encode($value, JSON_UNESCAPED_UNICODE) ?: '—',
            default => self::asDate((string) $value) ?? (string) $value,
        };

        return mb_strlen($text) > self::VALUE_LIMIT ? mb_substr($text, 0, self::VALUE_LIMIT).'…' : $text;
    }
}
