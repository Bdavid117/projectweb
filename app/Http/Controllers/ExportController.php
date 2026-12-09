<?php

namespace App\Http\Controllers;

use App\Models\AcademicTerm;
use App\Models\Student;
use App\Models\User;
use App\Support\Audit;
use App\Support\ExportStyles;
use App\Support\StudentDossier;
use App\Support\StudentRoster;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExportController extends Controller
{
    /** Exporta el listado de estudiantes respetando los filtros y el alcance del rol (RF-39). */
    public function students(Request $request): StreamedResponse|Response|RedirectResponse
    {
        $user = $request->user();
        $term = AcademicTerm::current();
        $filters = StudentRoster::filters($request);
        $rows = StudentRoster::rows(StudentRoster::query($user, $filters, $term), $term);

        // El PDF se arma entero en memoria: si no cabe se dice con claridad (y se ofrece Excel) en vez de morir con un 500. Lo que no se
        // entrega no queda en la bitácora como exportado.
        if ($this->isPdf($request) && count($rows) > ($max = $this->pdfRowLimit())) {
            return redirect()->back(302, [], route('students.index'))->with('error', "El PDF admite hasta {$max} estudiantes y hay ".count($rows).' con los filtros aplicados: filtre por cohorte o estado, o exporte a Excel, que no tiene este límite.');
        }

        // RF-39: cada exportación queda en la bitácora (qué, quién, formato y con qué filtros).
        Audit::log($request, $user, 'exportacion_listado', [], [
            'formato' => $this->isPdf($request) ? 'pdf' : 'excel',
            'filtros' => array_filter($filters, fn ($value) => $value !== '' && $value !== 0),
            'filas' => count($rows),
        ]);

        return $this->isPdf($request)
            ? $this->listPdf($rows, $this->describeFilters($filters), $user->name)
            : $this->listExcel($rows);
    }

    /**
     * Cuántos estudiantes caben en un PDF sin agotar la memoria. Dompdf arma todo en memoria: medido, ~40 MB de base y ~0,35 MB por estudiante
     * (71 → 54 MB, 251 → 94 MB, 757 → 252 MB), de modo que con el límite habitual de 128 MB fallaba hacia los 360. Se intenta subir el límite
     * a 256 MB y el tope sale del límite que realmente quede y de `program.export_pdf_max_rows`.
     */
    private function pdfRowLimit(): int
    {
        $limit = $this->memoryLimitBytes();

        if ($limit !== -1 && $limit < 256 * 1048576) {
            @ini_set('memory_limit', '256M');
            $limit = $this->memoryLimitBytes();
        }

        $cap = (int) config('program.export_pdf_max_rows');

        return $limit === -1 ? $cap : min($cap, max(25, intdiv($limit - 40 * 1048576, (int) (0.35 * 1048576))));
    }

    /** `memory_limit` de PHP en bytes («128M» → 134217728); -1 es sin límite. */
    private function memoryLimitBytes(): int
    {
        $raw = trim((string) ini_get('memory_limit'));

        if ($raw === '-1' || $raw === '') {
            return -1;
        }

        $number = (int) $raw;

        return match (strtolower(substr($raw, -1))) {
            'g' => $number * 1073741824,
            'm' => $number * 1048576,
            'k' => $number * 1024,
            default => $number,
        };
    }

    /** Exporta la ficha de un estudiante, sin los campos sensibles (RF-39, RNF-05). */
    public function student(Request $request, Student $student): StreamedResponse|Response
    {
        $this->authorize('view', $student);

        Audit::log($request, $student, 'exportacion_ficha', [], ['formato' => $this->isPdf($request) ? 'pdf' : 'excel']);

        $data = StudentDossier::build($student);
        $filename = 'ficha-'.$student->codigo.'-'.now()->format('Ymd-His');

        return $this->isPdf($request)
            ? $this->pdf(view('exports.student', $data + ['exportedBy' => $request->user()->name, 'exportedAt' => now()->format('d/m/Y H:i'), 'styles' => ExportStyles::ficha()])->render(), $filename.'.pdf')
            : $this->fichaExcel($data, $filename.'.xlsx');
    }

    /** @param  array<string, mixed>  $data */
    private function fichaExcel(array $data, string $filename): StreamedResponse
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Ficha');
        $row = 1;

        $sheet->setCellValue('A'.$row, 'Ficha del estudiante · '.$data['name']);
        $sheet->getStyle('A'.$row)->getFont()->setBold(true)->setSize(14);
        $row += 2;

        foreach ($data['identidad'] as $label => $value) {
            $sheet->setCellValue('A'.$row, $label);
            $sheet->setCellValue('B'.$row, (string) $value);
            $sheet->getStyle('A'.$row)->getFont()->setBold(true);
            $row++;
        }
        $row++;

        $this->excelSection($sheet, $row, 'Historia académica', ['Periodo', 'PAPA', 'Promedio', 'Créditos', 'Avance'], $data['historia']);
        $this->excelSection($sheet, $row, 'Experiencias formativas', ['Nombre', 'Categoría', 'Periodo', 'Estado'], $data['experiencias']);
        $this->excelSection($sheet, $row, 'Trabajo de grado', ['Modalidad', 'Director', 'Periodo', 'Estado'], $data['trabajoGrado']);
        $this->excelSection($sheet, $row, 'Práctica empresarial', ['Empresa', 'Asesor', 'Periodo', 'Estado'], $data['practica']);
        $this->excelSection($sheet, $row, 'Solicitudes ante el comité', ['Fecha', 'Tipo', 'Periodo', 'Estado'], $data['solicitudes']);
        $this->excelSection($sheet, $row, 'Tutorías', ['Fecha', 'Motivo'], $data['tutorias']);

        foreach (range('A', 'E') as $column) {
            $sheet->getColumnDimension($column)->setAutoSize(true);
        }

        return $this->download(
            fn () => (new Xlsx($spreadsheet))->save('php://output'),
            $filename,
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        );
    }

    /**
     * @param  list<string>  $headers
     * @param  list<array<string, string>>  $rows
     */
    private function excelSection($sheet, int &$row, string $title, array $headers, array $rows): void
    {
        $sheet->setCellValue('A'.$row, $title);
        $sheet->getStyle('A'.$row)->getFont()->setBold(true)->setSize(12);
        $row++;

        if ($rows === []) {
            $sheet->setCellValue('A'.$row, 'Sin registros.');
            $row += 2;

            return;
        }

        $sheet->fromArray($headers, null, 'A'.$row);
        $sheet->getStyle('A'.$row.':'.chr(ord('A') + count($headers) - 1).$row)->getFont()->setBold(true);
        $row++;

        foreach ($rows as $data) {
            $sheet->fromArray(array_values($data), null, 'A'.$row);
            $row++;
        }
        $row++;
    }

    private function isPdf(Request $request): bool
    {
        return $request->query('formato') === 'pdf';
    }

    /**
     * @param  list<array<string, string>>  $rows
     * @param  list<array{label: string, value: string}>  $filters
     */
    private function listPdf(array $rows, array $filters, string $exportedBy): Response
    {
        $html = view('exports.students', [
            'columns' => StudentRoster::COLUMNS,
            'rows' => $rows,
            'filters' => $filters,
            'exportedBy' => $exportedBy,
            'exportedAt' => now()->format('d/m/Y H:i'),
            'styles' => ExportStyles::listado(),
        ])->render();

        return $this->pdf($html, 'estudiantes-'.now()->format('Ymd-His').'.pdf', 'landscape');
    }

    /** @param  array{q: string, cohorte: string, estado: string, tutor: int}  $filters */
    private function describeFilters(array $filters): array
    {
        $labels = ['activo' => 'Activo', 'en_riesgo' => 'En riesgo', 'intercambio' => 'Intercambio', 'egresado' => 'Egresado'];
        $described = [];

        if ($filters['q'] !== '') {
            $described[] = ['label' => 'Búsqueda', 'value' => $filters['q']];
        }
        if ($filters['cohorte'] !== '') {
            $described[] = ['label' => 'Cohorte', 'value' => $filters['cohorte']];
        }
        if ($filters['estado'] !== '') {
            $described[] = ['label' => 'Estado', 'value' => $labels[$filters['estado']] ?? $filters['estado']];
        }
        if ($filters['tutor'] > 0) {
            $described[] = ['label' => 'Tutor', 'value' => User::find($filters['tutor'])?->name ?? 'Tutor '.$filters['tutor']];
        }

        return $described;
    }

    /** @param  list<array<string, string>>  $rows */
    private function listExcel(array $rows): StreamedResponse
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Estudiantes');

        $sheet->fromArray(StudentRoster::COLUMNS, null, 'A1');
        $sheet->fromArray(array_map('array_values', $rows), null, 'A2');

        $lastColumn = chr(ord('A') + count(StudentRoster::COLUMNS) - 1);
        $sheet->getStyle("A1:{$lastColumn}1")->getFont()->setBold(true);
        $sheet->getStyle("A1:{$lastColumn}1")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
        foreach (range('A', $lastColumn) as $column) {
            $sheet->getColumnDimension($column)->setAutoSize(true);
        }
        $sheet->freezePane('A2');

        return $this->download(
            fn () => (new Xlsx($spreadsheet))->save('php://output'),
            'estudiantes-'.now()->format('Ymd-His').'.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        );
    }

    private function download(callable $writer, string $filename, string $contentType): StreamedResponse
    {
        return response()->streamDownload($writer, $filename, [
            'Content-Type' => $contentType,
            'Cache-Control' => 'no-store, no-cache',
        ]);
    }

    private function pdf(string $html, string $filename, string $orientation = 'portrait'): Response
    {
        $options = new Options;
        $options->set('defaultFont', 'DejaVu Sans'); // tiene tildes y ñ
        $options->set('isRemoteEnabled', false);      // no carga recursos externos

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('letter', $orientation);
        $dompdf->render();

        return response($dompdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'Cache-Control' => 'no-store, no-cache',
        ]);
    }
}
