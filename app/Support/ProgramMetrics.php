<?php

namespace App\Support;

use App\Enums\Role;
use App\Models\AcademicRecord;
use App\Models\AcademicTerm;
use App\Models\Alert;
use App\Models\CommitteeRequest;
use App\Models\Experience;
use App\Models\Internship;
use App\Models\RequestType;
use App\Models\Student;
use App\Models\Thesis;
use App\Models\TutorAssignment;
use App\Models\Tutorship;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class ProgramMetrics
{
    /** Máximo de puntos por fila en los gráficos de puntos: la unidad (estudiantes por punto) se ajusta a este tope. */
    private const MAX_DOTS = 24;

    /** Tipos de estudiante del filtro del mapa del panel, en el orden de sus botones (clave => etiqueta). */
    private const MAP_KINDS = [
        'activo' => 'Activos',
        'en-riesgo' => 'En riesgo',
        'con-alerta' => 'Con alerta',
        'en-practica' => 'En práctica',
        'trabajo-de-grado' => 'Trabajo de grado',
        'bajo-cohorte' => 'Por debajo de su cohorte',
        'sin-tutoria' => 'Sin tutoría reciente',
        'intercambio' => 'Intercambio',
        'egresado' => 'Egresados',
        'cima' => 'Llegaron a la cima',
    ];

    /** Estados que se miden contra el resto de su cohorte: quien está de intercambio o ya egresó no tiene un «atraso» ni una «tutoría pendiente» que señalar. */
    private const MEASURED = Student::IN_PROGRAM;

    private ?AcademicTerm $term = null;

    private bool $termLoaded = false;

    /** Claves válidas del filtro del mapa (la dirección `?tipo=` se valida contra esta lista). */
    public static function mapKinds(): array
    {
        return ['todos', ...array_keys(self::MAP_KINDS)];
    }

    public function term(): ?AcademicTerm
    {
        if (! $this->termLoaded) {
            $this->term = AcademicTerm::current();
            $this->termLoaded = true;
        }

        return $this->term;
    }

    public function cutoff(): string
    {
        return now()->format('d/m/Y');
    }

    public function panel(?User $viewer = null): array
    {
        $ids = $this->visibleStudentIds($viewer);
        $scoped = $ids !== null;
        $term = $this->term();
        $records = $this->records($term)->when($scoped, fn ($q) => $q->whereIn('academic_records.student_id', $ids));
        $avgPapa = (clone $records)->avg('papa');
        $avgAdvance = (clone $records)->avg('porcentaje_avance');
        $previous = $this->previousTerm($term);
        $prevPapa = $previous ? $this->records($previous)->when($scoped, fn ($q) => $q->whereIn('academic_records.student_id', $ids))->avg('papa') : null;
        $open = $this->alerts($ids)->where('atendida', false)->count();
        $active = Student::inProgram()->when($scoped, fn ($q) => $q->whereIn('students.id', $ids))->count();
        $cohortMap = $this->cohortMap($records, $ids);
        // Las cumbres del periodo salen de los mismos puntos del mapa (etiqueta `cima`): la cifra de la frase y las marcas no pueden diverger,
        // y un profesor solo cuenta a sus tutorados porque el mapa ya viene acotado a ellos.
        $summits = collect($cohortMap['rows'])->pluck('dots')->flatten(1)->filter(fn (array $dot) => in_array('cima', $dot['tags'], true))->count();

        return [
            // Cifras de la frase que abre el panel; la vista las redacta.
            'headline' => [
                'scoped' => $scoped,
                'active' => $active,
                'open' => $open,
                'papa' => $avgPapa !== null ? Labels::decimal($avgPapa) : null,
                'papaDelta' => $avgPapa !== null && $prevPapa !== null ? round((float) $avgPapa - (float) $prevPapa, 1) : null,
                'advance' => $avgAdvance !== null ? (int) round((float) $avgAdvance) : null,
                'term' => Labels::termLabel($term),
                'summits' => $summits,
            ] + $this->coverage($term, $ids),
            'cohortMap' => $cohortMap,
            'attentionRows' => $this->attentionRows($ids, collect($cohortMap['rows'])->pluck('dots')->flatten(1)->pluck('tags', 'id')),
            'recentActivity' => $this->recentActivity($ids),
        ];
    }

    public function indicators(): array
    {
        $term = $this->term();
        $active = Student::inProgram()->count();

        $internships = Internship::whereDate('fecha_inicio', '<=', today())
            ->where(fn ($q) => $q->whereNull('fecha_fin')->orWhereDate('fecha_fin', '>=', today()))
            ->count();
        $theses = Thesis::whereIn('estado', Thesis::EN_CURSO)->count();

        $periodRequests = CommitteeRequest::query()->where('term_id', $term?->id ?? 0);
        $filed = (clone $periodRequests)->count();
        $pending = (clone $periodRequests)->where('estado', '!=', 'con_decision')->count();

        return [
            // Cifras de la frase que abre Indicadores.
            'headline' => ['active' => $active, 'internships' => $internships, 'theses' => $theses, 'filed' => $filed, 'pending' => $pending] + $this->coverage($term, null),
            'papaHistogram' => $histogram = $this->papaHistogram($term),
            'papaUnit' => $this->dotUnit(array_column($histogram, 'count')),
            'participation' => $participation = $this->participation($active),
            'participationUnit' => $this->dotUnit(array_column($participation, 'count')),
            'requestsByType' => $this->requestsByType($term),
        ];
    }

    /** Estudiantes que representa cada punto para que la fila más larga no pase de MAX_DOTS. */
    /**
     * A quiénes alcanzan el mapa, el PAPA y el avance medios: solo a quien tiene registro académico del periodo vigente. Quien se cargó sin PAPA, o
     * cuyo último registro es de otro periodo, sigue en el listado pero no entra en esas cifras; se cuenta aparte para que la pantalla lo diga y
     * el número de estudiantes de la frase no parezca contradecir al del mapa. Solo cuentan los estudiantes que se miden (activos o en riesgo):
     * un egresado sin registro del periodo es lo esperado.
     *
     * @param  list<int>|null  $ids  null = todos los estudiantes (Coordinación)
     * @return array{recorded: int, unrecorded: int}
     */
    private function coverage(?AcademicTerm $term, ?array $ids): array
    {
        if ($term === null) {
            return ['recorded' => 0, 'unrecorded' => 0];
        }

        $scope = fn ($query, string $column) => $ids === null ? $query : $query->whereIn($column, $ids);

        return [
            'recorded' => $scope(AcademicRecord::query()->where('term_id', $term->id), 'student_id')->distinct()->count('student_id'),
            'unrecorded' => $scope(Student::query()->whereIn('estado', self::MEASURED), 'id')
                ->whereDoesntHave('academicRecords', fn ($records) => $records->where('term_id', $term->id))->count(),
        ];
    }

    private function dotUnit(array $counts): int
    {
        return max(1, (int) ceil(max([1, ...$counts]) / self::MAX_DOTS));
    }

    private function records(?AcademicTerm $term): Builder
    {
        return AcademicRecord::query()->where('academic_records.term_id', $term?->id ?? 0);
    }

    private function previousTerm(?AcademicTerm $term): ?AcademicTerm
    {
        return $term
            ? AcademicTerm::whereHas('academicRecords')->where('fecha_inicio', '<', $term->fecha_inicio)->orderByDesc('fecha_inicio')->first()
            : null;
    }

    /** Estudiantes cuya información individual puede ver: todos (null), los vinculados al profesor o ninguno. */
    private function visibleStudentIds(?User $viewer): ?array
    {
        return match ($viewer?->role) {
            null, Role::Coordinacion => null,
            Role::Profesor => TutorAssignment::studentIdsOf($viewer),
            default => [],
        };
    }

    private function alerts(?array $ids): Builder
    {
        return Alert::query()->when($ids !== null, fn ($q) => $q->whereIn('student_id', $ids));
    }

    /** @param Collection<int, list<string>> $tagsByStudent las etiquetas de cada punto del mapa, para que la lista siga al filtro. */
    private function attentionRows(?array $ids, $tagsByStudent): array
    {
        // Hasta 12: el filtro del mapa muestra de ahí las 6 que le correspondan, así que no puede quedarse sin candidatas por el tope.
        return $this->alerts($ids)->with('student.user')->latest('fecha_deteccion')->latest('id')->limit(12)->get()->map(fn (Alert $alert) => [
            'tags' => $tagsByStudent->get($alert->student_id, array_values(array_unique([str_replace('_', '-', (string) $alert->student->estado), 'con-alerta']))),
            'id' => $alert->id,
            'student_id' => $alert->student_id,
            'open' => ! $alert->atendida,
            'name' => $alert->student->user?->name ?? $alert->student->codigo,
            'issue' => $alert->detalle ?? $alert->tipo,
            'date' => Labels::date($alert->fecha_deteccion),
            'status' => $alert->atendida ? 'Atendida' : 'Sin atender',
            'tone' => $alert->atendida ? 'success' : 'danger',
            'url' => route('students.show', $alert->student_id),
        ])->all();
    }

    /**
     * Un punto por estudiante, en la fila de su cohorte y a la altura de su avance del plan (0 a 100 %).
     * Los que tienen una alerta abierta llevan un anillo. Respeta el alcance del usuario (el profesor solo ve a sus tutorados).
     *
     * @return array{rows: list<array{label: string, dots: list<array{pct: int, alert: bool, label: string}>}>, reading: ?string}
     */
    private function cohortMap(Builder $records, ?array $ids): array
    {
        $openAlerts = $this->alerts($ids)->where('atendida', false)->orderBy('fecha_deteccion')->get(['student_id', 'tipo', 'detalle'])->groupBy('student_id');
        $inPractice = Internship::whereDate('fecha_inicio', '<=', today())
            ->where(fn ($q) => $q->whereNull('fecha_fin')->orWhereDate('fecha_fin', '>=', today()))
            ->pluck('student_id')->flip();
        $inThesis = Thesis::whereIn('estado', Thesis::EN_CURSO)->pluck('student_id')->flip();
        $term = $this->term();
        $tutored = $term ? TutorAssignment::where('term_id', $term->id)->pluck('student_id')->flip() : collect();
        $lastTutorship = Tutorship::selectRaw('student_id, max(fecha) as ultima')->groupBy('student_id')->pluck('ultima', 'student_id');
        $staleDays = (int) config('program.tutorship_stale_days');

        $students = (clone $records)
            ->join('students', 'students.id', '=', 'academic_records.student_id')
            ->leftJoin('users', 'users.id', '=', 'students.user_id')
            ->select('students.id as student_id', 'students.cohorte', 'students.codigo', 'students.estado', 'users.name', 'academic_records.porcentaje_avance', 'academic_records.papa')
            ->orderBy('students.cohorte')
            ->orderBy('users.name')
            ->orderBy('students.id')
            ->get();

        // Una fila por año de ingreso: la cohorte «2021-2» y la «2021-1» comparten fila.
        $students = $students->each(fn ($row) => $row->year = substr((string) $row->cohorte, 0, 4));
        $previous = $term ? AcademicRecord::previousFor($students->pluck('student_id')->all(), $term) : collect();
        ['periods' => $periods, 'series' => $series] = $this->replaySeries($students->pluck('student_id')->all(), $term);

        $reference = $this->cohortReference($students, $series, $periods);

        $rows = $students->groupBy('year')->map(fn ($group, $year) => [
            'label' => (string) $year,
            // Lo típico de la cohorte (null si no hay suficientes activos para decirlo), en cada periodo del recorrido y cuántos activos lo sostienen.
            'typical' => $reference[$year]['typical'] ?? null,
            'typicalAt' => $reference[$year]['typicalAt'] ?? [],
            'peers' => $reference[$year]['peers'] ?? 0,
            'dots' => $group->map(function ($row) use ($openAlerts, $inPractice, $inThesis, $reference, $tutored, $lastTutorship, $staleDays, $previous, $series, $periods) {
                $pct = self::percent($row->porcentaje_avance);
                $alerts = $openAlerts->get($row->student_id, collect());
                $alert = $alerts->isNotEmpty();
                $name = $row->name ?? $row->codigo;
                $tags = [str_replace('_', '-', (string) $row->estado)];
                $alert && $tags[] = 'con-alerta';
                $inPractice->has($row->student_id) && $tags[] = 'en-practica';
                $inThesis->has($row->student_id) && $tags[] = 'trabajo-de-grado';

                // Los de intercambio o egresados no se miden contra su cohorte: no hay «por debajo» ni «sin tutoría» que señalar.
                $measured = in_array($row->estado, self::MEASURED, true);
                $typical = $measured ? ($reference[$row->year]['typical'] ?? null) : null;
                $below = $typical !== null && $pct < $typical - (int) config('program.cohort_gap');
                $last = $lastTutorship->get($row->student_id);
                $quiet = $measured && $tutored->has($row->student_id) && ($last === null || now()->diffInDays($last, false) < -$staleDays);
                $below && $tags[] = 'bajo-cohorte';
                $quiet && $tags[] = 'sin-tutoria';

                // Llegó a la cima este periodo: ya está en el 100 % y el periodo anterior con registro estaba por debajo. Quien aparece por primera vez
                // en el 100 % no cuenta: lo más probable es historia que se cargó de golpe, no un logro de este periodo.
                $before = $previous->get($row->student_id);
                $summit = $pct >= 100 && $before?->porcentaje_avance !== null && (float) $before->porcentaje_avance < 100;
                $summit && $tags[] = 'cima';

                return [
                    'id' => (int) $row->student_id,
                    'name' => $name,
                    'code' => $row->codigo,
                    'cohort' => $row->cohorte,
                    'pct' => $pct,
                    'papa' => $row->papa !== null ? Labels::papa($row->papa) : '—',
                    'papaLow' => $row->papa !== null && (float) $row->papa < config('program.papa_alert'),
                    'state' => $row->estado,
                    'stateLabel' => Labels::studentStatus((string) $row->estado)[0],
                    'alert' => $alert,
                    'alerts' => $alerts->count(),
                    'alertNote' => $alerts->first()?->detalle,
                    'typical' => $typical,
                    'below' => $below,
                    'prevPct' => $before ? self::percent($before->porcentaje_avance) : null,
                    // Su avance en cada periodo (el último valor conocido; null = aún sin registro). Siempre termina en el avance de hoy.
                    'hist' => $periods ? [...array_slice($series->get($row->student_id) ?? array_fill(0, count($periods), null), 0, -1), $pct] : null,
                    'lastTutorship' => $last ? Labels::date(Carbon::parse($last)) : null,
                    'tags' => $tags,
                    'url' => route('students.show', $row->student_id),
                    'label' => $name.' · '.$pct.' % del plan'.($alert ? ', con una alerta abierta' : ''),
                ];
            })->values()->all(),
        ])->values()->all();

        $byCohort = $students->filter(fn ($row) => $openAlerts->has($row->student_id))->countBy('year')->sortDesc();
        $total = $byCohort->sum();
        $top = $byCohort->take(2);

        $reading = match (true) {
            $students->isEmpty() => null,
            $total === 0 => 'Ninguna alerta abierta en este periodo.',
            $byCohort->count() === 1 => 'Las '.$total.' alertas abiertas están en la cohorte '.$top->keys()->first().'.',
            default => 'Las cohortes '.$top->keys()->join(' y ').' concentran '.$top->sum().' de las '.$total.' alertas abiertas.',
        };

        // Un botón por tipo de estudiante que exista en el mapa, con cuántos son. Un mismo estudiante puede estar en varios tipos.
        $counts = collect($rows)->pluck('dots')->flatten(1)->pluck('tags')->flatten()->countBy();
        $filters = $students->isEmpty() ? [] : collect([['key' => 'todos', 'label' => 'Todos', 'count' => $students->count()]])
            ->merge(collect(self::MAP_KINDS)->map(fn ($label, $key) => ['key' => $key, 'label' => $label, 'count' => (int) $counts->get($key, 0)])->filter(fn ($f) => $f['count'] > 0)->values())
            ->all();

        return ['rows' => $rows, 'reading' => $reading, 'filters' => $filters, 'total' => $students->count(), 'periods' => $periods];
    }

    /** Avance como entero de 0 a 100: lo que se dibuja en el mapa. */
    private static function percent(mixed $value): int
    {
        return (int) max(0, min(100, round((float) $value)));
    }

    /**
     * Para «reproducir» el mapa en el tiempo: los periodos con registros de ESTOS estudiantes (hasta el actual, del más antiguo al más reciente) y,
     * por estudiante, su avance en cada uno. Quien no tiene registro en un periodo conserva el último que se le conoce; antes de su primer registro
     * no hay valor (null: todavía no aparece). Solo se consultan los estudiantes que el mapa ya trae: un profesor no recibe el avance de nadie más.
     * Con menos de dos periodos no hay nada que reproducir y todo viene vacío.
     *
     * @param  list<int>  $ids
     * @return array{periods: list<string>, series: Collection<int, list<int|null>>}
     */
    private function replaySeries(array $ids, ?AcademicTerm $term): array
    {
        $none = ['periods' => [], 'series' => collect()];

        if (! $term || $ids === []) {
            return $none;
        }

        $records = AcademicRecord::query()
            ->join('academic_terms', 'academic_terms.id', '=', 'academic_records.term_id')
            ->whereIn('academic_records.student_id', $ids)
            ->whereNotNull('academic_records.porcentaje_avance')
            ->where('academic_terms.fecha_inicio', '<=', $term->fecha_inicio)
            ->orderBy('academic_terms.fecha_inicio')
            ->orderBy('academic_records.id')
            ->get(['academic_records.student_id', 'academic_terms.codigo', 'academic_records.porcentaje_avance']);

        $periods = $records->pluck('codigo')->unique()->values()->all();

        if (count($periods) < 2 || end($periods) !== $term->codigo) {
            return $none;
        }

        $index = array_flip($periods);
        $series = $records->groupBy('student_id')->map(function ($list) use ($periods, $index) {
            $byPeriod = $list->mapWithKeys(fn ($record) => [$index[$record->codigo] => self::percent($record->porcentaje_avance)]);
            $known = null;
            $line = [];

            foreach (array_keys($periods) as $i) {
                $known = $byPeriod->get($i, $known);
                $line[] = $known;
            }

            return $line;
        });

        return ['periods' => $periods, 'series' => $series];
    }

    /**
     * Lo típico de cada cohorte (año de ingreso): la MEDIANA del avance de quienes siguen activos, hoy y en cada periodo del recorrido. No hay una
     * duración del plan de por medio: hay quien termina en diez semestres y quien tarda bastantes más, así que cada cohorte se compara con sí misma.
     *
     * Se usa la misma población para hoy y para todos los periodos (los activos de hoy; los egresados en el 100 % subirían la mediana de una cohorte
     * antigua y señalarían a todos los que quedan), y solo estudiantes que el mapa ya trae: un profesor nunca recibe un agregado de personas que no
     * ve. Con menos de `program.cohort_reference_min` activos (con registro, en el caso de un periodo pasado) no se dice nada: la mediana de una o
     * dos personas no es «lo típico» de nadie. El último valor de `typicalAt` coincide siempre con `typical`.
     *
     * @param  Collection<int, object>  $students
     * @param  Collection<int, list<int|null>>  $series
     * @param  list<string>  $periods
     * @return array<string, array{typical: ?int, typicalAt: list<?int>, peers: int}> por año de ingreso
     */
    private function cohortReference(Collection $students, Collection $series, array $periods): array
    {
        $min = max(1, (int) config('program.cohort_reference_min'));
        $last = count($periods) - 1;
        $median = function (array $values) use ($min): ?int {
            if (count($values) < $min) {
                return null;
            }

            sort($values);
            $middle = intdiv(count($values), 2);

            return (int) round(count($values) % 2 ? $values[$middle] : ($values[$middle - 1] + $values[$middle]) / 2);
        };

        return $students->filter(fn ($row) => in_array($row->estado, self::MEASURED, true))->groupBy('year')->map(function ($group) use ($series, $periods, $last, $median) {
            $today = $group->map(fn ($row) => self::percent($row->porcentaje_avance))->all();

            return [
                'typical' => $median($today),
                'typicalAt' => array_map(
                    fn (int $at) => $at === $last
                        ? $median($today)
                        : $median($group->map(fn ($row) => ($series->get($row->student_id) ?? [])[$at] ?? null)->filter(fn ($value) => $value !== null)->all()),
                    array_keys($periods),
                ),
                'peers' => count($today),
            ];
        })->all();
    }

    private function recentActivity(?array $ids): array
    {
        $items = collect();

        $tutorships = Tutorship::with(['student.user', 'tutor'])
            ->when($ids !== null, fn ($q) => $q->whereIn('student_id', $ids))
            ->latest()->limit(5)->get();
        foreach ($tutorships as $t) {
            $items->push(['at' => $t->created_at, 'icon' => 'message-square', 'description' => 'Tutoría registrada a '.($t->student->user?->name ?? $t->student->codigo), 'meta' => $t->created_at->diffForHumans().' · '.$t->tutor->name]);
        }
        foreach (CommitteeRequest::with(['student.user', 'type'])->when($ids !== null, fn ($q) => $q->whereIn('student_id', $ids))->latest('fecha_radicacion')->limit(5)->get() as $r) {
            $items->push(['at' => $r->fecha_radicacion, 'icon' => 'file-text', 'description' => 'Solicitud de '.mb_strtolower($r->type->nombre).' radicada', 'meta' => $r->fecha_radicacion->diffForHumans().' · '.($r->student->user?->name ?? $r->student->codigo)]);
        }
        foreach (Experience::with('validador')->when($ids !== null, fn ($q) => $q->whereIn('student_id', $ids))->where('validada', true)->latest('updated_at')->limit(5)->get() as $e) {
            $items->push(['at' => $e->updated_at, 'icon' => 'sparkles', 'description' => 'Experiencia validada: '.$e->nombre, 'meta' => $e->updated_at->diffForHumans().' · '.($e->validador?->name ?? 'Coordinación')]);
        }

        return $items->sortByDesc('at')->take(5)->map(fn (array $i) => collect($i)->except('at')->all())->values()->all();
    }

    private function papaHistogram(?AcademicTerm $term): array
    {
        $buckets = [['Menos de 3,0', 3.0], ['3,0 a 3,3', 3.3], ['3,3 a 3,6', 3.6], ['3,6 a 4,0', 4.0], ['4,0 a 4,3', 4.3], ['Más de 4,3', INF]];
        $counts = array_fill(0, count($buckets), 0);

        foreach ($this->records($term)->pluck('papa') as $papa) {
            foreach ($buckets as $i => [, $upper]) {
                if ((float) $papa < $upper) {
                    $counts[$i]++;
                    break;
                }
            }
        }

        return array_map(fn (array $bucket, int $count) => [
            'range' => $bucket[0],
            'value' => (string) $count,
            'count' => $count,
        ], $buckets, $counts);
    }

    private function participation(int $active): array
    {
        return Experience::query()
            ->join('experience_types', 'experience_types.id', '=', 'experiences.experience_type_id')
            ->selectRaw('experience_types.categoria as categoria, count(distinct experiences.student_id) as total')
            ->groupBy('experience_types.categoria')
            ->orderByDesc('total')
            ->orderBy('categoria')
            ->get()
            ->map(function ($row) use ($active) {
                $percent = $active > 0 ? (int) min(100, round($row->total / $active * 100)) : 0;

                return ['label' => $row->categoria, 'value' => $row->total.' · '.$percent.'%', 'percent' => $percent, 'count' => (int) $row->total];
            })->all();
    }

    private function requestsByType(?AcademicTerm $term): array
    {
        $requests = CommitteeRequest::with('statusHistory')->where('term_id', $term?->id ?? 0)->get()->groupBy('request_type_id');

        return RequestType::orderBy('nombre')->get()->map(function (RequestType $type) use ($requests) {
            $group = $requests->get($type->id, collect());
            $days = $group->where('estado', 'con_decision')->map(function (CommitteeRequest $r) {
                $decided = $r->statusHistory->firstWhere('estado_nuevo', 'con_decision');

                return $decided ? $r->fecha_radicacion->diffInDays($decided->fecha) : null;
            })->filter(fn ($d) => $d !== null);

            return [
                'type' => $type->nombre,
                'filed' => (string) $group->count(),
                'review' => (string) $group->where('estado', 'en_revision')->count(),
                'decided' => (string) $group->where('estado', 'con_decision')->count(),
                'avgTime' => $days->isEmpty() ? '—' : round($days->avg()).' días',
            ];
        })->all();
    }
}
