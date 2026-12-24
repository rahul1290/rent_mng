<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Room;
use App\Models\Tenant;
use App\Services\ReportService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class ReportController extends Controller
{
    /**
     * @var ReportService
     */
    protected $reportService;

    public function __construct(ReportService $reportService)
    {
        $this->reportService = $reportService;
    }

    public function monthly(Request $request): JsonResponse
    {
        $data = $this->reportService->monthlyIncomeAndCollection($request->user()->id, $request->all());
        return $this->successResponse($data, 'Monthly collection & income report retrieved.');
    }

    public function pending(Request $request): JsonResponse
    {
        $data = $this->reportService->pendingDues($request->user()->id, $request->all());
        return $this->successResponse($data, 'Pending dues report retrieved.');
    }

    public function electricity(Request $request): JsonResponse
    {
        $data = $this->reportService->electricityReport($request->user()->id, $request->all());
        return $this->successResponse($data, 'Electricity consumption report retrieved.');
    }

    public function rooms(Request $request): JsonResponse
    {
        $data = $this->reportService->roomWiseReport($request->user()->id, $request->all());
        return $this->successResponse($data, 'Room-wise payment & occupancy report retrieved.');
    }

    public function tenants(Request $request): JsonResponse
    {
        $data = $this->reportService->tenantWiseAndAdvanceReport($request->user()->id);
        return $this->successResponse($data, 'Tenant-wise payment & advance report retrieved.');
    }

    public function tenantLedger(Request $request, int $id): JsonResponse
    {
        $tenant = Tenant::where('owner_id', $request->user()->id)->findOrFail($id);
        return $this->successResponse($this->reportService->tenantLedger($tenant), 'Tenant ledger report retrieved.');
    }

    public function roomLedger(Request $request, int $id): JsonResponse
    {
        $ownerId = $request->user()->id;
        $room = Room::whereHas('property', function ($q) use ($ownerId) {
            $q->where('owner_id', $ownerId);
        })->findOrFail($id);

        return $this->successResponse($this->reportService->roomLedger($room), 'Room ledger report retrieved.');
    }

    public function meterReadings(Request $request): JsonResponse
    {
        $data = $this->reportService->electricityReport($request->user()->id, $request->all());
        return $this->successResponse($data, 'Meter reading history report retrieved.');
    }

    public function exportExcel(Request $request)
    {
        $type = $request->input('type', 'monthly');
        $dataset = $this->resolveExportRows($request->user()->id, $type, $request->all());

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle(substr($dataset['title'], 0, 31));

        $col = 1;
        foreach ($dataset['headers'] as $header) {
            $sheet->setCellValueByColumnAndRow($col, 1, $header);
            $col++;
        }

        $rowNum = 2;
        foreach ($dataset['rows'] as $row) {
            $col = 1;
            foreach ($row as $value) {
                $sheet->setCellValueByColumnAndRow($col, $rowNum, $value);
                $col++;
            }
            $rowNum++;
        }

        $writer = new Xlsx($spreadsheet);
        $filename = 'rental-report-' . $type . '-' . now()->format('Ymd-His') . '.xlsx';

        return response()->streamDownload(function () use ($writer) {
            $writer->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function exportCsv(Request $request)
    {
        $type = $request->input('type', 'monthly');
        $dataset = $this->resolveExportRows($request->user()->id, $type, $request->all());
        $filename = 'rental-report-' . $type . '-' . now()->format('Ymd-His') . '.csv';

        return response()->streamDownload(function () use ($dataset) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, $dataset['headers']);
            foreach ($dataset['rows'] as $row) {
                fputcsv($handle, $row);
            }
            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv',
        ]);
    }

    public function exportPdf(Request $request)
    {
        $type = $request->input('type', 'monthly');
        $dataset = $this->resolveExportRows($request->user()->id, $type, $request->all());

        $pdf = Pdf::loadView('pdf.report-table', $dataset);
        $filename = 'rental-report-' . $type . '-' . now()->format('Ymd-His') . '.pdf';

        return $pdf->download($filename);
    }

    protected function resolveExportRows(int $ownerId, string $type, array $filters): array
    {
        if ($type === 'pending') {
            $data = $this->reportService->pendingDues($ownerId, $filters);
            $rows = [];
            foreach ($data['items'] as $bill) {
                $rows[] = [
                    $bill->bill_number,
                    $bill->room ? $bill->room->room_number : '-',
                    $bill->tenant ? $bill->tenant->full_name : '-',
                    $bill->billing_month . '/' . $bill->billing_year,
                    $bill->rent_amount,
                    $bill->electricity_amount,
                    $bill->total_payable,
                    $bill->total_paid,
                    $bill->remaining_balance,
                ];
            }
            return [
                'title' => 'Pending Dues Report',
                'headers' => ['Bill No', 'Room', 'Tenant', 'Period', 'Rent', 'Electricity', 'Total Payable', 'Paid', 'Remaining'],
                'rows' => $rows,
            ];
        }

        if ($type === 'electricity') {
            $data = $this->reportService->electricityReport($ownerId, $filters);
            $rows = [];
            foreach ($data['readings'] as $r) {
                $rows[] = [
                    $r->reading_date ? $r->reading_date->toDateString() : '-',
                    $r->room ? $r->room->room_number : '-',
                    $r->tenancy && $r->tenancy->tenant ? $r->tenancy->tenant->full_name : '-',
                    $r->meter ? $r->meter->meter_number : '-',
                    $r->previous_reading,
                    $r->current_reading,
                    $r->units_consumed,
                    $r->rate_per_unit,
                    $r->total_amount,
                ];
            }
            return [
                'title' => 'Electricity Consumption Report',
                'headers' => ['Date', 'Room', 'Tenant', 'Meter', 'Previous', 'Current', 'Units', 'Rate', 'Amount'],
                'rows' => $rows,
            ];
        }

        if ($type === 'tenants') {
            $data = $this->reportService->tenantWiseAndAdvanceReport($ownerId);
            $rows = [];
            foreach ($data['tenants'] as $t) {
                $rows[] = [
                    $t['full_name'],
                    $t['mobile'],
                    $t['current_room'] ?? 'Moved Out / Unassigned',
                    $t['total_paid'],
                    $t['pending_dues'],
                    $t['advance_balance'],
                ];
            }
            return [
                'title' => 'Tenant Payment & Advance Report',
                'headers' => ['Tenant', 'Mobile', 'Current Room', 'Total Paid', 'Pending Dues', 'Advance Balance'],
                'rows' => $rows,
            ];
        }

        if ($type === 'rooms') {
            $data = $this->reportService->roomWiseReport($ownerId, $filters);
            $rows = [];
            foreach ($data['rooms'] as $r) {
                $rows[] = [
                    $r['room_number'],
                    $r['floor_number'] ?? '-',
                    $r['status'],
                    $r['current_tenant'] ?? '-',
                    $r['monthly_rent'],
                    $r['total_billed'],
                    $r['total_collected'],
                    $r['pending_dues'],
                ];
            }
            return [
                'title' => 'Room-Wise Payment & Occupancy Report',
                'headers' => ['Room', 'Floor', 'Status', 'Current Tenant', 'Monthly Rent', 'Billed', 'Collected', 'Pending'],
                'rows' => $rows,
            ];
        }

        $data = $this->reportService->monthlyIncomeAndCollection($ownerId, $filters);
        $rows = [];
        foreach ($data['bills'] as $b) {
            $rows[] = [
                $b->bill_number,
                $b->room ? $b->room->room_number : '-',
                $b->tenant ? $b->tenant->full_name : '-',
                $b->rent_amount,
                $b->electricity_amount,
                $b->total_payable,
                $b->rent_paid,
                $b->electricity_paid,
                $b->remaining_balance,
                $b->status,
            ];
        }

        return [
            'title' => 'Monthly Billing & Collection Report (' . $data['period'] . ')',
            'headers' => ['Bill No', 'Room', 'Tenant', 'Rent', 'Electricity', 'Total Payable', 'Rent Paid', 'Elec Paid', 'Remaining', 'Status'],
            'rows' => $rows,
        ];
    }
}
