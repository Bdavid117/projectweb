<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\ImportBatch;
use App\Models\RequestStatusHistory;
use App\Models\User;
use App\Support\AuditActions;
use App\Support\Input;
use App\Support\Labels;
use App\Support\Navigation;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AdminController extends Controller
{
    public function users(Request $request): View
    {
        $filters = ['q' => Input::text($request, 'q'), 'rol' => Input::text($request, 'rol')];

        $users = User::query()
            ->when($filters['q'] !== '', function ($query) use ($filters) {
                $like = '%'.addcslashes($filters['q'], '\\%_').'%';
                $query->where(fn ($w) => $w->where('name', 'ilike', $like)->orWhere('email', 'ilike', $like));
            })
            ->when(Role::tryFrom($filters['rol']), fn ($query, Role $role) => $query->where('role', $role->value))
            ->orderBy('name')
            ->paginate(config('program.page_size'))
            ->withQueryString();

        return view('admin.usuarios.index', [
            ...$this->shell($request, 'usuarios'),
            'users' => $users,
            'filters' => $filters,
            'roleOptions' => collect(Role::cases())->mapWithKeys(fn (Role $role) => [$role->value => $role->label()]),
            'totals' => User::query()->selectRaw('role, count(*) as total')->groupBy('role')->pluck('total', 'role'),
        ]);
    }

    public function imports(Request $request): View
    {
        return view('admin.cargas.index', [
            ...$this->shell($request, 'cargas'),
            'batches' => ImportBatch::with('user')->latest('created_at')->latest('id')
                ->paginate(config('program.page_size'))->withQueryString(),
        ]);
    }

    /**
     * Bitácora (RF-40): por defecto, las acciones registradas en `audit_logs` (cuentas, catálogos, perfil, experiencias,
     * tutorías, alertas, intervenciones…); con ?fuente=solicitudes, los cambios de estado de las solicitudes.
     */
    public function audit(Request $request): View
    {
        $source = Input::text($request, 'fuente') === 'solicitudes' ? 'solicitudes' : 'acciones';
        $filters = ['grupo' => Input::text($request, 'grupo'), 'q' => Input::text($request, 'q')];

        return view('admin.bitacora.index', [
            ...$this->shell($request, 'bitacora'),
            'source' => $source,
            'filters' => $filters,
            'groupOptions' => AuditActions::GROUPS,
            'entries' => $source === 'solicitudes' ? $this->requestHistory() : $this->auditLogs($filters),
        ]);
    }

    private function auditLogs(array $filters): LengthAwarePaginator
    {
        return AuditLog::with('user')
            ->when(array_key_exists($filters['grupo'], AuditActions::GROUPS), fn ($q) => $q->where('accion', 'like', AuditActions::pattern($filters['grupo'])))
            ->when($filters['q'] !== '', function ($query) use ($filters) {
                $like = '%'.addcslashes($filters['q'], '\\%_').'%';
                $query->whereHas('user', fn ($w) => $w->where('name', 'ilike', $like)->orWhere('email', 'ilike', $like));
            })
            ->latest('created_at')->latest('id')
            ->paginate(config('program.page_size'))->withQueryString()
            ->through(fn (AuditLog $log) => [
                'when' => $log->created_at->format('d/m/Y H:i'),
                'who' => $log->user?->name ?? 'Sistema',
                'what' => AuditActions::label($log->accion),
                'subject' => AuditActions::subject($log->auditable_type, $log->auditable_id),
                'changes' => AuditActions::changes($log->valores_anteriores, $log->valores_nuevos),
            ]);
    }

    private function requestHistory(): LengthAwarePaginator
    {
        return RequestStatusHistory::with(['request.type', 'user'])
            ->latest('fecha')->latest('id')
            ->paginate(config('program.page_size'))->withQueryString()
            ->through(fn (RequestStatusHistory $h) => [
                'when' => $h->fecha->format('d/m/Y H:i'),
                'who' => $h->user->name,
                'what' => 'Solicitud #'.$h->request_id.' · '.($h->request->type->nombre ?? 'sin tipo'),
                'from' => $h->estado_anterior ? Labels::stateLabel($h->estado_anterior) : 'Nueva',
                'to' => Labels::stateLabel($h->estado_nuevo),
                'url' => route('requests.show', $h->request_id),
            ]);
    }

    /** @return array{user: array, navGroups: array} */
    private function shell(Request $request, string $active): array
    {
        $user = $request->user();

        return ['user' => $user->viewData(), 'navGroups' => Navigation::forRole($user->role, $active)];
    }
}
