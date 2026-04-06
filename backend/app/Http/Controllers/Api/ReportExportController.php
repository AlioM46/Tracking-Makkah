<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\ReportingService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportExportController extends Controller
{
    public function __construct(
        private readonly ReportingService $reportingService
    ) {}

    /**
     * Export daily report as CSV.
     * GET /api/reports/export/csv
     */
    public function exportCsv(Request $request): StreamedResponse
    {
        $request->validate([
            'date' => ['sometimes', 'date'],
        ]);

        $date = $request->input('date', Carbon::today()->toDateString());
        $data = $this->reportingService->generateExportData($date);

        $filename = "تقرير_يومي_{$date}.csv";

        return response()->streamDownload(function () use ($data) {
            $output = fopen('php://output', 'w');

            // Add BOM for UTF-8 Excel compatibility
            fprintf($output, chr(0xEF) . chr(0xBB) . chr(0xBF));

            // Headers (Arabic)
            if (! empty($data)) {
                fputcsv($output, array_keys($data[0]));
            }

            // Data rows
            foreach ($data as $row) {
                fputcsv($output, $row);
            }

            fclose($output);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }

    /**
     * Export daily report as Excel (XLSX).
     * GET /api/reports/export/excel
     */
    public function exportExcel(Request $request): StreamedResponse
    {
        $request->validate([
            'date' => ['sometimes', 'date'],
        ]);

        $date = $request->input('date', Carbon::today()->toDateString());
        $data = $this->reportingService->generateExportData($date);

        $filename = "تقرير_يومي_{$date}.xlsx";

        // Simple XML-based Excel export (no external dependencies)
        return response()->streamDownload(function () use ($data, $date) {
            echo $this->generateExcelXml($data, $date);
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }

    /**
     * Export driver performance report.
     * GET /api/reports/export/driver/{id}
     */
    public function exportDriverReport(Request $request, int $id): StreamedResponse
    {
        $request->validate([
            'start_date' => ['sometimes', 'date'],
            'end_date' => ['sometimes', 'date'],
            'format' => ['sometimes', 'in:csv,excel'],
        ]);

        $startDate = $request->input('start_date', Carbon::today()->subDays(7)->toDateString());
        $endDate = $request->input('end_date', Carbon::today()->toDateString());
        $format = $request->input('format', 'csv');

        $report = $this->reportingService->getDriverPerformance($id, $startDate, $endDate);
        $driverName = $report['driver']['name'] ?? 'سائق';

        $data = collect($report['sessions'] ?? [])->map(function ($session) {
            return [
                'المسار' => $session['route']['name'] ?? '-',
                'تاريخ البداية' => Carbon::parse($session['started_at'])->format('Y-m-d'),
                'وقت البداية' => Carbon::parse($session['started_at'])->format('H:i:s'),
                'وقت الانتهاء' => $session['ended_at'] ? Carbon::parse($session['ended_at'])->format('H:i:s') : '-',
                'المدة' => $session['metrics']['time_taken']['value'] ?? '-',
                'المسافة' => $session['metrics']['distance_traveled']['value'] ?? '-',
                'متوسط السرعة' => $session['metrics']['average_speed']['value'] ?? '-',
                'التنبيهات' => $session['metrics']['alert_count']['value'] ?? 0,
            ];
        })->toArray();

        $filename = "تقرير_سائق_{$driverName}_{$startDate}_{$endDate}";

        if ($format === 'excel') {
            return response()->streamDownload(function () use ($data, $driverName, $startDate, $endDate) {
                echo $this->generateExcelXml($data, "{$driverName} - {$startDate} إلى {$endDate}");
            }, "{$filename}.xlsx", [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ]);
        }

        return response()->streamDownload(function () use ($data) {
            $output = fopen('php://output', 'w');
            fprintf($output, chr(0xEF) . chr(0xBB) . chr(0xBF));

            if (! empty($data)) {
                fputcsv($output, array_keys($data[0]));
            }

            foreach ($data as $row) {
                fputcsv($output, $row);
            }

            fclose($output);
        }, "{$filename}.csv", [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * Generate simple Excel XML.
     *
     * @param array<int, array<string, mixed>> $data
     */
    private function generateExcelXml(array $data, string $title): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $xml .= '<?mso-application progid="Excel.Sheet"?>' . "\n";
        $xml .= '<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet"';
        $xml .= ' xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet">' . "\n";

        // Styles for RTL support
        $xml .= '<Styles>';
        $xml .= '<Style ss:ID="Header"><Font ss:Bold="1"/><Alignment ss:Horizontal="Right" ss:ReadingOrder="RightToLeft"/></Style>';
        $xml .= '<Style ss:ID="Data"><Alignment ss:Horizontal="Right" ss:ReadingOrder="RightToLeft"/></Style>';
        $xml .= '</Styles>';

        $xml .= '<Worksheet ss:Name="' . htmlspecialchars($title) . '" ss:RightToLeft="1">' . "\n";
        $xml .= '<Table>' . "\n";

        // Header row
        if (! empty($data)) {
            $xml .= '<Row>';
            foreach (array_keys($data[0]) as $header) {
                $xml .= '<Cell ss:StyleID="Header"><Data ss:Type="String">' . htmlspecialchars((string) $header) . '</Data></Cell>';
            }
            $xml .= '</Row>' . "\n";
        }

        // Data rows
        foreach ($data as $row) {
            $xml .= '<Row>';
            foreach ($row as $value) {
                $type = is_numeric($value) ? 'Number' : 'String';
                $xml .= '<Cell ss:StyleID="Data"><Data ss:Type="' . $type . '">' . htmlspecialchars((string) $value) . '</Data></Cell>';
            }
            $xml .= '</Row>' . "\n";
        }

        $xml .= '</Table>' . "\n";
        $xml .= '</Worksheet>' . "\n";
        $xml .= '</Workbook>';

        return $xml;
    }
}
