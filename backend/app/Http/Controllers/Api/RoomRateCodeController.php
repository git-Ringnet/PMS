<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\RoomRateCode;
use App\Models\RoomRatePlan;
use App\Models\RoomRateDailyMapping;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RoomRateCodeController extends Controller
{
    public function index()
    {
        $rateCodes = RoomRateCode::with('ratePlans', 'dailyMappings')->get();
        return response()->json(['data' => $rateCodes]);
    }

    public function store(Request $request)
    {
        $request->validate([
            'Ma' => 'required|string|unique:room_rate_codes,Ma',
            'Description' => 'nullable|string',
            'BeginDate' => 'nullable|date',
            'EndDate' => 'nullable|date',
            'IncludeBF' => 'boolean',
            'IsGIT' => 'boolean',
            'Currency' => 'nullable|string',
            'IsDaily' => 'boolean',
        ]);

        $rateCode = RoomRateCode::create($request->all());

        // Always create a default rate plan when a new code is created
        RoomRatePlan::create([
            'RateCode' => $rateCode->Ma,
            'Code' => 'DEFAULT',
            'Description' => 'Mặc định',
            'Period' => []
        ]);

        return response()->json(['message' => 'Created successfully', 'data' => $rateCode], 201);
    }

    public function show($ma)
    {
        $rateCode = RoomRateCode::with('ratePlans', 'dailyMappings')->findOrFail($ma);
        return response()->json(['data' => $rateCode]);
    }

    public function update(Request $request, $ma)
    {
        $rateCode = RoomRateCode::findOrFail($ma);
        // Mã giá đã có booking dùng vẫn được cập nhật (booking đã tạo giữ mã giá và giá cũ đã lưu);
        // chỉ không được đổi mã (khóa) của mã giá.
        app(\App\Services\ConfigurationReferenceGuard::class)->assertIdentityUnchanged($rateCode, $request->all(), ['Ma'], true);
        $rateCode->update($request->all());

        return response()->json(['message' => 'Updated successfully', 'data' => $rateCode]);
    }

    public function destroy($ma)
    {
        $rateCode = RoomRateCode::findOrFail($ma);
        app(\App\Services\ConfigurationReferenceGuard::class)->assertUnused($rateCode);
        $rateCode->delete();

        return response()->json(['message' => 'Deleted successfully']);
    }

    // Custom method to save Rate Plans (Matrix Grid)
    public function saveRatePlan(Request $request, $ma)
    {
        // Cập nhật bảng giá của mã giá đang dùng: chỉ áp dụng cho booking tạo sau, booking cũ giữ giá đã lưu.
        RoomRateCode::findOrFail($ma);
        $request->validate([
            'Code' => 'required|string',
            'Description' => 'nullable|string',
            'BeginDate' => 'nullable|date',
            'EndDate' => 'nullable|date',
            'Period' => 'nullable|array', // JSON matrix
        ]);

        $data = $request->only(['Description', 'BeginDate', 'EndDate', 'Period']);
        $data['RateCode'] = $ma;
        $data['Code'] = $request->Code;

        // Use updateOrCreate manually since we have composite keys
        $plan = DB::transaction(function () use ($ma, $request, $data) {
            $plan = RoomRatePlan::where('RateCode', $ma)->where('Code', $request->Code)->lockForUpdate()->first();
            if ($plan) {
                if ($request->has('Period')) {
                    $this->snapshotDaysBeforeAdjustment($ma, $plan, (array) ($data['Period'] ?? []));
                }
                $plan->update($data);
            } else {
                $plan = RoomRatePlan::create($data);
            }

            return $plan;
        });

        return response()->json(['message' => 'Rate Plan saved', 'data' => $plan]);
    }

    /**
     * Task 526 (Th note 4/12): sửa giá một loại giá (vd CT) thì chỉ các ngày dùng loại giá đó từ ngày điều chỉnh
     * (ngày hệ thống) trở đi lấy giá mới; các ngày trước đó giữ bảng giá cũ (chụp vào daily mapping).
     * Ngày đã có giá chụp từ lần điều chỉnh trước thì giữ nguyên.
     */
    private function snapshotDaysBeforeAdjustment(string $ma, RoomRatePlan $plan, array $newPeriod): void
    {
        $oldPeriod = is_string($plan->Period) ? json_decode($plan->Period, true) : $plan->Period;
        $oldPeriod = is_array($oldPeriod) ? $oldPeriod : [];
        if ($this->samePeriod($oldPeriod, $newPeriod)) {
            return;
        }

        $adjustmentDate = DB::table('system_date_rolls')->orderByDesc('id')->value('system_date');
        $adjustmentDate = $adjustmentDate ? \Carbon\Carbon::parse($adjustmentDate)->toDateString() : now()->toDateString();

        RoomRateDailyMapping::where('RateCode', $ma)
            ->where('Code', $plan->Code)
            ->whereDate('Date', '<', $adjustmentDate)
            ->whereNull('Period')
            ->update(['Period' => json_encode($oldPeriod)]);
    }

    private function samePeriod(array $a, array $b): bool
    {
        $normalize = function (array $period): array {
            $out = [];
            foreach ($period as $key => $value) {
                if ($value === null || $value === '') {
                    continue;
                }
                $out[(string) $key] = is_numeric($value) ? (float) $value : $value;
            }
            ksort($out);

            return $out;
        };

        return $normalize($a) == $normalize($b);
    }

    public function deleteRatePlan($ma, $code)
    {
        app(\App\Services\ConfigurationReferenceGuard::class)->assertUnused(RoomRateCode::findOrFail($ma));
        $plan = RoomRatePlan::where('RateCode', $ma)->where('Code', $code)->firstOrFail();
        $plan->delete();
        
        // Cascade delete daily mappings mapped to this code
        RoomRateDailyMapping::where('RateCode', $ma)->where('Code', $code)->delete();
        
        return response()->json(['message' => 'Rate Plan deleted']);
    }

    public function saveDailyMappings(Request $request, $ma)
    {
        $request->validate([
            'mappings' => 'present|array',
            'mappings.*.Date' => 'required|date',
            'mappings.*.Code' => 'required|string',
            'mode' => 'nullable|in:replace,merge',
            'delete_dates' => 'nullable|array',
            'delete_dates.*' => 'required|date',
        ]);

        $mode = $request->input('mode', 'replace');
        $mappings = collect($request->input('mappings', []))
            ->map(fn ($mapping) => [
                'Date' => \Carbon\Carbon::parse($mapping['Date'])->toDateString(),
                'Code' => trim((string) $mapping['Code']),
            ])
            ->keyBy('Date')
            ->values();
        $deleteDates = collect($request->input('delete_dates', []))
            ->map(fn ($date) => \Carbon\Carbon::parse($date)->toDateString())
            ->unique()
            ->values();

        $savedMappings = DB::transaction(function () use ($ma, $mode, $mappings, $deleteDates) {
            // Mã giá đang dùng vẫn cập nhật được lịch giá theo ngày (booking cũ giữ giá đã lưu).
            $rateCode = RoomRateCode::where('Ma', $ma)->lockForUpdate()->firstOrFail();
            $availablePlanCodes = RoomRatePlan::where('RateCode', $ma)->pluck('Code');
            $unknownPlanCodes = $mappings->pluck('Code')->unique()->diff($availablePlanCodes)->values();

            if ($unknownPlanCodes->isNotEmpty()) {
                throw ValidationException::withMessages([
                    'mappings' => 'Loại giá không tồn tại trong Rate Code: ' . $unknownPlanCodes->implode(', '),
                ]);
            }

            // Task 526 (note 4/12): giữ giá đã chụp của ngày vẫn giữ nguyên loại giá; ngày đổi loại giá thì bỏ giá chụp.
            $snapshots = RoomRateDailyMapping::where('RateCode', $ma)->whereNotNull('Period')->get()
                ->mapWithKeys(fn ($m) => [$m->Date->toDateString() => ['Code' => $m->Code, 'Period' => $m->getRawOriginal('Period')]]);

            if ($mode === 'replace') {
                RoomRateDailyMapping::where('RateCode', $ma)->delete();
            } elseif ($deleteDates->isNotEmpty()) {
                RoomRateDailyMapping::where('RateCode', $ma)
                    ->whereIn('Date', $deleteDates->all())
                    ->delete();
            }

            foreach ($mappings as $mapping) {
                $snapshot = $snapshots->get($mapping['Date']);
                DB::table('room_rate_daily_mappings')->updateOrInsert(
                    ['RateCode' => $ma, 'Date' => $mapping['Date']],
                    ['Code' => $mapping['Code'], 'Period' => $snapshot && $snapshot['Code'] === $mapping['Code'] ? $snapshot['Period'] : null]
                );
            }

            if ($mappings->isNotEmpty() && !$rateCode->IsDaily) {
                $rateCode->update(['IsDaily' => true]);
            }

            return RoomRateDailyMapping::where('RateCode', $ma)
                ->orderBy('Date')
                ->get();
        });

        return response()->json([
            'message' => 'Daily mappings saved',
            'data' => $savedMappings,
        ]);
    }
}
