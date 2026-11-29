<?php

namespace App\Http\Controllers;

use App\Models\AcademicTerm;
use App\Support\StudentRoster;
use Illuminate\Http\Request;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExportController extends Controller
{
    /** Exporta el listado de estudiantes respetando los filtros y el alcance del rol (RF-39). */
    public function students(Request $request): StreamedResponse
    {
        $user = $request->user();
        $term = AcademicTerm::current();
        $filters = StudentRoster::filters($request);
        $rows = StudentRoster::rows(StudentRoster::query($user, $filters, $term), $term);

        return $this->listExcel($rows);
    }

    /** @param  list<array<string, string>>  $rows */
    private function listExcel(array $rows): StreamedResponse
    {
        $spreadsheet = new Spreadsheet();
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
}
