<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\BookingRoom;
use App\Models\BookingRoomGuest;
use App\Models\Guest;
use App\Models\BookingChild;
use App\Models\LateCheckin;
use App\Models\NoshowLog;
use App\Models\SystemDateRoll;
use App\Models\HotelSetting;
use App\Models\Room;
use App\Models\RoomLock;
use App\Models\ServiceBill;
use App\Models\ServiceBillDetail;
use App\Models\RoomNightBill;
use App\Models\BookingRoomService;
use App\Models\HotelConfig;
use App\Models\HotelService;
use App\Models\NightAuditRun;
use App\Models\NightAuditRunStep;
use App\Models\NightAuditAgencyProductivitySnapshot;
use App\Models\NightAuditInhouseSnapshot;
use App\Models\NightAuditAgencyProductivityKpiSnapshot;
use App\Models\NightAuditRoomSalesForecastSnapshot;
use App\Models\NightAuditRoomSalesForecastDetailSnapshot;
use App\Models\NightAuditRoomTypeSnapshot;
use App\Services\NightAuditSnapshotService;
use App\Events\NightAuditUpdated;
use App\Events\RoomStatusUpdated;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use App\Services\RegistrationStatusMapper;
use App\Services\TaxBreakdownService;

class NightAuditController extends Controller
{
    /**
     * Helper: Lấy ngày hệ thống hiện tại
     */
    private function getSystemDate()
    {
        $latest = SystemDateRoll::latest('id')->first();
        return $latest
            ? Carbon::parse($latest->system_date)->startOfDay()
            : now()->timezone('Asia/Ho_Chi_Minh')->startOfDay();
    }

    /**
     * Tách lại tiền ăn sáng từ tiền phòng cho các đêm đã post.
     * Chỉ cập nhật SP3001 của SP3000 chưa xuất VAT; tổng tiền bill không thay đổi.
     */
    public function splitOldServices(Request $request)
    {
        $data = $request->validate([
            'from_date' => ['required', 'date'],
            'to_date' => ['required', 'date', 'after_or_equal:from_date'],
        ]);

        $systemDate = $this->getSystemDate();
        $fromDate = Carbon::parse($data['from_date'])->startOfDay();
        $toDate = Carbon::parse($data['to_date'])->startOfDay();
        if ($toDate->gt($systemDate)) {
            return response()->json([
                'success' => false,
                'message' => 'Ngày tách dịch vụ không được lớn hơn ngày hệ thống (' . $systemDate->format('d/m/Y') . ').',
            ], 422);
        }

        $setting = HotelSetting::first();
        $breakfastRate = (float) ($setting?->breakfast_adult_rate ?? 0);
        $roomService = HotelService::where('code', 'RM')->first();
        $breakfastService = HotelService::where('code', 'BF')->first();
        $roomTaxProfile = HotelService::taxProfile($roomService);
        $breakfastTaxProfile = HotelService::taxProfile($breakfastService);
        $result = ['updated' => 0, 'skipped_vat' => 0, 'skipped_invalid' => 0];

        DB::transaction(function () use ($fromDate, $toDate, $breakfastRate, $roomTaxProfile, $breakfastTaxProfile, $breakfastService, &$result) {
            // Không phụ thuộc SP3004: các bill dữ liệu cũ có thể chỉ có SP3000/SP3001.
            $bills = ServiceBill::query()
                ->where('DepartmentId', 'FO')
                ->where('ServiceId', 'RM')
                ->excludeSupplementalRoomCharge()
                // Bill đã hủy/đã chuyển (Edit = 1) giữ nguyên chi tiết để vẫn triệt tiêu với dòng âm đối ứng.
                ->where(fn ($query) => $query->whereNull('Edit')->orWhere('Edit', 0))
                ->whereDate('Date', '>=', $fromDate->toDateString())
                ->whereDate('Date', '<=', $toDate->toDateString())
                ->lockForUpdate()
                ->get();

            $detailsByBill = ServiceBillDetail::query()
                ->whereIn('BillServiceId', $bills->pluck('Ma'))
                ->lockForUpdate()
                ->get()
                ->groupBy('BillServiceId');
            $snapshots = RoomNightBill::whereIn('bill_id', $bills->pluck('Ma'))->get()->keyBy('bill_id');
            $nightKey = fn ($bill) => $bill->RentalRoomId1 . '|' . Carbon::parse($bill->Date)->toDateString();
            $positiveRoomAmount = fn ($bill) => (float) $detailsByBill->get($bill->Ma, collect())
                ->filter(fn ($detail) => $detail->ServiceId === 'RM' && (float) $detail->Amount >= 0)
                ->sum('Amount');
            // Một đêm có thể nằm ở nhiều bill (bill Master chia folio theo số tiền): ăn sáng chỉ tính 1 lần/đêm,
            // chia cho từng bill theo tỷ lệ tiền phòng như lúc chia folio.
            $nights = $bills->groupBy($nightKey)->map(fn ($group) => [
                'count' => $group->count(),
                'room_total' => $group->sum($positiveRoomAmount),
                'room_label' => $group->map(fn ($bill) => $snapshots->get($bill->Ma)?->room)->filter()->first(),
            ]);
            // Đêm noshow (cả booking phòng hoặc noshow 1 đêm) lúc post không tách ăn sáng -> không tách lại.
            $noshowNights = LateCheckin::whereIn('booking_room_id', $bills->pluck('RentalRoomId1')->filter()->unique())
                ->get(['booking_room_id', 'late_checkin_date'])
                ->map(fn ($row) => $row->booking_room_id . '|' . Carbon::parse($row->late_checkin_date)->toDateString())
                ->flip();

            foreach ($bills as $bill) {

                $details = $detailsByBill->get($bill->Ma, collect());
                $isVatIssued = $bill->VatId !== null
                    || $details->contains(fn ($detail) => $detail->VatId !== null || filled($detail->VatNumber));
                if ($isVatIssued) {
                    $result['skipped_vat']++;
                    continue;
                }

                $room = BookingRoom::find($bill->RentalRoomId1);
                $positiveRoomDetail = $details->first(fn ($detail) => $detail->ServiceId === 'RM' && (float) $detail->Amount >= 0);
                if (!$room || !$positiveRoomDetail) {
                    $result['skipped_invalid']++;
                    continue;
                }
                $key = $nightKey($bill);
                if ((int) $room->status === BookingRoom::STATUS_NOSHOW || $noshowNights->has($key)) {
                    $result['skipped_invalid']++;
                    continue;
                }

                // Dòng 552: tách lại ngày cũ tính theo khách đã ở đêm đó (booking_room_guests), không theo khách hiện tại của phòng.
                $adults = app(\App\Services\ChildBreakfastService::class)->adultsForNight($room, $bill->Date)
                    ?? max(1, (int) $room->adults);
                $nightBreakfastAmount = $room->breakfast ? round($breakfastRate * $adults, 2) : 0;
                // Dòng 415/480: cộng ăn sáng trẻ em không phụ phí (nằm trong tiền phòng) của đêm này.
                $childBreakfast = app(\App\Services\ChildBreakfastService::class)->roomIncludedBreakfast($room, $bill->Date);
                $nightBreakfastAmount = round($nightBreakfastAmount + $childBreakfast['amount'], 2);
                $nightBreakfastQuantity = ($room->breakfast ? $adults : 0) + $childBreakfast['quantity'];
                $night = $nights->get($key);
                $share = $night['count'] <= 1 ? 1.0
                    : ($night['room_total'] > 0 ? $positiveRoomAmount($bill) / $night['room_total'] : 1 / $night['count']);
                $breakfastAmount = round($nightBreakfastAmount * $share, 2);
                $breakfastQuantity = round($nightBreakfastQuantity * $share, 2);
                $breakfastDetail = $details->first(fn ($detail) => $detail->ServiceId === 'BF');
                $discountRoomDetail = $details->first(fn ($detail) => $detail->ServiceId === 'RM' && (float) $detail->Amount < 0);
                $nextDetailNo = ((int) $details->max('Ma')) + 1;
                // Số phòng lấy theo bản ghi audit của đêm đó (khách có thể đã đổi phòng sau đêm này).
                $roomNumber = $night['room_label'] ?: ($room->room_number ?: $room->id);
                // Dòng 416: BF và RM âm dùng mô tả dịch vụ ăn sáng + số phòng.
                $breakfastDescription = $breakfastService
                    ? $breakfastService->billDescription($roomNumber, 'FO')
                    : HotelService::describeForRoom('Tiền ăn sáng người lớn', $roomNumber);

                if ($breakfastAmount > 0) {
                    // Phần bill chia folio có số suất lẻ theo tỷ lệ (như chia folio); bill nguyên đêm tối thiểu 1 suất.
                    $breakfastQuantity = $share < 1 ? max(0.01, $breakfastQuantity) : max(1, $breakfastQuantity);
                    $bfBreakdown = TaxBreakdownService::breakdown($breakfastAmount, $breakfastTaxProfile['service_charge'], $breakfastTaxProfile['special_tax'], $breakfastTaxProfile['tax'], $breakfastQuantity);
                    $breakfastValues = [
                        'DepartmentId' => 'FO', 'ServiceId' => 'BF',
                        'DescriptionServive' => $breakfastDescription,
                        // Như lúc sang ngày: OriginalRate là đơn giá 1 suất CHƯA thuế phí; Amount là tổng tiền BF đã gồm thuế phí.
                        'OriginalRate' => $bfBreakdown['original_rate'], 'Quantity' => $breakfastQuantity,
                        'ServiceCharge' => $breakfastTaxProfile['service_charge'], 'SpecialTax' => $breakfastTaxProfile['special_tax'], 'Tax' => $breakfastTaxProfile['tax'],
                        'ServiceChargeAmount' => $bfBreakdown['service_charge_amount'],
                        'SpecialTaxAmount'    => $bfBreakdown['special_tax_amount'],
                        'TaxAmount'           => $bfBreakdown['tax_amount'],
                        'Amount' => $breakfastAmount, 'Currency' => $bill->Currency, 'Exchange' => 1,
                        'DetailBillOriginalAmount' => $bfBreakdown['net_total'],
                        'OriginalAmount' => $bfBreakdown['net_total'],
                    ];
                    if ($breakfastDetail) {
                        ServiceBillDetail::where('BillServiceId', $bill->Ma)->where('Ma', $breakfastDetail->Ma)->update($breakfastValues);
                    } else {
                        ServiceBillDetail::create($breakfastValues + ['BillServiceId' => $bill->Ma, 'Ma' => $nextDetailNo++]);
                    }

                    $discountBreakdown = TaxBreakdownService::breakdown(-$breakfastAmount, $roomTaxProfile['service_charge'], $roomTaxProfile['special_tax'], $roomTaxProfile['tax']);
                    $discountValues = [
                        'DepartmentId' => 'FO', 'ServiceId' => 'RM',
                        'DescriptionServive' => $breakfastDescription,
                        'OriginalRate' => $discountBreakdown['original_rate'], 'Quantity' => 1,
                        'ServiceCharge' => $roomTaxProfile['service_charge'], 'SpecialTax' => $roomTaxProfile['special_tax'], 'Tax' => $roomTaxProfile['tax'],
                        'ServiceChargeAmount' => $discountBreakdown['service_charge_amount'],
                        'SpecialTaxAmount'    => $discountBreakdown['special_tax_amount'],
                        'TaxAmount'           => $discountBreakdown['tax_amount'],
                        'Amount' => -$breakfastAmount, 'Currency' => $bill->Currency, 'Exchange' => 1,
                        'DetailBillOriginalAmount' => $discountBreakdown['net_total'],
                        'OriginalAmount' => $discountBreakdown['net_total'],
                    ];
                    if ($discountRoomDetail) {
                        ServiceBillDetail::where('BillServiceId', $bill->Ma)->where('Ma', $discountRoomDetail->Ma)->update($discountValues);
                    } else {
                        ServiceBillDetail::create($discountValues + ['BillServiceId' => $bill->Ma, 'Ma' => $nextDetailNo++]);
                    }
                } else {
                    if ($breakfastDetail) ServiceBillDetail::where('BillServiceId', $bill->Ma)->where('Ma', $breakfastDetail->Ma)->delete();
                    if ($discountRoomDetail) ServiceBillDetail::where('BillServiceId', $bill->Ma)->where('Ma', $discountRoomDetail->Ma)->delete();
                }

                // Chỉ cập nhật phần ăn sáng; phòng, hạng phòng, giá là dữ liệu audit của đêm đã post, không lấy theo phòng hiện tại.
                RoomNightBill::where('bill_id', $bill->Ma)->update([
                    'adult' => $adults,
                    'child' => (int) $room->children_qty,
                    // Audit đêm ghi tổng ăn sáng của cả đêm, kể cả khi bill đã chia folio.
                    'breakfast' => $nightBreakfastAmount > 0 ? $nightBreakfastQuantity : 0,
                    'breakfast_amount' => $nightBreakfastAmount,
                ]);
                $result['updated']++;
            }
        });

        return response()->json([
            'success' => true,
            'message' => "Đã tách lại chi tiết dịch vụ cho {$result['updated']} bill.",
            'data' => $result,
        ]);
    }

    /**
     * Helper: Lấy ca làm việc hiện tại
     */
    private function getSystemShift()
    {
        $latest = SystemDateRoll::latest('id')->first();
        return $latest ? $latest->shift : '1';
    }

    /**
     * GET: Kiểm tra trạng thái phòng đi, phòng đến trước khi sang ngày
     * GET /api/night-audit/check-status
     */
    public function checkStatus()
    {
        $systemDate = $this->getSystemDate()->toDateString();

        $todayStart = Carbon::today();
        $todayEnd = Carbon::today()->endOfDay();
        // Dòng 511: lấy lần sang ngày gần nhất trong ngày thực tế để báo "đã sang ngày lúc ...".
        $lastRollToday = SystemDateRoll::whereBetween('actual_date', [$todayStart, $todayEnd])->latest('actual_date')->first();
        $alreadyRolledToday = $lastRollToday !== null;

        // 1. Phòng cần check in nhưng chưa check in (arrival_date <= system_date và status = 0, loại bỏ phòng chuyển).
        // Dòng 259: gồm cả phòng chưa gán số phòng, trước đây bị bỏ qua nên vẫn sang ngày được khi khách chưa nhận phòng.
        $pendingCheckIns = BookingRoom::with(['booking', 'roomClass'])
            ->stayOnly()
            ->affectsAvailability()
            ->whereDate('arrival_date', '<=', $systemDate)
            ->where('status', BookingRoom::STATUS_BOOKED)
            ->where('status', '!=', BookingRoom::STATUS_MOVED)
            ->get();

        // 2. Phòng có lịch check out hôm nay/trước đây nhưng vẫn ở trạng thái in-house (departure_date <= system_date và status = 1, loại bỏ phòng chuyển)
        $pendingCheckOuts = BookingRoom::with(['booking', 'roomClass'])
            ->stayOnly()
            ->affectsAvailability()
            ->whereDate('departure_date', '<=', $systemDate)
            ->where('status', BookingRoom::STATUS_CHECKED_IN)
            ->where('status', '!=', BookingRoom::STATUS_MOVED)
            ->whereNotNull('room_number')
            ->where('room_number', '!=', '')
            ->whereRaw("LOWER(TRIM(room_number)) NOT IN ('chưa gán', 'chua gan')")
            ->get();

        $settings = HotelSetting::first();
        $latestRun = NightAuditRun::with('steps')->latest('id')->first();
        $isRunning = (bool) ($settings?->is_night_audit_running) ||
            ($latestRun && $latestRun->status === 'running' && $latestRun->actual_started_at && $latestRun->actual_started_at->gte(now()->subMinutes(15)));
        $activeStep = \Illuminate\Support\Facades\Cache::get('night_audit_active_step');

        return response()->json([
            'success' => true,
            'data' => [
                'system_date' => $systemDate,
                'already_rolled_today' => $alreadyRolledToday,
                'last_rolled_at' => $lastRollToday?->actual_date?->format('Y-m-d H:i:s'),
                'is_running' => $isRunning,
                'active_step' => $activeStep,
                'latest_run' => $latestRun ? [
                    'id'                 => $latestRun->id,
                    'status'             => $latestRun->status,
                    'username'           => $latestRun->username,
                    'source_system_date' => $latestRun->source_system_date?->toDateString(),
                    'target_system_date' => $latestRun->target_system_date?->toDateString(),
                    'started_at'         => $latestRun->actual_started_at?->toIso8601String(),
                    'started_at_ms'      => $latestRun->actual_started_at ? (int) ($latestRun->actual_started_at->getTimestamp() * 1000) : null,
                    'finished_at'        => $latestRun->actual_finished_at?->toIso8601String(),
                    'error_message'      => $latestRun->error_message,
                    'steps'              => $latestRun->steps->map(fn($s) => [
                        'code'          => $s->step_code,
                        'name'          => $s->step_name,
                        'order'         => $s->step_order,
                        'status'        => $s->status,
                        'affected_rows' => $s->affected_rows,
                        'summary'       => $s->summary,
                        'error'         => $s->error_message,
                    ]),
                ] : null,
                'pending_checkins_count' => $pendingCheckIns->count(),
                'pending_checkouts_count' => $pendingCheckOuts->count(),
                'pending_checkins' => $pendingCheckIns->map(fn($r) => [
                    'id' => $r->id,
                    'booking_code' => $r->booking?->code,
                    'booking_name' => $r->booking?->booking_name,
                    'room_number' => $r->room_number ?: 'Chưa gán',
                    'room_type' => $r->roomClass?->name,
                    'arrival_date' => $r->arrival_date->toDateString(),
                    'departure_date' => $r->departure_date->toDateString(),
                ]),
                'pending_checkouts' => $pendingCheckOuts->map(fn($r) => [
                    'id' => $r->id,
                    'booking_code' => $r->booking?->code,
                    'booking_name' => $r->booking?->booking_name,
                    'room_number' => $r->room_number,
                    'room_type' => $r->roomClass?->name,
                    'arrival_date' => $r->arrival_date->toDateString(),
                    'departure_date' => $r->departure_date->toDateString(),
                ]),
            ]
        ]);
    }

    /**
     * POST: Late Check-in (Noshow One Day) dời ngày đến sang hôm sau
     * POST /api/night-audit/late-check-in
     */
    public function lateCheckIn(Request $request)
    {
        $request->validate([
            'booking_room_id' => 'required|string|exists:booking_rooms,id',
            'charge_option'   => 'required|in:all_charged,room_only,no_charge',
            'reason'          => 'nullable|string|max:200',
        ]);

        $bookingRoomId = $request->booking_room_id;
        $chargeOption  = $request->charge_option;
        $userReason    = $request->reason;

        $room = BookingRoom::with('booking')->findOrFail($bookingRoomId);
        if ($room->isVirtual()) {
            return response()->json(['success' => false, 'code' => 'virtual_room', 'message' => 'Folio phòng ảo không hỗ trợ late check-in.'], 422);
        }
        if ($room->status !== BookingRoom::STATUS_BOOKED) {
            return response()->json(['success' => false, 'message' => 'Phòng không ở trạng thái Đặt trước để late check-in.'], 422);
        }

        // Dòng 529: phòng ngày đến = ngày đi (0 đêm) dời ngày đến sang hôm sau sẽ làm ngày đến > ngày đi,
        // nên không cho noshow one day, chỉ được noshow by stage.
        if ($room->arrival_date && $room->departure_date
            && $room->departure_date->toDateString() <= $room->arrival_date->toDateString()) {
            return response()->json([
                'success' => false,
                'code' => 'zero_night_late_checkin',
                'message' => 'Phòng có ngày đến bằng ngày đi (0 đêm) không thể Noshow one day, vì ngày đến mới sẽ lớn hơn ngày đi. Vui lòng dùng Noshow (by stage).',
            ], 422);
        }

        $systemDate = $this->getSystemDate();
        $nextDate   = $systemDate->copy()->addDay();
        $username   = Auth::user()?->username ?: (Auth::user()?->name ?: 'system');
        $shift      = $this->getSystemShift();

        DB::transaction(function () use ($room, $systemDate, $nextDate, $chargeOption, $userReason, $username, $shift) {
            // 1. Cập nhật ngày đến của phòng thuê
            $room->update([
                'arrival_date'        => $nextDate->toDateString(),
                'actual_arrival_date' => $nextDate->toDateString(),
                'no_show_day'         => $room->no_show_day + 1,
            ]);

            // Cập nhật ngày đến trong booking_room_guests (nếu có)
            BookingRoomGuest::where('booking_room_id', $room->id)->update([
                'actual_arrival_date' => $nextDate->toDateString()
            ]);

            // 2. Ghi nhận lịch sử Late Check-in
            $reasonText = 'NightAudit No Show One Day ' . ($chargeOption === 'no_charge' ? 'No Charge' : 'Charge Room');
            if ($userReason) {
                $reasonText .= ' - ' . $userReason;
            }

            LateCheckin::create([
                'booking_room_id'     => $room->id,
                'late_checkin_date'   => $systemDate->toDateTimeString(),
                'actual_arrival_date' => $nextDate->toDateTimeString(),
                'late_checkin_time'   => now()->format('H:i'),
                'reason'              => $reasonText,
                'status'              => 1,
                'username'            => $username,
                'shift'               => $shift,
            ]);

            // 3. Post tiền phạt đêm noshow nếu có yêu cầu
            if ($chargeOption !== 'no_charge') {
                $this->postSingleNightCharge($room, $systemDate, $chargeOption, $username, $reasonText, true);

                // Post dịch vụ bổ sung từ booking_room_services khi all_charged (chỉ tính ngày đến)
                if ($chargeOption === 'all_charged') {
                    $extraServices = BookingRoomService::where('booking_room_id', $room->id)
                        ->whereDate('service_date', $systemDate->toDateString())
                        ->where('service_code', '!=', 'RM')
                        ->where('is_posted', 0)
                        ->get();

                    foreach ($extraServices as $service) {
                        $this->postSetupServiceBill($room, $service, $username, true);
                    }

                    // Dòng 503 (note 8/12): phụ thu ăn sáng trẻ em có phụ phí của đêm noshow cũng post về master,
                    // giống noshow tính phí tất cả. Ngày đến đã dời sang hôm sau nên bỏ qua kiểm tra khoảng lưu trú.
                    app(\App\Services\ChildBreakfastService::class)
                        ->postForDate($room, $systemDate->copy(), $username, true, true);
                }
            }
        });

        $this->logNoShow($room, 'No show one day', $chargeOption, $request);

        return response()->json([
            'success' => true,
            'message' => 'Late check-in thành công. Ngày đến mới: ' . $nextDate->toDateString(),
        ]);
    }

    /**
     * POST: Khách không đến (Noshow giải phóng phòng hoàn toàn)
     * POST /api/night-audit/no-show
     */
    public function noShowRoom(Request $request)
    {
        $request->validate([
            'booking_room_id' => 'required|string|exists:booking_rooms,id',
            'charge_option'   => 'required|in:all_charged,room_only,no_charge',
            'reason'          => 'nullable|string|max:200',
        ]);

        $bookingRoomId = $request->booking_room_id;
        $chargeOption  = $request->charge_option;
        $userReason    = $request->reason;

        $room = BookingRoom::with('booking')->findOrFail($bookingRoomId);
        if ($room->isVirtual()) {
            return response()->json(['success' => false, 'code' => 'virtual_room', 'message' => 'Folio phòng ảo không hỗ trợ no-show.'], 422);
        }
        if ($room->status !== BookingRoom::STATUS_BOOKED) {
            return response()->json(['success' => false, 'message' => 'Phòng không ở trạng thái Đặt trước để noshow.'], 422);
        }

        $systemDate = $this->getSystemDate();
        $username   = Auth::user()?->username ?: (Auth::user()?->name ?: 'system');
        $shift      = $this->getSystemShift();

        $warning = null;

        DB::transaction(function () use ($room, $systemDate, $chargeOption, $userReason, $username, $shift, &$warning) {
            // 1. Cập nhật trạng thái phòng thuê = 4 (Noshow) + tăng no_show_day [Fix C]
            $room->update([
                'status'      => 4,
                'no_show_day' => $room->no_show_day + 1,
            ]);

            // Cập nhật khách và trẻ em gán vào phòng
            BookingRoomGuest::where('booking_room_id', $room->id)->update(['status' => 4]);
            $guestIds = BookingRoomGuest::where('booking_room_id', $room->id)->pluck('guest_id');
            app(\App\Services\GuestStatusSyncService::class)->syncForGuestIds($guestIds);
            BookingChild::where('booking_room_id', $room->id)->update(['child_status' => 4]);

            // 2. Giải phóng phòng vật lý
            if ($room->room_number) {
                $physicalRoom = Room::where('room_number', $room->room_number)->first();
                if ($physicalRoom) {
                    $physicalRoom->update(['room_status_code' => 'vacant_ready']);
                    event(new RoomStatusUpdated($physicalRoom->id, 'vacant_ready', 'Phòng trống do Noshow'));
                }
            }

            // 3. Nếu toàn bộ phòng trong booking noshow -> cập nhật trạng thái booking (SP2000)
            $booking = $room->booking;
            $remainingBooked = $booking->bookingRooms()->where('status', BookingRoom::STATUS_BOOKED)->count();

            // [Fix D] Cảnh báo nếu còn phòng khác trong booking chưa xử lý
            if ($remainingBooked > 0) {
                $warning = "Booking {$booking->code} còn {$remainingBooked} phòng chưa xử lý (vẫn ở trạng thái Đặt trước).";
            }

            $allNoShow = $booking->bookingRooms()->where('status', '!=', 4)->count() === 0;
            if ($allNoShow) {
                $noshowRegStatusId = RegistrationStatusMapper::codeFromLegacyCode(25);

                if ($chargeOption === 'no_charge') {
                    $booking->update([
                        'status' => 4, // Noshow
                        'registration_status_id' => $noshowRegStatusId ?? $booking->registration_status_id
                    ]);
                } else {
                    $booking->update([
                        'status' => 0, // Reservation
                        'registration_status_id' => $noshowRegStatusId ?? $booking->registration_status_id
                    ]);
                }
            }

            // 4. Lưu log noshow
            $reasonText = 'NightAudit No Show ' . ($chargeOption === 'no_charge' ? 'No Charge' : 'Charge Room');
            if ($userReason) {
                $reasonText .= ' - ' . $userReason;
            }

            NoshowLog::create([
                'booking_room_id' => $room->id,
                'noshow_date'     => $systemDate->toDateTimeString(),
                'noshow_time'     => now()->format('H:i'),
                'reason'          => $reasonText,
                'status'          => 4,
                'username'        => $username,
                'shift'           => $shift,
            ]);

            // 5. Post phí noshow cho TẤT CẢ các đêm trong khoảng lưu trú
            // (Khác với Late Check-in chỉ tính 1 đêm — Full Noshow giải phóng phòng nên tính hết)
            if ($chargeOption !== 'no_charge') {
                $arrivalDate   = Carbon::parse($room->arrival_date)->startOfDay();
                $departureDate = Carbon::parse($room->departure_date)->startOfDay();
                // Dòng 529: phòng 0 đêm (ngày đi = ngày đến) chỉ được noshow by stage; khi chọn charge
                // thì thu 1 lần tiền phòng vào ngày đến, tránh log "Charge Room" mà không có bill.
                if ($departureDate->lte($arrivalDate)) {
                    $departureDate = $arrivalDate->copy()->addDay();
                }
                $nightDate     = $arrivalDate->copy();

                while ($nightDate->lt($departureDate)) {
                    $this->postSingleNightCharge($room, $nightDate->copy(), $chargeOption, $username, $reasonText, true, true);

                    // Post dịch vụ bổ sung (extra bed, phụ thu...) cho từng đêm khi all_charged
                    if ($chargeOption === 'all_charged') {
                        $extraServices = BookingRoomService::where('booking_room_id', $room->id)
                            ->whereDate('service_date', $nightDate->toDateString())
                            ->where('service_code', '!=', 'RM')
                            ->where('is_posted', 0)
                            ->get();

                        foreach ($extraServices as $service) {
                            $this->postSetupServiceBill($room, $service, $username, true);
                        }

                        // Dòng 503: phụ thu ăn sáng trẻ em có phụ phí (lưu theo chi tiết từng đêm) cũng phải tính
                        // khi chọn "tính phí tất cả". Ở chế độ dịch vụ, đêm đã có dòng setup thì hàm tự bỏ qua để không post trùng.
                        app(\App\Services\ChildBreakfastService::class)->postForDate($room, $nightDate->copy(), $username, true);
                    }

                    $nightDate->addDay();
                }
            }
        });

        $this->logNoShow($room, 'Noshow', $chargeOption, $request);

        return response()->json([
            'success' => true,
            'message' => 'Đã ghi nhận khách không đến và giải phóng phòng thành công.',
            'warning' => $warning,  // [Fix D] trả về warning nếu booking còn phòng chưa xử lý
        ]);
    }

    private function logDayCloseStep(string $description, Request $request, ?string $systemDate = null): void
    {
        try {
            \App\Services\ActivityLogService::record('DayClose', $description, [
                'force_screen' => \App\Support\ActivityScreen::DAY_CLOSE,
                'target_type' => 'SystemDateRoll',
                'system_date' => $systemDate,
            ], $request);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Log day close error: ' . $e->getMessage());
        }
    }

    /**
     * Dòng 68: "* Mã phòng: G0000063 - Phòng 102 - No show one day không charge tiền."
     * / "... - Noshow charge tiền phòng và tiền dịch vụ."
     */
    private function logNoShow(BookingRoom $room, string $label, string $chargeOption, Request $request): void
    {
        try {
            $charge = match ($chargeOption) {
                'all_charged' => 'charge tiền phòng và tiền dịch vụ',
                'room_only' => 'charge tiền phòng',
                default => 'không charge tiền',
            };
            $code = \App\Services\ActivityLogService::bookingCode($room->booking_id);
            \App\Services\ActivityLogService::record('NoShow', "* Mã phòng: {$room->id} - Phòng " . ($room->room_number ?: 'Chưa gán') . " - {$label} {$charge}.", [
                'screen' => \App\Support\ActivityScreen::DAY_CLOSE,
                'booking_code' => $code,
                'room_code' => $room->id,
                'target_type' => 'BookingRoom',
                'target_id' => $room->id,
                'target_label' => $code,
            ], $request);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Log noshow error: ' . $e->getMessage());
        }
    }

    /**
     * POST: Sang ngày hệ thống (Night Audit)
     * POST /api/night-audit/run
     */
    public function runNightAudit(Request $request, NightAuditSnapshotService $snapshotService)
    {
        $request->validate([
            'occupied_to_dirty' => 'required|boolean',
            'empty_to_inspect'   => 'required|boolean',
        ]);

        $occupiedToDirty = (bool) $request->occupied_to_dirty;
        $emptyToInspect   = (bool) $request->empty_to_inspect;

        $systemDate = $this->getSystemDate();
        $nextDate   = $systemDate->copy()->addDay();
        $username   = Auth::user()?->username ?: (Auth::user()?->name ?: 'system');
        $shift      = $this->getSystemShift();

        // Dòng 70: ghi nhận lúc bấm sang ngày
        $this->logDayCloseStep('* Thao tác sang ngày : Thời gian ' . now('Asia/Ho_Chi_Minh')->format('d/m/Y H:i') . " - User: {$username}", $request);

        $settings = HotelSetting::first();

        // 1. Kiểm tra chống chạy đồng thời (Concurrency check & Stale lease recovery)
        $activeRun = NightAuditRun::where('status', 'running')->latest('id')->first();
        if ($activeRun) {
            if ($activeRun->actual_started_at && $activeRun->actual_started_at->lt(now()->subMinutes(15))) {
                $activeRun->update([
                    'status'             => 'recovery_required',
                    'error_code'         => 'STALE_LEASE_TIMEOUT',
                    'error_message'      => 'Tiến trình sang ngày trước đó đã quá 15 phút không phản hồi và được chuyển sang trạng thái cần phục hồi.',
                    'actual_finished_at' => now(),
                ]);
            } else {
                return response()->json([
                    'success' => false,
                    'message' => 'Tiến trình sang ngày đang được thực hiện bởi người dùng khác. Vui lòng chờ trong giây lát.',
                ], 409);
            }
        }

        if ($settings?->is_night_audit_running && (!$activeRun || $activeRun->status !== 'recovery_required')) {
            return response()->json([
                'success' => false,
                'message' => 'Hệ thống đang khóa để tiến hành sang ngày, vui lòng thử lại sau.',
            ], 409);
        }

        // 2. Kiểm tra Idempotency: tránh chạy lại nếu ngày này đã sang ngày thành công
        $existingSuccess = NightAuditRun::whereDate('source_system_date', $systemDate->toDateString())
            ->where('status', 'succeeded')
            ->first();
        if ($existingSuccess && !$request->boolean('force_rerun')) {
            return response()->json([
                'success' => false,
                'message' => "Ngày hệ thống {$systemDate->format('d/m/Y')} đã được sang ngày thành công trước đó (Run #{$existingSuccess->id}).",
                'run_id'  => $existingSuccess->id,
            ], 409);
        }

        // Khóa cờ hệ thống
        if ($settings) {
            $settings->update(['is_night_audit_running' => true]);
        }
        $startedAtMs = (int) (microtime(true) * 1000);

        $notifyStep = function (int $order, string $code, string $nameEn, int $percent) use (
            $username,
            $systemDate,
            $nextDate,
            &$run
        ) {
            \Illuminate\Support\Facades\Cache::put('night_audit_active_step', [
                'step_order'  => $order,
                'step_code'   => $code,
                'name_en'     => $nameEn,
                'percent'     => $percent,
                'username'    => $username,
                'source_date' => $systemDate->toDateString(),
                'target_date' => $nextDate->toDateString(),
            ], 60);

            event(new NightAuditUpdated('progress', "Step {$order}: {$nameEn}", [
                'run_id'     => $run?->id,
                'step_order' => $order,
                'step_code'  => $code,
                'name_en'    => $nameEn,
                'percent'    => $percent,
                'username'   => $username,
                'source_date'=> $systemDate->toDateString(),
                'target_date'=> $nextDate->toDateString(),
            ]));
            // Không usleep ở đây: hàm chạy bên trong transaction sang ngày,
            // chờ giả sẽ giữ khóa DB và làm request vượt timeout của trình duyệt.
        };

        event(new NightAuditUpdated('started', 'Hệ thống đang tiến hành sang ngày mới...', [
            'username'    => $username,
            'source_date' => $systemDate->toDateString(),
            'target_date' => $nextDate->toDateString(),
            'started_at'  => $startedAtMs,
        ]));

        // 3. Tạo bản ghi Run TRƯỚC transaction (để đảm bảo run record tồn tại kể cả khi transaction nghiệp vụ rollback)
        $idempotencyKey = (string) ($request->header('X-Idempotency-Key')
            ?: ('audit_' . $systemDate->format('Ymd') . '_' . $nextDate->format('Ymd') . '_' . microtime(true)));

        $run = NightAuditRun::create([
            'source_system_date' => $systemDate->toDateString(),
            'target_system_date' => $nextDate->toDateString(),
            'actual_started_at'  => now(),
            'shift'              => $shift,
            'username'           => $username,
            'status'             => 'running',
            'idempotency_key'    => $idempotencyKey,
            'metadata'           => [
                'occupied_to_dirty' => $occupiedToDirty,
                'empty_to_inspect'  => $emptyToInspect,
            ],
        ]);

        // Tạo 13 bước trong Step log để theo dõi tiến độ thật
        $stepDefinitions = [
            ['code' => 'PRE_CHECK',              'name' => 'Kiểm tra điều kiện phòng đến/đi',          'order' => 1],
            ['code' => 'LOCK_AND_VERIFY',        'name' => 'Khóa tiến trình & Xác thực ngày đóng',     'order' => 2],
            ['code' => 'POST_BILLS',             'name' => 'Tự động post tiền phòng & dịch vụ đêm',    'order' => 3],
            ['code' => 'SNAPSHOT_SP7000',        'name' => 'Lưu Snapshot Công suất công ty (SP7000)',  'order' => 4],
            ['code' => 'SNAPSHOT_SP7001',        'name' => 'Lưu Snapshot Khách đang ở (SP7001)',      'order' => 5],
            ['code' => 'SNAPSHOT_SP7002',        'name' => 'Lưu Snapshot KPI đại lý (SP7002)',         'order' => 6],
            ['code' => 'SNAPSHOT_SP7003',        'name' => 'Lưu Snapshot Dự báo kinh doanh (SP7003)',  'order' => 7],
            ['code' => 'SNAPSHOT_SP7004',        'name' => 'Lưu Snapshot Chi tiết dự báo (SP7004)',    'order' => 8],
            ['code' => 'SNAPSHOT_SP7005',        'name' => 'Lưu Snapshot Thống kê loại phòng (SP7005)','order' => 9],
            ['code' => 'VERIFY_INVARIANTS',      'name' => 'Kiểm tra đối chiếu toàn vẹn dữ liệu',     'order' => 10],
            ['code' => 'UPDATE_ROOMS_AND_LOCKS', 'name' => 'Cập nhật trạng thái phòng & khóa bảo trì', 'order' => 11],
            ['code' => 'ROLL_SYSTEM_DATE',       'name' => 'Chuyển ngày hệ thống mới',                 'order' => 12],
            ['code' => 'FINALIZE',               'name' => 'Hoàn tất & Giải phóng khóa',               'order' => 13],
        ];

        $steps = [];
        foreach ($stepDefinitions as $def) {
            $steps[$def['code']] = $snapshotService->createStep($run, $def['code'], $def['name'], $def['order']);
        }

        $currentStepCode = 'PRE_CHECK';
        $skippedLocks = [];

        try {
            DB::transaction(function () use (
                $systemDate,
                $nextDate,
                $username,
                $shift,
                $occupiedToDirty,
                $emptyToInspect,
                $run,
                $snapshotService,
                $notifyStep,
                &$steps,
                &$currentStepCode,
                &$skippedLocks
            ) {
                // Bước 1: Check In/Out Conditions
                $currentStepCode = 'PRE_CHECK';
                $notifyStep(1, 'PRE_CHECK', 'Check In/Out Conditions', 6);
                $snapshotService->markStepRunning($steps['PRE_CHECK']);

                // Dòng 259: phòng đến chưa gán số phòng cũng phải xử lý (nhận phòng / dời ngày đến / noshow) trước khi sang ngày
                $pendingCheckIns = BookingRoom::with(['booking', 'guests.guest'])
                    ->whereDate('arrival_date', '<=', $systemDate->toDateString())
                    ->stayOnly()
                    ->affectsAvailability()
                    ->where('status', BookingRoom::STATUS_BOOKED)
                    ->where('status', '!=', BookingRoom::STATUS_MOVED)
                    ->get();

                $pendingCheckOuts = BookingRoom::with(['booking', 'guests.guest'])
                    ->whereDate('departure_date', '<=', $systemDate->toDateString())
                    ->stayOnly()
                    ->affectsAvailability()
                    ->where('status', BookingRoom::STATUS_CHECKED_IN)
                    ->where('status', '!=', BookingRoom::STATUS_MOVED)
                    ->whereNotNull('room_number')
                    ->where('room_number', '!=', '')
                    ->whereRaw("LOWER(TRIM(room_number)) NOT IN ('chưa gán', 'chua gan')")
                    ->get();

                if ($pendingCheckIns->isNotEmpty() || $pendingCheckOuts->isNotEmpty()) {
                    $inCount = $pendingCheckIns->count();
                    $outCount = $pendingCheckOuts->count();
                    $errorData = [
                        'type' => 'PRE_CHECK_FAILED',
                        'failed_step' => 'PRE_CHECK',
                        'pending_checkins_count' => $inCount,
                        'pending_checkouts_count' => $outCount,
                        'pending_checkins' => $pendingCheckIns->map(fn($r) => [
                            'id' => $r->id,
                            'room_number' => $r->room_number ?: 'Chưa gán',
                            'booking_code' => $r->booking?->code,
                            'guest_name' => $r->guests->first()?->guest?->full_name ?: ($r->booking?->booking_name ?: 'Khách'),
                            'arrival_date' => Carbon::parse($r->arrival_date)->format('d/m/Y'),
                        ])->values(),
                        'pending_checkouts' => $pendingCheckOuts->map(fn($r) => [
                            'id' => $r->id,
                            'room_number' => $r->room_number,
                            'booking_code' => $r->booking?->code,
                            'guest_name' => $r->guests->first()?->guest?->full_name ?: ($r->booking?->booking_name ?: 'Khách'),
                            'departure_date' => Carbon::parse($r->departure_date)->format('d/m/Y'),
                        ])->values(),
                        'hint' => 'Vui lòng kiểm tra và xử lý các phòng trên tại màn hình Sơ đồ phòng hoặc Đặt phòng (nhận phòng, trả phòng hoặc đánh dấu Noshow) trước khi thực hiện sang ngày.',
                    ];

                    $msgParts = [];
                    if ($inCount > 0) $msgParts[] = "{$inCount} phòng chưa check-in";
                    if ($outCount > 0) $msgParts[] = "{$outCount} phòng chưa check-out";
                    $msg = "Không thể sang ngày vì vẫn còn " . implode(' và ', $msgParts) . ".";

                    $ex = new \RuntimeException($msg);
                    $ex->errorDetails = $errorData;
                    throw $ex;
                }
                $snapshotService->markStepSucceeded($steps['PRE_CHECK'], 0, ['pending_checkins' => 0, 'pending_checkouts' => 0]);

                // Bước 2: Backup Data
                $notifyStep(2, 'BACKUP_PRE', 'Backup Data', 12);

                // Bước 3: Lock System
                $notifyStep(3, 'LOCK_SYSTEM', 'Lock System', 18);

                // Bước 4: Checking Data & Verify System Date
                $currentStepCode = 'LOCK_AND_VERIFY';
                $notifyStep(4, 'CHECK_DATA', 'Checking Data', 24);
                $snapshotService->markStepRunning($steps['LOCK_AND_VERIFY']);

                $latestRoll = SystemDateRoll::orderBy('id', 'desc')->lockForUpdate()->first();
                $actualCurrentDate = $latestRoll
                    ? Carbon::parse($latestRoll->system_date)->startOfDay()
                    : now()->timezone('Asia/Ho_Chi_Minh')->startOfDay();

                if ($actualCurrentDate->toDateString() !== $systemDate->toDateString()) {
                    throw new \RuntimeException("Ngày hệ thống đã bị thay đổi bởi tiến trình khác (Hiện tại: {$actualCurrentDate->toDateString()}, Yêu cầu: {$systemDate->toDateString()}).");
                }
                $snapshotService->markStepSucceeded($steps['LOCK_AND_VERIFY'], 1, ['system_date' => $systemDate->toDateString()]);

                // Bước 5: Post Room Charge
                $currentStepCode = 'POST_BILLS';
                $notifyStep(5, 'POST_ROOM_CHARGE', 'Post Room Charge', 36);
                $snapshotService->markStepRunning($steps['POST_BILLS']);

                $sysDateStr = $systemDate->toDateString();
                // Đồng bộ điều kiện lọc với NightAuditSnapshotService::stayAvailableRoomsQuery() và rpt_room_forecast:
                // loại booking đã hủy/no-show/xóa mềm/không tính khả dụng (COALESCE(is_availability, 1) = 1),
                // phòng đến sau ngày hệ thống, và phòng qua đêm đã tới/qua ngày trả phòng (nhưng giữ Day-Use cả ở room/booking).
                $inhouseRooms = BookingRoom::where('status', BookingRoom::STATUS_CHECKED_IN)
                    ->stayOnly()
                    ->whereHas('booking', static function ($b): void {
                        $b->whereNull('deleted_at')
                            ->whereNotIn('status', [Booking::STATUS_DELETED, Booking::STATUS_NO_SHOW])
                            ->where(static function ($rsQ): void {
                                $rsQ->whereNull('registration_status_id')
                                    ->orWhereDoesntHave('registrationStatus')
                                    ->orWhereHas('registrationStatus', static fn ($rs) => $rs->where('is_availability', 1));
                            });
                    })
                    ->where('status', '!=', BookingRoom::STATUS_MOVED)
                    ->whereDate('arrival_date', '<=', $sysDateStr)
                    ->where(static function ($q) use ($sysDateStr): void {
                        $q->whereDate('departure_date', '>', $sysDateStr)
                            ->orWhere(static function ($du) use ($sysDateStr): void {
                                $du->whereDate('departure_date', '=', $sysDateStr)
                                    ->where(static function ($duFlag): void {
                                        $duFlag->where('is_day_use', true)
                                            ->orWhereHas('booking', static fn ($b) => $b->where('is_day_use', true));
                                    });
                            });
                    })
                    ->get();
                $postedBillsCount = 0;

                foreach ($inhouseRooms as $targetRoom) {
                    if (!$targetRoom->is_day_use
                        && $targetRoom->arrival_date
                        && $targetRoom->departure_date
                        && $targetRoom->departure_date->lessThanOrEqualTo($targetRoom->arrival_date)) {
                        // A checkout-day move creates a real [D,D) segment.
                        // Keep it visible in-house for the checkout flow, but
                        // never turn it into a room night or setup-service post.
                        continue;
                    }

                    $expectedRoomNight = $this->roomNightFlag($targetRoom);
                    $hasStandardRM = app(\App\Services\BookingRoomMoveService::class)
                        ->hasPostedRoomNight($targetRoom, $systemDate, $expectedRoomNight);

                    if (!$hasStandardRM) {
                        $this->postSingleNightCharge($targetRoom, $systemDate, 'room_only', $username, 'Tự động post tiền phòng - Sang ngày');
                        $postedBillsCount++;
                    }

                    // Phụ thu ăn sáng trẻ em (chi tiết ăn sáng) về cùng tiền phòng khi sang ngày.
                    // Chạy trước để dòng phụ thu cũ cùng ngày (nếu có) không bị post trùng.
                    $postedBillsCount += count(app(\App\Services\ChildBreakfastService::class)
                        ->postForDate($targetRoom, $systemDate, $username));

                    $autoServices = BookingRoomService::where('booking_room_id', $targetRoom->id)
                        ->whereDate('service_date', $systemDate->toDateString())
                        ->where('is_posted', 0)
                        ->where('service_code', '!=', 'RM')
                        ->get();

                    // Bước 6: Post Check Out Bill OutLet
                    if ($autoServices->isNotEmpty()) {
                        $notifyStep(6, 'POST_OUTLET_BILL', 'Post Check Out Bill OutLet', 42);
                    }

                    foreach ($autoServices as $service) {
                        $this->postSetupServiceBill($targetRoom, $service, $username);
                        $postedBillsCount++;
                    }
                }
                $snapshotService->markStepSucceeded($steps['POST_BILLS'], $postedBillsCount, [
                    'inhouse_rooms' => $inhouseRooms->count(),
                    'posted_bills'  => $postedBillsCount,
                ]);

                // Bước 7: Update System Date
                $notifyStep(7, 'UPDATE_SYSTEM_DATE', 'Update System Date', 48);

                // Bước 8: Write End Of Day Log
                $notifyStep(8, 'WRITE_EOD_LOG', 'Write End Of Day Log', 54);

                // Bước 9: Update Room Status
                $currentStepCode = 'UPDATE_ROOMS_AND_LOCKS';
                $notifyStep(9, 'UPDATE_ROOM_STATUS', 'Update Room Status', 60);
                $snapshotService->markStepRunning($steps['UPDATE_ROOMS_AND_LOCKS']);

                if ($occupiedToDirty) {
                    $occupiedNumbers = BookingRoom::where('status', BookingRoom::STATUS_CHECKED_IN)
                        ->stayOnly()
                        ->where('status', '!=', BookingRoom::STATUS_MOVED)
                        ->whereNotNull('room_number')
                        ->pluck('room_number');

                    Room::physical()->whereIn('room_number', $occupiedNumbers)
                        ->whereNotIn('room_status_code', ['ooo', 'oos'])
                        ->update(['room_status_code' => 'occupied_dirty']);
                }

                if ($emptyToInspect) {
                    $occupiedNumbers = BookingRoom::where('status', BookingRoom::STATUS_CHECKED_IN)
                        ->stayOnly()
                        ->where('status', '!=', BookingRoom::STATUS_MOVED)
                        ->whereNotNull('room_number')
                        ->pluck('room_number');

                    Room::physical()->whereNotIn('room_number', $occupiedNumbers)
                        ->whereIn('room_status_code', ['vacant_ready'])
                        ->update(['room_status_code' => 'vacant_clean']);
                }

                // Xử lý mở phòng hết hạn khóa
                $expiredLocks = RoomLock::where('is_active', 1)
                    ->whereHas('room', fn ($room) => $room->physical())
                    ->whereDate('end_date', '<=', $systemDate->toDateString())
                    ->get();

                foreach ($expiredLocks as $lock) {
                    $lock->update([
                        'status'          => 'Done',
                        'is_active'       => 2,
                        'unlocked_at'     => now(),
                        'unlock_username' => 'system',
                    ]);

                    Room::where('room_number', $lock->room_number)->update([
                        'room_status_code' => 'vacant_dirty'
                    ]);
                    event(new RoomStatusUpdated($lock->room->id ?? 0, 'vacant_dirty', 'Phòng tự động mở khóa bảo trì'));
                }

                // Xử lý kích hoạt lịch khóa mới
                $startingLocks = RoomLock::where('is_active', 1)
                    ->whereHas('room', fn ($room) => $room->physical())
                    ->whereDate('start_date', '<=', $nextDate->toDateString())
                    ->where('status', 'New')
                    ->get();

                foreach ($startingLocks as $lock) {
                    $hasInhouse = BookingRoom::where('room_number', $lock->room_number)
                        ->stayOnly()
                        ->where('status', BookingRoom::STATUS_CHECKED_IN)
                        ->exists();

                    if ($hasInhouse) {
                        $skippedLocks[] = [
                            'room_number' => $lock->room_number,
                            'lock_type'   => $lock->lock_type,
                            'reason'      => 'Phòng đang có khách, không thể khóa tự động',
                        ];
                        continue;
                    }

                    $lock->update(['status' => 'Active']);
                    $lockCode = $lock->lock_type === 'OOS' ? 'oos' : 'ooo';
                    Room::where('room_number', $lock->room_number)->update([
                        'room_status_code' => $lockCode
                    ]);
                    event(new RoomStatusUpdated($lock->room->id ?? 0, $lockCode, 'Phòng tự động khóa bảo trì'));
                }
                $snapshotService->markStepSucceeded($steps['UPDATE_ROOMS_AND_LOCKS'], count($expiredLocks) + count($startingLocks));

                // Bước 10: Process Folio Charges
                $notifyStep(10, 'PROCESS_FOLIO_CHARGES', 'Process Folio Charges', 66);

                // Bước 11: Split Bill
                $notifyStep(11, 'SPLIT_BILL', 'Split Bill', 76);

                // Bước 12: Process Pending Outlets
                $notifyStep(12, 'PROCESS_PENDING_OUTLET', 'Process Pending Outlets', 81);

                // Bước 13: Update Check Out Bill
                $notifyStep(13, 'UPDATE_CHECKOUT_BILL', 'Update Check Out Bill', 86);

                // Bước 14: UnLock System
                $notifyStep(14, 'UNLOCK_SYSTEM', 'UnLock System', 90);

                // Bước 15: Back Up Data After Night Audit (SP7000 - SP7005)
                $notifyStep(15, 'BACKUP_POST', 'Back Up Data After Night Audit', 94);

                // Snapshot SP7000 và fact chuyên biệt của Báo cáo công suất công ty.
                // Fact riêng giữ BF/F&B/doanh thu khác để lịch sử không phụ thuộc dữ liệu live.
                $currentStepCode = 'SNAPSHOT_SP7000';
                $snapshotService->markStepRunning($steps['SNAPSHOT_SP7000']);
                $sp7000Rows = $snapshotService->captureAgencyProductivity($systemDate, $run);
                $companyOccupancyRows = $snapshotService->captureCompanyOccupancyReport($systemDate, $run);
                $snapshotService->markStepSucceeded($steps['SNAPSHOT_SP7000'], $sp7000Rows + $companyOccupancyRows, [
                    'agency_productivity_rows' => $sp7000Rows,
                    'company_occupancy_rows' => $companyOccupancyRows,
                ]);

                // Snapshot SP7001 (Inhouse Guests)
                $currentStepCode = 'SNAPSHOT_SP7001';
                $snapshotService->markStepRunning($steps['SNAPSHOT_SP7001']);
                $sp7001Rows = $snapshotService->captureInhouse($systemDate, $run);
                $snapshotService->markStepSucceeded($steps['SNAPSHOT_SP7001'], $sp7001Rows);

                // Snapshot SP7002 (KPI Agency - Bỏ qua có ghi nhận do thiếu producer nguồn)
                $currentStepCode = 'SNAPSHOT_SP7002';
                $snapshotService->markStepSkipped(
                    $steps['SNAPSHOT_SP7002'],
                    'Chưa cấu hình công thức nguồn (Không có procedure tạo dữ liệu SP7002 trong tài liệu SQL Server của khách)'
                );

                // Snapshot SP7003 (Room Sales Forecast)
                $currentStepCode = 'SNAPSHOT_SP7003';
                $snapshotService->markStepRunning($steps['SNAPSHOT_SP7003']);
                $sp7003Rows = $snapshotService->captureRoomSalesForecast($systemDate, $run);
                $snapshotService->markStepSucceeded($steps['SNAPSHOT_SP7003'], $sp7003Rows);

                // Snapshot SP7004 (Room Sales Forecast Detail - Bỏ qua có ghi nhận do thiếu mapping)
                $currentStepCode = 'SNAPSHOT_SP7004';
                $snapshotService->markStepSkipped(
                    $steps['SNAPSHOT_SP7004'],
                    'Chưa cấu hình công thức nguồn (Chưa có mapping service-code và procedure ghi dữ liệu SP7004)'
                );

                // Snapshot SP7005 (Room Type Statistics)
                $currentStepCode = 'SNAPSHOT_SP7005';
                $snapshotService->markStepRunning($steps['SNAPSHOT_SP7005']);
                $sp7005Rows = $snapshotService->captureRoomType($systemDate, $run);
                $snapshotService->markStepSucceeded($steps['SNAPSHOT_SP7005'], $sp7005Rows);

                // Bước 16: Verify Backup Integrity
                $currentStepCode = 'VERIFY_INVARIANTS';
                $notifyStep(16, 'VERIFY_INTEGRITY', 'Verify Backup Integrity', 97);
                $snapshotService->markStepRunning($steps['VERIFY_INVARIANTS']);
                $verification = $snapshotService->verifyInvariants($systemDate, $run);
                $snapshotService->markStepSucceeded($steps['VERIFY_INVARIANTS'], 1, $verification);

                // Bước 17: Sync AV Allotment To Channel Manager & Chuyển ngày hệ thống
                $currentStepCode = 'ROLL_SYSTEM_DATE';
                $notifyStep(17, 'SYNC_ALLOTMENT', 'Sync AV Allotment To Channel Manager', 99);
                $snapshotService->markStepRunning($steps['ROLL_SYSTEM_DATE']);

                SystemDateRoll::create([
                    'system_date' => $nextDate->startOfDay()->toDateTimeString(),
                    'actual_date' => now()->timezone('Asia/Ho_Chi_Minh')->toDateTimeString(),
                    'shift'       => $shift,
                    'username'    => $username,
                ]);
                $snapshotService->markStepSucceeded($steps['ROLL_SYSTEM_DATE'], 1, ['new_system_date' => $nextDate->toDateString()]);

                // Hoàn tất transaction
                $currentStepCode = 'FINALIZE';
                $snapshotService->markStepSucceeded($steps['FINALIZE'], 1);
            });

            // Sau commit thành công: đánh dấu Run thành công
            $run->update([
                'status'             => 'succeeded',
                'actual_finished_at' => now(),
            ]);

            event(new NightAuditUpdated('completed', 'Chuyển ngày hệ thống thành công sang: ' . $nextDate->toDateString(), [
                'username'    => $username,
                'source_date' => $systemDate->toDateString(),
                'target_date' => $nextDate->toDateString(),
                'run_id'      => $run->id,
                'step_order'  => 18,
                'percent'     => 100,
                'started_at'  => $startedAtMs,
            ]));

            // Dòng 70: ghi nhận khi sang ngày thành công
            $this->logDayCloseStep('* Sang ngày thành công: Từ ngày ' . $systemDate->format('d/m/Y') . ' sang ngày ' . $nextDate->format('d/m/Y')
                . ' - Thời gian ' . now('Asia/Ho_Chi_Minh')->format('d/m/Y H:i') . " - User: {$username}", $request, $systemDate->toDateString());

            return response()->json([
                'success'           => true,
                'run_id'            => $run->id,
                'started_at'        => $startedAtMs,
                'source_date'       => $systemDate->toDateString(),
                'target_date'       => $nextDate->toDateString(),
                'status'            => 'succeeded',
                'message'           => 'Chuyển ngày hệ thống thành công sang ' . $nextDate->toDateString(),
                'steps'             => $run->steps()->get(),
                'skipped_locks'     => $skippedLocks,
                'skipped_snapshots' => [
                    'SP7002' => 'Chưa cấu hình công thức nguồn (Chờ xác nhận logic nghiệp vụ từ khách)',
                    'SP7004' => 'Chưa cấu hình công thức nguồn (Chờ xác nhận mapping service-code từ khách)',
                ],
            ]);

        } catch (\Throwable $e) {
            // Ghi nhận lỗi cho step hiện tại và run bên ngoài transaction
            if (isset($steps[$currentStepCode])) {
                $snapshotService->markStepFailed($steps[$currentStepCode], $e->getMessage());
            }

            $run->update([
                'status'             => 'failed',
                'actual_finished_at' => now(),
                'error_code'         => 'NIGHT_AUDIT_ERROR',
                'error_message'      => $e->getMessage(),
            ]);

            $errorDetails = property_exists($e, 'errorDetails') ? $e->errorDetails : [
                'type'              => 'SYSTEM_ERROR',
                'failed_step'       => $currentStepCode,
                'technical_message' => $e->getMessage(),
                'hint'              => 'Hệ thống đã tự động Rollback 100% dữ liệu về trạng thái an toàn. Vui lòng kiểm tra lại dữ liệu hoặc liên hệ bộ phận kỹ thuật.',
            ];

            event(new NightAuditUpdated('failed', 'Sang ngày thất bại: ' . $e->getMessage(), [
                'username'      => $username,
                'failed_step'   => $currentStepCode,
                'error_message' => $e->getMessage(),
                'error_details' => $errorDetails,
                'rollback_done' => true,
                'started_at'    => $startedAtMs ?? (int) (microtime(true) * 1000),
            ]));

            return response()->json([
                'success'       => false,
                'run_id'        => $run->id,
                'failed_step'   => $currentStepCode,
                'message'       => 'Lỗi khi thực hiện sang ngày tại bước [' . $currentStepCode . ']: ' . $e->getMessage(),
                'error_details' => $errorDetails,
                'rollback_done' => true,
            ], 500);

        } finally {
            \Illuminate\Support\Facades\Cache::forget('night_audit_active_step');
            if ($settings) {
                $settings->update(['is_night_audit_running' => false]);
            }
        }
    }

    /**
     * POST: Gia hạn đêm ở (Extend Stay) cho phòng đang đi [Bug B]
     * POST /api/night-audit/extend-stay
     */
    public function extendStay(Request $request)
    {
        $request->validate([
            'booking_room_id' => 'required|string|exists:booking_rooms,id',
            'nights'          => 'required|integer|min:1|max:30',
            'confirm_overbooking' => 'sometimes|boolean',
        ]);

        $room   = BookingRoom::with('booking')->findOrFail($request->booking_room_id);
        $nights = (int) $request->nights;

        if ($room->isVirtual()) {
            return response()->json(['success' => false, 'code' => 'virtual_room', 'message' => 'Folio phòng ảo không hỗ trợ gia hạn lưu trú.'], 422);
        }

        if ($room->status !== BookingRoom::STATUS_CHECKED_IN) {
            return response()->json(['success' => false, 'message' => 'Chỉ gia hạn được phòng đang ở (In-house).'], 422);
        }

        $oldDeparture = Carbon::parse($room->departure_date);
        $newDeparture = $oldDeparture->copy()->addDays($nights);

        // Dòng 286: gia hạn phải kiểm tra các đêm gia hạn thêm còn dùng được không.
        $availability = app(\App\Services\RoomAvailabilityService::class);
        $oldDepartureStr = $oldDeparture->toDateString();
        $newDepartureStr = $newDeparture->toDateString();
        $arrivalStr = Carbon::parse($room->arrival_date)->toDateString();

        // 1. Số phòng đã gán cho booking khác (hoặc đang bị khóa) trong các đêm gia hạn thêm
        if (!empty($room->room_number)) {
            $conflict = $availability->findRoomNumberConflict(
                (string) $room->room_number,
                $oldDepartureStr,
                $newDepartureStr,
                $room->id,
                $room->booking_id
            );
            if ($conflict) {
                $code = $conflict->booking?->booking_code ?: ('#' . $conflict->booking_id);

                return response()->json([
                    'success' => false,
                    'code'    => 'room_number_conflict',
                    'message' => "Phòng {$room->room_number} đã được đặt cho đăng ký {$code} ("
                        . Carbon::parse($conflict->arrival_date)->format('d/m/Y') . ' - '
                        . Carbon::parse($conflict->departure_date)->format('d/m/Y')
                        . '), không thể gia hạn.',
                ], 422);
            }
            if ($availability->hasBlockingLock((string) $room->room_number, $oldDepartureStr, $newDepartureStr)) {
                return response()->json([
                    'success' => false,
                    'code'    => 'room_locked',
                    'message' => "Phòng {$room->room_number} đang bị khóa (OOO/OOS) trong thời gian gia hạn.",
                ], 422);
            }
        }

        // 2. Loại phòng còn đủ phòng trống các đêm thêm không (AllowOverRoomTypeRoomKind)
        $av = $availability->getAvailabilityAfterAddingNights(
            (int) $room->room_class_id,
            $arrivalStr,
            $newDepartureStr,
            $arrivalStr,
            $oldDepartureStr,
            $room->id
        );
        $allowOver = (string) (HotelConfig::where('name', 'AllowOverRoomTypeRoomKind')->value('value') ?? '0') === '1';
        if ($av !== null && $av < 0) {
            if (!$allowOver) {
                return response()->json([
                    'success' => false,
                    'code'    => 'no_availability',
                    'message' => 'Loại phòng đã hết phòng trống trong thời gian gia hạn, không thể cập nhật. (AV = ' . $av . ')',
                    'av'      => $av,
                ], 422);
            }
            if (!$request->boolean('confirm_overbooking')) {
                return response()->json([
                    'success' => false,
                    'code'    => 'overbooking_confirmation_required',
                    'requires_confirmation' => true,
                    'message' => 'Loại phòng đang bị over (AV = ' . $av . '), bạn có muốn tiếp tục?',
                    'av'      => $av,
                ], 409);
            }
        }

        DB::transaction(function () use ($room, $newDeparture, $nights) {
            // Cập nhật departure_date của phòng thuê
            $room->update([
                'departure_date'        => $newDeparture->toDateString(),
                'actual_departure_date' => $newDeparture->toDateString(),
                'num_of_days'           => $room->num_of_days + $nights,
            ]);

            // Cập nhật booking.departure_date nếu đây là phòng có ngày đi muộn nhất
            $booking = $room->booking;
            if ($booking) {
                $maxDep = $booking->bookingRooms()
                    ->where('status', '!=', 4)
                    ->max('departure_date');
                if ($maxDep && Carbon::parse($maxDep)->gt(Carbon::parse($booking->departure_date))) {
                    $booking->update(['departure_date' => $maxDep]);
                }
            }
        });

        try {
            // Dòng 69: "* Gia hạn phòng: Mã phòng: G0000063 - Phòng 102 - số đêm gia hạn: 3 (Ngày đi 04-09-2026 -> 07-09-2026)"
            $code = \App\Services\ActivityLogService::bookingCode($room->booking_id);
            \App\Services\ActivityLogService::record('Modify', "* Gia hạn phòng: Mã phòng: {$room->id} - Phòng " . ($room->room_number ?: 'Chưa gán')
                . " - số đêm gia hạn: {$nights} (Ngày đi " . $oldDeparture->format('d-m-Y') . ' -> ' . $newDeparture->format('d-m-Y') . ')', [
                'screen' => \App\Support\ActivityScreen::DAY_CLOSE,
                'booking_code' => $code,
                'room_code' => $room->id,
                'target_type' => 'BookingRoom',
                'target_id' => $room->id,
                'target_label' => $code,
            ], $request);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Log extend stay error: ' . $e->getMessage());
        }

        return response()->json([
            'success'        => true,
            'message'        => "Gia hạn thành công {$nights} đêm. Ngày đi mới: " . $newDeparture->toDateString(),
            'departure_date' => $newDeparture->toDateString(),
            'warning'        => ($av !== null && $av < 0)
                ? 'Cảnh báo: số phòng trống của loại phòng đã bị âm (AV = ' . $av . ').'
                : null,
        ]);
    }

    /**
     * Helper: Post tiền phòng cho 1 đêm
     */
    private function postSingleNightCharge($room, $date, $chargeOption, $user, $reason, $isNoshow = false, $forceNotRoomNight = false)
    {
        $booking = $room->booking;
        $primaryGuest = $room->guests()->where('is_primary', 1)->with('guest')->first()
                        ?: $room->guests()->with('guest')->first();
        $guestId   = $primaryGuest?->guest_id;
        $guestName = $primaryGuest?->guest?->full_name ?: ($booking?->booking_name ?: 'Khách lẻ');
        $sendRoomRateToMaster = (bool) ($booking?->is_master_room_rate);
        // Dòng 543 (note 01/12): bill tự động chuyển về master vẫn ghi Guest = tên khách phát sinh của mã phòng thuê 1 (CustomerId1), không lấy tên đăng ký.
        $currentGuestName = $guestName;

        // 1. Xác định giá phòng
        $rate = 0.0;
        $rmService = BookingRoomService::where('booking_room_id', $room->id)
            ->where('service_code', BookingRoomService::CODE_ROOM ?? 'RM')
            ->whereDate('service_date', $date->toDateString())
            ->first();

        // Phản hồi HKT 22/12 + Dòng 371:
        // - Mã giá FOC*/HU* luôn tính 0đ (không rơi xuống base_price/RoomRatePlan/StandardRate).
        // - Giá RM đã setup theo đêm (booking_room_services) được ưu tiên tuyệt đối, kể cả 0đ.
        // - Giá phòng đặt trực tiếp trên booking_rooms (kể cả 0đ cho phòng miễn phí không gắn mã FOC)
        //   được tôn trọng; chỉ fallback base_price -> RoomRatePlan -> StandardRate khi rate thực sự NULL.
        $rateCodeUpper = strtoupper(trim((string) ($room->rate_code ?? '')));
        $isComplimentaryRateCode = str_starts_with($rateCodeUpper, 'FOC')
            || str_starts_with($rateCodeUpper, 'HU');

        $hasExplicitNightRate = false;
        if ($isComplimentaryRateCode) {
            $rate = 0.0;
            $hasExplicitNightRate = true;
        } elseif ($rmService && $rmService->rate !== null) {
            $rate = (float) $rmService->rate;
            $hasExplicitNightRate = true;
        } elseif ($room->rate !== null) {
            $rate = (float) $room->rate;
            $hasExplicitNightRate = true;
        } elseif ((float) $room->base_price > 0) {
            $rate = (float) $room->base_price;
        }

        // Tra cứu giá từ rate code
        if (!$hasExplicitNightRate && $rate <= 0 && !empty($room->rate_code)) {
            $plan = \App\Models\RoomRatePlan::where('RateCode', $room->rate_code)->first();
            if ($plan && is_array($plan->Period)) {
                foreach ($plan->Period as $row) {
                    if (isset($row['roomClassId']) && (string)$row['roomClassId'] === (string)$room->room_class_id) {
                        $rate = (float)($row['price'] ?? 0);
                        if ($rate > 0) break;
                    }
                }
            }
        }

        // Tra cứu giá chuẩn
        if (!$hasExplicitNightRate && $rate <= 0 && !empty($room->room_class_id)) {
            $stdRate = \App\Models\StandardRate::where('room_class_id', $room->room_class_id)->value('room_price');
            if ($stdRate && (float)$stdRate > 0) {
                $rate = (float)$stdRate;
            }
        }

        $totalAmount = $rate;

        // 2. Ăn sáng (chỉ tính nếu không phải noshow và (all_charged hoặc phòng có bao gồm ăn sáng))
        $breakfastAmount = 0;
        $breakfastRate = 0;
        $breakfastAdults = max(1, (int) $room->adults);
        $setting = HotelSetting::first();
        if (!$isNoshow && $room->breakfast) {
            $breakfastRate   = (float)($setting?->breakfast_adult_rate ?? 0);
            $breakfastAmount = $breakfastRate * $breakfastAdults;
        }
        // Dòng 415/480: ăn sáng trẻ em không phụ phí nằm trong tiền phòng -> tách cùng dòng BF.
        $breakfastQuantity = $breakfastAmount > 0 ? $breakfastAdults : 0;
        if (!$isNoshow) {
            $childBreakfast = app(\App\Services\ChildBreakfastService::class)->roomIncludedBreakfast($room, $date);
            $breakfastAmount += $childBreakfast['amount'];
            $breakfastQuantity += $childBreakfast['quantity'];
        }

        $roomService = HotelService::where('code', 'RM')->first();
        $breakfastService = HotelService::where('code', 'BF')->first();
        $roomTaxProfile = HotelService::taxProfile($roomService);
        $breakfastTaxProfile = HotelService::taxProfile($breakfastService);
        $description = $roomService
            ? $roomService->billDescription($room->room_number, 'FO')
            : HotelService::describeForRoom('Dịch vụ phòng nghỉ', $room->room_number);
        // Dòng 540: tiền phòng noshow / late check-in có charge mô tả "Dịch vụ phòng nghỉ noshow 102".
        if ($isNoshow) {
            $description = trim(($roomService?->name ?: 'Dịch vụ phòng nghỉ') . ' noshow ' . ($room->room_number ?: ''));
        }
        $breakfastDescription = $breakfastService
            ? $breakfastService->billDescription($room->room_number, 'FO')
            : HotelService::describeForRoom('Tiền ăn sáng người lớn', $room->room_number);
        $finalReason = $description;

        // 3. Tạo ServiceBill
        $bill = ServiceBill::create([
            'Date'               => $date->startOfDay()->toDateTimeString(),
            'OpenTime'           => now()->format('H:i'),
            'Guest'              => $currentGuestName,
            'DepartmentId'       => 'FO',
            'ServiceId'          => 'RM',
            'DescriptionServive' => $finalReason,
            'Quantity'           => 1,
            'Amount'             => $totalAmount,
            'ServiceCharge'      => $roomTaxProfile['service_charge'],
            'SpecialTax'         => $roomTaxProfile['special_tax'],
            'Tax'                => $roomTaxProfile['tax'],
            'Currency'           => 'VND',
            'Exchange'           => 1,
            'Edit'               => 0,
            'Folio'              => '1',
            'RegisterId1'        => $booking?->id,
            'RentalRoomId1'      => $room->id,
            'CustomerId1'        => $guestId,
            'CompanyId1'         => $booking?->company_id,
            'RegisterID2'        => $booking?->id,
            // Noshow: set RentalRoomId2=null để frontend gom về Master Folio
            // (isMasterBillRecord: bill không có RentalRoomId2 → luôn vào master)
            'RentalRoomId2'      => ($isNoshow || $sendRoomRateToMaster) ? null : $room->id,
            'CustomerId2'        => $sendRoomRateToMaster ? null : $guestId,
            'CompanyId2'         => $booking?->company_id,
            'Username'           => $user,
            'Status'             => 1,
            'Outlet'             => 'FO',
            'Year'               => $date->year,
            'Month'              => $date->month,
            'Day'                => $date->day,
            'CreatedUser'        => $user,
            'CreatedDate'        => now(),
            'CreatedHour'        => now()->format('H:i'),
        ]);

        // 4. Chi tiết ServiceBillDetail
        if ($breakfastAmount > 0) {
            // Dòng RM gốc
            $rmBreakdown = TaxBreakdownService::breakdown($totalAmount, $roomTaxProfile['service_charge'], $roomTaxProfile['special_tax'], $roomTaxProfile['tax']);
            ServiceBillDetail::create([
                'BillServiceId'            => $bill->Ma,
                'Ma'                       => 1,
                'DepartmentId'             => 'FO',
                'ServiceId'                => 'RM',
                'DescriptionServive'       => $description, // Dòng 416: giống mô tả dịch vụ, không dùng lý do post
                'OriginalRate'             => $rmBreakdown['original_rate'],
                'ServiceCharge'            => $roomTaxProfile['service_charge'],
                'SpecialTax'               => $roomTaxProfile['special_tax'],
                'Tax'                      => $roomTaxProfile['tax'],
                'ServiceChargeAmount'      => $rmBreakdown['service_charge_amount'],
                'SpecialTaxAmount'         => $rmBreakdown['special_tax_amount'],
                'TaxAmount'                => $rmBreakdown['tax_amount'],
                'Amount'                   => $totalAmount,
                'Currency'                 => 'VND',
                'Exchange'                 => 1,
                'DetailBillOriginalAmount' => $rmBreakdown['net_total'],
                'OriginalAmount'           => $rmBreakdown['net_total'],
            ]);

            // Dòng BF ăn sáng
            $bfBreakdown = TaxBreakdownService::breakdown($breakfastAmount, $breakfastTaxProfile['service_charge'], $breakfastTaxProfile['special_tax'], $breakfastTaxProfile['tax'], max(1, $breakfastQuantity));
            ServiceBillDetail::create([
                'BillServiceId'            => $bill->Ma,
                'Ma'                       => 2,
                'DepartmentId'             => 'FO',
                'ServiceId'                => 'BF',
                'DescriptionServive'       => $breakfastDescription,
                // SP3001: đơn giá 1 suất × số lượng khách = thành tiền.
                'OriginalRate'             => $bfBreakdown['original_rate'],
                'Quantity'                 => max(1, $breakfastQuantity),
                'ServiceCharge'            => $breakfastTaxProfile['service_charge'],
                'SpecialTax'               => $breakfastTaxProfile['special_tax'],
                'Tax'                      => $breakfastTaxProfile['tax'],
                'ServiceChargeAmount'      => $bfBreakdown['service_charge_amount'],
                'SpecialTaxAmount'         => $bfBreakdown['special_tax_amount'],
                'TaxAmount'                => $bfBreakdown['tax_amount'],
                'Amount'                   => $breakfastAmount,
                'Currency'                 => 'VND',
                'Exchange'                 => 1,
                'DetailBillOriginalAmount' => $bfBreakdown['net_total'],
                'OriginalAmount'           => $bfBreakdown['net_total'],
            ]);

            // Dòng khấu trừ RM
            $rmMinusBreakdown = TaxBreakdownService::breakdown(-$breakfastAmount, $roomTaxProfile['service_charge'], $roomTaxProfile['special_tax'], $roomTaxProfile['tax']);
            ServiceBillDetail::create([
                'BillServiceId'            => $bill->Ma,
                'Ma'                       => 3,
                'DepartmentId'             => 'FO',
                'ServiceId'                => 'RM',
                'DescriptionServive'       => $breakfastDescription, // Dòng 416: RM âm cùng mô tả với BF
                'OriginalRate'             => $rmMinusBreakdown['original_rate'],
                'ServiceCharge'            => $roomTaxProfile['service_charge'],
                'SpecialTax'               => $roomTaxProfile['special_tax'],
                'Tax'                      => $roomTaxProfile['tax'],
                'ServiceChargeAmount'      => $rmMinusBreakdown['service_charge_amount'],
                'SpecialTaxAmount'         => $rmMinusBreakdown['special_tax_amount'],
                'TaxAmount'                => $rmMinusBreakdown['tax_amount'],
                'Amount'                   => -$breakfastAmount,
                'Currency'                 => 'VND',
                'Exchange'                 => 1,
                'DetailBillOriginalAmount' => $rmMinusBreakdown['net_total'],
                'OriginalAmount'           => $rmMinusBreakdown['net_total'],
            ]);
        } else {
            $singleBreakdown = TaxBreakdownService::breakdown($totalAmount, $roomTaxProfile['service_charge'], $roomTaxProfile['special_tax'], $roomTaxProfile['tax']);
            ServiceBillDetail::create([
                'BillServiceId'            => $bill->Ma,
                'Ma'                       => 1,
                'DepartmentId'             => 'FO',
                'ServiceId'                => 'RM',
                'DescriptionServive'       => $description, // Dòng 416: giống mô tả dịch vụ, không dùng lý do post
                'OriginalRate'             => $singleBreakdown['original_rate'],
                'ServiceCharge'            => $roomTaxProfile['service_charge'],
                'SpecialTax'               => $roomTaxProfile['special_tax'],
                'Tax'                      => $roomTaxProfile['tax'],
                'ServiceChargeAmount'      => $singleBreakdown['service_charge_amount'],
                'SpecialTaxAmount'         => $singleBreakdown['special_tax_amount'],
                'TaxAmount'                => $singleBreakdown['tax_amount'],
                'Amount'                   => $totalAmount,
                'Currency'                 => 'VND',
                'Exchange'                 => 1,
                'DetailBillOriginalAmount' => $singleBreakdown['net_total'],
                'OriginalAmount'           => $singleBreakdown['net_total'],
            ]);
        }

        // 5. RoomNightBill
        RoomNightBill::create([
            'bill_id'          => $bill->Ma,
            'adult'            => max(1, (int)$room->adults),
            'child'            => (int)$room->children_qty,
            'is_room_night'    => $forceNotRoomNight ? 0 : $this->roomNightFlag($room, $booking),
            'breakfast_amount' => $breakfastAmount,
            'extrabed_amount'  => (float)($room->extra_bed_rate ?? 0) * (int)($room->extra_bed_qty ?? 0),
            'date'             => $date->toDateString(),
            'room'             => $room->room_number,
            'room_type_id'     => $room->room_class_id,
            'breakfast'        => $breakfastQuantity,
            'extra_bed'        => (int)($room->extra_bed_qty ?? 0),
            'rate_code'        => $room->rate_code,
            'rate'             => $rate,
        ]);

        // 6. Liên kết hoặc tạo trong booking_room_services
        if ($sendRoomRateToMaster) {
            BookingRoomService::where('booking_room_id', $room->id)
                ->where('service_bill_id', $bill->Ma)
                ->delete();
        } else {
            BookingRoomService::updateOrCreate(
                [
                    'booking_room_id' => $room->id,
                    'service_code'    => 'RM',
                    'service_date'    => $date->toDateString(),
                ],
                [
                    'service_name'           => BookingRoomService::catalogName(BookingRoomService::CODE_ROOM, 'Tiền phòng'),
                    'service_bill_id'        => $bill->Ma,
                    'service_bill_detail_no' => 1,
                    'quantity'               => 1,
                    'rate'                   => $rate,
                    'total_amount'           => $totalAmount,
                    'department'             => 'FO',
                    'note'                   => $reason ?: $description,
                    'tax'                    => $roomTaxProfile['tax'],
                    'service_charge'         => $roomTaxProfile['service_charge'],
                    'is_posted'              => 1,
                    'posted_at'              => now(),
                    'created_by'             => $user,
                ]
            );
        }
    }

    /**
     * Helper: Post các dịch vụ tự động đi kèm (Setup trước)
     */
    private function postSetupServiceBill($room, $service, $user, bool $toMaster = false)
    {
        $booking = $room->booking;
        $primaryGuest = $room->guests()->where('is_primary', 1)->with('guest')->first()
                        ?: $room->guests()->with('guest')->first();
        $guestId   = $primaryGuest?->guest_id;
        $guestName = $primaryGuest?->guest?->full_name ?: ($booking?->booking_name ?: 'Khách lẻ');

        $foService = HotelService::where('code', $service->service_code)->first();
        if (!$foService) return;

        $qty         = (float)$service->quantity;
        $rate        = (float)$service->rate;
        $totalAmount = $qty * $rate;
        $description = $this->setupServiceBillDescription($service, $foService, $room->room_number);
        // Dòng 503 (note 3/12): noshow / late check-in tính phí tất cả -> dịch vụ post về master (phòng noshow không hiện trên hóa đơn).
        $isRoomFolio = !$toMaster && (int) $service->is_room === 1;

        $bill = ServiceBill::create([
            'Date'               => Carbon::parse($service->service_date)->startOfDay()->toDateTimeString(),
            'OpenTime'           => now()->format('H:i'),
            'Guest'              => $guestName,
            'DepartmentId'       => 'FO',
            'ServiceId'          => $foService->code,
            'DescriptionServive' => $description,
            'Quantity'           => $qty,
            'Amount'             => $totalAmount,
            'ServiceCharge'      => (float)($foService->service_charge ?? 0),
            'SpecialTax'         => (float)($foService->special_tax ?? 0),
            'Tax'                => (float)($foService->tax ?? 0),
            'Currency'           => 'VND',
            'Exchange'           => 1,
            'Edit'               => 0,
            'Folio'              => (string)$service->folio,
            'RegisterId1'        => $booking?->id,
            'RentalRoomId1'      => $room->id,
            'CustomerId1'        => $guestId,
            'RegisterID2'        => $booking?->id,
            'RentalRoomId2'      => $isRoomFolio ? $room->id : null,
            'CustomerId2'        => $isRoomFolio ? $guestId : null,
            'CompanyId2'         => $booking?->company_id,
            'Username'           => $user,
            'Status'             => 1,
            'Outlet'             => 'FO',
            'Year'               => Carbon::parse($service->service_date)->year,
            'Month'              => Carbon::parse($service->service_date)->month,
            'Day'                => Carbon::parse($service->service_date)->day,
            'CreatedUser'        => $user,
            'CreatedDate'        => now(),
            'CreatedHour'        => now()->format('H:i'),
        ]);

        $bd = TaxBreakdownService::breakdown($totalAmount, (float)($foService->service_charge ?? 0), (float)($foService->special_tax ?? 0), (float)($foService->tax ?? 0), $qty);
        ServiceBillDetail::create([
            'BillServiceId'            => $bill->Ma,
            'Ma'                       => 1,
            'DepartmentId'             => 'FO',
            'ServiceId'                => $foService->code,
            'DescriptionServive'       => $description,
            'OriginalRate'             => $bd['original_rate'],
            'Quantity'                 => $qty,
            'ServiceCharge'            => (float)($foService->service_charge ?? 0),
            'SpecialTax'               => (float)($foService->special_tax ?? 0),
            'Tax'                      => (float)($foService->tax ?? 0),
            'ServiceChargeAmount'      => $bd['service_charge_amount'],
            'SpecialTaxAmount'         => $bd['special_tax_amount'],
            'TaxAmount'                => $bd['tax_amount'],
            'Amount'                   => $totalAmount,
            'Currency'                 => 'VND',
            'Exchange'                 => 1,
            'DetailBillOriginalAmount' => $bd['net_total'],
            'OriginalAmount'           => $bd['net_total'],
        ]);

        $service->update([
            'service_bill_id'        => $bill->Ma,
            'service_bill_detail_no' => 1,
            'department'             => 'FO',
            'tax'                    => (float)($foService->tax ?? 0),
            'service_charge'         => (float)($foService->service_charge ?? 0),
            'is_posted'              => 1,
            'posted_at'              => now(),
        ]);
    }

    private function setupServiceBillDescription(
        BookingRoomService $service,
        HotelService $hotelService,
        ?string $roomNumber
    ): string {
        $childBreakfastCode = (string) (HotelConfig::where('name', 'Booking_BFChildSetServiceId')->value('value')
            ?: BookingRoomService::CODE_BF_CHILD);
        $note = trim((string) $service->note);

        if (strcasecmp((string) $service->service_code, $childBreakfastCode) === 0 && $note !== '') {
            return preg_replace(
                '/^Phụ thu ăn sáng trẻ em\s*:\s*/iu',
                'Phụ thu ăn sáng trẻ em - ',
                $note
            ) ?: $note;
        }

        return $hotelService->billDescription($roomNumber, 'FO');
    }

    /**
     * Day-use revenue is always posted, but occupancy is controlled by the
     * legacy IsRoomNightRoomDayUse setting. Late check-in rows keep is_day_use
     * false, so equal dates alone never flip this flag.
     */
    private function roomNightFlag(?BookingRoom $room, ?Booking $booking = null): int
    {
        $isDayUse = (bool) ($room?->is_day_use ?? false)
            || (bool) ($booking?->is_day_use ?? false);
        if (!$isDayUse) {
            return 1;
        }

        $raw = strtolower(trim((string) (HotelConfig::whereRaw('LOWER(name) = ?', ['isroomnightroomdayuse'])->value('value') ?? '0')));

        return in_array($raw, ['1', 'true', 'yes'], true) ? 1 : 0;
    }
}
