<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\ImportBatch;
use App\Models\RequestStatusHistory;
use App\Models\User;
use App\Services\Import\ImportTypes;
use App\Support\AuditTrail;
use App\Support\Catalogs;
use App\Support\Input;
use App\Support\Labels;
use App\Support\Navigation;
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
            'typeOptions' => ImportTypes::options(),
            'maxMb' => round(config('program.import_max_kb') / 1024),
            'maxRows' => config('program.import_max_rows'),
        ]);
    }

    public function catalogs(Request $request): View
    {
        return view('admin.catalogos.index', [
            ...$this->shell($request, 'catalogos'),
            'catalogs' => collect(Catalogs::all())->map(function (array $definition, string $key) {
                $rows = $definition['model']::query()->tap($definition['order'])->get();

                return [
                    'key' => $key,
                    'title' => $definition['title'],
                    'new' => $definition['new'],
                    'columns' => $definition['columns'],
                    'rows' => $rows->map(fn ($record) => [
                        'cells' => ($definition['cells'])($record),
                        'name' => ($definition['label'])($record),
                        'editUrl' => route('catalogos.edit', [$key, $record]),
                        'deleteUrl' => route('catalogos.destroy', [$key, $record]),
                    ])->all(),
                ];
            })->values()->all(),
        ]);
    }

    /**
     * RF-40 y RNF-07. Por defecto, los cambios de datos de `audit_logs` (qué cambió, quién y cuándo), con el historial de un
     * registro concreto (`?tipo=…&registro=…`); `?origen=solicitudes` conserva el recorrido de estados de las solicitudes.
     */
    public function audit(Request $request): View
    {
        $shell = $this->shell($request, 'bitacora');

        if (Input::text($request, 'origen') === 'solicitudes') {
            $entries = RequestStatusHistory::with(['request.type', 'user'])
                ->latest('fecha')->latest('id')
                ->paginate(config('program.page_size'))->withQueryString();

            return view('admin.bitacora.index', [
                ...$shell,
                'source' => 'solicitudes',
                'filters' => [],
                'entries' => $entries->through(fn (RequestStatusHistory $h) => [
                    'when' => $h->fecha->format('d/m/Y H:i'),
                    'who' => $h->user->name,
                    'what' => 'Solicitud #'.$h->request_id.' · '.($h->request->type->nombre ?? 'sin tipo'),
                    'from' => $h->estado_anterior ? Labels::stateLabel($h->estado_anterior) : 'Nueva',
                    'to' => Labels::stateLabel($h->estado_nuevo),
                    'url' => route('requests.show', $h->request_id),
                ]),
            ]);
        }

        $query = AuditLog::with('user')->latest('created_at')->latest('id');
        $filters = AuditTrail::filter($query, $request);

        return view('admin.bitacora.index', [
            ...$shell,
            'source' => 'datos',
            'filters' => $filters,
            'typeOptions' => AuditTrail::typeOptions(),
            'authorOptions' => User::whereIn('id', AuditLog::query()->whereNotNull('user_id')->select('user_id'))->orderBy('name')->pluck('name', 'id'),
            'entries' => $query->paginate(config('program.page_size'))->withQueryString()
                ->through(fn (AuditLog $log) => AuditTrail::entry($log)),
        ]);
    }

    /** @return array{user: array, navGroups: array} */
    private function shell(Request $request, string $active): array
    {
        $user = $request->user();

        return ['user' => $user->viewData(), 'navGroups' => Navigation::forRole($user->role, $active)];
    }
}
