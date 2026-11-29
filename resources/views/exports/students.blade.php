<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <style>{!! $styles !!}</style>
</head>
<body>
    <h1>Listado de estudiantes</h1>
    <p class="meta">Trayectoria Estudiantil · Generado el {{ $exportedAt }} por {{ $exportedBy }}</p>

    <div class="filters">
        @if(empty($filters))
            <span class="chip">Sin filtros · listado completo del alcance</span>
        @else
            <strong>Filtros aplicados:</strong>
            @foreach($filters as $filter)
                <span class="chip">{{ $filter['label'] }}: {{ $filter['value'] }}</span>
            @endforeach
        @endif
    </div>

    <table>
        <thead>
            <tr>
                @foreach($columns as $column)
                    <th>{{ $column }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @forelse($rows as $row)
                <tr>
                    @foreach($row as $cell)
                        <td class="num">{{ $cell }}</td>
                    @endforeach
                </tr>
            @empty
                <tr><td class="empty" colspan="{{ count($columns) }}">No hay estudiantes que coincidan con los filtros.</td></tr>
            @endforelse
        </tbody>
    </table>

    <p class="foot">{{ count($rows) }} {{ count($rows) === 1 ? 'estudiante' : 'estudiantes' }} · El archivo respeta los filtros y el alcance del rol, y omite los campos sensibles (RF-39, RNF-05).</p>
</body>
</html>
