<?php

namespace Tests\Unit\Reports;

use App\Models\Template;
use App\Services\Reports\ReportSpreadsheetExportService;
use App\Services\TemplateRendererService;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use Tests\TestCase;

class NewMissingReportsContractsTest extends TestCase
{
    public function test_six_new_reference_templates_render_with_legacy_comma_and_numeric_xlsx_types(): void
    {
        $renderer = app(TemplateRendererService::class);
        $exporter = app(ReportSpreadsheetExportService::class);

        $cases = [
            [
                'file' => 'nationality_statistics_reference.php',
                'report' => 'NATIONALITY_STATISTICS_REFERENCE',
                'params' => ['p_from_date' => '2026-09-01', 'p_to_date' => '2026-09-11'],
                'rows' => [[
                    'STT' => 1, 'NationalityCode' => 'VNM', 'FirstNameNationality' => 'Vietnam ( Việt Nam )',
                    'Quantity' => 123, 'GuestNight' => 175, 'Male' => 70, 'Female' => 50, 'Other' => 3,
                    'Room' => 95, 'PerGuestNight' => 58.33,
                ]],
                'expectedNumeric' => [123, 175],
                'expectedPercent' => '58.33%',
                'expectedString' => ['Vietnam ( Việt Nam )'],
            ],
            [
                'file' => 'accommodation_register_dk14_reference.php',
                'report' => 'ACCOMMODATION_REGISTER_DK14_REFERENCE',
                'params' => ['p_from_date' => '2026-09-01', 'p_to_date' => '2026-09-11'],
                'rows' => [[
                    'STT' => 1, 'BookingCode' => 'BK00876', 'NumOfRoom' => '0101', 'FullName' => 'NGUYEN VAN A',
                    'Gender' => 'M', 'Birthday' => '01/01/1990', 'KindOfPaper' => 'CCCD', 'PassPort' => '001234567890',
                    'NationalityCode' => 'VNM - Viet Nam', 'ArrivalDate' => '01/09/2026', 'DepartureDate' => '03/09/2026',
                    'ActualNumOfDays' => 2, 'Address' => 'Ha Noi', 'lydoluutru' => 'Du lịch',
                ]],
                'expectedNumeric' => [2],
                'expectedString' => ['001234567890', '0101', 'BK00876'],
            ],
            [
                'file' => 'accommodation_report_dk13_reference.php',
                'report' => 'ACCOMMODATION_REPORT_DK13_REFERENCE',
                'params' => [
                    'p_from_date' => '2026-09-01', 'p_to_date' => '2026-09-11',
                    'p_from_compare_date' => '2026-08-01', 'p_to_compare_date' => '2026-08-31',
                ],
                'rows' => [[
                    'STT' => 1, 'Nationality' => 'VNM - Viet Nam',
                    'NumGuestCurrent' => 74, 'NumGuestCompare' => 1541, 'DiffCount' => -1467, 'DiffPercent' => -95.2,
                ]],
                'expectedNumeric' => [74, 1541, -1467],
            ],
            [
                'file' => 'booking_log_by_time_reference.php',
                'report' => 'BOOKING_LOG_BY_TIME_REFERENCE',
                'params' => ['p_start_date' => '2026-09-01', 'p_end_date' => '2026-09-11'],
                'rows' => [[
                    'STT' => 1, 'Clerk' => 'KD2', 'ReservationTime' => '01/09/2026 07:13', 'BookingID' => 'BK1148',
                    'GroupName' => 'Khach Doan', 'CompanyName' => 'Cong Ty A', 'StatusBooking' => 'Create',
                    'Status' => 'Definite', 'ARV' => '01/09/2026', 'DEPT' => '03/09/2026',
                    'Rms' => '2/4', 'Gst' => 4, 'Breakfast' => 1, 'RoomType' => 'DLX (2)',
                    'RoomAssigned' => '0201.0202', 'ARR' => 1500000, 'TLLRev' => 6000000,
                ]],
                'expectedNumeric' => [4, 1500000, 6000000],
                'expectedString' => ['BK1148', '0201.0202'],
            ],
            [
                'file' => 'starlet_room_forecast_reference.php',
                'report' => 'STARLET_ROOM_FORECAST_REFERENCE',
                'params' => ['p_from_date' => '2026-09-08', 'p_to_date' => '2026-09-08'],
                'rows' => [[
                    'DateDisplay' => '08/09/2026', 'TotalRooms' => 127, 'OutOfOrder' => 6, 'OutOfService' => 0,
                    'InventoryAvailable' => 121, 'OccRooms' => 80, 'HouseUse' => 1, 'Complimentary' => 2,
                    'PaidOcc' => 77, 'PercentOcc' => 66.12, 'PercentOccPaid' => 63.64, 'DefRooms' => 75,
                    'TenRooms' => 2, 'AlmRooms' => 0, 'ArrRooms' => 10, 'DepRooms' => 8, 'DayUseRooms' => 1,
                    'NoShowRooms' => 0, 'CancelledRooms' => 2, 'TotalPax' => 145, 'RMRev' => 96000000,
                    'AvgRate' => 1215190, 'RevPAR' => 793388,
                ]],
                'expectedNumeric' => [127, 96000000, 1215190, 793388],
                'expectedString' => ['08/09/2026'],
            ],
            [
                'file' => 'management_revenue_statistics_reference.php',
                'report' => 'MANAGEMENT_REVENUE_STATISTICS_REFERENCE',
                'params' => ['p_from_date' => '2026-09-01', 'p_to_date' => '2026-09-11', 'p_is_not_tax' => 0],
                'rows' => [[
                    'RowOrder' => 1, 'SectionGroup' => 'I. Doanh thu Tiền sảnh (FO)', 'ItemCode' => 'FO-01',
                    'ItemName' => '1. Tiền phòng lưu trú (Room Charge)',
                    'SelectedAmount' => 125000000, 'MtdAmount' => 125000000, 'YtdAmount' => 950000000,
                ]],
                'expectedNumeric' => [125000000, 950000000],
                'expectedString' => ['1. Tiền phòng lưu trú (Room Charge)'],
                'expectedNumberFormat' => 'pms-number-format:en-us-decimal',
            ],
        ];

        foreach ($cases as $case) {
            $provider = require database_path('report_templates/' . $case['file']);
            $def = $provider->definition();

            $this->assertSame($case['report'], $def['report']);
            $expectedNumberFormat = $case['expectedNumberFormat'] ?? 'pms-number-format:legacy-comma';
            $this->assertStringContainsString($expectedNumberFormat, $def['css']);

            $renderData = [
                'rows' => $case['rows'],
                'parameters' => $case['params'],
                'hotel' => ['name' => 'Test Hotel', 'address' => 'Address', 'logo' => ''],
                'report' => ['generated_by' => 'admin', 'generated_at' => '08/12/2026 10:00'],
                'summary' => ['row_count' => count($case['rows'])],
            ];
            $html = method_exists($provider, 'render')
                ? $provider->render($renderData, $renderer)
                : $renderer->render($def['content_html'], $def['css'], $renderData, $def);

            $this->assertDoesNotMatchRegularExpression('/\{\{[^}]+\}\}/', $html);

            $tpl = new Template([
                'name' => $def['name'],
                'report' => $def['report'],
                'page_size' => $def['page_size'],
                'page_orientation' => $def['page_orientation'],
                'margin_top' => $def['margin_top'],
                'margin_bottom' => $def['margin_bottom'],
                'margin_left' => $def['margin_left'],
                'margin_right' => $def['margin_right'],
                'css' => $def['css'],
            ]);

            $sheet = $exporter->build($tpl, $html)->getActiveSheet();
            $numericValues = [];
            $percentValues = [];
            $stringValues = [];
            foreach ($sheet->getRowIterator() as $row) {
                foreach ($row->getCellIterator() as $cell) {
                    if ($cell->getDataType() === DataType::TYPE_NUMERIC) {
                        $numericValues[] = (float) $cell->getValue();
                        if (isset($case['expectedPercent'])) {
                            $percentValues[$cell->getFormattedValue()] = (float) $cell->getValue();
                        }
                    } elseif ($cell->getDataType() === DataType::TYPE_STRING) {
                        $stringValues[] = (string) $cell->getValue();
                    }
                }
            }

            if (isset($case['expectedPercent'])) {
                $this->assertArrayHasKey($case['expectedPercent'], $percentValues);
                $this->assertEqualsWithDelta(0.5833, $percentValues[$case['expectedPercent']], 0.000001);
            }
            foreach ($case['expectedNumeric'] as $expected) {
                $this->assertContains((float) $expected, $numericValues, $case['report'] . ' missing numeric value ' . $expected);
            }
            foreach ($case['expectedString'] ?? [] as $expectedStr) {
                $this->assertContains($expectedStr, $stringValues, $case['report'] . ' missing string value ' . $expectedStr);
            }
        }
    }

    public function test_new_report_migrations_guard_procedures_for_non_mysql_drivers(): void
    {
        $migrations = [
            '2026_12_08_016000_create_nationality_statistics_report.php',
            '2026_12_08_016500_create_accommodation_register_dk14_report.php',
            '2026_12_08_017000_create_accommodation_report_dk13_report.php',
            '2026_12_08_017500_create_booking_log_by_time_report.php',
            '2026_12_08_018000_create_starlet_room_forecast_report.php',
            '2026_12_08_018500_create_management_revenue_statistics_report.php',
        ];

        foreach ($migrations as $file) {
            $source = file_get_contents(database_path('migrations/' . $file));
            $this->assertIsString($source);
            $this->assertStringContainsString("getDriverName(), ['mysql', 'mariadb']", $source, $file);
            $this->assertStringContainsString('READS SQL DATA', $source, $file);
        }
    }
}
