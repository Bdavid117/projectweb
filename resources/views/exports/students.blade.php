<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <style>
        * { font-family: "DejaVu Sans", sans-serif; }
        @page { margin: 26px 30px; }
        body { color: #1b2430; font-size: 10px; margin: 0; }
        h1 { font-size: 16px; margin: 0 0 2px; }
        .meta { color: #5b6472; font-size: 9px; }
        .filters { margin: 10px 0 4px; font-size: 9px; color: #1b2430; }
        .filters .chip { display: inline-block; border: 1px solid #c9d2dc; border-radius: 8px; padding: 2px 7px; margin-right: 5px; }
        table { width: 100%; border-collapse: collapse; margin-top: 8px; }
        thead { display: table-header-group; }
        th { text-align: left; font-size: 9px; text-transform: uppercase; letter-spacing: .4px; color: #5b6472; border-bottom: 1.5px solid #9aa6b2; padding: 5px 6px; }
        td { padding: 5px 6px; border-bottom: 1px solid #e3e7ec; }
        tr { page-break-inside: avoid; }
        .num { white-space: nowrap; }
        .empty { padding: 16px; text-align: center; color: #5b6472; }
        .foot { margin-top: 12px; color: #5b6472; font-size: 8.5px; }
    </style>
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
