<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <style>
        * { font-family: "DejaVu Sans", sans-serif; }
        @page { margin: 30px 34px; }
        body { color: #1b2430; font-size: 10.5px; margin: 0; }
        h1 { font-size: 18px; margin: 0 0 2px; }
        .meta { color: #5b6472; font-size: 9px; margin-bottom: 12px; }
        h2 { font-size: 12px; margin: 16px 0 5px; padding-bottom: 3px; border-bottom: 1.5px solid #9aa6b2; }
        table { width: 100%; border-collapse: collapse; }
        th { text-align: left; font-size: 8.5px; text-transform: uppercase; letter-spacing: .4px; color: #5b6472; padding: 4px 6px; border-bottom: 1px solid #c9d2dc; }
        td { padding: 4px 6px; border-bottom: 1px solid #e8ebef; vertical-align: top; }
        tr { page-break-inside: avoid; }
        .id td { border: none; padding: 2px 6px; }
        .id .k { color: #5b6472; width: 150px; }
        .id .v { font-weight: bold; }
        .empty { color: #5b6472; font-style: italic; padding: 2px 6px; }
        .foot { margin-top: 18px; color: #5b6472; font-size: 8.5px; }
    </style>
</head>
<body>
    <h1>{{ $name }}</h1>
    <p class="meta">Ficha del estudiante · Trayectoria Estudiantil · Generada el {{ $exportedAt }} por {{ $exportedBy }}</p>

    <table class="id">
        @foreach($identidad as $label => $value)
            <tr><td class="k">{{ $label }}</td><td class="v">{{ $value }}</td></tr>
        @endforeach
    </table>

    <h2>Historia académica</h2>
    @if(empty($historia))
        <p class="empty">Sin historia académica registrada.</p>
    @else
        <table>
            <thead><tr><th>Periodo</th><th>PAPA</th><th>Promedio</th><th>Créditos</th><th>Avance</th></tr></thead>
            <tbody>
                @foreach($historia as $r)
                    <tr><td>{{ $r['periodo'] }}</td><td>{{ $r['papa'] }}</td><td>{{ $r['promedio'] }}</td><td>{{ $r['creditos'] }}</td><td>{{ $r['avance'] }}</td></tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <h2>Experiencias formativas</h2>
    @if(empty($experiencias))
        <p class="empty">Sin experiencias registradas.</p>
    @else
        <table>
            <thead><tr><th>Nombre</th><th>Categoría</th><th>Periodo</th><th>Estado</th></tr></thead>
            <tbody>
                @foreach($experiencias as $e)
                    <tr><td>{{ $e['nombre'] }}</td><td>{{ $e['categoria'] }}</td><td>{{ $e['periodo'] }}</td><td>{{ $e['estado'] }}</td></tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <h2>Trabajo de grado</h2>
    @if(empty($trabajoGrado))
        <p class="empty">Sin trabajo de grado registrado.</p>
    @else
        <table>
            <thead><tr><th>Modalidad</th><th>Director</th><th>Periodo</th><th>Estado</th></tr></thead>
            <tbody>
                @foreach($trabajoGrado as $t)
                    <tr><td>{{ $t['modalidad'] }}</td><td>{{ $t['director'] }}</td><td>{{ $t['periodo'] }}</td><td>{{ $t['estado'] }}</td></tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <h2>Práctica empresarial</h2>
    @if(empty($practica))
        <p class="empty">Sin práctica registrada.</p>
    @else
        <table>
            <thead><tr><th>Empresa</th><th>Asesor</th><th>Periodo</th><th>Estado</th></tr></thead>
            <tbody>
                @foreach($practica as $p)
                    <tr><td>{{ $p['empresa'] }}</td><td>{{ $p['asesor'] }}</td><td>{{ $p['periodo'] }}</td><td>{{ $p['estado'] }}</td></tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <h2>Solicitudes ante el comité</h2>
    @if(empty($solicitudes))
        <p class="empty">Sin solicitudes radicadas.</p>
    @else
        <table>
            <thead><tr><th>Fecha</th><th>Tipo</th><th>Periodo</th><th>Estado</th></tr></thead>
            <tbody>
                @foreach($solicitudes as $s)
                    <tr><td>{{ $s['fecha'] }}</td><td>{{ $s['tipo'] }}</td><td>{{ $s['periodo'] }}</td><td>{{ $s['estado'] }}</td></tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <h2>Tutorías</h2>
    @if(empty($tutorias))
        <p class="empty">Sin tutorías registradas.</p>
    @else
        <table>
            <thead><tr><th>Fecha</th><th>Motivo</th></tr></thead>
            <tbody>
                @foreach($tutorias as $t)
                    <tr><td>{{ $t['fecha'] }}</td><td>{{ $t['motivo'] }}</td></tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <p class="foot">El archivo omite los campos sensibles: perfil de salud, resultados psicosociales y las notas de las tutorías (RNF-05).</p>
</body>
</html>
