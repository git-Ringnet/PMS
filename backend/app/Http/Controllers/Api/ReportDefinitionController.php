<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\HotelSetting;
use App\Models\ReportDefinition;
use App\Models\SystemBranch;
use App\Models\Template;
use App\Services\Reports\ReportDatasetEnricher;
use App\Services\Reports\ReportDataExecutorService;
use App\Services\Reports\ReportExportService;
use App\Services\Reports\ReportPermissionService;
use App\Services\RoomAvailabilityService;
use App\Services\TemplateRendererService;
use App\Services\TenantDatabaseService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use RuntimeException;

class ReportDefinitionController extends Controller
{
    public function __construct(
        private readonly ReportDataExecutorService $executor,
        private readonly TemplateRendererService $renderer,
        private readonly ReportDatasetEnricher $datasetEnricher,
        private readonly ReportExportService $exporter,
        private readonly RoomAvailabilityService $roomAvailability
    ) {
    }

    private function permissions(): ReportPermissionService
    {
        return app(ReportPermissionService::class);
    }

    /** Dòng 328: chỉ người có quyền report.<mã>.view tại chi nhánh mới được xem báo cáo. */
    private function authorizeView(Request $request, ReportDefinition $reportDefinition): void
    {
        $this->permissions()->ensurePermissions(collect([$reportDefinition]));
        abort_unless(
            $this->permissions()->canView($request->user(), $reportDefinition, $request->attributes->get('_branch_id')),
            403,
            'Bạn không có quyền xem báo cáo này.'
        );
    }

    public function index(Request $request)
    {
        $user = $request->user();
        $branchId = $request->attributes->get('_branch_id');
        $canManageCatalogue = $user && (
            $user->isAdmin()
            || $user->hasPermission('system.setting', $branchId)
            || $user->hasPermission('config.template.add', $branchId)
            || $user->hasPermission('config.template.create', $branchId)
            || $user->hasPermission('config.template.edit', $branchId)
            || $user->hasPermission('config.template.delete', $branchId)
            || $user->hasPermission('config.hotel.edit', $branchId)
        );
        $shouldFilterVisible = $request->boolean('active_only') || ! $canManageCatalogue;

        $query = ReportDefinition::with(['reportDataSource', 'templates']);

        if ($shouldFilterVisible) {
            $query->where('is_active', true);
        }

        $reports = $query->orderBy('group')->orderBy('sort_order')->orderBy('name')->get();

        // Danh sách để xem báo cáo (menu, trang Báo cáo) hoặc tài khoản không có quyền quản lý danh mục: chỉ trả báo cáo được phân quyền xem
        if ($shouldFilterVisible) {
            $this->permissions()->ensurePermissions($reports);
            $reports = $this->permissions()->visibleReports($user, $reports, $branchId);
        }

        return response()->json([
            'success' => true,
            'data' => $reports->map(fn(ReportDefinition $report) => $this->serialize($report)),
        ]);
    }

    public function store(Request $request)
    {
        $validated = $this->validatePayload($request);

        $report = DB::transaction(function () use ($validated) {
            $report = ReportDefinition::create($this->definitionAttributes($validated));
            $this->syncTemplates($report, $validated['template_ids'], $validated['default_template_id'] ?? null);

            return $report;
        });
        $this->permissions()->sync($report);

        return response()->json([
            'success' => true,
            'data' => $this->serialize($report->load(['reportDataSource', 'templates'])),
        ], 201);
    }

    public function show(Request $request, ReportDefinition $reportDefinition)
    {
        $this->authorizeView($request, $reportDefinition);

        return response()->json([
            'success' => true,
            'data' => $this->serialize($reportDefinition->load(['reportDataSource', 'templates'])),
        ]);
    }

    public function update(Request $request, ReportDefinition $reportDefinition)
    {
        $validated = $this->validatePayload($request, $reportDefinition);

        DB::transaction(function () use ($validated, $reportDefinition) {
            $reportDefinition->update($this->definitionAttributes($validated));
            $this->syncTemplates(
                $reportDefinition,
                $validated['template_ids'],
                $validated['default_template_id'] ?? null
            );
        });
        $this->permissions()->sync($reportDefinition->fresh());

        return response()->json([
            'success' => true,
            'data' => $this->serialize($reportDefinition->fresh()->load(['reportDataSource', 'templates'])),
        ]);
    }

    /** Persist only sidebar/UI metadata from the Template Designer. */
    public function updateParameterUiSchema(Request $request, ReportDefinition $reportDefinition)
    {
        $validated = $request->validate($this->parameterUiSchemaRules('required'));

        $reportDefinition->update([
            'parameter_ui_schema' => $validated['parameter_ui_schema'],
        ]);

        return response()->json([
            'success' => true,
            'data' => $this->serialize($reportDefinition->fresh()->load(['reportDataSource', 'templates'])),
        ]);
    }

    public function destroy(ReportDefinition $reportDefinition)
    {
        $reportDefinition->delete();

        return response()->json(['success' => true, 'message' => 'Đã xóa định nghĩa báo cáo.']);
    }

    public function execute(Request $request, ReportDefinition $reportDefinition)
    {
        $this->authorizeView($request, $reportDefinition);

        $validated = $request->validate([
            'parameters' => 'nullable|array',
            'template_id' => 'nullable|integer|exists:templates,id',
        ]);

        try {
            $template = $this->resolveTemplate($reportDefinition, $validated['template_id'] ?? null);
            $data = $this->prepareReportData($reportDefinition, $validated['parameters'] ?? [], $request);

            // Ghi log xem báo cáo chuẩn Row 1 & Row 71
            $params = $validated['parameters'] ?? [];
            // Tham số ngày của báo cáo có thể đặt tên khác nhau (from_date, FromDate, tu_ngay, start_date...)
            $pickDate = function (string $pattern) use ($params): ?string {
                foreach ($params as $key => $value) {
                    if (is_string($value) && preg_match($pattern, (string) $key) && strtotime($value) !== false) {
                        return \Carbon\Carbon::parse($value)->format('d-m-Y');
                    }
                }

                return null;
            };
            $from = $pickDate('/^(from|tu_?ngay|start|begin)|from_?date|tungay/i')
                ?? $pickDate('/^(date|ngay)$/i')
                ?? now()->format('d-m-Y');
            $to = $pickDate('/^(to_|den_?ngay|end)|to_?date|denngay/i') ?? $from;
            \App\Services\ActivityLogService::logReportView($reportDefinition, $from, $to, $request);

            return response()->json([
                'success' => true,
                'data' => $data,
                'template' => $this->templateSummary($template),
                'html' => $this->renderTemplate($template, $data, $reportDefinition),
            ]);
        } catch (InvalidArgumentException | RuntimeException | ValidationException $exception) {
            return response()->json([
                'success' => false,
                'message' => $exception->getMessage(),
            ], 422);
        }
    }

    public function render(Request $request, ReportDefinition $reportDefinition)
    {
        $this->authorizeView($request, $reportDefinition);

        $validated = $request->validate([
            'template_id' => 'required|integer|exists:templates,id',
            'data' => 'required|array',
        ]);

        try {
            $template = $this->resolveTemplate($reportDefinition, $validated['template_id']);
            $reportData = $validated['data'];

            $reportData = $this->datasetEnricher->enrich($reportDefinition, $reportData);

            if (isset($reportData['parameters']) && is_array($reportData['parameters'])) {
                foreach ($reportData['parameters'] as $key => $val) {
                    if (is_string($val) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $val)) {
                        $reportData['parameters'][$key] = \Carbon\Carbon::parse($val)->format('d/m/Y');
                    }
                }
            }

            return response()->json([
                'success' => true,
                'template' => $this->templateSummary($template),
                'html' => $this->renderTemplate($template, $reportData, $reportDefinition),
            ]);
        } catch (ValidationException $exception) {
            return response()->json(['success' => false, 'message' => $exception->getMessage()], 422);
        }
    }

    public function export(Request $request, ReportDefinition $reportDefinition)
    {
        $this->authorizeView($request, $reportDefinition);

        $validated = $request->validate([
            'parameters' => 'nullable|array',
            'template_id' => 'nullable|integer|exists:templates,id',
            'format' => 'required|in:pdf,xlsx,docx',
        ]);

        try {
            $template = $this->resolveTemplate($reportDefinition, $validated['template_id'] ?? null);
            $data = $this->prepareReportData($reportDefinition, $validated['parameters'] ?? [], $request);
            $html = $this->renderTemplate($template, $data, $reportDefinition);

            return $this->exporter->download($validated['format'], $template, $data, $html, $reportDefinition->code);
        } catch (InvalidArgumentException | RuntimeException | ValidationException $exception) {
            return response()->json(['success' => false, 'message' => $exception->getMessage()], 422);
        }
    }

    private function systemReportTimestamp(?\Carbon\CarbonInterface $systemDate = null): string
    {
        $systemDate ??= $this->roomAvailability->getSystemDate();
        $time = now()->timezone('Asia/Ho_Chi_Minh')->format('H:i:s');

        return $systemDate->format('d/m/Y') . ' ' . $time;
    }

    private function prepareReportData(ReportDefinition $reportDefinition, array $parameters, Request $request): array
    {
        $data = $this->executeReportSource($reportDefinition, $parameters, $request);
        $data = $this->enrichCancelledRoomUsers($reportDefinition, $data);
        if ($reportDefinition->code === 'CANCELLED_INVOICES_PAYMENTS') {
            $data['parameters']['p_mode_label'] = strtoupper((string) ($parameters['p_mode'] ?? 'BILL')) === 'PAYMENT'
                ? 'BÁO CÁO HỦY THANH TOÁN'
                : 'BÁO CÁO HỦY HÓA ĐƠN';
        }
        $systemDate = $this->roomAvailability->getSystemDate();
        $data['report'] = [
            'code' => $reportDefinition->code,
            'name' => $reportDefinition->name,
            'generated_at' => $systemDate->format('d/m/Y'),
            'generated_date' => $systemDate->format('d/m/Y'),
            'generated_datetime' => $this->systemReportTimestamp($systemDate),
            'generated_by' => $request->user()?->name ?? $request->user()?->username ?? '',
        ];
        $data['hotel'] = $this->hotelContext();
        $data = $this->datasetEnricher->enrich($reportDefinition, $data);

        if (strtoupper((string) $reportDefinition->code) === 'SALESPERSON_REVENUE_SUMMARY') {
            $data['detail_rows'] = [];
            $data['detail_totals'] = [];
            try {
                $detailDef = ReportDefinition::with('reportDataSource')
                    ->where('code', 'SALESPERSON_REVENUE_DETAIL')
                    ->where('is_active', true)
                    ->first();
                if ($detailDef && $detailDef->reportDataSource) {
                    $detailUiDefaults = collect($detailDef->parameter_ui_schema ?? [])
                        ->filter(fn ($item) => is_array($item) && ! empty($item['name']) && array_key_exists('default', $item))
                        ->pluck('default', 'name');
                    $detailParameters = $parameters;
                    foreach ($detailDef->reportDataSource->parameter_schema ?? [] as $paramDef) {
                        $paramName = (string) ($paramDef['name'] ?? '');
                        if ($paramName !== '' && ! array_key_exists($paramName, $detailParameters)) {
                            $detailParameters[$paramName] = $detailUiDefaults->get($paramName);
                        }
                    }

                    $detailData = $this->executeReportSource($detailDef, $detailParameters, $request);
                    $detailData = $this->datasetEnricher->enrich($detailDef, $detailData);
                    $data['detail_rows'] = $detailData['rows'] ?? [];
                    $data['detail_totals'] = $detailData['totals'] ?? [];
                }
            } catch (\Throwable $e) {
                report($e);
            }
        }

        if (isset($data['parameters']) && is_array($data['parameters'])) {
            foreach ($data['parameters'] as $key => $value) {
                if (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
                    $data['parameters'][$key] = \Carbon\Carbon::parse($value)->format('d/m/Y');
                }
            }
        }

        return $data;
    }

    private function executeReportSource(ReportDefinition $reportDefinition, array $parameters, Request $request): array
    {
        if ($reportDefinition->code === 'CANCELLED_INVOICES_PAYMENTS') {
            $parameters['p_show_dep_date'] ??= true;
        }

        $division = $parameters['p_division'] ?? '__current__';
        $multiBranchReports = ['CANCELLED_ROOMS', 'NO_SHOW', 'NO_SHOW_BY_DAY', 'WEEKLY_ROOM_REPORT'];
        if (!in_array($reportDefinition->code, $multiBranchReports, true) || !in_array($division, ['', '__all__'], true)) {
            $data = $this->executor->executeSource($reportDefinition->reportDataSource, $parameters);

            return $reportDefinition->code === 'WEEKLY_ROOM_REPORT'
                ? $this->normalizeWeeklyReportData($data, (string) $request->attributes->get('_branch_code', ''))
                : $data;
        }

        $user = $request->user();
        if (!$user) {
            throw new RuntimeException('Người dùng chưa được xác thực.');
        }

        $configuredBranchCodes = array_keys(config('database_domains.branch_connections', []));
        $branches = $user->hasUnrestrictedBranchAccess()
            ? SystemBranch::query()
                ->where('is_active', true)
                ->whereIn('code', $configuredBranchCodes)
                ->orderBy('id')
                ->get()
            : $user->branches()
                ->where('system_branches.is_active', true)
                ->whereIn('system_branches.code', $configuredBranchCodes)
                ->orderBy('system_branches.id')
                ->get();

        if (!$branches || $branches->isEmpty()) {
            throw new RuntimeException('Người dùng không có chi nhánh được phép xem báo cáo.');
        }

        $rows = [];
        $fields = [];
        $truncated = false;
        $maxRows = max(1, (int) ($reportDefinition->reportDataSource->max_rows
            ?? config('reporting.default_max_rows', 1000)));

        foreach ($branches as $branch) {
            $connectionName = $branch->db_connection ?: TenantDatabaseService::getConnectionName($branch->code);
            if (!config("database.connections.{$connectionName}")) {
                TenantDatabaseService::registerDynamicConnection(
                    $connectionName,
                    TenantDatabaseService::getDatabaseName($branch->code)
                );
            }

            $branchParameters = [...$parameters, 'p_division' => '__current__'];
            $branchData = $this->executor->executeSource(
                $reportDefinition->reportDataSource,
                $branchParameters,
                $connectionName
            );
            if ($reportDefinition->code === 'WEEKLY_ROOM_REPORT') {
                $branchData = $this->normalizeWeeklyReportData($branchData, (string) $branch->code);
            }
            $fields = $fields ?: ($branchData['fields'] ?? []);
            $truncated = $truncated || (bool) ($branchData['summary']['truncated'] ?? false);

            foreach ($branchData['rows'] ?? [] as $row) {
                $row['Division'] = !empty($row['Division']) ? $row['Division'] : $branch->code;
                $rows[] = $row;
            }
        }

        if ($reportDefinition->code === 'CANCELLED_ROOMS') {
            $this->sortCancelledRoomRows($rows, (bool) ($parameters['p_group_by_reason'] ?? false));
        } elseif (in_array($reportDefinition->code, ['NO_SHOW', 'NO_SHOW_BY_DAY'], true)) {
            $this->sortNoShowRows($rows, (string) ($parameters['p_sort_type'] ?? 'ASC'));
        }
        if ($reportDefinition->code === 'WEEKLY_ROOM_REPORT') {
            $rows = $this->aggregateWeeklyRows($rows);
            $parameters = $this->weeklySummaryParameters($parameters, $rows, 'Tất cả chi nhánh');
        }
        if (count($rows) > $maxRows) {
            $rows = array_slice($rows, 0, $maxRows);
            $truncated = true;
        }
        foreach ($rows as $index => &$row) {
            $row['STT'] = $index + 1;
        }
        unset($row);

        return [
            'parameters' => $parameters,
            'rows' => $rows,
            'summary' => ['row_count' => count($rows), 'truncated' => $truncated],
            'fields' => $fields,
        ];
    }

    private function normalizeWeeklyReportData(array $data, string $fallbackDivision): array
    {
        $rows = $this->normalizeWeeklyRows($data['rows'] ?? [], $fallbackDivision);
        $parameters = $this->weeklySummaryParameters(
            $data['parameters'] ?? [],
            $rows,
            ($data['parameters']['p_division'] ?? '__current__') === '__all__'
            ? 'Tất cả chi nhánh'
            : 'Chi nhánh hiện tại'
        );

        return [
            ...$data,
            'parameters' => $parameters,
            'rows' => $rows,
            'summary' => [
                ...($data['summary'] ?? []),
                'row_count' => count($rows),
            ],
        ];
    }

    private function normalizeWeeklyRows(array $rows, string $fallbackDivision): array
    {
        foreach ($rows as &$row) {
            foreach (['arr_rooms', 'arr_guests', 'dep_rooms', 'dep_guests', 'occ_rooms', 'occ_guests', 'available_rooms'] as $field) {
                $row[$field] = (int) ($row[$field] ?? 0);
            }
            $row['occupancy_rate'] = round((float) ($row['occupancy_rate'] ?? 0), 2);
            $row['Division'] = (string) ($row['Division'] ?? '') ?: $fallbackDivision;
        }
        unset($row);

        usort($rows, static fn(array $left, array $right): int => strcmp(
            (string) ($left['report_date'] ?? ''),
            (string) ($right['report_date'] ?? '')
        ));

        return $rows;
    }

    private function aggregateWeeklyRows(array $rows): array
    {
        $grouped = [];
        foreach ($rows as $row) {
            $date = (string) ($row['report_date'] ?? '');
            if ($date === '') {
                continue;
            }
            if (!isset($grouped[$date])) {
                $grouped[$date] = $row;
                $grouped[$date]['Division'] = '__all__';
                continue;
            }
            foreach (['arr_rooms', 'arr_guests', 'dep_rooms', 'dep_guests', 'occ_rooms', 'occ_guests', 'available_rooms'] as $field) {
                $grouped[$date][$field] += (int) ($row[$field] ?? 0);
            }
        }

        foreach ($grouped as &$row) {
            $row['occupancy_rate'] = $row['available_rooms'] > 0
                ? round($row['occ_rooms'] * 100 / $row['available_rooms'], 2)
                : 0.0;
        }
        unset($row);

        return $this->normalizeWeeklyRows(array_values($grouped), '__all__');
    }

    private function weeklySummaryParameters(array $parameters, array $rows, string $divisionLabel): array
    {
        $availableRooms = array_sum(array_map(static fn(array $row): int => (int) ($row['available_rooms'] ?? 0), $rows));
        $occupiedRooms = array_sum(array_map(static fn(array $row): int => (int) ($row['occ_rooms'] ?? 0), $rows));

        $parameters['p_division_label'] = $divisionLabel;
        $parameters['p_weekly_occupancy_rate'] = number_format(
            $availableRooms > 0 ? $occupiedRooms * 100 / $availableRooms : 0,
            2,
            '.',
            ''
        );

        return $parameters;
    }

    private function sortCancelledRoomRows(array &$rows, bool $groupByReason): void
    {
        usort($rows, static function (array $left, array $right) use ($groupByReason): int {
            if ($groupByReason) {
                $leftReason = mb_strtolower((string) ($left['CancelReasonGroup'] ?? ''), 'UTF-8');
                $rightReason = mb_strtolower((string) ($right['CancelReasonGroup'] ?? ''), 'UTF-8');
                $reasonOrder = strcmp($leftReason, $rightReason);
                if ($reasonOrder !== 0) {
                    return $reasonOrder;
                }
            }

            $dateKey = static function (array $row): string {
                $date = (string) ($row['CancelDate'] ?? '');
                $sortableDate = preg_match('/^(\d{2})\/(\d{2})\/(\d{4})$/', $date, $parts)
                    ? $parts[3] . $parts[2] . $parts[1]
                    : $date;

                return implode('|', [$sortableDate, $row['CancelTime'] ?? '', $row['BookingId'] ?? '', $row['Room'] ?? '']);
            };

            return strcmp($dateKey($left), $dateKey($right));
        });
    }

    private function sortNoShowRows(array &$rows, string $sortType): void
    {
        $direction = strtoupper($sortType) === 'DESC' ? -1 : 1;
        $dateKey = static function (array $row): string {
            $date = (string) ($row['NoshowDate'] ?? $row['LateCheckInDate'] ?? '');
            if (preg_match('/^(\d{2})[\/-](\d{2})[\/-](\d{4})$/', $date, $parts)) {
                return $parts[3] . $parts[2] . $parts[1];
            }

            return $date;
        };

        usort($rows, static function (array $left, array $right) use ($dateKey, $direction): int {
            $dateOrder = strcmp($dateKey($left), $dateKey($right));
            if ($dateOrder !== 0) {
                return $dateOrder * $direction;
            }

            return strcmp(
                implode('|', [$left['NoshowTime'] ?? $left['LateCheckInTime'] ?? '', $left['Room'] ?? '', $left['Division'] ?? '']),
                implode('|', [$right['NoshowTime'] ?? $right['LateCheckInTime'] ?? '', $right['Room'] ?? '', $right['Division'] ?? ''])
            );
        });
    }

    private function enrichCancelledRoomUsers(ReportDefinition $reportDefinition, array $data): array
    {
        if ($reportDefinition->code !== 'CANCELLED_ROOMS' || empty($data['rows'])) {
            return $data;
        }

        $usernames = collect($data['rows'])->pluck('UserName')->filter()->unique()->values();
        if ($usernames->isEmpty()) {
            return $data;
        }

        $connection = config('database_domains.system_connection', 'mysql_system');
        $names = DB::connection($connection)->table('users')
            ->whereIn('username', $usernames)
            ->pluck('name', 'username');

        foreach ($data['rows'] as &$row) {
            $username = (string) ($row['UserName'] ?? '');
            $row['UserName'] = $names[$username] ?? $username;
        }
        unset($row);

        return $data;
    }

    private function validatePayload(Request $request, ?ReportDefinition $report = null): array
    {
        $validated = $request->validate([
            'code' => [
                'required',
                'string',
                'max:100',
                'regex:/^[A-Z][A-Z0-9_]*$/',
                Rule::unique('report_definitions', 'code')->ignore($report?->id),
            ],
            'name' => 'required|string|max:255',
            'group' => 'required|string|max:255',
            'description' => 'nullable|string|max:2000',
            'report_data_source_id' => 'required|exists:report_data_sources,id',
            ...$this->parameterUiSchemaRules(),
            'template_ids' => 'required|array|min:1',
            'template_ids.*' => 'integer|distinct|exists:templates,id',
            'default_template_id' => 'nullable|integer|exists:templates,id',
            'sort_order' => 'nullable|integer|min:0',
            'is_active' => 'sometimes|boolean',
            'show_in_menu' => 'sometimes|boolean',
            'menu_locations' => 'nullable|array',
            'menu_locations.*' => 'string|in:reservation,frontdesk,housekeeping,management',
            'menu_top_order' => 'nullable|integer|min:0|max:999',
            'menu_group_order' => 'nullable|integer|min:0|max:999',
            'menu_item_order' => 'nullable|integer|min:0|max:999',
        ]);

        if (
            !empty($validated['default_template_id'])
            && !in_array($validated['default_template_id'], $validated['template_ids'], true)
        ) {
            throw ValidationException::withMessages([
                'default_template_id' => 'Mẫu mặc định phải nằm trong danh sách mẫu đã gán.',
            ]);
        }

        return $validated;
    }

    private function parameterUiSchemaRules(string $presence = 'nullable'): array
    {
        return [
            'parameter_ui_schema' => [$presence, 'array'],
            'parameter_ui_schema.*.name' => 'required|string|max:128',
            'parameter_ui_schema.*.label' => 'nullable|string|max:255',
            'parameter_ui_schema.*.control' => 'nullable|in:text,number,date,time,date-range,datetime-local,select,multi-select,radio,checkbox,pill-toggle,hidden',
            'parameter_ui_schema.*.required' => 'nullable|boolean',
            'parameter_ui_schema.*.default' => 'nullable',
            'parameter_ui_schema.*.options' => 'nullable|array',
            'parameter_ui_schema.*.options_source' => 'nullable|string|in:areas,outlets,companies,markets,bookings,rooms,room-classes,registration-statuses,users,hotel-services,report-shifts,service-departments,rate-codes,branches,sale-deposit-shifts,sale-deposit-departments,report-nationalities,report-guest-types,report-customer-sources,revenue-detail-services',
            'parameter_ui_schema.*.range_end_parameter' => 'nullable|string|max:128',
            'parameter_ui_schema.*.empty_label' => 'nullable|string|max:100',
            'parameter_ui_schema.*.placeholder' => 'nullable|string|max:100',
            'parameter_ui_schema.*.layout' => ['nullable', function (string $attribute, mixed $value, \Closure $fail): void {
                if (! is_string($value) && ! is_array($value)) {
                    $fail('Cấu hình layout tham số phải là chuỗi hoặc đối tượng.');
                }
            }],
            'parameter_ui_schema.*.active_label' => 'nullable|string|max:100',
            'parameter_ui_schema.*.inactive_label' => 'nullable|string|max:100',
            'parameter_ui_schema.*.visible_when' => 'nullable|array',
            'parameter_ui_schema.*.disabled_when' => 'nullable|array',
            'parameter_ui_schema.*.ui_only' => 'nullable|boolean',
            'parameter_ui_schema.*.requires_multiple_branches' => 'nullable|boolean',
            'parameter_ui_schema.*.linked_report_code' => 'nullable|string|max:128',
            'parameter_ui_schema.*.view_mode' => 'nullable|boolean',
            'parameter_ui_schema.*.view_mode_when' => 'nullable|array',
            'parameter_ui_schema.*.maps_to' => 'nullable|array',
            'parameter_ui_schema.*.cascade_default_times' => 'nullable|array',
            'parameter_ui_schema.*.cascade_shift_times' => 'nullable|array',
            'parameter_ui_schema.*.cascade_shift_times.from' => 'required_with:parameter_ui_schema.*.cascade_shift_times|string|max:128',
            'parameter_ui_schema.*.cascade_shift_times.to' => 'required_with:parameter_ui_schema.*.cascade_shift_times|string|max:128',
            'parameter_ui_schema.*.cascade_shift_times.default_from' => 'nullable|date_format:H:i',
            'parameter_ui_schema.*.cascade_shift_times.default_to' => 'nullable|date_format:H:i',
            'parameter_ui_schema.*.selection_group' => 'nullable|array',
            'parameter_ui_schema.*.selection_group.key' => 'nullable|string|max:100',
            'parameter_ui_schema.*.selection_group.label' => 'nullable|string|max:255',
            'parameter_ui_schema.*.selection_group.mode' => 'nullable|in:single',
        ];
    }

    private function definitionAttributes(array $validated): array
    {
        return collect($validated)->only([
            'code',
            'name',
            'group',
            'description',
            'report_data_source_id',
            'parameter_ui_schema',
            'sort_order',
            'is_active',
            'show_in_menu',
            'menu_locations',
            'menu_top_order',
            'menu_group_order',
            'menu_item_order',
        ])->all();
    }

    private function syncTemplates(ReportDefinition $report, array $templateIds, ?int $defaultTemplateId): void
    {
        $defaultTemplateId ??= (int) $templateIds[0];
        $sync = [];
        foreach (array_values($templateIds) as $index => $templateId) {
            $sync[$templateId] = [
                'is_default' => (int) $templateId === $defaultTemplateId,
                'sort_order' => $index,
            ];
        }
        $report->templates()->sync($sync);
    }

    private function resolveTemplate(ReportDefinition $report, ?int $templateId): Template
    {
        $templates = $report->templates()->get();
        $template = $templateId
            ? $templates->firstWhere('id', $templateId)
            : ($templates->first(fn(Template $item) => (bool) $item->pivot->is_default) ?? $templates->first());

        if (!$template) {
            throw ValidationException::withMessages(['template_id' => 'Báo cáo chưa có mẫu đầu ra hợp lệ.']);
        }

        return $template;
    }

    private function renderTemplate(Template $template, array $data, ?ReportDefinition $reportDefinition = null): string
    {
        $css = $template->css ?? '';
        // Keep the room-type summary aligned with the main report table even
        // for templates saved before the full-width rule was introduced.
        if (isset($data['room_type_summary'])) {
            // Older saved templates contain `max-width: 600px` in the
            // .summary-table rule. Remove that declaration instead of merely
            // overriding it, so the table has no hidden width constraint.
            $css = preg_replace_callback('/(\.summary-table\s*\{)([^}]*)\}/i', function (array $matches) {
                $rules = preg_replace('/\s*max-width\s*:\s*[^;]+;?/i', '', $matches[2]);

                return $matches[1] . $rules . '}';
            }, $css) ?? $css;
            $css .= '\n.summary-table { width: 100% !important; margin-left: 0 !important; margin-right: 0 !important; }';
        }

        $cashierCheckout = $reportDefinition?->code === 'RECEPTION_CASHIER_SHIFT'
            && array_key_exists('CheckoutBookingCode', $data['rows'][0] ?? []);

        return $this->renderer->render(
            $this->markCompanyDrill(
                $this->markBookingReferences($template->content_html ?? '', $reportDefinition, $cashierCheckout),
                $reportDefinition
            ),
            $css,
            $data,
            [
                'page_size' => $template->page_size,
                'page_orientation' => $template->page_orientation,
                'margin_top' => $template->margin_top,
                'margin_bottom' => $template->margin_bottom,
                'margin_left' => $template->margin_left,
                'margin_right' => $template->margin_right,
                'translation_scope' => \App\Services\TranslationService::templateScope($template->name),
                'data_labels' => true,
                // Chế độ dịch: đánh dấu nhãn để bấm sửa ngay trên báo cáo
                'mark_labels' => request()->header('X-Translation-Edit') === '1',
            ]
        );
    }

    /**
     * Wraps booking-code bindings so the Report Viewer can open the booking on
     * double click. `Booking` is a composite label, so it links by BookingId.
     * Bindings inside tag attributes are left untouched.
     */
    private function markBookingReferences(string $html, ?ReportDefinition $reportDefinition = null, bool $cashierCheckout = false): string
    {
        $fields = ['BookingId', 'BookingCode', 'BookingCode1', 'BookingCodeDisplay', 'booking_code', 'CodeBooking', 'MaBooking', 'Booking'];
        $code = $reportDefinition?->code;
        if ($code === 'BOOKING_LOG_BY_TIME') {
            $fields[] = 'BookingID';
        }
        if ($code === 'TWO_PERIOD_REVENUE') {
            $fields[] = 'RegisterID2';
        }
        if ($code === 'CANCELLED_INVOICES_PAYMENTS') {
            $fields[] = 'Room1';
        }
        // Hóa đơn bán hàng: nhấp đúp cột Phòng mở hóa đơn của đăng ký, hoặc của đúng phòng nếu là bill phòng.
        if ($code === 'SALES_INVOICES') {
            $fields[] = 'Room';
        }
        // Doanh thu đăng ký theo ngày đi (dòng 649): nhấp đúp Mã ĐK hoặc Phòng mở hóa đơn của phòng, hoặc của đăng ký khi nhóm theo đăng ký.
        if ($code === 'REVENUE_BY_DEPARTURE_DATE') {
            $fields[] = 'RoomNumber';
        }
        $pattern = '/\{\{row\.(' . implode('|', $fields) . ')(?:\|[^}]*)?\}\}/';
        $extraAttrs = match (true) {
            $code === 'COMPANY_DEBT' => ' data-pms-target="checkout" data-pms-room="{{row.CheckoutRoomId}}" data-pms-room-no="{{row.Room}}"',
            in_array($code, ['PAID_COMPANY_DEBTS', 'SUMMARY_SERVICE_INVOICES', 'UNPAID_SERVICE_BILLS', 'TWO_PERIOD_REVENUE'], true) => ' data-pms-target="checkout" data-pms-room="{{row.CheckoutRoomId}}"',
            $cashierCheckout || in_array($code, ['SERVICE_REVENUE_DETAIL', 'CANCELLED_INVOICES_PAYMENTS', 'SALES_INVOICES', 'REVENUE_BY_DEPARTURE_DATE'], true) => ' data-pms-target="checkout" data-pms-room="{{row.CheckoutRoomId}}"',
            default => '',
        };

        return preg_replace_callback($pattern, function (array $matches) use ($html, $extraAttrs, $cashierCheckout, $code): string {
            [$placeholder, $offset] = $matches[0];
            $before = substr($html, 0, $offset);
            $lastOpen = strrpos($before, '<');
            if ($lastOpen !== false && $lastOpen > (int) strrpos($before, '>')) {
                return $placeholder;
            }
            $reference = in_array($matches[1][0], ['Booking', 'BookingCodeDisplay'], true) ? 'BookingId' : $matches[1][0];
            if (($code === 'CANCELLED_INVOICES_PAYMENTS' && $reference === 'Room1')
                || ($cashierCheckout && $reference === 'MaBooking')
                || ($code === 'UNPAID_SERVICE_BILLS' && $reference === 'BookingId')
                || ($code === 'SALES_INVOICES' && $reference === 'Room')) {
                $reference = 'CheckoutBookingCode';
            }
            if ($code === 'REVENUE_BY_DEPARTURE_DATE') {
                $reference = 'CodeBooking';
            }

            return '<span class="pms-booking-ref" data-pms-booking="{{row.' . $reference . '}}"' . $extraAttrs . '>' . $placeholder . '</span>';
        }, $html, -1, $count, PREG_OFFSET_CAPTURE) ?? $html;
    }

    /**
     * Công suất công ty: nhấp đúp mã công ty mở Chi tiết công suất công ty
     * của đúng công ty đó (CompanyDrill do CompanyOccupancyDataAdapter dựng).
     */
    private function markCompanyDrill(string $html, ?ReportDefinition $reportDefinition): string
    {
        if ($reportDefinition?->code !== 'COMPANY_OCCUPANCY') {
            return $html;
        }

        return preg_replace_callback('/\{\{row\.(?:CompanyCode|CompanyName)(?:\|[^}]*)?\}\}/', function (array $matches) use ($html): string {
            [$placeholder, $offset] = $matches[0];
            $before = substr($html, 0, $offset);
            $lastOpen = strrpos($before, '<');
            if ($lastOpen !== false && $lastOpen > (int) strrpos($before, '>')) {
                return $placeholder;
            }

            return '<span class="pms-drill-ref" data-pms-drill="{{row.CompanyDrill}}" style="cursor:pointer;color:#0369a1;text-decoration:underline">' . $placeholder . '</span>';
        }, $html, -1, $count, PREG_OFFSET_CAPTURE) ?? $html;
    }

    private function hotelContext(): array
    {
        $hotel = HotelSetting::first();
        $logoUrl = $hotel?->logo_url ?: $hotel?->logo;
        if ($logoUrl && !str_starts_with($logoUrl, '/') && !preg_match('/^(https?:|data:|blob:)/i', $logoUrl)) {
            $logoUrl = '/' . ltrim($logoUrl, '/');
        }

        $base64Logo = null;
        if ($logoUrl && file_exists(public_path(ltrim($logoUrl, '/')))) {
            $mime = mime_content_type(public_path(ltrim($logoUrl, '/'))) ?: 'image/png';
            $base64Logo = 'data:' . $mime . ';base64,' . base64_encode(file_get_contents(public_path(ltrim($logoUrl, '/'))));
        }

        $finalLogo = $base64Logo ?: $logoUrl;

        return [
            'name' => $hotel?->hotel_name ?? '',
            'address' => $hotel?->address ?? '',
            'phone' => $hotel?->phone ?? '',
            'email' => $hotel?->email ?? '',
            'logo' => $finalLogo
                ? '<img src="' . $finalLogo . '" alt="Logo" class="hotel-logo-image">'
                : '<div class="hotel-logo-fallback">PMS</div>',
        ];
    }

    private function serialize(ReportDefinition $report): array
    {
        $source = $report->reportDataSource;
        $uiSchema = collect($report->parameter_ui_schema ?? [])->values();
        $configured = $uiSchema->keyBy('name');
        $sourceSchema = collect($source?->parameter_schema ?? [])->keyBy('name');
        $orderedNames = $uiSchema->pluck('name')
            ->merge($sourceSchema->keys())
            ->filter()
            ->unique()
            ->values();
        $parameterSchema = $orderedNames->map(function (string $name) use ($configured, $sourceSchema) {
            $parameter = $sourceSchema->get($name, []);
            $ui = $configured->get($name, []);

            $serialized = [
                ...$parameter,
                'name' => $name,
                'mode' => $parameter['mode'] ?? 'UI',
                'data_type' => $parameter['data_type'] ?? ($ui['data_type'] ?? 'string'),
                'label' => $ui['label'] ?? $name,
                'control' => $ui['control'] ?? $this->defaultControl($parameter['data_type'] ?? ''),
                'default' => $ui['default'] ?? null,
                'options' => $ui['options'] ?? [],
                'options_source' => $ui['options_source'] ?? null,
                'placeholder' => $ui['placeholder'] ?? null,
                'layout' => $ui['layout'] ?? null,
                'range_end_parameter' => $ui['range_end_parameter'] ?? null,
                'required' => $ui['required'] ?? ($parameter['required'] ?? false),
                'ui_only' => (bool) ($ui['ui_only'] ?? ! $sourceSchema->has($name)),
                'visible_when' => $ui['visible_when'] ?? null,
                'disabled_when' => $ui['disabled_when'] ?? null,
                'maps_to' => $ui['maps_to'] ?? null,
                'selection_group' => $ui['selection_group'] ?? null,
                'linked_report_code' => $ui['linked_report_code'] ?? null,
                'view_mode' => $ui['view_mode'] ?? null,
                'view_mode_when' => $ui['view_mode_when'] ?? null,
                'configured' => $configured->has($name),
            ];
            foreach (['empty_label', 'cascade_shift_times', 'cascade_default_times', 'active_label', 'inactive_label'] as $optionalKey) {
                if (array_key_exists($optionalKey, $ui)) {
                    $serialized[$optionalKey] = $ui[$optionalKey];
                }
            }

            return $serialized;
        })->values()->all();

        return [
            'id' => $report->id,
            'code' => $report->code,
            'name' => $report->name,
            'group' => $report->group,
            'description' => $report->description,
            'report_data_source_id' => $report->report_data_source_id,
            'report_data_source' => $source,
            'parameter_ui_schema' => $parameterSchema,
            'sort_order' => $report->sort_order,
            'is_active' => $report->is_active,
            'show_in_menu' => $report->show_in_menu,
            'menu_locations' => $report->menu_locations ?? ['reservation'],
            'menu_top_order' => $report->menu_top_order,
            'menu_group_order' => $report->menu_group_order,
            'menu_item_order' => $report->menu_item_order,
            'templates' => $report->templates->map(fn(Template $template) => $this->templateSummary($template))->values(),
            'created_at' => $report->created_at,
            'updated_at' => $report->updated_at,
        ];
    }

    private function templateSummary(Template $template): array
    {
        return [
            'id' => $template->id,
            'name' => $template->name,
            'group' => $template->group,
            'version' => $template->version,
            'page_size' => $template->page_size,
            'page_orientation' => $template->page_orientation,
            'margin_top' => $template->margin_top,
            'margin_bottom' => $template->margin_bottom,
            'margin_left' => $template->margin_left,
            'margin_right' => $template->margin_right,
            'parameter_defaults' => $template->parameter_defaults ?? [],
            'is_default' => (bool) ($template->pivot?->is_default ?? false),
            'updated_at' => $template->updated_at,
        ];
    }

    private function defaultControl(string $dataType): string
    {
        return match (strtolower($dataType)) {
            'date' => 'date',
            'datetime', 'timestamp' => 'datetime-local',
            'tinyint', 'smallint', 'mediumint', 'int', 'integer', 'bigint',
            'decimal', 'numeric', 'float', 'double' => 'number',
            default => 'text',
        };
    }
}
