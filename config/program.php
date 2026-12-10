<?php

return [
    // PAPA mínimo del programa: por debajo se resalta en rojo y, desde que corren las reglas de abajo, dispara una alerta.
    'papa_alert' => 3.0,
    // Días sin una tutoría para considerar que un estudiante acompañado está «sin tutoría reciente» (mapa del panel y Mis asesorías).
    'tutorship_stale_days' => 90,
    // Referencia del mapa del panel: el avance TÍPICO (la mediana) de quienes siguen activos de cada año de ingreso. No se supone cuántos semestres dura
    // el plan (10 es lo recomendado, pero muchos tardan bastantes más): cada cohorte se compara con sí misma. Ambos valores son PROPUESTA del desarrollo.
    // Estudiantes activos que hacen falta en una cohorte (dentro de lo que el usuario ve en el mapa) para calcular la referencia; con menos no hay línea ni señal.
    'cohort_reference_min' => 5,
    // Puntos de avance por debajo de lo típico de su cohorte a partir de los cuales alguien se señala como «por debajo de su cohorte».
    'cohort_gap' => 15,
    'page_size' => 8,
    'total_credits' => 160,
    'tutorship_edit_hours' => 24,
    // Tamaño de las empresas del catálogo (RF-21). Los seguimientos de práctica usan la misma ventana de edición que las tutorías.
    'company_sizes' => ['Microempresa', 'Pequeña', 'Mediana', 'Grande'],
    'attachment_max_kb' => 5120,
    'attachment_max_files' => 5,
    // Cargas masivas desde Excel (RF-05, RF-12). PHP además limita la subida (`upload_max_filesize` / `post_max_size`).
    'import_max_kb' => 5120,
    'import_max_rows' => 2000,
    // Tiempo mínimo (ms) de la respuesta de «Olvidé mi contraseña», exista o no la cuenta: iguala el costo y no delata qué correos están registrados.
    'recovery_min_ms' => (int) env('PASSWORD_RECOVERY_MIN_MS', 800),
    // Tope de estudiantes en el PDF del listado (se arma entero en memoria; ver ExportController::pdfRowLimit). Excel no tiene este límite.
    'export_pdf_max_rows' => 600,
    // Planes (COD_PLAN del reporte institucional) que se aceptan en la carga de estudiantes, separados por comas en PROGRAM_PLAN_CODES. Vacío:
    // se acepta cualquiera. Útil porque el reporte puede traer a toda la facultad.
    // Días que se conserva el detalle de lo que la API entregó en una corrida (`sync_log_rows`: una fila por documento, unas 220 por periodo con la API
    // real). Pasado ese tiempo, al guardarse una corrida nueva con datos del mismo periodo se borra el detalle de las anteriores; el registro de la
    // corrida (`sync_logs`: fecha, estado y mensaje) se conserva siempre. PROPUESTA del desarrollo.
    'sync_detail_days' => 30,
    'import_plan_codes' => array_values(array_filter(array_map('trim', explode(',', (string) env('PROGRAM_PLAN_CODES', ''))))),
    // Cuántos rechazos se guardan en el detalle de una carga; el conteo total siempre es exacto.
    'import_max_logged_rejections' => 500,
    /*
     * Reglas de alertas tempranas (RF-37), evaluadas cada día por `php artisan alertas:evaluar`. Son parámetros del programa: los valores
     * por defecto son una PROPUESTA del desarrollo (el documento de análisis define los tipos de regla, no los umbrales); cambie `activa`
     * o el umbral de cada una según la política de Coordinación. Cada regla avisa una vez por periodo y estudiante mientras no se atienda.
     */
    'alert_rules' => [
        // Más allá de RF-37, que habla solo de «caída»: avisa cuando el PAPA está por debajo de `papa_alert`.
        'papa_bajo' => ['activa' => true],
        // El PAPA bajó al menos `decimas` frente al periodo anterior con registro.
        'caida_papa' => ['activa' => true, 'decimas' => 0.3],
        // Los créditos cursados no aumentaron frente al periodo anterior con registro.
        'matricula_sin_avance' => ['activa' => true],
        // `minimo` solicitudes del mismo tipo en el periodo (las eliminadas no cuentan).
        'solicitudes_recurrentes' => ['activa' => true, 'minimo' => 3],
        // Estudiante con tutor asignado este periodo y sin tutoría registrada en `dias` días.
        'sin_tutoria' => ['activa' => true, 'dias' => 180],
    ],
    'tutorship_reasons' => [
        'Seguimiento a carga académica',
        'Orientación sobre modalidad de grado',
        'Revisión de avance',
        'Seguimiento de solicitud',
        'Alerta temprana',
        'Otro',
    ],
];
