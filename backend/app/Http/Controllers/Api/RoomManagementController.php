<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\ActivityLogService;
use App\Services\RoomManagementReportService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Màn hình Quản lý phòng: Thống kê phòng (sp_065) / Doanh thu (sp_232 + sp_223). */
class RoomManagementController extends Controller
{
    public function __construct(private readonly RoomManagementReportService $service)
    {
    }

    public function report(Request $request): JsonResponse
    {
        try {
            $data = $this->build($request);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
        $this->writeLog($request, $data, 'Xem');

        return response()->json(['data' => $data]);
    }

    public function export(Request $request): JsonResponse|StreamedResponse
    {
        try {
            $data = $this->build($request);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        $this->writeLog($request, $data, 'Xuất file');

        $sheet = ($spreadsheet = new Spreadsheet)->getActiveSheet();
        $sheet->setTitle($data['mode'] === 'revenue' ? 'Doanh thu' : 'Thong ke phong');

        $head = [''];
        foreach ($data['days'] as $d) {
            $head[] = Carbon::parse($d)->format('d/m/Y');
        }
        if ($data['mode'] === 'revenue') {
            array_push($head, 'Total', 'MTD', 'YTD');
            if ($data['compare']) {
                $head[] = Carbon::parse($data['compare']['from'])->format('d/m/Y').' ~ '.Carbon::parse($data['compare']['to'])->format('d/m/Y');
            }
        } else {
            $head[] = 'Tổng cộng';
        }

        $sheet->fromArray($head, null, 'A1');
        $r = 2;
        foreach ($data['rows'] as $row) {
            $line = [$row['label']];
            foreach ($data['days'] as $d) {
                $line[] = $row['values'][$d];
            }
            if ($data['mode'] === 'revenue') {
                array_push($line, $row['total'], $row['mtd'], $row['ytd']);
                if ($data['compare']) {
                    $line[] = $row['compare'];
                }
            } else {
                $line[] = $row['total'];
            }
            // strictNullComparison=true: ô giá trị 0 vẫn được ghi (mặc định 0 bị coi là rỗng)
            $sheet->fromArray($line, null, 'A'.$r, true);
            $fmt = $row['format'] ?? 'money';
            if ($fmt === 'pair') {
                $sheet->getStyle('B'.$r.':'.Coordinate::stringFromColumnIndex(count($head)).$r)->getNumberFormat()->setFormatCode('@');
            } else {
                $format = $fmt === 'pct' ? '0.00"%"' : '#,##0';
                $sheet->getStyle('B'.$r.':'.Coordinate::stringFromColumnIndex(count($head)).$r)->getNumberFormat()->setFormatCode($format);
            }
            if (($row['style'] ?? '') === 'bold' || ($row['style'] ?? '') === 'red') {
                $sheet->getStyle('A'.$r.':'.Coordinate::stringFromColumnIndex(count($head)).$r)->getFont()->setBold(true);
            }
            $r++;
        }

        $last = Coordinate::stringFromColumnIndex(count($head));
        $sheet->getStyle('A1:'.$last.'1')->applyFromArray([
            'font' => ['bold' => true],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FFD6ECF7']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
        ]);
        $sheet->getStyle('A1:'.$last.($r - 1))->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        $sheet->getColumnDimension('A')->setWidth(46);
        for ($c = 2; $c <= count($head); $c++) {
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($c))->setWidth(16);
        }
        $sheet->freezePane('B2');

        $name = ($data['mode'] === 'revenue' ? 'doanh-thu' : 'thong-ke-phong').'_'.$data['from'].'_'.$data['to'].'.xlsx';

        return response()->streamDownload(function () use ($spreadsheet) {
            (new Xlsx($spreadsheet))->save('php://output');
        }, $name, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    private function build(Request $request): array
    {
        $v = $request->validate([
            'mode' => 'required|in:statistics,revenue',
            'from' => 'required|date',
            'to' => 'required|date',
            'not_tax' => 'nullable|boolean',
            'cmp_from' => 'nullable|date',
            'cmp_to' => 'nullable|date',
        ]);

        if ($v['mode'] === 'statistics') {
            return $this->service->statistics($v['from'], $v['to']);
        }

        return $this->service->revenue(
            $v['from'],
            $v['to'],
            filter_var($v['not_tax'] ?? false, FILTER_VALIDATE_BOOLEAN),
            $v['cmp_from'] ?? null,
            $v['cmp_to'] ?? null,
        );
    }

    /** Lịch sử thao tác: xem / xuất file (API GET nên middleware không tự ghi). */
    private function writeLog(Request $request, array $data, string $verb): void
    {
        $date = fn (string $d) => Carbon::parse($d)->format('d-m-Y');
        $from = $date($request->input('from'));
        $to = $date($request->input('to'));
        $name = $data['mode'] === 'revenue' ? 'Doanh thu' : 'Thống kê phòng';
        $text = "{$verb} quản lý phòng: \"{$name}\" - Từ ngày {$from} - Đến ngày {$to}";
        if (! empty($data['compare'])) {
            $text .= " - So sánh {$date($data['compare']['from'])} ~ {$date($data['compare']['to'])}";
        }
        if ($data['mode'] === 'revenue' && $request->boolean('not_tax')) {
            $text .= ' - DT không gồm thuế';
        }

        ActivityLogService::record('Report', $text, [
            'force_screen' => 'Quản lý phòng',
            'module' => 'reports',
            'target_label' => $name,
            'new_values' => ['parameters' => $request->only(['mode', 'from', 'to', 'cmp_from', 'cmp_to', 'not_tax'])],
        ], $request);
    }
}
