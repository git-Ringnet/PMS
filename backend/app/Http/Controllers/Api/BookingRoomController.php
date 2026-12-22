<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\BookingRoom;
use App\Models\BookingCancelLog;
use App\Models\BookingRoomService;
use App\Models\HotelConfig;
use App\Models\Room;
use App\Models\RoomLock;
use App\Models\RoomDoNotMoveLock;
use App\Models\SystemDateRoll;
use App\Models\BookingRoomGuest;
use App\Models\Guest;
use App\Models\BookingChild;
use App\Services\RoomAvailabilityService;
use App\Services\RoomAssignmentService;
use App\Services\BookingStatusSyncService;
use App\Services\RegistrationStatusMapper;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Support\ModuleCode;
use Illuminate\Support\Facades\DB;

class BookingRoomController extends Controller
{
    public function __construct(
        protected RoomAvailabilityService $avService,
        protected RoomAssignmentService $roomAssignmentService,
        protected BookingStatusSyncService $bookingStatusSyncService,
        protected \App\Services\BookingRoomLifecycleService $bookingRoomLifecycleService,
    ) {}

    // =========================================
    // HELPER: get AllowOverRoomTypeRoomKind config
    // =========================================
    private function allowOverAV(): bool
    {
        $cfg = HotelConfig::where('name', 'AllowOverRoomTypeRoomKind')->first();
        return $cfg && $cfg->value == '1';
    }

    private function allowInputOverAV(): bool
    {
        $cfg = HotelConfig::where('name', 'AllowInputOverAV')->first();
        return $cfg && $cfg->value == '1';
    }

    // =========================================
    // GET: Danh sách phòng trong một booking
    // GET /bookings/{bookingId}/rooms
    // =========================================
    public function index($bookingId)
    {
        $booking = Booking::findOrFail($bookingId);
        $rooms   = $booking->bookingRooms()
            ->with(['roomClass', 'originalRoomClass', 'room', 'specialRequests.specialRequest'])
            ->get();

        $moveService = app(\App\Services\BookingRoomMoveService::class);
        $rooms->each(function (BookingRoom $room) use ($moveService): void {
            $room->setAttribute('move_history_bills', $moveService->postedHistoryBills($room));
        });

        return response()->json(['success' => true, 'data' => $rooms]);
    }

    // =========================================
    // POST: Thêm phòng vào booking (Epic 1 sub-flow)
    // POST /bookings/{bookingId}/rooms
    // =========================================
    public function store(Request $request, $bookingId)
    {
        $booking = Booking::findOrFail($bookingId);

        if ($booking->is_service_only) {
            return response()->json([
                'success' => false,
                'code' => 'service_only_folio',
                'message' => 'Không thể thêm phòng lưu trú vào folio dịch vụ.',
            ], 422);
        }

        // Không cho thêm phòng vào booking đã checkout/deleted
        if (in_array($booking->status, [Booking::STATUS_CHECKOUT, Booking::STATUS_DELETED])) {
            return response()->json(['success' => false, 'message' => 'Booking đã đóng, không thể thêm phòng.'], 422);
        }

        $validated = $request->validate([
            'room_class_id'   => 'required|exists:room_classes,id',
            'arrival_date'    => 'required|date',
            'departure_date'  => 'required|date|after_or_equal:arrival_date',
            'rate'            => 'required|numeric|min:0',
            'adults'          => 'nullable|integer|min:1',
            'children'        => 'nullable|integer|min:0',
            'babies'          => 'nullable|integer|min:0',
            'guest_name'      => 'nullable|string|max:100',
            'extra_bed_qty'   => 'nullable|integer|min:0',
            'extra_bed_rate'  => 'nullable|numeric|min:0',
            'arrival_time'    => 'nullable|date_format:H:i',
            'departure_time'  => 'nullable|date_format:H:i',
            'note'            => 'nullable|string',
            'room_number'     => 'nullable|string|exists:rooms,room_number',
            'breakfast'       => 'nullable|boolean',
            'is_day_use'      => 'nullable|boolean',
        ]);

        $isDayUse = (bool) $booking->is_day_use
            || (bool) ($validated['is_day_use'] ?? false)
            // This endpoint creates a new room row, so a same-day period is
            // an explicit day-use request. Late check-in only updates rows.
            || ($validated['arrival_date'] === $validated['departure_date']);
        if (!$isDayUse && $validated['departure_date'] === $validated['arrival_date']) {
            return response()->json([
                'success' => false,
                'message' => 'Ngày đi phải sau ngày đến đối với phòng ở qua đêm thông thường.',
            ], 422);
        }

        $systemDate = $this->avService->getSystemDate();

        // Validate: arrival_date >= system_date
        if (Carbon::parse($validated['arrival_date'])->lt($systemDate)) {
            return response()->json([
                'success' => false,
                'message' => 'Ngày đến không được nhỏ hơn ngày hệ thống (' . $systemDate->toDateString() . ').',
            ], 422);
        }

        // Validate: ngày phòng nằm trong khoảng booking header
        if ($validated['arrival_date'] < $booking->arrival_date->toDateString()
            || $validated['departure_date'] > $booking->departure_date->toDateString()) {
            return response()->json([
                'success' => false,
                'message' => 'Ngày phòng phải nằm trong khoảng ngày của booking (' . $booking->arrival_date->toDateString() . ' – ' . $booking->departure_date->toDateString() . ').',
            ], 422);
        }

        // Validate AV
        $av = $this->avService->getAvailability(
            $validated['room_class_id'],
            $validated['arrival_date'],
            $validated['departure_date']
        );

        if ($av <= 0 && (!$this->allowOverAV() || !$this->allowInputOverAV())) {
            return response()->json([
                'success' => false,
                'message' => 'Không còn phòng trống cho loại phòng này trong khoảng ngày đã chọn. (AV = ' . $av . ')',
                'av'      => $av,
            ], 422);
        }

        // Kiểm tra số phòng vật lý có bị trùng không (nếu gán ngay)
        if (!empty($validated['room_number'])) {
            $occupied = $this->avService->isRoomNumberOccupied(
                $validated['room_number'],
                $validated['arrival_date'],
                $validated['departure_date']
            );
            if ($occupied) {
                return response()->json([
                    'success' => false,
                    'message' => 'Số phòng ' . $validated['room_number'] . ' đã được gán cho booking khác trong cùng khoảng thời gian.',
                ], 422);
            }
        }

        $validated['booking_id']              = $bookingId;
        $validated['is_day_use']              = $isDayUse;
        $validated['original_room_class_id']  = $validated['room_class_id']; // Lưu LP khởi tạo
        $validated['status']                  = BookingRoom::STATUS_BOOKED;
        $validated['created_by']              = Auth::user()?->username ?? 'system';

        $bookingRoom = BookingRoom::create($validated);

        // Thêm khách chính (guest_name)
        $roomGuestName = trim($validated['guest_name'] ?? '');
        if (empty($roomGuestName)) {
            $roomGuestName = 'Guest 1';
        }
        $guest = \App\Models\Guest::create([
            'full_name' => $roomGuestName,
            'title' => 'Mr.',
            'nationality_code' => 'VN',
            'guest_status' => \App\Models\Guest::STATUS_ACTIVE,
        ]);
        \App\Models\BookingRoomGuest::create([
            'booking_room_id' => $bookingRoom->id,
            'guest_id' => $guest->id,
            'is_primary' => 1,
        ]);

        // Thêm trẻ em / em bé
        $numChildren = (int)($validated['children'] ?? 0);
        for ($c = 0; $c < $numChildren; $c++) {
            $child = \App\Models\BookingChild::create([
                'booking_id' => $booking->id,
                'booking_room_id' => $bookingRoom->id,
                'full_name' => 'Child ' . ($c + 1),
                'age_group' => 'child',
            ]);
            $this->createChildBreakfastDetails($child, $bookingRoom);
        }

        $numBabies = (int)($validated['babies'] ?? 0);
        for ($b = 0; $b < $numBabies; $b++) {
            $baby = \App\Models\BookingChild::create([
                'booking_id' => $booking->id,
                'booking_room_id' => $bookingRoom->id,
                'full_name' => 'Baby ' . ($b + 1),
                'age_group' => 'baby',
            ]);
            $this->createChildBreakfastDetails($baby, $bookingRoom);
        }

        // Nếu có extra bed -> auto-insert dịch vụ EB theo từng ngày
        if (!empty($validated['extra_bed_qty']) && $validated['extra_bed_qty'] > 0) {
            $this->upsertExtraBedServices($bookingRoom);
        }

        $bookingRoom->load(['roomClass', 'originalRoomClass', 'room']);

        $warning = ($av <= 0 && $this->allowOverAV())
            ? 'Cảnh báo: Số phòng trống đã âm (' . $av . '). Vẫn lưu theo cấu hình hệ thống.'
            : null;

        return response()->json([
            'success' => true,
            'data'    => $bookingRoom,
            'message' => 'Thêm phòng thành công!' . ($warning ? ' ' . $warning : ''),
            'warning' => $warning,
        ], 201);
    }

    // =========================================
    // PUT: Cập nhật một phòng trong booking (Epic 2 — single room update)
    // PUT /bookings/{bookingId}/rooms/{roomId}
    // =========================================
    public function update(Request $request, $bookingId, $roomId)
    {
        $bookingRoom = BookingRoom::where('booking_id', $bookingId)->findOrFail($roomId);

        if ($bookingRoom->isVirtual()) {
            return response()->json(['success' => false, 'code' => 'virtual_room', 'message' => 'Không thể sửa dữ liệu lưu trú trên folio phòng ảo.'], 422);
        }

        if ($bookingRoom->status === BookingRoom::STATUS_CANCELLED) {
            return response()->json(['success' => false, 'message' => 'Phòng đã hủy, không thể sửa.'], 422);
        }
        if ($bookingRoom->status === BookingRoom::STATUS_CHECKED_OUT) {
            return response()->json(['success' => false, 'message' => 'Phòng đã checkout, không thể sửa.'], 422);
        }

        // Khóa chuyển phòng Do Not Move
        if ($bookingRoom->is_do_not_move) {
            if (
                ($request->has('room_number') && $request->room_number !== $bookingRoom->room_number) ||
                ($request->has('room_class_id') && (int)$request->room_class_id !== (int)$bookingRoom->room_class_id) ||
                ($request->has('arrival_date') && $request->arrival_date !== $bookingRoom->arrival_date->toDateString()) ||
                ($request->has('departure_date') && $request->departure_date !== $bookingRoom->departure_date->toDateString())
            ) {
                return response()->json([
                    'success' => false,
                    'message' => 'Phòng này đang bị khóa chuyển phòng (Do Not Move). Vui lòng mở khóa trước.'
                ], 422);
            }
        }

        // Dòng 540 (note 26/11): đăng ký có tình trạng không ảnh hưởng phòng (is_availability = 0, vd Waiting)
        // không được xếp/chuyển số phòng (Kế hoạch phòng kéo thả gọi API này). Bỏ số phòng vẫn được.
        if ($request->filled('room_number')
            && (string) $request->room_number !== (string) $bookingRoom->room_number
            && $bookingRoom->status !== BookingRoom::STATUS_CHECKED_IN) {
            $registrationStatusId = \App\Models\Booking::whereKey($bookingRoom->booking_id)->value('registration_status_id');
            $registration = $registrationStatusId !== null
                ? \App\Models\RegistrationStatus::where('booking_status_id', (int) $registrationStatusId)->first()
                : null;
            if ($registration && !$registration->is_availability) {
                return response()->json([
                    'success' => false,
                    'message' => "Đăng ký có tình trạng {$registration->name} không giữ phòng, không được xếp số phòng.",
                ], 422);
            }
        }

        $isInhouse = $bookingRoom->status === BookingRoom::STATUS_CHECKED_IN;
        $oldRoomAttributes = $bookingRoom->getAttributes();
        $oldBookingAttributes = \App\Models\Booking::find($bookingRoom->booking_id)?->getRawOriginal() ?? [];

        // Rule Epic 2: phòng inhouse chỉ cho sửa ngày đi, giờ đi, giá và số phòng (chuyển phòng)
        if ($isInhouse) {
            $validated = $request->validate([
                'arrival_date'    => 'nullable|date',
                'departure_date'  => 'nullable|date',
                'departure_time'  => 'nullable|date_format:H:i',
                'rate'            => 'nullable|numeric|min:0',
                'extra_bed_qty'   => 'nullable|integer|min:0',
                'extra_bed_rate'  => 'nullable|numeric|min:0',
                'note'            => 'nullable|string',
                'reason'          => 'nullable|string|max:500',
                'guest_name'      => 'nullable|string|max:100',
                'room_number'     => 'nullable|string',
                'confirm_overbooking' => 'nullable|boolean',
                'breakfast'       => 'nullable|boolean',
                'is_day_use'      => 'nullable|boolean',
            ]);
        } else {
            $validated = $request->validate([
                'room_class_id'   => 'sometimes|exists:room_classes,id',
                'arrival_date'    => 'sometimes|date',
                'departure_date'  => 'sometimes|date',
                'arrival_time'    => 'nullable|date_format:H:i',
                'departure_time'  => 'nullable|date_format:H:i',
                'rate'            => 'nullable|numeric|min:0',
                'adults'          => 'nullable|integer|min:1',
                'children'        => 'nullable|integer|min:0',
                'babies'          => 'nullable|integer|min:0',
                'guest_name'      => 'nullable|string|max:100',
                'extra_bed_qty'   => 'nullable|integer|min:0',
                'extra_bed_rate'  => 'nullable|numeric|min:0',
                'note'            => 'nullable|string',
                'room_number'     => 'nullable|string',
                'confirm_overbooking' => 'nullable|boolean',
                'breakfast'       => 'nullable|boolean',
                'is_day_use'      => 'nullable|boolean',
            ]);
        }

        $systemDate   = $this->avService->getSystemDate();
        $arrivalDate  = $validated['arrival_date'] ?? $bookingRoom->arrival_date->toDateString();
        $departureDate = $validated['departure_date'] ?? $bookingRoom->departure_date->toDateString();
        $roomClassId  = $validated['room_class_id'] ?? $bookingRoom->room_class_id;
        $confirmOverbooking = (bool) ($validated['confirm_overbooking'] ?? false);
        unset($validated['confirm_overbooking']);

        $roomNumberChanged = array_key_exists('room_number', $validated)
            && (string) $validated['room_number'] !== (string) $bookingRoom->room_number;
        $targetPhysicalRoom = null;

        if ($roomNumberChanged && filled($validated['room_number'])) {
            $targetPhysicalRoom = Room::query()
                ->physical()
                ->where('room_number', $validated['room_number'])
                ->first();

            if (!$targetPhysicalRoom) {
                return response()->json([
                    'success' => false,
                    'message' => 'Chỉ được chuyển sang phòng vật lý đang tồn tại.',
                ], 422);
            }

            if (!$isInhouse) {
                if (
                    array_key_exists('room_class_id', $validated)
                    && (int) $validated['room_class_id'] !== (int) $targetPhysicalRoom->room_class_id
                ) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Loại phòng gửi lên không khớp với phòng đích.',
                    ], 422);
                }

                // Phòng vật lý là nguồn xác thực loại phòng khi kéo thả.
                $validated['room_class_id'] = (int) $targetPhysicalRoom->room_class_id;
                $roomClassId = (int) $targetPhysicalRoom->room_class_id;
            }
        }

        $roomClassChanged = (int) $roomClassId !== (int) $bookingRoom->room_class_id;

        $parentArrival = $bookingRoom->booking->arrival_date->toDateString();
        $parentDeparture = $bookingRoom->booking->departure_date->toDateString();

        if ($arrivalDate < $parentArrival || $departureDate > $parentDeparture) {
            return response()->json([
                'success' => false,
                'message' => "Thời gian ở của phòng phải nằm trong khoảng thời gian của booking (từ {$parentArrival} đến {$parentDeparture}).",
            ], 422);
        }

        $isDayUse = filter_var($request->has('is_day_use') ? $request->input('is_day_use') : $bookingRoom->is_day_use, FILTER_VALIDATE_BOOLEAN);
        if ($isInhouse && $isDayUse && Carbon::parse($arrivalDate)->toDateString() < $systemDate->toDateString()) {
            return response()->json([
                'success' => false,
                'message' => 'Phòng đã lưu trú từ ngày trước không thể chuyển sang day-use.',
            ], 422);
        }
        if ($isDayUse && array_key_exists('departure_date', $validated) && $departureDate !== $arrivalDate) {
            return response()->json([
                'success' => false,
                'message' => 'Phòng day-use không thể chỉnh ngày đi khi đang bật theo giờ.',
            ], 422);
        }
        // Dòng 294 (note 27/10): phòng có ngày đến = ngày đi (không day-use) là hợp lệ; chỉ chặn khi
        // người dùng đổi ngày / cờ day-use để tạo ra giai đoạn này, không chặn khi chỉ đổi số phòng, giá...
        $stayShapeChanged = $arrivalDate !== $bookingRoom->arrival_date->toDateString()
            || $departureDate !== $bookingRoom->departure_date->toDateString()
            || $isDayUse !== (bool) $bookingRoom->is_day_use;
        if (!$isDayUse && $departureDate === $arrivalDate && $stayShapeChanged) {
            return response()->json([
                'success' => false,
                'message' => 'Ngày đi phải sau ngày đến đối với phòng ở qua đêm thông thường.',
            ], 422);
        }

        // Validate AV nếu thay đổi ngày hoặc loại phòng. Khi chuyển khác loại,
        // booking nguồn không thuộc loại đích nên phải trừ thêm một phòng dự kiến.
        $wouldCauseOverbooking = false;
        $projectedAv = null;
        if (isset($validated['arrival_date']) || isset($validated['departure_date']) || $roomClassChanged) {
            $requiresAdditionalTargetSlot = !$isInhouse && $roomClassChanged;
            $av = $this->avService->getAvailability(
                $roomClassId,
                $arrivalDate,
                $departureDate,
                $requiresAdditionalTargetSlot ? null : $roomId
            );
            $projectedAv = $requiresAdditionalTargetSlot ? $av - 1 : $av;
            if (!$roomClassChanged && $arrivalDate !== $departureDate) {
                // Cùng loại phòng: chỉ các đêm MỚI thêm vào cần thêm 1 phòng; rút ngắn / giữ nguyên không bị over.
                $projectedAv = $this->avService->getAvailabilityAfterAddingNights(
                    (int) $roomClassId,
                    $arrivalDate,
                    $departureDate,
                    $bookingRoom->arrival_date->toDateString(),
                    $bookingRoom->departure_date->toDateString(),
                    $roomId
                ) ?? 0;
            }
            $wouldCauseOverbooking = $projectedAv < 0;

            if ($wouldCauseOverbooking && !$this->allowOverAV()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Không đủ phòng trống sau khi cập nhật. (AV = ' . $projectedAv . ')',
                    'av'      => $projectedAv,
                ], 422);
            }

            if ($wouldCauseOverbooking && $requiresAdditionalTargetSlot && !$confirmOverbooking) {
                return response()->json([
                    'success' => false,
                    'code' => 'overbooking_confirmation_required',
                    'message' => 'Chuyển sang loại phòng đích sẽ làm âm phòng trống (AV = ' . $projectedAv . '). Bạn có muốn tiếp tục?',
                    'av' => $projectedAv,
                ], 409);
            }
        }

        // Số phòng vật lý trùng lịch
        $targetRoomNumber = $validated['room_number'] ?? $bookingRoom->room_number;
        if (!empty($targetRoomNumber)) {
            $datesChanged = (isset($validated['arrival_date']) && $validated['arrival_date'] !== $bookingRoom->arrival_date->toDateString())
                || (isset($validated['departure_date']) && $validated['departure_date'] !== $bookingRoom->departure_date->toDateString());
            if ($datesChanged || $roomNumberChanged) {
                if ($this->avService->isRoomNumberOccupied($targetRoomNumber, $arrivalDate, $departureDate, $roomId, $bookingId)) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Số phòng ' . $targetRoomNumber . ' đã được gán cho booking khác trong cùng khoảng thời gian.',
                    ], 422);
                }
            }
        }

        $currentUser = Auth::user()?->username ?? 'system';
        $validated['updated_by'] = $currentUser;
        if (array_key_exists('rate', $validated) && $validated['rate'] !== null) {
            // Legacy booking-room pricing keeps the entered rate and its
            // base/original value together so later recalculation does not
            // silently fall back to the old price.
            $validated['base_price'] = $validated['rate'];
        }

        if ($isInhouse && isset($validated['room_number']) && $validated['room_number'] !== $bookingRoom->room_number) {
            $newRoomNumber = $validated['room_number'];
            unset($validated['room_number']);
            
            DB::beginTransaction();
            try {
                $newRoom = $bookingRoom->moveToRoom($newRoomNumber, $systemDate->toDateString(), $currentUser, $validated['reason'] ?? null);
                $newRoom->update($validated);
                DB::commit();
                
                $bookingRoom = $newRoom;
            } catch (\Exception $e) {
                DB::rollBack();
                return response()->json(['success' => false, 'message' => 'Lỗi khi chuyển phòng: ' . $e->getMessage()], 500);
            }
        } else {
            $bookingRoom->update($validated);
            // Dòng 417: đổi tình trạng ăn sáng của phòng thì chi tiết ăn sáng của trẻ đổi theo.
            if ($bookingRoom->wasChanged('breakfast')) {
                app(\App\Services\ChildBreakfastService::class)->syncRoomBreakfast($bookingRoom, (bool) $bookingRoom->breakfast);
            }
        }

        // Cập nhật khách chính (guest_name) — chỉ thao tác trên khách đang lưu trú/đang đặt, tránh sửa/tạo trùng khách đã out/hủy/chuyển.
        if ($request->has('guest_name') && in_array((int) $bookingRoom->status, [BookingRoom::STATUS_BOOKED, BookingRoom::STATUS_CHECKED_IN], true)) {
            $roomGuestName = trim($request->guest_name);
            if (!empty($roomGuestName)) {
                $inactiveGuestStatuses = array_merge(BookingRoomGuest::LEFT_STATUSES, [BookingRoomGuest::STATUS_NOSHOW]);
                $primaryGuestRelation = $bookingRoom->guests()
                    ->where('is_primary', 1)
                    ->whereNotIn('status', $inactiveGuestStatuses)
                    ->first();
                if (!$primaryGuestRelation) {
                    $primaryGuestRelation = $bookingRoom->guests()
                        ->whereNotIn('status', $inactiveGuestStatuses)
                        ->orderBy('id')
                        ->first();
                    if ($primaryGuestRelation) {
                        $bookingRoom->guests()
                            ->whereIn('status', $inactiveGuestStatuses)
                            ->where('is_primary', true)
                            ->update(['is_primary' => false]);
                        $primaryGuestRelation->update(['is_primary' => 1]);
                    }
                }
                if ($primaryGuestRelation && $primaryGuestRelation->guest) {
                    $primaryGuestRelation->guest->update(['full_name' => $roomGuestName]);
                } else {
                    $bookingRoom->guests()
                        ->whereIn('status', $inactiveGuestStatuses)
                        ->where('is_primary', true)
                        ->update(['is_primary' => false]);
                    $guest = \App\Models\Guest::create([
                        'full_name' => $roomGuestName,
                        'guest_status' => \App\Models\Guest::STATUS_ACTIVE,
                    ]);
                    \App\Models\BookingRoomGuest::create([
                        'booking_room_id' => $bookingRoom->id,
                        'guest_id' => $guest->id,
                        'is_primary' => 1,
                        'status' => $bookingRoom->status,
                    ]);
                }
            }
        }

        // Cập nhật số lượng children & babies cho phòng chưa check-in:
        // Tăng: chỉ tạo thêm trẻ mới; Giảm: chỉ xóa trẻ có mã lớn nhất
        if (!$isInhouse) {
            if ($request->has('children') || $request->has('children_qty')) {
                $targetChildren = (int) ($request->children ?? $request->children_qty);
                $this->syncRoomChildCount($bookingRoom, 'child', $targetChildren, 'Child');
            }

            if ($request->has('babies')) {
                $targetBabies = (int) $request->babies;
                $this->syncRoomChildCount($bookingRoom, 'baby', $targetBabies, 'Baby');
            }
        }

        // Sync extra bed services nếu có thay đổi EB
        if (isset($validated['extra_bed_qty']) || isset($validated['extra_bed_rate'])) {
            $this->upsertExtraBedServices($bookingRoom->fresh());
        }

        // All room-date entry points must keep projected RM/EB and child
        // breakfast rows aligned with the new stay period. Posted rows remain
        // immutable inside the lifecycle service.
        $stayPeriodChanged = array_key_exists('arrival_date', $validated)
            || array_key_exists('departure_date', $validated)
            || array_key_exists('is_day_use', $validated);
        $this->bookingRoomLifecycleService->synchronize(
            $bookingRoom->fresh(),
            false,
            $stayPeriodChanged,
            $stayPeriodChanged,
        );

        // Sync header booking nếu ngày phòng vượt ra ngoài header
        $this->syncBookingHeaderDates($bookingRoom->booking);

        $bookingRoom->load(['roomClass', 'room']);

        $warning = ($wouldCauseOverbooking && $this->allowOverAV())
            ? 'Cảnh báo: Số phòng trống của loại phòng đã bị âm (AV = ' . $projectedAv . '). Vẫn ghi nhận lưu theo cấu hình hệ thống.'
            : null;

        try {
            \App\Services\ActivityLogService::logBookingRoomUpdated($bookingRoom, $oldRoomAttributes ?? [], $bookingRoom->fresh()->getAttributes(), $request, $oldBookingAttributes);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Log BookingRoom update error: ' . $e->getMessage());
        }

        return response()->json([
            'success' => true,
            'data'    => $bookingRoom,
            'message' => 'Cập nhật phòng thành công!' . ($warning ? ' ' . $warning : ''),
            'warning' => $warning,
        ]);
    }

    // =========================================
    public function bulkUpdate(Request $request, $bookingId)
    {
        \Log::info('bulkUpdate payload: ' . json_encode($request->all()) . ' bookingId: ' . $bookingId);
        $booking = Booking::findOrFail($bookingId);
        if ($booking->is_service_only) {
            return response()->json([
                'success' => false,
                'code' => 'service_only_folio',
                'message' => 'Không thể cập nhật ngày hoặc thông tin phòng lưu trú trên folio dịch vụ.',
            ], 422);
        }
        $request->validate([
            'room_ids'            => 'required|array|min:1',
            'room_ids.*'          => 'string',
            'arrival_date'        => 'nullable|date',
            'arrival_time'        => 'nullable|string',
            'departure_date'      => 'nullable|date',
            'departure_time'      => 'nullable|string',
            'rate'                => 'nullable|numeric|min:0',
            'adults'              => 'nullable|integer|min:1',
            'children_qty'        => 'nullable|integer|min:0',
            'extra_bed_qty'       => 'nullable|integer|min:0',
            'extra_bed_rate'      => 'nullable|numeric|min:0',
            'confirm_overbooking' => 'nullable|boolean',
        ]);

        $rooms = BookingRoom::where('booking_id', $bookingId)
            ->whereIn('id', $request->room_ids)
            ->get();

        $currentUser = Auth::user();
        $branchId = $request->attributes->get('_branch_id') ?? $currentUser?->primary_branch_id;
        $currentModule = ModuleCode::rule($request->input('current_module', ModuleCode::RESERVATION));
        $roleConfig = app(\App\Services\CheckoutRoleConfigService::class);
        $hasFoEditPermission = $currentUser?->hasPermission('fo.booking.edit', $branchId) ?? false;
        $hasFoEntryPermission = $currentUser?->hasPermission('fo.frontdesk.view', $branchId) ?? false;
        $canUseFrontDeskContext = $hasFoEditPermission && $hasFoEntryPermission;
        if ($currentModule === ModuleCode::FRONTDESK && !$canUseFrontDeskContext) {
            return response()->json(['success' => false, 'message' => 'Bạn không có quyền cập nhật phòng tại Lễ tân.'], 403);
        }
        $saleMayEditInhouseRateDeparture = $currentModule === ModuleCode::RESERVATION
            && $roleConfig->allowSaleInhouseRateDeparture($branchId);
        $canEditInhouseRateDeparture = $currentModule === ModuleCode::FRONTDESK
            ? $canUseFrontDeskContext
            : $saleMayEditInhouseRateDeparture;

        $hasInhouseSelection = $rooms->contains(fn (BookingRoom $room): bool =>
            (int) $room->status === BookingRoom::STATUS_CHECKED_IN
        );
        $fieldWasSubmitted = fn (string $field): bool => $request->input($field) !== null && $request->input($field) !== '';
        $rateDepartureFieldsSubmitted = collect(['rate', 'departure_date', 'departure_time'])
            ->contains($fieldWasSubmitted);
        if ($currentModule === ModuleCode::HOUSEKEEPING && $hasInhouseSelection) {
            $inhouseRestrictedFields = collect([
                'rate', 'departure_date', 'departure_time', 'arrival_date', 'arrival_time',
                'adults', 'children_qty', 'extra_bed_qty', 'extra_bed_rate',
            ])->filter($fieldWasSubmitted);
            if ($inhouseRestrictedFields->isNotEmpty()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Housekeeping không thể cập nhật thông tin booking room đang Inhouse.',
                    'fields' => $inhouseRestrictedFields->values(),
                ], 403);
            }
        }
        if ($currentModule === ModuleCode::RESERVATION && $hasInhouseSelection) {
            $unsupportedInhouseFields = collect([
                'arrival_date', 'arrival_time', 'adults', 'children_qty', 'extra_bed_qty', 'extra_bed_rate',
            ])->filter($fieldWasSubmitted);
            if ($unsupportedInhouseFields->isNotEmpty()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Sale chỉ được cập nhật giá, ngày đi và giờ đi của phòng đang ở theo cấu hình.',
                    'fields' => $unsupportedInhouseFields->values(),
                ], 422);
            }

            if ($rateDepartureFieldsSubmitted && !$saleMayEditInhouseRateDeparture) {
                return response()->json([
                    'success' => false,
                    'message' => 'Cấu hình hiện tại không cho phép Sale cập nhật giá hoặc ngày đi của phòng đang ở.',
                ], 403);
            }
        }

        $errors  = [];
        $updated = [];

        $sysDateStr = $this->avService->getSystemDate()->toDateString();
        $allowOver = $this->allowOverAV();

        // Rows updated together are checked against each other with their
        // new dates, not against their old dates in the database.
        $requestedRoomIds = $rooms->pluck('id')->map(fn ($id) => (string) $id)->all();
        $plannedPeriods = [];
        foreach ($rooms as $plannedRoom) {
            if (in_array($plannedRoom->status, [BookingRoom::STATUS_CANCELLED, BookingRoom::STATUS_CHECKED_OUT, BookingRoom::STATUS_MOVED])
                || !filled($plannedRoom->room_number)) {
                continue;
            }
            $plannedArrival = (int) $plannedRoom->status === BookingRoom::STATUS_CHECKED_IN
                ? $plannedRoom->arrival_date->toDateString()
                : ($request->arrival_date ?? $plannedRoom->arrival_date->toDateString());
            $plannedDeparture = $request->departure_date ?? $plannedRoom->departure_date->toDateString();
            if ($plannedArrival === $plannedDeparture && !$plannedRoom->is_day_use) {
                continue; // same-day room without day-use does not hold the room
            }
            $plannedPeriods[(string) $plannedRoom->id] = [
                'room_number' => (string) $plannedRoom->room_number,
                'arrival'     => $plannedArrival,
                'departure'   => $plannedDeparture,
            ];
        }

        // 1. Validate dates and AV for all rooms first to avoid partial updates
        foreach ($rooms as $room) {
            if (in_array($room->status, [BookingRoom::STATUS_CANCELLED, BookingRoom::STATUS_CHECKED_OUT, BookingRoom::STATUS_MOVED])) {
                continue;
            }

            $isInhouse = $room->status === BookingRoom::STATUS_CHECKED_IN;

            // Date validation rules
            if (!$isInhouse) {
                // Reservation room: check arrival_date
                if ($request->filled('arrival_date')) {
                    if ($request->arrival_date < $sysDateStr) {
                        return response()->json([
                            'success' => false,
                            'message' => "Ngày đến ({$request->arrival_date}) của phòng chưa check-in không được nhỏ hơn ngày hệ thống ({$sysDateStr})."
                        ], 422);
                    }
                }
            }

            $newArrival = $isInhouse ? $room->arrival_date->toDateString() : ($request->arrival_date ?? $room->arrival_date->toDateString());
            $newDeparture = $request->departure_date ?? $room->departure_date->toDateString();

            // Dòng 393: chỉ chặn ngày đi < ngày đến. Ngày đi = ngày đến được
            // phép; phòng cùng ngày chỉ là day use khi đã bật "Ở theo giờ".
            if ($newDeparture < $newArrival) {
                return response()->json([
                    'success' => false,
                    'message' => "Ngày đi ({$newDeparture}) không được nhỏ hơn ngày đến ({$newArrival}) của phòng."
                ], 422);
            }
            if ($isInhouse && $request->filled('departure_date') && $newDeparture < $sysDateStr) {
                return response()->json([
                    'success' => false,
                    'message' => "Ngày đi ({$newDeparture}) của phòng đang ở không được nhỏ hơn ngày hệ thống ({$sysDateStr})."
                ], 422);
            }

            // A same-day room without day-use does not take AV.
            $takesAv = $newArrival !== $newDeparture || (bool) $room->is_day_use;

            // Check Availability (AV)
            if ($takesAv && ((!$isInhouse && $request->filled('arrival_date')) || $request->filled('departure_date'))) {
                if ($newArrival !== $newDeparture) {
                    // Chỉ kiểm tra các đêm MỚI thêm vào (mỗi đêm cần thêm 1 phòng). Rút ngắn / giữ nguyên
                    // giai đoạn thì không phát sinh nhu cầu phòng mới nên không bị báo over.
                    $av = $this->avService->getAvailabilityAfterAddingNights(
                        $room->room_class_id,
                        $newArrival,
                        $newDeparture,
                        $room->arrival_date->toDateString(),
                        $room->departure_date->toDateString(),
                        $room->id
                    ) ?? 0;
                } else {
                    $av = $this->avService->getAvailability($room->room_class_id, $newArrival, $newDeparture, $room->id);
                }
                if ($av < 0) {
                    if (!$allowOver) {
                        return response()->json([
                            'success' => false,
                            'message' => "Không còn phòng trống cho loại phòng {$room->roomClass->name} từ ngày {$newArrival} đến {$newDeparture}."
                        ], 422);
                    } elseif (!$request->confirm_overbooking) {
                        return response()->json([
                            'success' => false,
                            'code'    => 'OVERBOOKING_WARNING',
                            'message' => "Cập nhật ngày sẽ dẫn đến âm phòng trống loại {$room->roomClass->name}. Bạn có muốn tiếp tục?"
                        ], 200);
                    }
                }
            }

            // Dòng 395: số phòng đã gán không được trùng giai đoạn với đăng ký
            // khác (hoặc lượt ở khác) và không được rơi vào giai đoạn khóa phòng.
            $datesChanged = $newArrival !== $room->arrival_date->toDateString()
                || $newDeparture !== $room->departure_date->toDateString();
            if ($datesChanged && filled($room->room_number) && $takesAv) {
                $conflictMessage = $this->roomNumberConflictMessage(
                    $room,
                    $newArrival,
                    $newDeparture,
                    $requestedRoomIds,
                    $plannedPeriods
                );
                if ($conflictMessage) {
                    return response()->json([
                        'success' => false,
                        'code'    => 'ROOM_NUMBER_CONFLICT',
                        'message' => $conflictMessage,
                    ], 422);
                }
            }
        }

        // Lịch sử thao tác (dòng 33): chụp đăng ký + phòng trước khi cập nhật hàng loạt
        $logSnapshot = \App\Services\ActivityLogService::snapshotBooking($booking);

        DB::beginTransaction();
        try {
            foreach ($rooms as $room) {
                if (in_array($room->status, [BookingRoom::STATUS_CANCELLED, BookingRoom::STATUS_CHECKED_OUT, BookingRoom::STATUS_MOVED])) {
                    $errors[] = 'Phòng #' . $room->id . ' đã hủy/checkout, bỏ qua.';
                    continue;
                }

                $isInhouse = $room->status === BookingRoom::STATUS_CHECKED_IN;

                if ($isInhouse) {
                    // Inhouse rooms accept rate/departure edits only from FO
                    // RBAC or the Sale-specific configuration allow-list.
                    $data = [
                        'updated_by' => Auth::user()?->username ?? 'system',
                    ];

                    if ($canEditInhouseRateDeparture && $request->filled('rate')) {
                        $data['rate'] = $request->rate;
                        $data['base_price'] = $request->rate;
                    }

                    if ($canEditInhouseRateDeparture) {
                        if ($request->filled('departure_date')) {
                            $data['departure_date'] = $request->departure_date;
                            // Day-use only lives on a same-day stay.
                            if ($request->departure_date !== $room->arrival_date->toDateString()) {
                                $data['is_day_use'] = false;
                            }
                        }
                        if ($request->filled('departure_time')) {
                            $data['departure_time'] = $request->departure_time;
                        }
                    }

                    $room->update($data);

                    // Sync EB services (SP2200)
                    $this->upsertExtraBedServices($room->fresh());
                    $this->bookingRoomLifecycleService->synchronize(
                        $room->fresh(),
                        false,
                        $request->filled('departure_date'),
                        false,
                    );
                } else {
                    // Reservation room: can update everything
                    $data = array_filter([
                        'arrival_date'   => $request->arrival_date,
                        'arrival_time'   => $request->arrival_time,
                        'departure_date' => $request->departure_date,
                        'departure_time' => $request->departure_time,
                        'rate'           => $request->rate,
                        'base_price'     => $request->rate,
                        'adults'         => $request->adults,
                        'children_qty'   => $request->children_qty,
                        'extra_bed_qty'  => $request->extra_bed_qty,
                        'extra_bed_rate' => $request->extra_bed_rate,
                        'updated_by'     => Auth::user()?->username ?? 'system',
                    ], fn($v) => !is_null($v));

                    // Day-use only lives on a same-day stay; a same-day room
                    // keeps its current switch (the user turns it on in the grid).
                    $nextArrival = $data['arrival_date'] ?? $room->arrival_date->toDateString();
                    $nextDeparture = $data['departure_date'] ?? $room->departure_date->toDateString();
                    if ($nextArrival !== $nextDeparture) {
                        $data['is_day_use'] = false;
                    }

                    $room->update($data);

                    // Đồng bộ số lượng children & babies cho phòng reservation:
                    // Tăng: chỉ tạo thêm trẻ mới; Giảm: chỉ xóa trẻ có mã lớn nhất
                    if (isset($data['children_qty'])) {
                        $this->syncRoomChildCount($room, 'child', (int) $data['children_qty'], 'Child');
                    }
                    if ($request->has('babies')) {
                        $this->syncRoomChildCount($room, 'baby', (int) $request->babies, 'Baby');
                    }

                    // Dòng 431: SL/giá thêm giường nhập ở form cập nhật phải ghi
                    // xuống từng đêm EB trong booking_room_services.
                    $this->upsertExtraBedServices(
                        $room->fresh(),
                        $request->filled('extra_bed_qty'),
                        $request->filled('extra_bed_rate'),
                        $sysDateStr
                    );
                    $this->bookingRoomLifecycleService->synchronize(
                        $room->fresh(),
                        false,
                        $request->filled('arrival_date') || $request->filled('departure_date'),
                        false,
                    );
                }

                $updated[] = $room->id;
            }

            // Dòng 393: giai đoạn đăng ký chỉ mở rộng khi phòng ra ngoài.
            // Dòng 432: khi cập nhật ngày đi, ngày đi BK bám theo ngày đi lớn
            // nhất của các phòng trên BK (không xét phòng tình trạng 3).
            $this->expandBookingHeaderDates($booking, $request->filled('departure_date'));

            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['success' => false, 'message' => 'Lỗi: ' . $e->getMessage()], 500);
        }

        try {
            \App\Services\ActivityLogService::logBookingChanges($booking, $logSnapshot, $request);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Log bulk room update error: ' . $e->getMessage());
        }

        return response()->json([
            'success' => true,
            'updated' => $updated,
            'errors'  => $errors,
            'message' => 'Cập nhật ' . count($updated) . ' phòng thành công.',
        ]);
    }

    // =========================================
    // PATCH: Giao phòng / Check-in (Epic 5)
    // PATCH /bookings/{bookingId}/rooms/{roomId}/check-in
    // =========================================
    public function checkIn(Request $request, $bookingId, $roomId)
    {
        $request->validate([
            'confirmed'                  => 'nullable|boolean',
            'post_day_use_room_charge'   => 'nullable|boolean',
            'arrival_time'               => 'nullable|date_format:H:i',
            'check_in_time'              => 'nullable|date_format:H:i',
        ]);

        // Dòng 565 (note 02/12): module Sale không cho phép giao phòng (check in), chỉ Lễ tân thực hiện.
        if (\App\Support\ModuleCode::fromRequest($request) === \App\Support\ModuleCode::RESERVATION) {
            return response()->json([
                'success' => false,
                'message' => 'Module Sale không cho phép giao phòng (check in). Vui lòng thực hiện tại module Lễ tân.',
            ], 403);
        }

        $bookingRoom = BookingRoom::where('booking_id', $bookingId)->with('booking')->findOrFail($roomId);
        $booking     = $bookingRoom->booking;
        $systemDate  = $this->avService->getSystemDate();

        if ($bookingRoom->isVirtual()) {
            return response()->json(['success' => false, 'code' => 'virtual_room', 'message' => 'Phòng ảo chỉ dùng làm folio dịch vụ, không thể check-in.'], 422);
        }

        // Check-in chỉ từ Front Office
        // Điều kiện 1: Chưa check-in (status = 0)
        if ($bookingRoom->status !== BookingRoom::STATUS_BOOKED) {
            return response()->json(['success' => false, 'message' => 'Phòng không ở trạng thái có thể check-in.'], 422);
        }

        // Điều kiện 1.5: Phải được gán số phòng vật lý trước khi check-in
        if (empty($bookingRoom->room_number)) {
            return response()->json(['success' => false, 'message' => 'Phòng chưa được gán số phòng. Vui lòng gán số phòng trước khi giao phòng.'], 422);
        }

        // Điều kiện 2: arrival_date = system_date
        if ($bookingRoom->arrival_date->toDateString() !== $systemDate->toDateString()) {
            return response()->json([
                'success' => false,
                'message' => 'Ngày đến của phòng (' . $bookingRoom->arrival_date->toDateString() . ') phải bằng ngày hệ thống (' . $systemDate->toDateString() . ').',
            ], 422);
        }

        // Điều kiện 3: Trạng thái vật lý phòng phải = 'Phòng sẵn sàng' (status = 'available')
        // Dòng 211: AllowCheckinVacantClean = 1 chỉ cho nhận phòng CHỜ KIỂM TRA (vacant_clean, có hỏi xác nhận);
        // phòng bẩn / chờ dọn (vacant_dirty, turndown) luôn không được nhận phòng.
        $allowVacantClean = HotelConfig::where('name', 'AllowCheckinVacantClean')->value('value');
        if (!empty($bookingRoom->room_number)) {
            $physicalRoom = \App\Models\Room::where('room_number', $bookingRoom->room_number)->first();
            if ($physicalRoom) {
                // Synchronize room status with active locks today
                $sysDateStr = $systemDate->toDateString();
                $activeLockToday = \App\Models\RoomLock::where('room_number', $bookingRoom->room_number)
                    ->where('is_active', 1)
                    ->where('start_date', '<=', $sysDateStr . ' 23:59:59')
                    ->where('end_date', '>=', $sysDateStr . ' 00:00:00')
                    ->first();

                if ($activeLockToday) {
                    $lockLabel = $activeLockToday->lock_type === 'OOS' ? 'Phòng ngưng phục vụ (OOS)' : 'Phòng sửa chữa (OOO)';
                    return response()->json([
                        'success'     => false,
                        'message'     => 'Phòng ' . $bookingRoom->room_number . ' hiện đang ở trạng thái "' . $lockLabel . '". Vui lòng kiểm tra lại thông tin.',
                        'room_status' => 'maintenance',
                    ], 422);
                }

                if ($physicalRoom->room_status_code === 'ooo' || $physicalRoom->room_status_code === 'oos') {
                    $physicalRoom->update(['room_status_code' => 'vacant_ready']);
                }

                $currentCode = $physicalRoom->room_status_code ?? 'vacant_ready';
                if ($currentCode !== 'vacant_ready') {
                    $inspectableStatuses = ['vacant_clean', 'vacant_dirty', 'turndown'];
                    if (in_array($currentCode, $inspectableStatuses)) {
                        $statusLabels = [
                            'vacant_clean' => 'chờ kiểm tra (Vacant Clean)',
                            'vacant_dirty' => 'chưa dọn (Vacant Dirty)',
                            'turndown'     => 'chờ dọn (Turndown)',
                        ];
                        $label = $statusLabels[$currentCode] ?? 'chờ kiểm tra/chưa dọn';

                        if ($currentCode === 'vacant_clean' && $allowVacantClean == '1') {
                            // Cấu hình cho phép nhưng phải hỏi xác nhận nếu chưa confirmed
                            if (!$request->boolean('confirmed')) {
                                return response()->json([
                                    'success'            => true,
                                    'needs_confirmation' => true,
                                    'confirmation_type'  => 'room_status',
                                    'room_status'        => $currentCode,
                                    'message'            => 'Phòng ' . $bookingRoom->room_number . ' đang ở trạng thái ' . $label . '. Bạn có muốn tiếp tục nhận phòng không?',
                                ], 200);
                            }
                            // confirmed=true: tiếp tục check-in, giữ nguyên trạng thái phòng
                        } else {
                            // Cấu hình không cho phép nhận phòng khi đang chờ kiểm tra / dirty
                            return response()->json([
                                'success'     => false,
                                'message'     => 'Phòng ' . $bookingRoom->room_number . ' đang ở trạng thái ' . $label . '. Không thể thực hiện nhận phòng.',
                                'room_status' => $currentCode,
                            ], 422);
                        }
                    } else {
                        $statusLabels = [
                            'available'       => 'Phòng sẵn sàng',
                            'occupied_ready'  => 'Phòng đang có khách (occupied)',
                            'occupied_dirty'  => 'Phòng đang có khách (occupied dirty)',
                            'occupied_clean'  => 'Phòng đang có khách (occupied clean)',
                            'occupied_ooo'    => 'Phòng đang có khách & sửa chữa',
                            'ooo'             => 'Phòng sửa chữa (OOO)',
                            'oos'             => 'Phòng dịch vụ (OOS)',
                            'housekeeping'    => 'Dịch vụ dọn phòng',
                            'dnd'             => 'Phòng không làm phiền (DND)',
                            'vacant_priority' => 'Phòng ưu tiên dọn',
                        ];
                        $currentStatusLabel = $statusLabels[$currentCode] ?? $currentCode;
                        return response()->json([
                            'success'     => false,
                            'message'     => 'Phòng ' . $bookingRoom->room_number . ' hiện đang ở trạng thái "' . $currentStatusLabel . '". Vui lòng kiểm tra lại thông tin.',
                            'room_status' => $currentCode,
                        ], 422);
                    }
                }
            }
        }

        // Điều kiện 4: Check IsCheckBookingStatusWhenCheckin
        // 0 = không kiểm tra, 1 = chỉ cho check-in khi booking_status_id = 1 (Guaranteed) hoặc 27 (Allotment)
        $checkStatusCfg = HotelConfig::where('name', 'IsCheckBookingStatusWhenCheckin')->first();
        if ($checkStatusCfg && $checkStatusCfg->value == '1') {
            $allowedStatusIds = [1, 27]; // booking_status_id: 1 = Guaranteed, 27 = Allotment
            $regStatus = $booking->registrationStatus;
            if (!$regStatus || !in_array((int)$regStatus->booking_status_id, $allowedStatusIds)) {
                $statusName = $regStatus ? ($regStatus->name ?? 'Không xác định') : 'Không có';
                return response()->json([
                    'success' => false,
                    'message' => 'Trạng thái booking "' . $statusName . '" không hợp lệ để check-in. Yêu cầu trạng thái Guaranteed hoặc Allotment.',
                ], 422);
            }
        }

        // Dòng 323: phòng Day Use đến và đi trong ngày phải có quyết định
        // rõ ràng của người dùng trước khi check-in. Không ghi trạng thái hay
        // phát sinh bill ở response xác nhận này.
        $isDayUseSameDay = (bool) ($bookingRoom->is_day_use || $booking?->is_day_use)
            && $bookingRoom->arrival_date
            && $bookingRoom->departure_date
            && $bookingRoom->arrival_date->isSameDay($bookingRoom->departure_date);
        if ($isDayUseSameDay && !$request->has('post_day_use_room_charge')) {
            return response()->json([
                'success'            => true,
                'needs_confirmation' => true,
                'confirmation_type'  => 'day_use_room_charge',
                'day_use_room'       => [
                    'booking_room_id' => $bookingRoom->id,
                    'room_number'     => $bookingRoom->room_number,
                    'arrival_date'    => $bookingRoom->arrival_date->toDateString(),
                    'departure_date'  => $bookingRoom->departure_date->toDateString(),
                ],
                'message' => 'Các phòng sau đây đến và đi trong ngày: ' . $bookingRoom->room_number . '. Bạn có muốn thêm tiền phòng vào hóa đơn không?',
            ]);
        }

        $postDayUseRoomCharge = $isDayUseSameDay && $request->boolean('post_day_use_room_charge');
        if ($postDayUseRoomCharge && ($booking->no_post || $bookingRoom->no_post)) {
            return response()->json([
                'success' => false,
                'message' => 'Phòng đang ở trạng thái No Post. Chọn Không để chỉ nhận phòng, hoặc tắt No Post trước khi post tiền phòng.',
            ], 422);
        }

        if ($postDayUseRoomCharge) {
            $user = $request->user();
            $branchId = $request->attributes->get('_branch_id');
            $canPostRoomCharge = $user && (
                $user->hasPermission('fo.service.add', $branchId)
                || $user->hasPermission('fo.service.edit', $branchId)
            );
            if (!$canPostRoomCharge) {
                return response()->json([
                    'success' => false,
                    'message' => 'Bạn không có quyền post tiền phòng. Chọn Không để chỉ nhận phòng.',
                    'required_permissions' => ['fo.service.add', 'fo.service.edit'],
                ], 403);
            }
        }

        $currentUser = Auth::user()?->username ?? 'system';
        $checkInTime = $request->input('arrival_time')
            ?: ($request->input('check_in_time') ?: now()->format('H:i:s'));
        $checkInDate = $systemDate->toDateString();

        $roomChargeResult = null;
        DB::beginTransaction();
        try {
            $bookingRoom->update([
                'status'              => BookingRoom::STATUS_CHECKED_IN,
                'check_in_user'       => $currentUser,
                'actual_arrival_date' => $bookingRoom->actual_arrival_date ?? $checkInDate,
                'arrival_time'        => $checkInTime,
                'updated_by'          => $currentUser,
            ]);

            if ($bookingRoom->room_number) {
                $physicalRoom = \App\Models\Room::where('room_number', $bookingRoom->room_number)->first();
                if ($physicalRoom) {
                    // Nếu phòng thuộc nhóm chờ kiểm tra (vacant_clean) hoặc chưa dọn (vacant_dirty/turndown)
                    // và đã được xác nhận nhận phòng qua AllowCheckinVacantClean=1:
                    // → Giữ nguyên trạng thái phòng (vacant_clean giữ nguyên vacant_clean để bảo lưu icon ngôi sao)
                    $inspectableStatuses = ['vacant_clean', 'vacant_dirty', 'turndown'];
                    if (in_array($physicalRoom->room_status_code, $inspectableStatuses)) {
                        if ($physicalRoom->room_status_code === 'vacant_dirty' || $physicalRoom->room_status_code === 'turndown') {
                            $physicalRoom->update(['room_status_code' => 'occupied_dirty']);
                        }
                        // Nếu là vacant_clean: giữ nguyên room_status_code để bảo lưu icon ngôi sao (chờ kiểm tra)
                    } else {
                        $physicalRoom->update(['room_status_code' => 'occupied_ready']);
                    }
                }
            }

            // Đồng bộ status và thông tin lưu trú thực tế cho khách sang CHECKED_IN
            $bookingRoom->guests()->update([
                'status'              => BookingRoom::STATUS_CHECKED_IN,
                'actual_arrival_date' => $bookingRoom->actual_arrival_date ?? $checkInDate,
                'actual_arrival_time' => $checkInTime,
                'checkin_by'          => $currentUser,
            ]);
            app(\App\Services\GuestStatusSyncService::class)->syncForGuestIds($bookingRoom->guests()->pluck('guest_id'));

            // Đồng bộ cho trẻ em trong phòng nếu có
            $bookingRoom->childAssignments()->update([
                'status'              => BookingRoomGuest::STATUS_CHECKED_IN,
                'actual_arrival_date' => $bookingRoom->actual_arrival_date ?? $checkInDate,
                'actual_arrival_time' => $checkInTime,
                'checkin_by'          => $currentUser,
            ]);
            $bookingRoom->children()->update([
                'child_status' => BookingRoomGuest::STATUS_CHECKED_IN,
            ]);

            // Chỉ cần một phòng in-house là booking đã bắt đầu lưu trú.
            // Service đọc lại status trong transaction để cả check-in từng
            // phòng và check-in một phần dùng cùng một invariant.
            $this->bookingStatusSyncService->sync($booking);

            if ($postDayUseRoomCharge) {
                // Dùng đúng luồng post RM hiện hữu để giữ giá, thuế, Master
                // Room Rate, RoomNightBill và chống trùng đồng nhất. Transaction
                // lồng nhau của Laravel nằm trong transaction check-in này.
                $roomChargeRequest = Request::create('', 'POST', [
                    'booking_room_id' => $bookingRoom->id,
                    'date_from'       => $systemDate->toDateString(),
                    'date_to'         => $systemDate->toDateString(),
                    'mode'            => 'auto',
                    'folio'           => 1,
                    'currency'        => 'VND',
                ]);
                $roomChargeResponse = app(BookingRoomServiceController::class)
                    ->postRoomCharge($roomChargeRequest);
                $roomChargeResult = $roomChargeResponse->getData(true);
                if ($roomChargeResponse->getStatusCode() >= 400 || !($roomChargeResult['success'] ?? false)) {
                    throw new \DomainException($roomChargeResult['message'] ?? 'Không thể post tiền phòng Day Use.');
                }
            }

            DB::commit();
        } catch (\DomainException $e) {
            DB::rollBack();
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['success' => false, 'message' => 'Lỗi: ' . $e->getMessage()], 500);
        }

        try {
            \App\Services\ActivityLogService::logCheckIn($booking->id, $bookingRoom->fresh(), $request);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Log check-in error: ' . $e->getMessage());
        }

        $message = 'Giao phòng thành công!';
        if ($postDayUseRoomCharge) {
            $message .= ' ' . ($roomChargeResult['message'] ?? 'Đã xử lý tiền phòng Day Use.');
        }

        return response()->json([
            'success' => true,
            'data'    => $bookingRoom->fresh()->load(['roomClass', 'room']),
            'room_charge' => $roomChargeResult,
            'message' => $message,
        ]);
    }

    // =========================================
    // POST: Hủy nhận phòng / Undo check-in
    // POST /bookings/{bookingId}/rooms/{roomId}/undo-checkin
    // =========================================
    public function undoCheckIn(Request $request, $bookingId, $roomId)
    {
        if (!app(\App\Services\RoomStatusPermissionService::class)->canCancelCheckIn($request)) {
            return response()->json(['success' => false, 'message' => 'User không có quyền hủy nhận phòng tại module này.'], 403);
        }

        $bookingRoom = BookingRoom::where('booking_id', $bookingId)->with('booking')->findOrFail($roomId);
        $booking     = $bookingRoom->booking;

        if ($bookingRoom->isVirtual()) {
            return response()->json(['success' => false, 'code' => 'virtual_room', 'message' => 'Phòng ảo không có trạng thái lưu trú để hủy nhận phòng.'], 422);
        }

        $systemDate = $this->avService->getSystemDate()->toDateString();
        $checkinDate = ($bookingRoom->actual_arrival_date ?? $bookingRoom->arrival_date)?->toDateString();
        if ($checkinDate !== $systemDate) {
            return response()->json(['success' => false, 'message' => 'Chỉ được hủy nhận phòng cho những phòng vừa mới nhận trong ngày.'], 422);
        }

        // Chỉ cho phép hủy check-in nếu phòng đang Checked In (status = 1)
        if ($bookingRoom->status !== BookingRoom::STATUS_CHECKED_IN) {
            return response()->json(['success' => false, 'message' => 'Phòng không ở trạng thái đã check-in.'], 422);
        }

        // A room created by Room Move is a continuation of an existing
        // in-house stay, not a fresh check-in.  Even when the move happens on
        // the same PMS date, undoing it would reopen the wrong room segment.
        if ($bookingRoom->movedFromRoom()->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'Phòng đã được chuyển từ phòng khác, không thể hủy nhận phòng tại đây.',
            ], 422);
        }

        // Không cho phép hủy nhận phòng đối với các phòng đã phát sinh hóa đơn, thanh toán hoặc thanh toán trước (Edit = 0)
        // Chỉ xét các hóa đơn đang thực sự thuộc về phòng này (RentalRoomId2) và chưa bị xóa/hủy/chuyển (Edit=0, Status not in [3, 4])
        $hasServiceBills = \App\Models\ServiceBill::where(function ($q) use ($bookingRoom) {
            $roomIdStr = (string) $bookingRoom->id;
            $q->where('RentalRoomId2', $roomIdStr)
              ->orWhere(function ($fallback) use ($roomIdStr) {
                  $fallback->where(function ($r2) {
                      $r2->whereNull('RentalRoomId2')
                         ->orWhere('RentalRoomId2', '')
                         ->orWhere('RentalRoomId2', '0');
                  })->where(function ($reg2) {
                      $reg2->whereNull('RegisterID2')
                         ->orWhere('RegisterID2', '')
                         ->orWhere('RegisterID2', '0');
                  })->where('RentalRoomId1', $roomIdStr);
              });
        })
        ->where(function ($q) {
            $q->where('Edit', 0)->orWhere('Edit', false)->orWhereNull('Edit');
        })
        ->whereNotIn('Status', [3, 4])
        ->exists();

        // Chỉ xét các khoản thanh toán / cọc gắn trực tiếp vào phòng này và chưa bị hủy (edit_flag = 0)
        $hasPayments = \App\Models\Payment::where('booking_room_id', $bookingRoom->id)
            ->where(function ($q) {
                $q->where('edit_flag', 0)->orWhereNull('edit_flag');
            })
            ->whereNull('deleted_at')
            ->where('status', '!=', \App\Models\Payment::STATUS_DELETED)
            ->exists();

        if ($hasServiceBills || $hasPayments) {
            return response()->json([
                'success' => false,
                'message' => 'Hủy nhận phòng không thành công, phòng đã phát sinh dịch vụ hoặc đặt cọc. Vui lòng kiểm tra lại thông tin',
            ], 422);
        }

        DB::beginTransaction();
        try {
            $bookingRoom->update([
                'status'        => BookingRoom::STATUS_BOOKED,
                'check_in_user' => null,
                'updated_by'    => Auth::user()?->username ?? 'system',
            ]);

            if ($bookingRoom->room_number) {
                \App\Models\Room::where('room_number', $bookingRoom->room_number)->update([
                    'room_status_code' => $request->input('room_status_code', 'vacant_ready')
                ]);
            }

            // Đồng bộ status cho khách về BOOKED
            $bookingRoom->guests()->update([
                'status'              => BookingRoom::STATUS_BOOKED,
                'actual_arrival_time' => null,
                'checkin_by'          => null,
            ]);
            app(\App\Services\GuestStatusSyncService::class)->syncForGuestIds($bookingRoom->guests()->pluck('guest_id'));

            $bookingRoom->childAssignments()->update([
                'status'              => BookingRoomGuest::STATUS_ACTIVE,
                'actual_arrival_time' => null,
                'checkin_by'          => null,
            ]);
            $bookingRoom->children()->update([
                'child_status' => BookingRoomGuest::STATUS_ACTIVE,
            ]);

            // Có phòng in-house khác thì vẫn giữ header = 1; nếu đây là
            // phòng in-house cuối cùng, giữ quy tắc cũ quay về reservation.
            $this->bookingStatusSyncService->sync($booking, Booking::STATUS_RESERVATION);

            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['success' => false, 'message' => 'Lỗi: ' . $e->getMessage()], 500);
        }

        try {
            // Dòng 98: "Cancel checkin cho Mã Đăng Ký: GAL.. - Phòng: 406 - tình trạng phòng: Phòng sạch"
            $code = \App\Services\ActivityLogService::bookingCode($bookingRoom->booking_id);
            $statusCode = $bookingRoom->room_number
                ? \App\Models\Room::where('room_number', $bookingRoom->room_number)->value('room_status_code')
                : null;
            \App\Services\ActivityLogService::record('Modify', "Cancel checkin cho Mã Đăng Ký: {$code}\n- Phòng: " . ($bookingRoom->room_number ?: 'Chưa gán')
                . "\n- tình trạng phòng: " . \App\Services\ActivityLogService::roomStatusName($statusCode), [
                'screen' => \App\Support\ActivityScreen::ROOM_MAP,
                'booking_code' => $code,
                'room_code' => $bookingRoom->id,
                'target_type' => 'BookingRoom',
                'target_id' => $bookingRoom->id,
                'target_label' => $code,
            ], $request);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Log undo check-in error: ' . $e->getMessage());
        }

        return response()->json([
            'success' => true,
            'data'    => $bookingRoom->fresh()->load(['roomClass', 'room']),
            'message' => 'Hủy nhận phòng thành công!',
        ]);
    }

    // =========================================
    // PATCH: Gỡ số phòng (Epic 8)
    // PATCH /bookings/{bookingId}/rooms/{roomId}/unassign
    // =========================================
    public function unassign($bookingId, $roomId)
    {
        $bookingRoom = BookingRoom::where('booking_id', $bookingId)->findOrFail($roomId);

        if ($bookingRoom->isVirtual()) {
            return response()->json(['success' => false, 'code' => 'virtual_room', 'message' => 'Không thể gỡ số phòng của folio ảo.'], 422);
        }

        if ($bookingRoom->is_do_not_move) {
            return response()->json(['success' => false, 'message' => 'Phòng này đang bị khóa chuyển phòng (Do Not Move). Vui lòng mở khóa trước.'], 422);
        }

        if ($bookingRoom->status === BookingRoom::STATUS_CHECKED_IN) {
            return response()->json(['success' => false, 'message' => 'Không thể gỡ số phòng khi đang check-in.'], 422);
        }
        if ($bookingRoom->status === BookingRoom::STATUS_CANCELLED) {
            return response()->json(['success' => false, 'message' => 'Phòng đã hủy.'], 422);
        }

        $oldNumber = $bookingRoom->room_number;
        $bookingRoom->update([
            'room_number' => null,
            'updated_by'  => Auth::user()?->username ?? 'system',
        ]);

        try {
            $code = \App\Services\ActivityLogService::bookingCode($bookingRoom->booking_id);
            \App\Services\ActivityLogService::record('Modify', "* Cập Nhật Phòng Thuê ({$bookingRoom->id}): - Gỡ số phòng {$oldNumber} -> Chưa gán", [
                'screen' => \App\Support\ActivityScreen::ROOM_SCHEDULE,
                'booking_code' => $code,
                'room_code' => $bookingRoom->id,
                'target_type' => 'BookingRoom',
                'target_id' => $bookingRoom->id,
                'target_label' => $code,
            ]);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Log unassign error: ' . $e->getMessage());
        }

        return response()->json([
            'success' => true,
            'data'    => $bookingRoom->fresh(),
            'message' => 'Đã gỡ số phòng thành công.',
        ]);
    }

    // =========================================
    // DELETE: Hủy phòng (Epic 9) — cascade + log
    // DELETE /bookings/{bookingId}/rooms/{roomId}/cancel
    // =========================================
    public function cancel(Request $request, $bookingId, $roomId)
    {
        $bookingRoom = BookingRoom::withTrashed()
            ->where('booking_id', $bookingId)
            ->with(['guests', 'children'])
            ->find($roomId);

        if (!$bookingRoom) {
            return response()->json([
                'success' => false,
                'code'    => 'room_not_in_booking',
                'message' => "Phòng {$roomId} không thuộc đăng ký này hoặc đã bị xóa. Vui lòng tải lại đăng ký.",
            ], 404);
        }

        // Phòng đã được hủy (bấm lặp/ yêu cầu gửi trùng): coi như đã hoàn tất.
        if ((int) $bookingRoom->status === BookingRoom::STATUS_CANCELLED) {
            return response()->json([
                'success'           => true,
                'already_cancelled' => true,
                'message'           => 'Phòng đã được hủy trước đó.',
            ]);
        }

        if ($bookingRoom->trashed()) {
            return response()->json([
                'success' => false,
                'code'    => 'room_deleted',
                'message' => 'Phòng ' . ($bookingRoom->room_number ?: $roomId) . ' đang được cập nhật hoặc đã bị xóa khỏi đăng ký. Vui lòng tải lại đăng ký.',
            ], 409);
        }

        if ($bookingRoom->isVirtual()) {
            return response()->json(['success' => false, 'code' => 'virtual_room', 'message' => 'Không thể hủy folio phòng ảo bằng thao tác hủy lưu trú.'], 422);
        }

        if (in_array((int) $bookingRoom->status, [BookingRoom::STATUS_CHECKED_OUT, BookingRoom::STATUS_MOVED], true)) {
            return response()->json(['success' => false, 'message' => 'Phòng đã checkout hoặc đã chuyển, không thể hủy.'], 422);
        }
        if ($bookingRoom->status === BookingRoom::STATUS_CHECKED_IN) {
            return response()->json(['success' => false, 'message' => 'Không thể hủy phòng đang check-in. Vui lòng checkout trước.'], 422);
        }

        // Kiểm tra cấu hình CheckModuleBeforeDelete
        $booking = Booking::find($bookingId);
        if ($booking) {
            $checkModuleConfig = \Illuminate\Support\Facades\DB::table('hotel_configs')
                ->where('name', 'CheckModuleBeforeDelete')
                ->value('value');

            if ($checkModuleConfig === '1' || $checkModuleConfig === 1) {
                $currentModule = ModuleCode::rule($request->input('current_module', ModuleCode::RESERVATION));
                $bookingModule = ModuleCode::rule($booking->module, ModuleCode::RESERVATION);

                if ($bookingModule === ModuleCode::RESERVATION && $currentModule === ModuleCode::FRONTDESK) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Đăng ký được tạo bởi bộ phận đặt phòng. Bạn không có quyền được hủy.'
                    ], 403);
                }
                if ($bookingModule === ModuleCode::FRONTDESK && $currentModule === ModuleCode::RESERVATION) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Đăng ký được tạo bởi bộ phận lễ tân. Bạn không có quyền được hủy.'
                    ], 403);
                }
            }
        }

        $request->validate([
            'cancel_reason_id' => 'nullable|exists:cancel_reasons,id',
            'note'             => 'nullable|string',
        ]);

        $systemDate = SystemDateRoll::latest('id')->value('system_date');
        $cancelledAt = Carbon::parse($systemDate ?? now())
            ->setTimeFromTimeString(now()->format('H:i:s'));

        DB::beginTransaction();
        try {
            // Hai yêu cầu hủy cùng lúc: chỉ yêu cầu đầu tiên ghi dữ liệu và log.
            $lockedStatus = BookingRoom::whereKey($bookingRoom->id)->lockForUpdate()->value('status');
            if ((int) $lockedStatus === BookingRoom::STATUS_CANCELLED) {
                DB::commit();
                return response()->json([
                    'success'           => true,
                    'already_cancelled' => true,
                    'message'           => 'Phòng đã được hủy trước đó.',
                ]);
            }

            // Cascade: hủy guests gắn với phòng này
            $guestIds = $bookingRoom->guests()->pluck('guest_id');
            $bookingRoom->guests()->update(['status' => 3]);
            app(\App\Services\GuestStatusSyncService::class)->syncForGuestIds($guestIds);
            // Cascade: hủy children gắn với phòng này
            $bookingRoom->children()->update(['child_status' => 3]);
            $reasonText = $request->note;
            if ($request->cancel_reason_id && empty($reasonText)) {
                $cReason = \App\Models\CancelReason::find($request->cancel_reason_id);
                $reasonText = $cReason?->name;
            }

            // Hủy phòng
            $bookingRoom->update([
                'status'     => BookingRoom::STATUS_CANCELLED,
                'reason'     => $reasonText,
                'updated_by' => Auth::user()?->username ?? 'system',
            ]);

            // Ghi log hủy phòng (SP8052)
            BookingCancelLog::create([
                'cancel_type'            => 'room',
                'booking_id'             => $bookingId,
                'booking_room_id'        => $roomId,
                'cancel_reason_id'       => $request->cancel_reason_id,
                'note'                   => $request->note,
                'cancelled_by_user_id'   => Auth::id() ?? 0,
                'cancelled_by_username'  => Auth::user()?->username ?? 'system',
                'cancelled_at'           => $cancelledAt,
            ]);

            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['success' => false, 'message' => 'Lỗi: ' . $e->getMessage()], 500);
        }

        try {
            // Dòng 13, 40: "* Hủy phòng thuê: 703 (G0000044) - Đăng ký: GAL20 Lý do: Better Rate elsewhere"
            $code = \App\Services\ActivityLogService::bookingCode($bookingRoom->booking_id);
            \App\Services\ActivityLogService::record(
                'Cancel',
                '* Hủy phòng thuê: ' . ($bookingRoom->room_number ?: 'Chưa gán') . " ({$bookingRoom->id}) - Đăng ký: {$code}" . (!empty($reasonText) ? " Lý do: {$reasonText}" : ''),
                [
                    'screen' => \App\Support\ActivityScreen::REGISTRATION,
                    'booking_code' => $code,
                    'room_code' => $bookingRoom->id,
                    'target_type' => 'BookingRoom',
                    'target_id' => $bookingRoom->id,
                    'target_label' => $code,
                ],
                $request
            );
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Log cancel room error: ' . $e->getMessage());
        }

        return response()->json([
            'success' => true,
            'message' => 'Đã hủy phòng thành công.',
        ]);
    }

    // =========================================
    // PATCH: Nâng/hạ hạng phòng (Epic 6)
    // PATCH /bookings/{bookingId}/rooms/{roomId}/upgrade
    // =========================================
    public function upgrade(Request $request, $bookingId, $roomId)
    {
        $bookingRoom = BookingRoom::where('booking_id', $bookingId)->findOrFail($roomId);

        if ($bookingRoom->isVirtual()) {
            return response()->json(['success' => false, 'code' => 'virtual_room', 'message' => 'Folio phòng ảo không có hạng phòng để nâng hoặc hạ.'], 422);
        }

        if ($bookingRoom->is_do_not_move) {
            return response()->json(['success' => false, 'message' => 'Phòng này đang bị khóa chuyển phòng (Do Not Move). Vui lòng mở khóa trước.'], 422);
        }

        if ($bookingRoom->status !== BookingRoom::STATUS_BOOKED) {
            return response()->json(['success' => false, 'message' => 'Chỉ nâng hạng phòng ở trạng thái đăng ký.'], 422);
        }

        $request->validate([
            'room_class_id' => 'required|exists:room_classes,id',
            'rate'          => 'nullable|numeric|min:0',
            'rate_code'     => 'nullable|string|max:50|exists:room_rate_codes,Ma',
        ]);

        $newClassId = (int) $request->room_class_id;
        $allowOver = $this->allowOverAV();

        // Dòng 399: AV của loại phòng mới chưa tính phòng đang nâng hạng, nên
        // phòng này cần AV >= 1. Khóa loại phòng mới để các lượt nâng hạng
        // đồng thời không cùng lấy một phòng trống cuối cùng.
        $logOldClassId = $bookingRoom->room_class_id;
        $logOldForm = \App\Support\BookingLogText::formName($bookingRoom);
        $logOldNumber = $bookingRoom->room_number;
        $logOldRate = $bookingRoom->rate;

        $result = DB::transaction(function () use ($bookingRoom, $newClassId, $request, $roomId, $allowOver) {
            \App\Models\RoomClass::whereKey($newClassId)->lockForUpdate()->first();

            $avAfter = null;
            if ((int) $bookingRoom->room_class_id !== $newClassId) {
                $avAfter = $this->avService->getAvailability(
                    $newClassId,
                    $bookingRoom->arrival_date->toDateString(),
                    $bookingRoom->departure_date->toDateString(),
                    $roomId
                ) - 1;

                if ($avAfter < 0 && !$allowOver) {
                    return ['error' => $avAfter];
                }
            }

            $data = [
                'room_class_id' => $newClassId,
                'room_number'   => null, // Reset số phòng vật lý khi đổi loại phòng
                'updated_by'    => Auth::user()?->username ?? 'system',
            ];
            if ($request->filled('rate')) {
                $data['rate'] = (float) $request->rate;
                $data['base_price'] = (float) $request->rate;
            }
            if ($request->has('rate_code')) {
                $data['rate_code'] = $request->filled('rate_code') ? trim((string) $request->input('rate_code')) : null;
            }

            // original_room_class_id giữ nguyên — không bao giờ ghi đè
            $bookingRoom->update($data);

            // Dòng 526: chỉ cập nhật các đêm chưa ghi nhận khi có thay đổi giá hoặc mã giá.
            if ($request->filled('rate') || $request->has('rate_code')) {
                $this->applyChangedRateToNights($bookingRoom, $request);
            }

            return ['av' => $avAfter];
        });

        if (array_key_exists('error', $result)) {
            return response()->json([
                'success' => false,
                'message' => 'Không đủ phòng trống cho loại phòng mới. Hệ thống không cho phép âm phòng (AV sau khi nâng hạng = ' . $result['error'] . ').',
                'av'      => $result['error'],
            ], 422);
        }

        $warning = ($result['av'] !== null && $result['av'] < 0)
            ? 'Cảnh báo: AV âm (' . $result['av'] . '). Vẫn lưu theo cấu hình hệ thống.'
            : null;

        try {
            // Dòng 35: "* Upgrade các phòng (G..) , Loại phòng: A -> B , Dạng phòng: Triple -> Double"
            $after = $bookingRoom->fresh();
            $code = \App\Services\ActivityLogService::bookingCode($bookingRoom->booking_id);
            $desc = "* Upgrade các phòng ({$bookingRoom->id}) , Loại phòng: " . \App\Support\BookingLogText::className($logOldClassId)
                . ' -> ' . \App\Support\BookingLogText::className($after->room_class_id)
                . ' , Dạng phòng: ' . $logOldForm . ' -> ' . \App\Support\BookingLogText::formName($after);
            if ($logOldNumber) {
                $desc .= " , Phòng: {$logOldNumber} -> " . ($after->room_number ?: 'Chưa gán');
            }
            if ((float) $logOldRate !== (float) $after->rate) {
                $desc .= ' , Giá: ' . \App\Services\ActivityLogService::money($logOldRate) . ' -> ' . \App\Services\ActivityLogService::money($after->rate);
            }
            \App\Services\ActivityLogService::record('Modify', $desc, [
                'screen' => \App\Support\ActivityScreen::REGISTRATION,
                'booking_code' => $code,
                'room_code' => $bookingRoom->id,
                'target_type' => 'BookingRoom',
                'target_id' => $bookingRoom->id,
                'target_label' => $code,
            ], $request);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Log upgrade error: ' . $e->getMessage());
        }

        return response()->json([
            'success' => true,
            'data'    => $bookingRoom->fresh()->load(['roomClass', 'originalRoomClass']),
            'message' => 'Nâng/hạ hạng phòng thành công.' . ($warning ? ' ' . $warning : ''),
            'warning' => $warning,
        ]);
    }

    // =========================================
    // POST: Khóa Do Not Move (Epic 11)
    // POST /bookings/{bookingId}/rooms/{roomId}/lock-move
    // =========================================
    public function lockMove(Request $request, $bookingId, $roomId)
    {
        $request->validate(['note' => 'nullable|string|max:255']);

        try {
            return DB::transaction(function () use ($bookingId, $roomId, $request) {
                $bookingRoom = BookingRoom::where('booking_id', $bookingId)
                    ->lockForUpdate()
                    ->findOrFail($roomId);

                if ($bookingRoom->isVirtual()) {
                    return response()->json(['success' => false, 'code' => 'virtual_room', 'message' => 'Folio phòng ảo không hỗ trợ khóa chuyển phòng.'], 422);
                }

                if (empty($bookingRoom->room_number)) {
                    return response()->json(['success' => false, 'message' => 'Phòng chưa được gán số phòng. Vui lòng gán số phòng trước khi khóa chuyển phòng.'], 422);
                }

                if ($bookingRoom->is_do_not_move || $bookingRoom->activeDoNotMoveLock()->lockForUpdate()->exists()) {
                    return response()->json(['success' => false, 'message' => 'Phòng đã đang khóa chuyển phòng.'], 422);
                }

                $bookingRoom->update(['is_do_not_move' => 1]);

                RoomDoNotMoveLock::create([
                    'booking_room_id'    => $roomId,
                    'locked_by_user_id'  => Auth::id() ?? 0,
                    'locked_by_username' => Auth::user()?->username ?? 'system',
                    'locked_at'          => now(),
                    'note'               => $request->note,
                ]);
                $this->logDoNotMove($bookingRoom, true);

                return response()->json(['success' => true, 'message' => 'Đã khóa chuyển phòng (Do Not Move).']);
            });
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => 'Lỗi: ' . $e->getMessage()], 500);
        }
    }

    /** Dòng 11, 12, 41, 42: "* Cập nhật phòng thuê: G0000016 - Đăng Ký: GAL8 từ sẵn sàng sang Do Not Move". */
    private function logDoNotMove(BookingRoom $room, bool $locked): void
    {
        try {
            $code = \App\Services\ActivityLogService::bookingCode($room->booking_id);
            [$from, $to] = $locked ? ['Sẵn Sàng', 'Do Not Move'] : ['Do Not Move', 'Sẵn Sàng'];
            \App\Services\ActivityLogService::record('Modify', "* Cập nhật phòng thuê: {$room->id} - Đăng Ký: {$code} từ {$from} sang {$to}", [
                'screen' => \App\Support\ActivityScreen::REGISTRATION,
                'booking_code' => $code,
                'room_code' => $room->id,
                'target_type' => 'BookingRoom',
                'target_id' => $room->id,
                'target_label' => $code,
            ]);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Log do-not-move error: ' . $e->getMessage());
        }
    }
    // =========================================
    // DELETE: Mở khóa Do Not Move (Epic 11)
    // DELETE /bookings/{bookingId}/rooms/{roomId}/lock-move
    // =========================================
    public function unlockMove($bookingId, $roomId)
    {
        $currentUser = Auth::user();
        $currentUserId = $currentUser?->getKey();
        $currentUsername = $currentUser?->username;
        $branchId = request()->attributes->get('_branch_id') ?? $currentUser?->primary_branch_id;

        try {
            return DB::transaction(function () use ($bookingId, $roomId, $currentUser, $currentUserId, $currentUsername, $branchId) {
                $bookingRoom = BookingRoom::where('booking_id', $bookingId)
                    ->lockForUpdate()
                    ->findOrFail($roomId);

                if ($bookingRoom->isVirtual()) {
                    return response()->json(['success' => false, 'code' => 'virtual_room', 'message' => 'Folio phòng ảo không hỗ trợ mở khóa chuyển phòng.'], 422);
                }

                $activeLock = $bookingRoom->activeDoNotMoveLock()->lockForUpdate()->first();
                if (!$bookingRoom->is_do_not_move || !$activeLock) {
                    return response()->json(['success' => false, 'message' => 'Phòng không còn bị khóa.', 'code' => 'lock_not_active'], 409);
                }

                $roleConfig = app(\App\Services\CheckoutRoleConfigService::class);
                if (!$roleConfig->canOpenDoNotMove($currentUser, $branchId, $activeLock->locked_by_user_id)) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Bạn không có quyền mở khóa chuyển phòng này.',
                    ], 403);
                }

                $activeLock->update([
                    'unlocked_by_user_id'  => $currentUserId,
                    'unlocked_by_username' => $currentUsername,
                    'unlocked_at'          => now(),
                ]);
                $bookingRoom->update(['is_do_not_move' => 0]);
                $this->logDoNotMove($bookingRoom, false);

                return response()->json(['success' => true, 'message' => 'Đã mở khóa chuyển phòng.']);
            });
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => 'Lỗi: ' . $e->getMessage()], 500);
        }
    }
    // Auto Room Assignment (Epic 3)
    // POST /bookings/{bookingId}/rooms/{roomId}/auto-assign
    // =========================================
    public function autoAssign($bookingId, $roomId)
    {
        return DB::transaction(function () use ($bookingId, $roomId) {
            $bookingRoom = BookingRoom::where('booking_id', $bookingId)->lockForUpdate()->findOrFail($roomId);

            if ($bookingRoom->isVirtual()) {
                return response()->json(['success' => false, 'code' => 'virtual_room', 'message' => 'Không thể gán phòng lưu trú cho folio ảo.'], 422);
            }

            if ($bookingRoom->status !== BookingRoom::STATUS_BOOKED) {
                return response()->json(['success' => false, 'message' => 'Chỉ tự động gán phòng cho phòng ở trạng thái đăng ký.'], 422);
            }

            $arrivalDate   = request('arrival_date') ?? $bookingRoom->arrival_date->toDateString();
            $departureDate = request('departure_date') ?? $bookingRoom->departure_date->toDateString();

            // Lấy danh sách phòng vật lý cùng loại (không lấy phòng ảo: is_internal = 0), sắp xếp theo tầng thấp→cao
            $candidates = $this->roomAssignmentService->lockedCandidates($bookingRoom->room_class_id);

            $assignedRoom = null;
            foreach ($candidates as $room) {
                // Kiểm tra không bị OOO/OOS
                if ($this->avService->hasBlockingLock($room->room_number, $arrivalDate, $departureDate)) continue;

                // Kiểm tra không bị trùng booking khác
                $isOccupied = $this->avService->isRoomNumberOccupied(
                    $room->room_number, $arrivalDate, $departureDate, $roomId, null,
                    $bookingRoom->arrival_time, $bookingRoom->departure_time
                );

                if (!$isOccupied) {
                    $assignedRoom = $room;
                    break;
                }
            }

            if (!$assignedRoom) {
                return response()->json([
                    'success' => false,
                    'message' => 'Không tìm thấy phòng vật lý trống phù hợp trong khoảng thời gian này.',
                ], 422);
            }

            $bookingRoom->update([
                'room_number' => $assignedRoom->room_number,
                'updated_by'  => Auth::user()?->username ?? 'system',
            ]);

            // Dòng 34: một dòng "* Tự động assigned rooms: - Mã phòng: G.. -> 109 - Mã phòng: G.. -> 209"
            $code = \App\Services\ActivityLogService::bookingCode($bookingRoom->booking_id);
            \App\Services\ActivityLogService::recordBatched(
                request()->input('log_batch'),
                'Modify',
                '* Tự động assigned rooms:',
                "- Mã phòng: {$bookingRoom->id} -> {$assignedRoom->room_number}",
                [
                    'screen' => \App\Support\ActivityScreen::REGISTRATION,
                    'booking_code' => $code,
                    'room_code' => [$bookingRoom->id],
                    'target_type' => 'BookingRoom',
                    'target_id' => $bookingRoom->id,
                    'target_label' => $code,
                ]
            );

            return response()->json([
                'success'      => true,
                'room_number'  => $assignedRoom->room_number,
                'data'         => $bookingRoom->fresh()->load('room'),
                'message'      => 'Tự động gán phòng ' . $assignedRoom->room_number . ' thành công.',
            ]);
        });
    }

    // =========================================
    // PRIVATE HELPERS
    // =========================================

    /**
     * Upsert dịch vụ Extra Bed (EB) theo từng ngày trong giai đoạn ở.
     * Xóa ngày quá khứ có EB, thêm/cập nhật cho ngày hiện tại và tương lai.
     * Mặc định giữ SL/giá đã cấu hình theo từng đêm; $overrideQty/$overrideRate
     * ghi đè bằng giá trị của phòng cho các đêm chưa post từ $fromDate trở đi.
     */
    private function upsertExtraBedServices(
        BookingRoom $room,
        bool $overrideQty = false,
        bool $overrideRate = false,
        ?string $fromDate = null
    ): void {
        $arrivalDate   = $room->arrival_date->toDateString();
        $departureDate = $room->departure_date->toDateString();

        if ($room->extra_bed_qty <= 0) {
            // Khi extra_bed_qty <= 0: Cập nhật các dịch vụ EB chưa được post về quantity = 0 thay vì xóa
            $room->services()
                ->where('service_code', BookingRoomService::CODE_EXTRA_BED)
                ->where('is_posted', 0)
                ->update([
                    'quantity'     => 0,
                    'total_amount' => 0,
                    'updated_by'   => Auth::user()?->username ?? 'system',
                ]);
            return;
        }

        // Dòng 368: đêm EB mới theo cờ phòng/master của các đêm EB đã có. Tính
        // trước khi bước 2 xóa các đêm ngoài giai đoạn ở mới.
        $defaultIsRoom = BookingRoomService::defaultExtraBedIsRoom($room->id);

        // 1. Lấy danh sách dịch vụ EB hiện tại
        $existingServices = $room->services()
            ->where('service_code', BookingRoomService::CODE_EXTRA_BED)
            ->get()
            ->keyBy(function ($item) {
                return $item->service_date->toDateString();
            });

        // 2. Xóa các ngày nằm ngoài giai đoạn ở mới (nếu thu hẹp ngày ở) mà chưa post
        $current = Carbon::parse($arrivalDate);
        $end     = Carbon::parse($departureDate);
        $stayDates = [];
        while ($current->lt($end)) {
            $stayDates[] = $current->toDateString();
            $current = $current->addDay();
        }

        $room->services()
            ->where('service_code', BookingRoomService::CODE_EXTRA_BED)
            ->whereNotIn('service_date', $stayDates)
            ->where('is_posted', 0)
            ->forceDelete();

        // 3. Upsert cho từng ngày
        foreach ($stayDates as $dateStr) {
            $existing = $existingServices->get($dateStr);
            if ($existing && $existing->is_posted == 1) {
                // Đã post rồi thì không được ghi đè hay thay đổi giá/số lượng
                continue;
            }

            $canOverride = $fromDate === null || $dateStr >= $fromDate;

            // Nếu ngày này đã có cấu hình số lượng (kể cả quantity = 0), bảo toàn số lượng đã cấu hình
            $qty = ($existing && $existing->quantity !== null && !($overrideQty && $canOverride))
                ? (float) $existing->quantity
                : (int) ($room->extra_bed_qty ?? 0);

            $rate = ($existing && $existing->rate !== null && !($overrideRate && $canOverride))
                ? (float) $existing->rate
                : (float) ($room->extra_bed_rate ?? 0);

            BookingRoomService::withTrashed()->updateOrCreate(
                [
                    'booking_room_id' => $room->id,
                    'service_code'    => BookingRoomService::CODE_EXTRA_BED,
                    'service_date'    => $dateStr,
                ],
                [
                    'service_name' => BookingRoomService::catalogName(BookingRoomService::CODE_EXTRA_BED, 'Extra Bed'),
                    'quantity'     => $qty,
                    'rate'         => $rate,
                    'department'   => 'FO',
                    'is_room'      => $existing?->is_room ?? $defaultIsRoom,
                    'is_posted'    => 0,
                    'deleted_at'   => null,
                    'created_by'   => Auth::user()?->username ?? 'system',
                ]
            );
        }
    }

    /**
     * Upsert dịch vụ Tiền phòng (RM) theo từng ngày trong giai đoạn ở.
     */
    private function upsertRoomChargeServices(BookingRoom $room): void
    {
        app(\App\Services\BookingRoomStayChargeService::class)->synchronize($room, (float) $room->rate, true, false);
    }

    /**
     * Dòng 526: nâng hạng / chuyển phòng có đổi giá thì các đêm chưa ghi nhận đổi theo giá mới.
     * Chọn mã giá theo ngày thì từng đêm lấy theo lịch giá của mã giá.
     */
    private function applyChangedRateToNights(BookingRoom $room, Request $request): void
    {
        $rateCode = $request->input('rate_code');
        $isDailyCode = filled($rateCode)
            && (bool) \App\Models\RoomRateCode::find($rateCode)?->IsDaily;
        $fallbackRate = $request->filled('rate') ? (float) $request->rate : null;

        app(\App\Services\BookingRoomStayChargeService::class)->synchronize(
            $room->fresh(),
            $isDailyCode ? null : $fallbackRate,
            true,
            $isDailyCode
        );
    }

    /** Chuyển phòng: người dùng có đổi giá phòng thật không (tick đổi giá chỉ để sửa giường phụ thì không). */
    private function moveChangesRoomRate(Request $request, float|string|null $oldRate): bool
    {
        return $request->boolean('is_change_rate') && $request->filled('rate')
            && ($request->filled('rate_code') || (float) $request->rate !== (float) $oldRate);
    }

    /**
     * Đồng bộ ngày header booking khớp chính xác với min arrival và max departure của các phòng active.
     */
    /**
     * Row 395: why the room number cannot take the new period, or null.
     * Checks other stay rows (any booking), the other rows of this request
     * with their new dates, and active OOO/OOS locks.
     *
     * @param list<string> $requestedRoomIds
     * @param array<string, array{room_number: string, arrival: string, departure: string}> $plannedPeriods
     */
    private function roomNumberConflictMessage(
        BookingRoom $room,
        string $arrival,
        string $departure,
        array $requestedRoomIds,
        array $plannedPeriods
    ): ?string {
        $roomNumber = (string) $room->room_number;
        $period = $this->formatPeriodVi($arrival, $departure);

        $conflict = $this->avService->findRoomNumberConflict(
            $roomNumber,
            $arrival,
            $departure,
            $room->id,
            null,
            null,
            null,
            $requestedRoomIds
        );
        if ($conflict) {
            $code = $conflict->booking?->booking_code ?: ('#' . $conflict->booking_id);
            $other = $this->formatPeriodVi(
                $conflict->arrival_date->toDateString(),
                $conflict->departure_date->toDateString()
            );

            return "Số phòng {$roomNumber} bị trùng giai đoạn với đăng ký {$code} ({$other}). Không thể cập nhật giai đoạn {$period}.";
        }

        $stayEnd = fn (string $in, string $out) => $in === $out
            ? \Carbon\Carbon::parse($in)->addDay()->toDateString()
            : $out;
        foreach ($plannedPeriods as $otherId => $other) {
            if ($otherId === (string) $room->id || $other['room_number'] !== $roomNumber) {
                continue;
            }
            if ($arrival < $stayEnd($other['arrival'], $other['departure'])
                && $other['arrival'] < $stayEnd($arrival, $departure)) {
                return "Số phòng {$roomNumber} được chọn cho nhiều phòng cập nhật cùng lúc và bị trùng giai đoạn {$period}. Vui lòng kiểm tra thông tin.";
            }
        }

        if ($this->avService->hasBlockingLock($roomNumber, $arrival, $departure)) {
            return "Số phòng {$roomNumber} đang bị khóa (OOO/OOS) trong giai đoạn {$period}. Không thể cập nhật.";
        }

        return null;
    }

    private function formatPeriodVi(string $arrival, string $departure): string
    {
        $fmt = fn (string $date) => \Carbon\Carbon::parse($date)->format('d/m/Y');

        return $fmt($arrival) . ' - ' . $fmt($departure);
    }

    /**
     * Quick update (row 393): keep the booking period while every room stays
     * inside it; widen it only when a room goes outside. The night count is
     * always recalculated from the resulting period.
     * Row 432: when the departure date was edited, the booking departure
     * follows the latest departure of the rooms shown on the booking
     * (cancelled rows excluded), so it also shrinks.
     */
    private function expandBookingHeaderDates(Booking $booking, bool $departureEdited = false): void
    {
        $booking->refresh();
        $minArrival = $booking->bookingRooms()->active()->min('arrival_date');
        $maxDepart = $booking->bookingRooms()->active()->max('departure_date');
        if (!$minArrival || !$maxDepart) {
            return;
        }

        $roomArrival = \Carbon\Carbon::parse($minArrival)->toDateString();
        $roomDeparture = \Carbon\Carbon::parse($maxDepart)->toDateString();
        $headerArrival = $booking->arrival_date ? \Carbon\Carbon::parse($booking->arrival_date)->toDateString() : $roomArrival;
        $headerDeparture = $booking->departure_date ? \Carbon\Carbon::parse($booking->departure_date)->toDateString() : $roomDeparture;

        $arrivalStr = min($headerArrival, $roomArrival);
        $departStr = max($headerDeparture, $roomDeparture);
        if ($departureEdited) {
            $shownDeparture = $booking->bookingRooms()
                ->where('status', '!=', BookingRoom::STATUS_CANCELLED)
                ->max('departure_date');
            if ($shownDeparture) {
                $departStr = max($arrivalStr, \Carbon\Carbon::parse($shownDeparture)->toDateString());
            }
        }
        $nights = $arrivalStr === $departStr
            ? 0
            : (int) \Carbon\Carbon::parse($arrivalStr)->diffInDays(\Carbon\Carbon::parse($departStr));

        $booking->update([
            'arrival_date'   => $arrivalStr,
            'departure_date' => $departStr,
            'num_of_days'    => $nights,
            'is_day_use'     => $arrivalStr === $departStr && (bool) $booking->is_day_use,
        ]);
    }

    private function syncBookingHeaderDates(Booking $booking): void
    {
        $minArrival  = $booking->bookingRooms()->active()->min('arrival_date');
        $maxDepart   = $booking->bookingRooms()->active()->max('departure_date');

        if (!$minArrival || !$maxDepart) return;

        $arrivalStr = \Carbon\Carbon::parse($minArrival)->toDateString();
        $departStr  = \Carbon\Carbon::parse($maxDepart)->toDateString();
        $nights     = (bool) $booking->is_day_use
            ? 0
            : max(0, (int) \Carbon\Carbon::parse($arrivalStr)->diffInDays(\Carbon\Carbon::parse($departStr)));

        $booking->update([
            'arrival_date'   => $arrivalStr,
            'departure_date' => $departStr,
            'num_of_days'    => $nights,
        ]);
    }

    /**
     * Tách phòng (split booking room segment)
     * POST /bookings/{bookingId}/rooms/{roomId}/split
     */
    public function split(Request $request, $bookingId, $roomId)
    {
        $request->validate([
            'split_date' => 'required|date'
        ]);

        $splitDateStr = $request->split_date;
        $splitDate    = \Carbon\Carbon::parse($splitDateStr)->startOfDay();

        $bookingRoom = BookingRoom::where('booking_id', $bookingId)->findOrFail($roomId);

        if ($bookingRoom->isVirtual()) {
            return response()->json(['success' => false, 'code' => 'virtual_room', 'message' => 'Không thể tách folio phòng ảo thành lượt lưu trú.'], 422);
        }

        if ($bookingRoom->status === BookingRoom::STATUS_CANCELLED) {
            return response()->json(['success' => false, 'message' => 'Phòng đã hủy, không thể tách.'], 422);
        }
        if ($bookingRoom->status === BookingRoom::STATUS_CHECKED_OUT) {
            return response()->json(['success' => false, 'message' => 'Phòng đã checkout, không thể tách.'], 422);
        }

        $arrDate = \Carbon\Carbon::parse($bookingRoom->arrival_date)->startOfDay();
        $depDate = \Carbon\Carbon::parse($bookingRoom->departure_date)->startOfDay();

        if ($splitDate->lte($arrDate) || $splitDate->gte($depDate)) {
            return response()->json([
                'success' => false,
                'message' => 'Ngày tách phải nằm giữa ngày đến (' . $arrDate->toDateString() . ') và ngày đi (' . $depDate->toDateString() . ') của phòng.'
            ], 422);
        }

        try {
            \Illuminate\Support\Facades\DB::beginTransaction();

            $originalDepartureDate = $bookingRoom->departure_date->toDateString();

            // 1. Cập nhật ngày đi của đoạn đầu tiên
            $bookingRoom->departure_date = $splitDateStr;
            $bookingRoom->save();

            // 2. Tạo đoạn thứ hai (copy từ đoạn thứ nhất)
            $newBookingRoom = $bookingRoom->replicate();
            $newBookingRoom->id = null; // Tự động sinh ID mới dạng Gx
            $newBookingRoom->arrival_date = $splitDateStr;
            $newBookingRoom->departure_date = $originalDepartureDate;
            $newBookingRoom->status = BookingRoom::STATUS_BOOKED; // Reset về BOOKED cho đoạn sau
            $newBookingRoom->save();

            \Illuminate\Support\Facades\DB::commit();

            try {
                // Dòng 10: tách phòng thành hai giai đoạn
                $code = \App\Services\ActivityLogService::bookingCode($bookingRoom->booking_id);
                $d = fn ($v) => \App\Services\ActivityLogService::d($v);
                \App\Services\ActivityLogService::record('Modify', "* Cập nhật phòng thuê: tách phòng {$bookingRoom->id} Thành hai giai đoạn\n"
                    . "{$bookingRoom->id} - Ngày đến: {$d($bookingRoom->arrival_date)} - Ngày đi: {$d($bookingRoom->departure_date)}\n"
                    . "{$newBookingRoom->id} - Ngày đến: {$d($newBookingRoom->arrival_date)} - Ngày đi: {$d($newBookingRoom->departure_date)}", [
                    'screen' => \App\Support\ActivityScreen::ROOM_SCHEDULE,
                    'booking_code' => $code,
                    'room_code' => [$bookingRoom->id, $newBookingRoom->id],
                    'target_type' => 'BookingRoom',
                    'target_id' => $bookingRoom->id,
                    'target_label' => $code,
                ], $request);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Log split room error: ' . $e->getMessage());
            }

            return response()->json([
                'success' => true,
                'message' => 'Tách phòng thành công.',
                'data' => [
                    'original' => $bookingRoom,
                    'new'      => $newBookingRoom
                ]
            ]);
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Lỗi hệ thống khi tách phòng: ' . $e->getMessage()
            ], 500);
        }
    }

    /**
     * Tạo chi tiết ăn sáng cho trẻ em
     */
    private function createChildBreakfastDetails($child, $bRoom)
    {
        $isBaby = $child->age_group === 'baby';

        // Đọc tham số hệ thống từ hotel_configs
        $autoExtraChargeVal = \App\Models\HotelConfig::where('name', 'Booking_AutoExtraChargeBFChild')->value('value');
        $autoExtraCharge = (int) $autoExtraChargeVal === 1;

        // Xác định amount và extra charge
        $setting = \App\Models\HotelSetting::first();
        if ($isBaby) {
            $isFree = true;
            $isExtra = false;
            $amount = 0.0;
        } else {
            $isFree = false;
            $isExtra = $autoExtraCharge;
            if ($autoExtraCharge) {
                $amount = (float) ($setting?->breakfast_child_rate ?? 0);
            } else {
                $bfRateChild = \App\Models\HotelConfig::where('name', 'BreakfastRateChild')->value('value');
                $amount = (float) ($bfRateChild ?? $setting?->breakfast_child_rate ?? 0);
            }
        }

        // Dòng 417: phòng không ăn sáng thì trẻ em/em bé thêm vào cũng không ăn sáng.
        $roomBreakfast = $bRoom->breakfast === null ? true : (bool) $bRoom->breakfast;

        $current = Carbon::parse($bRoom->arrival_date);
        $departure = Carbon::parse($bRoom->departure_date);

        while ($current->lt($departure)) {
            \App\Models\BookingChildBreakfastDetail::create([
                'booking_child_id' => $child->id,
                'service_date'     => $current->toDateString(),
                'breakfast'        => $roomBreakfast,
                'is_free'          => $isFree,
                'is_extra_charge'  => $isExtra,
                'is_room'          => !$isExtra, // Nếu extra charge thì không phân bổ vào phòng (GIT)
                'amount'           => $roomBreakfast ? $amount : 0,
            ]);

            $current = $current->addDay();
        }
    }

    /**
     * Đồng bộ số lượng trẻ em / em bé cho phòng chưa check-in:
     * - Khi tăng: chỉ tạo thêm trẻ mới, không ảnh hưởng trẻ đã có
     * - Khi giảm: chỉ xóa các trẻ có mã lớn nhất (ID lớn nhất)
     */
    private function syncRoomChildCount(\App\Models\BookingRoom $room, string $ageGroup, int $targetCount, string $label): void
    {
        $targetCount = max(0, $targetCount);

        // Lấy danh sách trẻ em hiện có trong phòng theo nhóm tuổi, sắp xếp theo ID tăng dần
        $existingChildren = \App\Models\BookingChild::where('booking_room_id', $room->id)
            ->where('age_group', $ageGroup)
            ->orderByRaw('CAST(SUBSTRING(id, 2) AS UNSIGNED) ASC')
            ->get();
        $currentCount = $existingChildren->count();

        if ($targetCount > $currentCount) {
            $diff = $targetCount - $currentCount;
            for ($i = 0; $i < $diff; $i++) {
                $seq = $currentCount + $i + 1;
                $child = \App\Models\BookingChild::create([
                    'booking_id'      => $room->booking_id,
                    'booking_room_id' => $room->id,
                    'full_name'       => $label . ' ' . $seq,
                    'age_group'       => $ageGroup,
                    'child_status'    => 1,
                ]);
                $this->createChildBreakfastDetails($child, $room);
            }
        } elseif ($targetCount < $currentCount) {
            $toRemove = $currentCount - $targetCount;
            $childrenToRemove = \App\Models\BookingChild::where('booking_room_id', $room->id)
                ->where('age_group', $ageGroup)
                ->orderByRaw('CAST(SUBSTRING(id, 2) AS UNSIGNED) DESC')
                ->take($toRemove)
                ->get();

            $removeIds = $childrenToRemove->pluck('id')->toArray();
            if (!empty($removeIds)) {
                \App\Models\BookingChildBreakfastDetail::whereIn('booking_child_id', $removeIds)->delete();
                \App\Models\BookingRoomChild::whereIn('booking_child_id', $removeIds)->delete();
                \App\Models\BookingChild::whereIn('id', $removeIds)->delete();
            }
            app(\App\Services\ChildBreakfastService::class)->removeProjectedRowsWithoutChildren($room);
        }

        $col = $ageGroup === 'child' ? 'children_qty' : 'babies';
        $room->update([$col => $targetCount]);
    }

    /**
     * GET /bookings/{bookingId}/rooms/{roomId}/move-target-rooms
     * Lấy danh sách phòng trống khả dụng & phòng inhouse cho phép gộp
     */
    /**
     * Số phòng vật lý đang có khách In-House (đã check-in, chưa check-out),
     * không phụ thuộc ngày đi dự kiến.
     *
     * @return array<string, int> room_number => index
     */
    private function inHouseRoomNumbers(int|string $excludeBookingRoomId): array
    {
        return BookingRoom::where('id', '!=', $excludeBookingRoomId)
            ->stayOnly()
            ->where('status', BookingRoom::STATUS_CHECKED_IN)
            ->whereNotNull('room_number')
            ->where('room_number', '!=', '')
            ->pluck('room_number')
            ->unique()
            ->flip()
            ->all();
    }

    public function getMoveTargetRooms($bookingId, $roomId)
    {
        $bookingRoom = BookingRoom::where('booking_id', $bookingId)
            ->with(['guests.guest', 'roomClass', 'children', 'services'])
            ->findOrFail($roomId);

        if ($bookingRoom->isVirtual()) {
            return response()->json(['success' => false, 'code' => 'virtual_room', 'message' => 'Folio phòng ảo không có phòng đích để chuyển.'], 422);
        }

        $systemDate = $this->avService->getSystemDate();
        $moveDateStr = $systemDate->toDateString();
        $departureDateStr = $bookingRoom->departure_date->toDateString();

        $effectiveStartDate = ($bookingRoom->status === BookingRoom::STATUS_CHECKED_IN)
            ? max($moveDateStr, $bookingRoom->arrival_date->toDateString())
            : $bookingRoom->arrival_date->toDateString();

        // 1. Fetch available physical rooms (excluding internal/virtual rooms)
        $allRooms = \App\Models\Room::with(['roomClass', 'roomForm'])
            ->physical()
            ->where('room_number', '!=', $bookingRoom->room_number ?? '')
            ->get();

        $ratesMap = \App\Models\StandardRate::all()->keyBy('room_class_id');
        $inHouseRoomNumbers = $this->inHouseRoomNumbers($bookingRoom->id);

        $availableRooms = [];
        $statusLabels = [
            'vacant_ready'   => 'Ready',
            'vacant_clean'   => 'Vacant Clean',
            'vacant_dirty'   => 'Vacant Dirty',
            'turndown'       => 'Vacant Dirty',
            'occupied_ready' => 'Occupied',
            'occupied_clean' => 'Occupied Clean',
            'occupied_dirty' => 'Occupied Dirty',
            'ooo'            => 'Out of Service (OOO)',
            'oos'            => 'Out of Service (OOS)',
            'housekeeping'   => 'Housekeeping',
            'dnd'            => 'Do Not Disturb',
        ];

        foreach ($allRooms as $room) {
            // Note 30/09: phòng đang có khách ở chưa check out (kể cả quá ngày đi) không phải phòng trống.
            if (isset($inHouseRoomNumbers[$room->room_number])) {
                continue;
            }
            $isOccupied = $this->avService->isRoomNumberOccupied(
                $room->room_number,
                $effectiveStartDate,
                $departureDateStr,
                $bookingRoom->id
            );

            // Cho phép hiển thị các phòng vật lý đang trống trong giai đoạn ở (bao gồm cả phòng bẩn và chờ kiểm tra)
            // Loại trừ các phòng có trạng thái OOO, OOS hoặc đang sửa chữa
            if (!$isOccupied && !in_array($room->room_status_code, ['ooo', 'oos', 'occupied_ooo'], true)) {
                $stdRate = $ratesMap->get($room->room_class_id);

                $availableRooms[] = [
                    'id'               => $room->id,
                    'room_number'      => $room->room_number,
                    'room_class_id'    => $room->room_class_id,
                    'room_class_code'  => $room->roomClass?->code ?? $room->roomClass?->Ma ?? '',
                    'room_class_name'  => $room->roomClass?->name ?? '',
                    'room_form_name'   => $room->roomForm?->name ?? 'Double',
                    'floor'            => $room->floor,
                    'grid_row'         => (int)$room->grid_row,
                    'grid_column'      => (int)$room->grid_column,
                    'is_internal'      => (bool)$room->is_internal,
                    'is_virtual'       => (bool)$room->is_virtual,
                    'rate'             => (float)($stdRate?->rate ?? 0),
                    'extra_bed_rate'   => (float)($stdRate?->extra_bed_rate ?? 0),
                    'status'           => $room->room_status_code,
                    'room_status_code' => $room->room_status_code,
                    'clean_status'     => $room->clean_status,
                    'status_label'     => $statusLabels[$room->room_status_code] ?? $room->room_status_code,
                    'is_ready'         => $room->room_status_code === 'vacant_ready',
                ];
            }
        }

        usort($availableRooms, fn($a, $b) => strnatcasecmp($a['room_number'], $b['room_number']));

        // 2. List every physical In-House room. Dòng 292 (note 27/10): mọi phòng đang ở đều
        // được chọn để gộp, kể cả phòng có ngày đi sớm hơn phòng cần chuyển.
        $occupiedBookingRooms = BookingRoom::where('id', '!=', $bookingRoom->id)
            ->where('status', BookingRoom::STATUS_CHECKED_IN)
            ->whereHas('room', fn($q) => $q->physical())
            ->with(['guests.guest', 'roomClass', 'room.roomForm'])
            ->get();

        $occupiedRooms = [];
        foreach ($occupiedBookingRooms as $obrItem) {
            $activeOccupiedGuests = $obrItem->guests->where('status', '!=', 100);
            $primaryGuest = $activeOccupiedGuests->firstWhere('is_primary', 1)?->guest;
            $guestNames = $activeOccupiedGuests->map(fn($g) => $g->guest?->full_name)->filter()->values();
            $mainGuestName = $primaryGuest?->full_name ?? ($guestNames[0] ?? 'Khách');

            $statusText = "Inhouse guest: ({$obrItem->booking_id}) " . mb_strtoupper($mainGuestName);

            $occupiedRooms[] = [
                'booking_room_id' => $obrItem->id,
                'booking_id'      => $obrItem->booking_id,
                'booking_code'    => $obrItem->booking?->booking_code ?? $obrItem->id,
                'room_number'     => $obrItem->room_number,
                'room_class_id'   => $obrItem->room_class_id,
                'room_class_code' => $obrItem->roomClass?->code ?? $obrItem->roomClass?->Ma ?? '',
                'room_class_name' => $obrItem->roomClass?->name ?? '',
                'room_form_name'  => $obrItem->room?->roomForm?->name ?? 'Double',
                'floor'           => $obrItem->room?->floor,
                'grid_row'        => (int)($obrItem->room?->grid_row ?? 0),
                'grid_column'     => (int)($obrItem->room?->grid_column ?? 0),
                'is_internal'     => (bool)($obrItem->room?->is_internal ?? false),
                'is_virtual'      => (bool)($obrItem->room?->is_virtual ?? false),
                'guest_name'      => $mainGuestName,
                'all_guests'      => $guestNames,
                'arrival_date'    => $obrItem->arrival_date->toDateString(),
                'departure_date'  => $obrItem->departure_date->toDateString(),
                'rate'            => (float)$obrItem->rate,
                'extra_bed_rate'  => (float)($obrItem->extra_bed_rate ?? 0),
                'status_label'    => $statusText,
                'adults'          => $obrItem->adults,
                'children'        => $obrItem->children_count ?? 0,
            ];
        }

        usort($occupiedRooms, fn($a, $b) => strnatcasecmp($a['room_number'], $b['room_number']));

        // Khach da chuyen (status=100) khong con thuoc phong cu.
        $guests = $bookingRoom->guests->where('status', '!=', 100)->values()->map(function ($gPivot) {
            return [
                'guest_id'   => $gPivot->guest_id,
                'full_name'  => $gPivot->guest?->full_name ?? '',
                'is_primary' => (bool)$gPivot->is_primary,
                'is_child'   => false,
                // Dòng 555 (note 02/12): màn chọn khách chuyển ẩn khách đã check out sớm (status 2).
                'status'     => (int) $gPivot->status,
            ];
        });

        $assignedChildren = $bookingRoom->assignedChildren()->get();
        $children = ($assignedChildren->isNotEmpty() ? $assignedChildren : ($bookingRoom->children ? $bookingRoom->children->where('child_status', 0) : collect()))
            ->values()->map(function ($c) {
                return [
                    'guest_id'   => $c->id,
                    'full_name'  => $c->full_name ?: ($c->age_group === 'baby' ? 'Em bé' : 'Trẻ em'),
                    'is_primary' => false,
                    'is_child'   => true,
                    'age_group'  => $c->age_group,
                ];
            });

        if ($children->isEmpty()) {
            $fallbackChildren = collect();
            $childQty = (int)($bookingRoom->children_qty ?? 0);
            $babyQty = (int)($bookingRoom->babies ?? 0);

            for ($i = 1; $i <= $childQty; $i++) {
                $fallbackChildren->push([
                    'guest_id'   => 'CHILD_' . $i,
                    'full_name'  => "Trẻ em {$i}",
                    'is_primary' => false,
                    'is_child'   => true,
                    'age_group'  => 'child',
                ]);
            }
            for ($b = 1; $b <= $babyQty; $b++) {
                $fallbackChildren->push([
                    'guest_id'   => 'BABY_' . $b,
                    'full_name'  => "Em bé {$b}",
                    'is_primary' => false,
                    'is_child'   => true,
                    'age_group'  => 'baby',
                ]);
            }
            $children = $fallbackChildren;
        }

        return response()->json([
            'success' => true,
            'data' => [
                'current_room' => [
                    'id'               => $bookingRoom->id,
                    'booking_id'       => $bookingRoom->booking_id,
                    'booking_code'     => $bookingRoom->booking?->booking_code,
                    'room_number'      => $bookingRoom->room_number,
                    'room_class_id'    => $bookingRoom->room_class_id,
                    'room_class_code'  => $bookingRoom->roomClass?->code ?? $bookingRoom->roomClass?->Ma ?? '',
                    'room_class_name'  => $bookingRoom->roomClass?->name ?? '',
                    'room_form_name'   => $bookingRoom->room?->roomForm?->name ?? 'Double',
                    'arrival_date'     => $bookingRoom->arrival_date->toDateString(),
                    'departure_date'   => $bookingRoom->departure_date->toDateString(),
                    'move_date'        => $moveDateStr,
                    'status'           => $bookingRoom->status,
                    'is_do_not_move'   => (bool)$bookingRoom->is_do_not_move,
                    'rate'             => (float)$bookingRoom->rate,
                    'extra_bed_qty'    => (int)($bookingRoom->extra_bed_qty ?? 0),
                    'extra_bed_rate'   => (float)($bookingRoom->extra_bed_rate ?? 0),
                    'guests'           => $guests,
                    'children'         => $children,
                ],
                'available_rooms' => $availableRooms,
                'occupied_rooms'  => $occupiedRooms,
            ]
        ]);
    }

    /**
     * POST /bookings/{bookingId}/rooms/{roomId}/move
     * Thực hiện Chuyển phòng (Form A) hoặc Gộp phòng (Form B)
     */
    public function moveRoom(Request $request, $bookingId, $roomId)
    {
        $bookingRoom = BookingRoom::where('booking_id', $bookingId)
            ->with(['guests', 'children', 'services'])
            ->findOrFail($roomId);

        if ($bookingRoom->isVirtual()) {
            return response()->json(['success' => false, 'code' => 'virtual_room', 'message' => 'Không thể chuyển hoặc gộp folio phòng ảo như một lượt lưu trú.'], 422);
        }

        // 1. Check lock status (is_do_not_move)
        if ($bookingRoom->is_do_not_move) {
            return response()->json([
                'success' => false,
                'message' => "Phòng {$bookingRoom->room_number} đang bị khóa chuyển phòng (Do Not Move). Vui lòng mở khóa trước.",
            ], 422);
        }

        $request->validate([
            'move_type'          => 'required|in:available,merge',
            'reason'             => 'required|string|max:500',
            'target_room_number' => 'required|string',
            'selected_guest_ids' => 'nullable|array',
            'selected_child_ids' => 'nullable|array',
            'is_change_rate'     => 'nullable|boolean',
            'rate'               => 'nullable|numeric|min:0',
            'extra_bed_qty'      => 'nullable|integer|min:0',
            'extra_bed_rate'     => 'nullable|numeric|min:0',
        ], [
            'reason.required' => 'Vui lòng nhập lý do chuyển phòng.',
            'target_room_number.required' => 'Vui lòng chọn phòng đích.',
        ]);

        $moveType = $request->input('move_type');
        $reason = trim($request->input('reason'));
        $targetRoomNumber = trim($request->input('target_room_number'));
        $selectedGuestIds = $request->input('selected_guest_ids', []);
        $selectedChildIds = $request->input('selected_child_ids', []);
        $isChangeRate = filter_var($request->input('is_change_rate', false), FILTER_VALIDATE_BOOLEAN);

        // Lịch sử thao tác (dòng 50, 99): giá và tình trạng phòng cũ trước khi chuyển
        $logOldRate = $bookingRoom->rate;
        $logOldRoomStatus = $bookingRoom->room_number
            ? \App\Models\Room::where('room_number', $bookingRoom->room_number)->value('room_status_code')
            : null;

        $syncMovedChildren = function ($sourceRoom, $targetRoom, $children, string $moveDate, string $moveTime, string $user): void {
            foreach ($children as $child) {
                \App\Models\BookingRoomChild::updateOrCreate([
                    'booking_child_id' => $child->id,
                    'booking_room_id' => $sourceRoom->id,
                ], [
                    'status' => BookingRoom::STATUS_MOVED,
                    'actual_checkout_date' => $moveDate,
                    'actual_checkout_time' => $moveTime,
                    'checkout_by' => $user,
                ]);
                \App\Models\BookingRoomChild::updateOrCreate([
                    'booking_child_id' => $child->id,
                    'booking_room_id' => $targetRoom->id,
                ], [
                    'status' => BookingRoomGuest::STATUS_CHECKED_IN,
                    'actual_arrival_date' => $moveDate,
                    'actual_arrival_time' => $moveTime,
                    'actual_checkout_date' => $targetRoom->departure_date->toDateString(),
                    'actual_checkout_time' => \App\Support\StandardStayTimes::checkOut(),
                    'checkin_by' => $user,
                    'checkout_by' => null,
                ]);
                $child->update([
                    'booking_room_id' => $targetRoom->id,
                    'child_status' => BookingRoomGuest::STATUS_CHECKED_IN,
                ]);
            }
        };
        $getActiveChildren = function ($room) {
            $assigned = $room->assignedChildren()->get();
            return $assigned->isNotEmpty()
                ? $assigned
                : \App\Models\BookingChild::where('booking_room_id', $room->id)->where('child_status', 0)->get();
        };

        // Dòng 555 (note 01/12): khách đã check out trước (status 2) khi chuyển phòng giữ nguyên status 2,
        // ngày giờ đến/đi thực tế ở phòng mới; không bị kéo về đang ở và không tính vào số khách thực tế.
        $isEarlyCheckedOut = fn ($pivot) => (int) $pivot->status === BookingRoomGuest::STATUS_CHECKED_OUT;
        // Dòng 555 (note 02/12): màn chọn khách không hiện khách đã check out sớm. Khi mọi khách đang ở đều được chọn
        // thì khách đã check out đi theo (giữ status 2 ở phòng mới), để phòng cũ không còn sót khách.
        $withEarlyCheckedOutGuests = function ($guests, array $selected) use ($isEarlyCheckedOut): array {
            if (empty($selected)) {
                return $selected;
            }
            $selectedKeys = array_map('strval', $selected);
            $staying = $guests->reject($isEarlyCheckedOut)->pluck('guest_id')->map(fn ($id) => (string) $id);
            if ($staying->isEmpty() || $staying->diff($selectedKeys)->isNotEmpty()) {
                return $selected;
            }

            return array_values(array_unique(array_merge($selected, $guests->filter($isEarlyCheckedOut)->pluck('guest_id')->all())));
        };
        $earlyCheckedOutAttributes = fn ($pivot, string $sysDateStr, string $timeStr, string $currentUser) => [
            'status'               => BookingRoomGuest::STATUS_CHECKED_OUT,
            'actual_arrival_date'  => $pivot->actual_arrival_date?->toDateString() ?: $sysDateStr,
            'actual_arrival_time'  => $pivot->actual_arrival_time ?: $timeStr,
            'checkin_by'           => $pivot->checkin_by ?: $currentUser,
            'actual_checkout_date' => $pivot->actual_checkout_date?->toDateString() ?: $sysDateStr,
            'actual_checkout_time' => $pivot->actual_checkout_time ?: $timeStr,
            'checkout_by'          => $pivot->checkout_by ?: $currentUser,
            'breakfast'            => $pivot->breakfast,
        ];

        $currentUser = Auth::user()?->username ?? 'system';
        $systemDate = $this->avService->getSystemDate();
        $excludedGuestStatuses = [
            BookingRoomGuest::STATUS_CANCELLED,
            BookingRoomGuest::STATUS_NOSHOW,
            BookingRoomGuest::STATUS_MOVED,
        ];
        $inactiveGuestStatuses = array_merge(BookingRoomGuest::LEFT_STATUSES, [BookingRoomGuest::STATUS_NOSHOW]);
        $rawSelectedGuestIds = array_values(array_filter(
            (array) $selectedGuestIds,
            fn ($id) => $id !== null && $id !== ''
        ));
        $moveService = app(\App\Services\BookingRoomMoveService::class);

        if ($moveType === 'available') {
            DB::beginTransaction();
            try {
                // Khóa phòng nguồn và phòng vật lý đích trong transaction để tránh race condition chuyển trùng.
                $bookingRoom = BookingRoom::where('booking_id', $bookingId)
                    ->lockForUpdate()
                    ->find($roomId);
                if (!$bookingRoom) {
                    DB::rollBack();
                    return response()->json(['success' => false, 'message' => 'Không tìm thấy phòng nguồn để chuyển.'], 404);
                }

                if ($bookingRoom->isVirtual()) {
                    DB::rollBack();
                    return response()->json(['success' => false, 'code' => 'virtual_room', 'message' => 'Không thể chuyển hoặc gộp folio phòng ảo như một lượt lưu trú.'], 422);
                }
                if ($bookingRoom->is_do_not_move) {
                    DB::rollBack();
                    return response()->json([
                        'success' => false,
                        'message' => "Phòng {$bookingRoom->room_number} đang bị khóa chuyển phòng (Do Not Move). Vui lòng mở khóa trước.",
                    ], 422);
                }
                if (!in_array((int) $bookingRoom->status, [BookingRoom::STATUS_BOOKED, BookingRoom::STATUS_CHECKED_IN], true)) {
                    DB::rollBack();
                    return response()->json([
                        'success' => false,
                        'message' => 'Phòng không ở trạng thái hợp lệ để chuyển phòng.',
                    ], 422);
                }

                // Form A: Move to Available Room
                $physicalRoom = \App\Models\Room::where('room_number', $targetRoomNumber)->lockForUpdate()->first();
                if (!$physicalRoom) {
                    DB::rollBack();
                    return response()->json(['success' => false, 'message' => "Không tìm thấy số phòng {$targetRoomNumber} trong hệ thống."], 422);
                }

                if (isset($this->inHouseRoomNumbers($bookingRoom->id)[$targetRoomNumber])) {
                    DB::rollBack();
                    return response()->json([
                        'success' => false,
                        'message' => "Phòng {$targetRoomNumber} đang có khách ở chưa check out, không thể chuyển phòng.",
                    ], 422);
                }

                // Kiểm tra trạng thái phòng đích
                $statusCode = $physicalRoom->room_status_code;
                if (in_array($statusCode, ['vacant_dirty', 'turndown', 'occupied_dirty']) || $physicalRoom->clean_status === 'dirty' || $physicalRoom->status === 'dirty') {
                    DB::rollBack();
                    return response()->json([
                        'success' => false,
                        'message' => 'Phòng đang trong tình trạng phòng bẩn, không thể chuyển phòng '
                    ], 422);
                }

                if (in_array($statusCode, ['vacant_clean', 'occupied_clean'])) {
                    DB::rollBack();
                    return response()->json([
                        'success' => false,
                        'message' => 'Phòng đang trong tình trạng chờ kiểm tra, không thể chuyển phòng '
                    ], 422);
                }

                if ($statusCode !== 'vacant_ready') {
                    DB::rollBack();
                    return response()->json([
                        'success' => false,
                        'message' => 'Vui lòng kiểm tra tình trạng phòng (Chỉ cho phép chuyển đến phòng ở trạng thái Sẵn sàng)'
                    ], 422);
                }

                $moveDateStr = ($bookingRoom->status === BookingRoom::STATUS_CHECKED_IN)
                    ? max($systemDate->toDateString(), $bookingRoom->arrival_date->toDateString())
                    : $bookingRoom->arrival_date->toDateString();
                $departureDateStr = $bookingRoom->departure_date->toDateString();

                if ($this->avService->isRoomNumberOccupied($targetRoomNumber, $moveDateStr, $departureDateStr, $bookingRoom->id)) {
                    DB::rollBack();
                    return response()->json([
                        'success' => false,
                        'message' => "Số phòng {$targetRoomNumber} đã có khách ở hoặc đã được phân phòng trong khoảng thời gian {$moveDateStr} đến {$departureDateStr}.",
                    ], 422);
                }

                // Kiểm tra over phòng theo AllowOverRoomTypeRoomKind
                $isSameClass = (int)$bookingRoom->room_class_id === (int)$physicalRoom->room_class_id;
                if (!$isSameClass) {
                    $targetClassId = (int)$physicalRoom->room_class_id;
                    $confirmOverRoom = filter_var($request->input('confirm_over_room', false), FILTER_VALIDATE_BOOLEAN);

                    $overViolation = $this->checkOverAvForRoomClass($targetClassId, $moveDateStr, $departureDateStr);
                    if ($overViolation['is_over']) {
                        $allowOverConfig = HotelConfig::where('name', 'AllowOverRoomTypeRoomKind')->first()?->value ?? '0';
                        if ($allowOverConfig == '0') {
                            DB::rollBack();
                            return response()->json([
                                'success' => false,
                                'message' => 'Loại phòng đã bị over, không thể chuyển phòng'
                            ], 422);
                        } else {
                            if (!$confirmOverRoom) {
                                DB::rollBack();
                                return response()->json([
                                    'success' => false,
                                    'require_over_confirm' => true,
                                    'message' => 'Loại phòng đã bị over, bạn có muốn tiếp tục'
                                ], 422);
                            }
                        }
                    }
                }

                $now = \Carbon\Carbon::now();
                $timeStr = $now->format('H:i:s');
                $sysDateStr = $systemDate->toDateString();

                $allGuests = $bookingRoom->guests()->whereNotIn('status', $excludedGuestStatuses)->get();
                $activeChildren = $getActiveChildren($bookingRoom);
                $childrenToMove = $activeChildren->whereIn('id', $selectedChildIds);
                $allGuestsCount = $allGuests->count();
                $selectedGuestIds = $withEarlyCheckedOutGuests($allGuests, $rawSelectedGuestIds);
                $movedGuestPivots = empty($selectedGuestIds)
                    ? $allGuests
                    : $allGuests->whereIn('guest_id', $selectedGuestIds);
                $movedGuestIds = $movedGuestPivots->pluck('guest_id')->toArray();
                $isAllGuestsMoved = $movedGuestPivots->count() === $allGuestsCount && $childrenToMove->count() === $activeChildren->count();

                $movedAdultsCount = $movedGuestPivots->reject($isEarlyCheckedOut)->count(); // Số khách đang ở được chuyển (không tính khách đã check out - dòng 555)
                $movedChildrenCount = $childrenToMove->count();
                $movedBabiesCount = $childrenToMove->where('age_group', 'baby')->count();
                $movedRegularChildrenCount = $movedChildrenCount - $movedBabiesCount;

                if (
                    $bookingRoom->status === BookingRoom::STATUS_CHECKED_IN
                    && (
                        (!empty($rawSelectedGuestIds) && $movedAdultsCount === 0)
                        || ($allGuests->isNotEmpty() && $movedAdultsCount === 0)
                    )
                ) {
                    DB::rollBack();
                    return response()->json([
                        'success' => false,
                        'message' => 'Vui lòng chọn ít nhất 1 khách đang ở để chuyển phòng.',
                    ], 422);
                }

                if ($activeChildren->isNotEmpty() && $movedGuestPivots->count() === $allGuestsCount && $movedChildrenCount < $activeChildren->count()) {
                    DB::rollBack();
                    return response()->json(['success' => false, 'message' => 'Không thể chuyển toàn bộ người lớn mà để trẻ em ở lại phòng cũ.'], 422);
                }

                if ($bookingRoom->status === BookingRoom::STATUS_CHECKED_IN) {
                    $originalArrivalStr = $bookingRoom->actual_arrival_date
                        ? $bookingRoom->actual_arrival_date->toDateString()
                        : $bookingRoom->arrival_date->toDateString();
                    $originalDepartureStr = $bookingRoom->departure_date->toDateString();

                    // --- 1. PREPARE NEW ROOM (Sp2100) ---
                    $attributes = $bookingRoom->getAttributes();
                    unset($attributes['id'], $attributes['created_at'], $attributes['updated_at'], $attributes['deleted_at']);

                    $attributes['room_class_id']       = $physicalRoom->room_class_id;
                    $attributes['RoomKind']            = $physicalRoom->room_form_id ?? $bookingRoom->RoomKind;
                    $attributes['room_number']         = $targetRoomNumber;
                    $attributes['status']              = BookingRoom::STATUS_CHECKED_IN;
                    $attributes['arrival_date']        = $sysDateStr;
                    $attributes['departure_date']      = $originalDepartureStr;
                    $attributes['actual_arrival_date'] = $originalArrivalStr;
                    $attributes['arrival_time']        = $timeStr;
                    $segmentNights = max(0, \Carbon\Carbon::parse($sysDateStr)->diffInDays(\Carbon\Carbon::parse($originalDepartureStr), false));
                    $attributes['ActutalNumOfDays']    = $segmentNights;
                    $attributes['NumOfDays']           = $segmentNights;
                    $attributes['adults']              = $movedAdultsCount > 0 ? $movedAdultsCount : max(1, (int) $bookingRoom->adults);
                    $attributes['children_qty']        = $movedRegularChildrenCount;
                    $attributes['babies']              = $movedBabiesCount;
                    $attributes['check_in_user']       = $bookingRoom->check_in_user ?: $currentUser;
                    $attributes['check_out_user']      = null;
                    $attributes['CheckoutDate']        = $originalDepartureStr;
                    $attributes['CheckoutTime']        = \App\Support\StandardStayTimes::checkOut();
                    $attributes['move_room']           = null;
                    $attributes['created_by']          = $currentUser;
                    $attributes['updated_by']          = $currentUser;

                    $origArrivalFormatted = \Carbon\Carbon::parse($originalArrivalStr)->format('d-m-Y');
                    $attributes['note'] = trim("From Room {$bookingRoom->room_number}, old arrival date: {$origArrivalFormatted}" . ($reason ? " | Lý do: {$reason}" : ""));

                    if ($isChangeRate) {
                        if ($request->has('rate')) $attributes['rate'] = $request->rate;
                        if ($request->has('extra_bed_qty')) $attributes['extra_bed_qty'] = $request->extra_bed_qty;
                        if ($request->has('extra_bed_rate')) $attributes['extra_bed_rate'] = $request->extra_bed_rate;
                        if ($request->filled('rate_code')) $attributes['rate_code'] = $request->rate_code;
                        elseif ($request->has('rate') && (float)$request->rate !== (float)$bookingRoom->rate) $attributes['rate_code'] = null;
                    }

                    // Insert new booking room record (Sp2100)
                    $newRoom = BookingRoom::create($attributes);
                    // The model's legacy creation hook normalizes active
                    // zero-length non-Day-Use stays to one night. This row is
                    // a deliberate move segment, so persist its date-derived
                    // zero-night count after creation.
                    if ($segmentNights === 0) {
                        $newRoom->forceFill([
                            'ActutalNumOfDays' => 0,
                            'NumOfDays' => 0,
                        ])->save();
                    }

                    // Chuẩn hóa dữ liệu khách cũ trước khi tách lịch sử chuyển phòng.
                    // Legacy có thể để trống giờ đến ở booking_room_guests.
                    $arrivalTime = $bookingRoom->arrival_time ?: $timeStr;
                    \App\Models\BookingRoomGuest::where('booking_room_id', $bookingRoom->id)
                        ->whereIn('guest_id', $movedGuestIds)
                        ->whereNull('actual_arrival_time')
                        ->update([
                            'actual_arrival_date' => $originalArrivalStr,
                            'actual_arrival_time' => $arrivalTime,
                        ]);

                    $earlyMovedIds = $movedGuestPivots->filter($isEarlyCheckedOut)->pluck('guest_id')->all();
                    $stayingMovedIds = $movedGuestPivots->reject($isEarlyCheckedOut)->pluck('guest_id')->all();

                    // --- 2. HANDLE OLD ROOM (Sp2100 & Sp2200 & Sp2500) ---
                    $activeAdultsCount = $allGuests->reject($isEarlyCheckedOut)->count();
                    if ($isAllGuestsMoved) {
                        // Dự án mới lưu departure_date là ngày checkout, không trừ một ngày.
                        // Tính số đêm theo ngày bắt đầu đoạn lưu trú hiện tại (arrival_date) để khớp khi chuyển nhiều chặng.
                        $actualDaysStayed = max(0, \Carbon\Carbon::parse($bookingRoom->arrival_date->toDateString())->diffInDays(\Carbon\Carbon::parse($sysDateStr), false));

                        $bookingRoom->update([
                            'departure_date'   => $sysDateStr,
                            'ActutalNumOfDays' => $actualDaysStayed,
                            'NumOfDays'        => $actualDaysStayed, // Dòng 183: phòng cũ chỉ ở $actualDaysStayed đêm (0 nếu chuyển cùng ngày)
                            'status'           => 100, // Status 100 = Chuyển phòng
                            'move_room'        => $newRoom->id,
                            'departure_time'   => $timeStr,
                            'CheckoutDate'     => $sysDateStr,
                            'CheckoutTime'     => $timeStr,
                            'reason'           => $reason,
                            'check_out_user'   => $currentUser,
                            'note'             => trim(($bookingRoom->note ? $bookingRoom->note . ' | ' : '') . "Đã chuyển toàn bộ sang phòng {$targetRoomNumber}: {$reason}"),
                            'updated_by'       => $currentUser,
                        ]);

                        // Update physical room status to dirty chỉ khi không còn lượt lưu trú khác đang ở tại buồng đó.
                        if (!empty($bookingRoom->room_number)) {
                            $stillOccupied = BookingRoom::stayOnly()
                                ->where('room_number', $bookingRoom->room_number)
                                ->where('status', BookingRoom::STATUS_CHECKED_IN)
                                ->where('id', '!=', $bookingRoom->id)
                                ->exists();
                            if (!$stillOccupied) {
                                \App\Models\Room::where('room_number', $bookingRoom->room_number)->update(['room_status_code' => 'vacant_dirty']);
                            }
                        }
                    } else {
                        // Partial move -> Old room remains Checked-In (Status = 1), update remaining guest count theo khách thực tế đang ở
                        $remainingAdults = max(1, $activeAdultsCount - $movedAdultsCount);
                        $remainingChildren = max(0, ($bookingRoom->children_qty ?? 0) - $movedRegularChildrenCount);

                        $bookingRoom->update([
                            'adults'       => $remainingAdults,
                            'children_qty' => $remainingChildren,
                            'babies'       => max(0, (int) ($bookingRoom->babies ?? 0) - $movedBabiesCount),
                            'reason'       => $reason,
                            'note'         => trim(($bookingRoom->note ? $bookingRoom->note . ' | ' : '') . "Đã chuyển {$movedAdultsCount} khách sang phòng {$targetRoomNumber}: {$reason}"),
                            'updated_by'   => $currentUser,
                        ]);
                    }

                    // Sp2200: Chuyển khách đã out sớm về status=100 mà giữ nguyên ngày/giờ checkout gốc (dòng 555);
                    // khách đang ở cập nhật mốc chuyển phòng; khách hủy/no-show giữ nguyên trạng thái.
                    if ($earlyMovedIds) {
                        \App\Models\BookingRoomGuest::where('booking_room_id', $bookingRoom->id)
                            ->whereIn('guest_id', $earlyMovedIds)
                            ->update([
                                'status'     => BookingRoomGuest::STATUS_MOVED,
                                'is_primary' => false,
                            ]);
                    }
                    if ($stayingMovedIds) {
                        \App\Models\BookingRoomGuest::where('booking_room_id', $bookingRoom->id)
                            ->whereIn('guest_id', $stayingMovedIds)
                            ->update([
                                'status'               => BookingRoomGuest::STATUS_MOVED,
                                'is_primary'           => false,
                                'actual_checkout_date' => $sysDateStr,
                                'actual_checkout_time' => $timeStr,
                                'checkout_by'          => $currentUser,
                            ]);
                    }
                    app(\App\Services\GuestStatusSyncService::class)->syncForGuestIds($movedGuestIds);

                    // --- 3. INSERT GUESTS INTO NEW ROOM (Sp2200) ---
                    $stayingMovedPivots = $movedGuestPivots->reject($isEarlyCheckedOut);
                    $hasPrimaryInMoved = $stayingMovedPivots->contains(fn ($g) => (bool) $g->is_primary);
                    $assignedNewPrimary = false;
                    foreach ($movedGuestPivots as $gPivot) {
                        if ($isEarlyCheckedOut($gPivot)) {
                            \App\Models\BookingRoomGuest::create([
                                'booking_room_id' => $newRoom->id,
                                'guest_id'        => $gPivot->guest_id,
                                'is_primary'      => false,
                            ] + $earlyCheckedOutAttributes($gPivot, $sysDateStr, $timeStr, $currentUser));
                            continue;
                        }
                        $isPrimaryForNew = $hasPrimaryInMoved
                            ? ((bool) $gPivot->is_primary && !$assignedNewPrimary)
                            : !$assignedNewPrimary;
                        if ($isPrimaryForNew) {
                            $assignedNewPrimary = true;
                        }
                        \App\Models\BookingRoomGuest::create([
                            'booking_room_id'      => $newRoom->id,
                            'guest_id'             => $gPivot->guest_id,
                            'is_primary'           => $isPrimaryForNew,
                            'status'               => BookingRoom::STATUS_CHECKED_IN,
                            'actual_arrival_date'  => $sysDateStr,
                            'actual_arrival_time'  => $timeStr,
                            'checkin_by'           => $currentUser,
                            'actual_checkout_date' => $originalDepartureStr,
                            'actual_checkout_time' => \App\Support\StandardStayTimes::checkOut(),
                            'breakfast'            => $gPivot->breakfast,
                        ]);
                    }

                    // guests.guest_status tính lại theo trạng thái ở phòng mới (khách đã check out giữ 2).
                    app(\App\Services\GuestStatusSyncService::class)->syncForGuestIds($movedGuestIds);

                    if ($childrenToMove->isNotEmpty()) {
                        $syncMovedChildren($bookingRoom, $newRoom, $childrenToMove, $sysDateStr, $timeStr, $currentUser);
                    }

                    // Chuyển bill đang nằm ở phòng (giữ nguyên bill ở Master, hỗ trợ cả bill chưa gán khách/bill legacy RentalRoomId1).
                    $primaryMovedGuestId = $stayingMovedPivots->first(fn ($g) => (bool) $g->is_primary)?->guest_id;
                    if ($isAllGuestsMoved) {
                        $moveService->activeRoomBillsQuery($bookingRoom)
                            ->update(['RentalRoomId2' => $newRoom->id]);
                        // Dòng 512: thanh toán/cọc + hóa đơn thanh toán đi theo phòng mới.
                        $moveService->transferPayments($bookingRoom, $newRoom, $movedGuestIds, true);
                    } else {
                        $includeUnassigned = $primaryMovedGuestId !== null;
                        $moveService->activeRoomBillsQuery($bookingRoom)
                            ->where(function ($guestQuery) use ($movedGuestIds, $includeUnassigned) {
                                $guestQuery->whereIn('CustomerId2', $movedGuestIds)
                                    ->orWhere(function ($originalGuest) use ($movedGuestIds) {
                                        $originalGuest->whereIn('CustomerId1', $movedGuestIds)
                                            ->where(fn ($blank) => $blank->whereNull('CustomerId2')->orWhere('CustomerId2', '')->orWhere('CustomerId2', '0'));
                                    });
                                if ($includeUnassigned) {
                                    $guestQuery->orWhere(function ($unassigned) {
                                        $unassigned->where(fn ($b) => $b->whereNull('CustomerId2')->orWhere('CustomerId2', '')->orWhere('CustomerId2', '0'))
                                            ->where(fn ($b) => $b->whereNull('CustomerId1')->orWhere('CustomerId1', '')->orWhere('CustomerId1', '0'));
                                    });
                                }
                            })
                            ->update(['RentalRoomId2' => $newRoom->id]);
                        // Dòng 512: chuyển lẻ không cướp thanh toán đã gán rõ cho khách phụ ở lại.
                        $moveService->transferPayments($bookingRoom, $newRoom, $movedGuestIds, false, $includeUnassigned);
                    }

                    if (!$isAllGuestsMoved) {
                        $sourceHasPrimary = \App\Models\BookingRoomGuest::where('booking_room_id', $bookingRoom->id)
                            ->where('is_primary', true)
                            ->whereNotIn('status', $inactiveGuestStatuses)
                            ->exists();
                        if (!$sourceHasPrimary) {
                            \App\Models\BookingRoomGuest::where('booking_room_id', $bookingRoom->id)->update(['is_primary' => false]);
                            \App\Models\BookingRoomGuest::where('booking_room_id', $bookingRoom->id)
                                ->whereNotIn('status', $inactiveGuestStatuses)
                                ->orderBy('id')
                                ->first()
                                ?->update(['is_primary' => true]);
                        }
                    }

                    // --- 4. TRANSFER LINKED RECORDS (Sp2401, Sp2102, Sp2107, Sp3000, Sp3002) ---
                    if ($isAllGuestsMoved) {
                        // Sp2401 & Sp2102 & Sp3000: Transfer future/unbilled services from system_date onwards
                        $moveService->transferUnpostedServices(
                            $bookingRoom,
                            $newRoom,
                            $sysDateStr,
                            $originalDepartureStr,
                        );

                        // Sp2107: Transfer special requests
                        \App\Models\BookingRoomSpecialRequest::where('booking_room_id', $bookingRoom->id)
                            ->update(['booking_room_id' => $newRoom->id]);

                    } else {
                        $moveService->copyUnpostedServices(
                            $bookingRoom,
                            $newRoom,
                            $sysDateStr,
                            $originalDepartureStr,
                            $movedGuestIds,
                        );
                    }
                    if ($this->moveChangesRoomRate($request, $logOldRate)) {
                        $this->applyChangedRateToNights($newRoom, $request);
                    }
                    // A room move keeps the stay in-house. Re-read the room
                    // statuses so a stale reservation header cannot survive
                    // the move, and so the header never drops to 0 mid-flow.
                    $this->bookingStatusSyncService->sync($bookingRoom->booking_id);

                    DB::commit();

                    try {
                        \App\Services\ActivityLogService::logRoomMove($bookingRoom, $newRoom->fresh(), $movedGuestIds ?? [], $reason, $logOldRate, $logOldRoomStatus, $request);
                    } catch (\Throwable $e) {
                        \Illuminate\Support\Facades\Log::warning('Log room move error: ' . $e->getMessage());
                    }

                    return response()->json([
                        'success' => true,
                        'message' => "Chuyển phòng {$bookingRoom->room_number} sang phòng {$targetRoomNumber} thành công!",
                        'data'    => $newRoom->fresh(),
                    ]);
                } else {
                    // Reserved state room change
                    $oldNumber = $bookingRoom->room_number;
                    $updateData = [
                        'room_number'   => $targetRoomNumber,
                        'room_class_id' => $physicalRoom->room_class_id,
                        'RoomKind'      => $physicalRoom->room_form_id ?? $bookingRoom->RoomKind,
                        'note'          => trim(($bookingRoom->note ? $bookingRoom->note . ' | ' : '') . "Đổi phòng từ {$oldNumber} sang {$targetRoomNumber}: {$reason}"),
                        'updated_by'    => $currentUser,
                    ];

                    if ($isChangeRate) {
                        if ($request->has('rate')) $updateData['rate'] = $request->rate;
                        if ($request->has('extra_bed_qty')) $updateData['extra_bed_qty'] = $request->extra_bed_qty;
                        if ($request->has('extra_bed_rate')) $updateData['extra_bed_rate'] = $request->extra_bed_rate;
                        if ($request->filled('rate_code')) $updateData['rate_code'] = $request->rate_code;
                        elseif ($request->has('rate') && (float)$request->rate !== (float)$bookingRoom->rate) $updateData['rate_code'] = null;
                    }
                    $bookingRoom->update($updateData);
                    if ($this->moveChangesRoomRate($request, $logOldRate)) {
                        $this->applyChangedRateToNights($bookingRoom, $request);
                    }

                    DB::commit();

                    try {
                        $before = $bookingRoom->replicate();
                        $before->id = $bookingRoom->id;
                        $before->room_number = $oldNumber;
                        \App\Services\ActivityLogService::logRoomMove($before, $bookingRoom->fresh(), [], $reason, $logOldRate, null, $request);
                    } catch (\Throwable $e) {
                        \Illuminate\Support\Facades\Log::warning('Log room change error: ' . $e->getMessage());
                    }

                    return response()->json([
                        'success' => true,
                        'message' => "Đổi số phòng sang {$targetRoomNumber} thành công!",
                        'data'    => $bookingRoom->fresh(),
                    ]);
                }
            } catch (\Throwable $e) {
                DB::rollBack();
                return response()->json(['success' => false, 'message' => 'Lỗi khi xử lý chuyển phòng: ' . $e->getMessage()], 500);
            }

        } else if ($moveType === 'merge') {
            DB::beginTransaction();
            try {
                // Tra ứng viên phòng đích (bỏ phòng ảo qua stayOnly) và khóa theo thứ tự id tăng dần để tránh deadlock.
                $candidateTargetId = BookingRoom::stayOnly()
                    ->where('room_number', $targetRoomNumber)
                    ->where('status', BookingRoom::STATUS_CHECKED_IN)
                    ->where('id', '!=', $roomId)
                    ->value('id');

                $lockIds = array_values(array_unique(array_filter([$roomId, $candidateTargetId])));
                sort($lockIds);
                $lockedRooms = BookingRoom::whereIn('id', $lockIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');

                $bookingRoom = $lockedRooms->get($roomId);
                if (!$bookingRoom || (string) $bookingRoom->booking_id !== (string) $bookingId) {
                    DB::rollBack();
                    return response()->json(['success' => false, 'message' => 'Không tìm thấy phòng nguồn để gộp.'], 404);
                }
                if ($bookingRoom->isVirtual()) {
                    DB::rollBack();
                    return response()->json(['success' => false, 'code' => 'virtual_room', 'message' => 'Không thể chuyển hoặc gộp folio phòng ảo như một lượt lưu trú.'], 422);
                }
                if ($bookingRoom->is_do_not_move) {
                    DB::rollBack();
                    return response()->json([
                        'success' => false,
                        'message' => "Phòng {$bookingRoom->room_number} đang bị khóa chuyển phòng (Do Not Move). Vui lòng mở khóa trước.",
                    ], 422);
                }
                if ((int) $bookingRoom->status !== BookingRoom::STATUS_CHECKED_IN) {
                    DB::rollBack();
                    return response()->json(['success' => false, 'message' => 'Chỉ có thể gộp phòng đang lưu trú (In-house).'], 422);
                }

                $targetBookingRoom = $candidateTargetId ? $lockedRooms->get($candidateTargetId) : null;
                if (
                    !$targetBookingRoom
                    || $targetBookingRoom->isVirtual()
                    || (int) $targetBookingRoom->status !== BookingRoom::STATUS_CHECKED_IN
                    || (string) $targetBookingRoom->room_number !== (string) $targetRoomNumber
                ) {
                    $targetBookingRoom = BookingRoom::stayOnly()
                        ->where('room_number', $targetRoomNumber)
                        ->where('status', BookingRoom::STATUS_CHECKED_IN)
                        ->where('id', '!=', $bookingRoom->id)
                        ->lockForUpdate()
                        ->first();
                }

                if (!$targetBookingRoom) {
                    DB::rollBack();
                    return response()->json(['success' => false, 'message' => "Không tìm thấy phòng đang ở (In-house) {$targetRoomNumber} để gộp."], 422);
                }

                $activeGuests = $bookingRoom->guests()->whereNotIn('status', $excludedGuestStatuses)->get();
                $totalAdultsCount = $activeGuests->count();
                $activeChildren = $getActiveChildren($bookingRoom);
                $childrenToMove = $activeChildren->whereIn('id', $selectedChildIds);

                $selectedGuestIds = $withEarlyCheckedOutGuests($activeGuests, $rawSelectedGuestIds);
                $guestsToMove = empty($selectedGuestIds)
                    ? $activeGuests
                    : $activeGuests->whereIn('guest_id', $selectedGuestIds);
                $movedGuestIds = $guestsToMove->pluck('guest_id')->toArray();
                $movedPivotCount = count($movedGuestIds);
                // Dòng 555: khách đã check out không tính vào số khách thực tế đang ở.
                $movedAdultsCount = $guestsToMove->reject($isEarlyCheckedOut)->count();
                $activeAdultsCount = $activeGuests->reject($isEarlyCheckedOut)->count();
                $movedChildrenCount = $childrenToMove->count();
                $movedBabiesCount = $childrenToMove->where('age_group', 'baby')->count();
                $movedRegularChildrenCount = $movedChildrenCount - $movedBabiesCount;
                $isAllGuestsMoved = $movedPivotCount === $totalAdultsCount && $movedChildrenCount === $activeChildren->count();

                if ($activeChildren->isNotEmpty() && $movedPivotCount === $totalAdultsCount && $movedChildrenCount < $activeChildren->count()) {
                    DB::rollBack();
                    return response()->json(['success' => false, 'message' => 'Không thể chuyển toàn bộ người lớn mà để trẻ em ở lại phòng cũ.'], 422);
                }

                if ($movedAdultsCount === 0) {
                    DB::rollBack();
                    return response()->json([
                        'success' => false,
                        'message' => 'Vui lòng chọn ít nhất 1 khách để chuyển sang phòng gộp.',
                    ], 422);
                }

                // Kiểm tra trùng khách đang ở sẵn trong phòng đích để không đếm trùng adults và không hạ status=2 đè khách đang ở.
                $existingTargetActiveGuestIds = \App\Models\BookingRoomGuest::where('booking_room_id', $targetBookingRoom->id)
                    ->whereNotIn('status', $inactiveGuestStatuses)
                    ->pluck('guest_id')
                    ->map(fn ($id) => (string) $id)
                    ->all();
                $actuallyNewAdultsCount = $guestsToMove
                    ->reject($isEarlyCheckedOut)
                    ->reject(fn ($g) => in_array((string) $g->guest_id, $existingTargetActiveGuestIds, true))
                    ->count();

                // Check if adding moved guests will exceed target room capacity
                $targetPhysicalRoom = \App\Models\Room::where('room_number', $targetRoomNumber)->lockForUpdate()->first();
                $maxCapacity = $targetPhysicalRoom?->max_guests
                            ?? $targetPhysicalRoom?->roomForm?->max_adults
                            ?? 2;

                $currentAdults = $targetBookingRoom->adults ?? 1;
                $newTotalAdults = $currentAdults + $actuallyNewAdultsCount;

                if ($newTotalAdults > $maxCapacity && !$request->boolean('confirm_exceed_capacity')) {
                    DB::rollBack();
                    return response()->json([
                        'success'                  => false,
                        'require_capacity_confirm' => true,
                        'message'                  => "Số người sau khi gộp ({$newTotalAdults} người) vượt quá sức chứa tối đa của phòng {$targetRoomNumber} ({$maxCapacity} người). Bạn có muốn tiếp tục gộp không?",
                    ], 422);
                }

                $timeStr = \Carbon\Carbon::now()->format('H:i:s');
                $sysDateStr = $systemDate->toDateString();
                $arrivalTime = $bookingRoom->arrival_time ?: $timeStr;
                \App\Models\BookingRoomGuest::where('booking_room_id', $bookingRoom->id)
                    ->whereIn('guest_id', $movedGuestIds)
                    ->whereNull('actual_arrival_time')
                    ->update([
                        'actual_arrival_date' => $bookingRoom->actual_arrival_date?->toDateString() ?: $bookingRoom->arrival_date->toDateString(),
                        'actual_arrival_time' => $arrivalTime,
                    ]);

                // --- 1. UPDATE OLD ROOM GUESTS (Sp2200) -> Status = 100 ---
                // Giữ nguyên mốc checkout gốc cho khách đã out sớm (status=2); khách hủy/no-show giữ nguyên trạng thái.
                $earlyMovedIds = $guestsToMove->filter($isEarlyCheckedOut)->pluck('guest_id')->all();
                $stayingMovedIds = $guestsToMove->reject($isEarlyCheckedOut)->pluck('guest_id')->all();
                if ($earlyMovedIds) {
                    \App\Models\BookingRoomGuest::where('booking_room_id', $bookingRoom->id)
                        ->whereIn('guest_id', $earlyMovedIds)
                        ->update([
                            'status'     => BookingRoomGuest::STATUS_MOVED,
                            'is_primary' => false,
                        ]);
                }
                if ($stayingMovedIds) {
                    \App\Models\BookingRoomGuest::where('booking_room_id', $bookingRoom->id)
                        ->whereIn('guest_id', $stayingMovedIds)
                        ->update([
                            'status'               => BookingRoomGuest::STATUS_MOVED,
                            'is_primary'           => false,
                            'actual_checkout_date' => $sysDateStr,
                            'actual_checkout_time' => $timeStr,
                            'checkout_by'          => $currentUser,
                        ]);
                }
                app(\App\Services\GuestStatusSyncService::class)->syncForGuestIds($movedGuestIds);

                // --- 2. INSERT GUESTS INTO TARGET INHOUSE ROOM (Sp2200) -> Status = 1 ---
                foreach ($guestsToMove as $gPivot) {
                    $existingTargetGuest = \App\Models\BookingRoomGuest::where('booking_room_id', $targetBookingRoom->id)
                        ->where('guest_id', $gPivot->guest_id)
                        ->first();
                    if ($isEarlyCheckedOut($gPivot)) {
                        // Không ghi đè khách đang thực sự ở trong phòng đích bằng bản ghi status=2 từ phòng nguồn.
                        if ($existingTargetGuest && !in_array((int) $existingTargetGuest->status, $inactiveGuestStatuses, true)) {
                            continue;
                        }
                        \App\Models\BookingRoomGuest::updateOrCreate([
                            'booking_room_id' => $targetBookingRoom->id,
                            'guest_id'        => $gPivot->guest_id,
                        ], ['is_primary' => false] + $earlyCheckedOutAttributes($gPivot, $sysDateStr, $timeStr, $currentUser));
                        continue;
                    }
                    // Nếu khách đã đang lưu trú (status=1) tại phòng đích thì giữ nguyên bản ghi đang ở (không ghi đè giờ đến/is_primary).
                    if ($existingTargetGuest && !in_array((int) $existingTargetGuest->status, $inactiveGuestStatuses, true)) {
                        continue;
                    }
                    \App\Models\BookingRoomGuest::updateOrCreate([
                        'booking_room_id' => $targetBookingRoom->id,
                        'guest_id'        => $gPivot->guest_id,
                    ], [
                        // Phòng đích đang ở giữ nguyên khách chính; khách mới chuyển tới luôn là khách phụ và xóa dấu checkout cũ nếu từng out khỏi phòng đích.
                        'is_primary'           => false,
                        'status'               => BookingRoom::STATUS_CHECKED_IN,
                        'actual_arrival_date'  => $sysDateStr,
                        'actual_arrival_time'  => $timeStr,
                        'checkin_by'           => $currentUser,
                        'actual_checkout_date' => $targetBookingRoom->departure_date->toDateString(),
                        'actual_checkout_time' => \App\Support\StandardStayTimes::checkOut(),
                        'checkout_by'          => null,
                        'breakfast'            => $gPivot->breakfast,
                    ]);
                }
                app(\App\Services\GuestStatusSyncService::class)->syncForGuestIds($movedGuestIds);

                if ($childrenToMove->isNotEmpty()) {
                    $syncMovedChildren($bookingRoom, $targetBookingRoom, $childrenToMove, $sysDateStr, $timeStr, $currentUser);
                }

                // Dòng 166: chỉ chuyển bill đang nằm ở PHÒNG nguồn (Edit=0, RentalRoomId2 = phòng nguồn hoặc legacy).
                // Bill đang ở master/booking (RentalRoomId2 rỗng, vd tiền phòng post về booking) giữ nguyên.
                // - Chuyển khách chính: toàn bộ bill đang ở phòng đi theo khách chính.
                // - Chuyển khách phụ: chỉ bill của khách đó.
                // Bill gốc của phòng đích không bị cập nhật.
                $primaryMovedGuestId = $guestsToMove->reject($isEarlyCheckedOut)->first(fn ($guestPivot) => (bool) $guestPivot->is_primary)?->guest_id;
                $moveAllRoomBills = $primaryMovedGuestId !== null || $isAllGuestsMoved;
                $movedServiceBills = $moveService->activeRoomBillsQuery($bookingRoom)
                    ->when(! $moveAllRoomBills, fn ($query) => $query->where(function ($guestQuery) use ($movedGuestIds) {
                        $guestQuery->whereIn('CustomerId2', $movedGuestIds)
                            ->orWhere(function ($originalGuest) use ($movedGuestIds) {
                                $originalGuest->whereIn('CustomerId1', $movedGuestIds)
                                    ->where(function ($currentGuest) {
                                        $currentGuest->whereNull('CustomerId2')
                                            ->orWhere('CustomerId2', '')
                                            ->orWhere('CustomerId2', '0');
                                    });
                            });
                    }))
                    ->lockForUpdate()
                    ->get();

                $billOwnerFallback = $primaryMovedGuestId ?? ($movedGuestIds[0] ?? null);
                foreach ($movedServiceBills as $bill) {
                    $currentGuestId = $bill->CustomerId2 ?: $bill->CustomerId1;
                    $bill->update([
                        'RegisterID2'   => $targetBookingRoom->booking_id,
                        'RentalRoomId2' => $targetBookingRoom->id,
                        'CustomerId2'   => in_array($currentGuestId, $movedGuestIds, true) ? $currentGuestId : $billOwnerFallback,
                    ]);
                }

                // Dòng 512: thanh toán/cọc + hóa đơn thanh toán đi cùng bill sang phòng gộp
                // (đồng bộ booking_id/payment_value khi khác booking và remap guest_id đồng bộ với CustomerId2 khi chuyển khách chính).
                $moveService->transferPayments(
                    $bookingRoom,
                    $targetBookingRoom,
                    $movedGuestIds,
                    $moveAllRoomBills,
                    false,
                    $moveAllRoomBills ? $billOwnerFallback : null
                );

                // Chỉ chuyển lịch dịch vụ tương lai chưa post (không phải RM) của khách chuyển,
                // kèm các dòng đã gắn trực tiếp với bill được chuyển (bảo toàn Q4 / RoomMoveTest:825).
                $movedBillIds = $movedServiceBills->pluck('Ma')->filter()->values();
                \App\Models\BookingRoomService::where('booking_room_id', $bookingRoom->id)
                    ->where(function ($query) use ($movedGuestIds, $movedBillIds, $sysDateStr) {
                        $query->where(function ($futureUnposted) use ($movedGuestIds, $sysDateStr) {
                            $futureUnposted->whereIn('guest_id', $movedGuestIds)
                                ->where('is_posted', 0)
                                ->where('service_date', '>=', $sysDateStr)
                                ->whereNotIn('service_code', [\App\Models\BookingRoomService::CODE_ROOM, 'ROOM_CHARGE']);
                        });
                        if ($movedBillIds->isNotEmpty()) {
                            $query->orWhereIn('service_bill_id', $movedBillIds);
                        }
                    })
                    ->update(['booking_room_id' => $targetBookingRoom->id]);

                if (!$isAllGuestsMoved) {
                    $sourceHasPrimary = \App\Models\BookingRoomGuest::where('booking_room_id', $bookingRoom->id)
                        ->where('is_primary', true)
                        ->whereNotIn('status', $inactiveGuestStatuses)
                        ->exists();
                    if (!$sourceHasPrimary) {
                        \App\Models\BookingRoomGuest::where('booking_room_id', $bookingRoom->id)->update(['is_primary' => false]);
                        \App\Models\BookingRoomGuest::where('booking_room_id', $bookingRoom->id)
                            ->whereNotIn('status', $inactiveGuestStatuses)
                            ->orderBy('id')
                            ->first()
                            ?->update(['is_primary' => true]);
                    }
                }

                // --- 3. UPDATE TARGET INHOUSE ROOM (Sp2100) ---
                $newTotalChildren = ($targetBookingRoom->children_qty ?? 0) + $movedRegularChildrenCount;
                $newTotalBabies = ($targetBookingRoom->babies ?? 0) + $movedBabiesCount;
                $noteMsg = "Gộp khách từ phòng {$bookingRoom->room_number}: {$reason}";
                $targetUpdateData = [
                    'adults'       => $newTotalAdults,
                    'children_qty' => $newTotalChildren,
                    'babies'       => $newTotalBabies,
                    'note'         => trim(($targetBookingRoom->note ? $targetBookingRoom->note . ' | ' : '') . $noteMsg),
                    'updated_by'   => $currentUser,
                ];
                if ($isChangeRate) {
                    if ($request->has('rate')) $targetUpdateData['rate'] = $request->rate;
                    if ($request->has('extra_bed_qty')) $targetUpdateData['extra_bed_qty'] = $request->extra_bed_qty;
                    if ($request->has('extra_bed_rate')) $targetUpdateData['extra_bed_rate'] = $request->extra_bed_rate;
                    if ($request->filled('rate_code')) $targetUpdateData['rate_code'] = $request->rate_code;
                    elseif ($request->has('rate') && (float)$request->rate !== (float)$targetBookingRoom->rate) $targetUpdateData['rate_code'] = null;
                }
                $targetOldRate = $targetBookingRoom->rate;
                $targetBookingRoom->update($targetUpdateData);
                if ($this->moveChangesRoomRate($request, $targetOldRate)) {
                    $this->applyChangedRateToNights($targetBookingRoom, $request);
                }

                // --- 4. UPDATE OLD ROOM (Sp2100) ---
                if ($isAllGuestsMoved) {
                    $actualDaysStayed = max(0, \Carbon\Carbon::parse($bookingRoom->arrival_date->toDateString())->diffInDays(\Carbon\Carbon::parse($sysDateStr), false));

                    $bookingRoom->update([
                        'departure_date'   => $sysDateStr,
                        'ActutalNumOfDays' => $actualDaysStayed,
                        'NumOfDays'        => $actualDaysStayed,
                        'status'           => 100, // Status 100 = Chuyển phòng / Gộp phòng
                        'move_room'        => $targetBookingRoom->id,
                        'departure_time'   => $timeStr,
                        'CheckoutDate'     => $sysDateStr,
                        'CheckoutTime'     => $timeStr,
                        'reason'           => $reason,
                        'check_out_user'   => $currentUser,
                        'note'             => trim(($bookingRoom->note ? $bookingRoom->note . ' | ' : '') . "Đã gộp toàn bộ khách sang phòng {$targetRoomNumber}: {$reason}"),
                        'updated_by'       => $currentUser,
                    ]);

                    if (!empty($bookingRoom->room_number)) {
                        $stillOccupied = BookingRoom::stayOnly()
                            ->where('room_number', $bookingRoom->room_number)
                            ->where('status', BookingRoom::STATUS_CHECKED_IN)
                            ->where('id', '!=', $bookingRoom->id)
                            ->exists();
                        if (!$stillOccupied) {
                            \App\Models\Room::where('room_number', $bookingRoom->room_number)->update(['room_status_code' => 'vacant_dirty']);
                        }
                    }
                } else {
                    $remainingAdults = max(1, $activeAdultsCount - $movedAdultsCount);
                    $bookingRoom->update([
                        'adults'       => $remainingAdults,
                        'children_qty' => max(0, (int) ($bookingRoom->children_qty ?? 0) - $movedRegularChildrenCount),
                        'babies'       => max(0, (int) ($bookingRoom->babies ?? 0) - $movedBabiesCount),
                        'reason'       => $reason,
                        'note'         => trim(($bookingRoom->note ? $bookingRoom->note . ' | ' : '') . "Đã gộp {$movedAdultsCount} khách sang phòng {$targetRoomNumber}: {$reason}"),
                        'updated_by'   => $currentUser,
                    ]);
                }

                // --- 5. TRANSFER LINKED RECORDS (Sp2102, Sp2107, Sp3000, Sp3002) TO TARGET INHOUSE ROOM IF ALL MOVED ---
                if ($isAllGuestsMoved) {
                    // Dòng 166: tiền phòng của phòng nguồn không chuyển sang phòng đang ở (phòng đích tự có tiền phòng);
                    // chỉ chuyển dịch vụ chưa post (is_posted = 0), giữ lịch sử đã post không bị dịch chuyển sang phòng đích.
                    \App\Models\BookingRoomService::where('booking_room_id', $bookingRoom->id)
                        ->where('is_posted', 0)
                        ->where('service_date', '>=', $sysDateStr)
                        ->whereNotIn('service_code', [\App\Models\BookingRoomService::CODE_ROOM, 'ROOM_CHARGE'])
                        ->update(['booking_room_id' => $targetBookingRoom->id]);

                    \App\Models\BookingRoomSpecialRequest::where('booking_room_id', $bookingRoom->id)
                        ->update(['booking_room_id' => $targetBookingRoom->id]);

                }
                // The target room is already in-house. Synchronize both
                // booking headers when a merge crosses booking records.
                $this->bookingStatusSyncService->sync($bookingRoom->booking_id);
                if ((string) $targetBookingRoom->booking_id !== (string) $bookingRoom->booking_id) {
                    $this->bookingStatusSyncService->sync($targetBookingRoom->booking_id);
                }

                DB::commit();

                return response()->json([
                    'success' => true,
                    'message' => "Gộp khách từ phòng {$bookingRoom->room_number} sang phòng {$targetRoomNumber} thành công!",
                    'data'    => $targetBookingRoom->fresh(),
                ]);
            } catch (\Throwable $e) {
                DB::rollBack();
                return response()->json(['success' => false, 'message' => 'Lỗi khi gộp phòng: ' . $e->getMessage()], 500);
            }
        }
    }

    /**
     * Khôi phục 1 phòng noshow
     * POST /bookings/{bookingId}/rooms/{roomId}/revert-noshow
     */
    public function revertNoshow(Request $request, $bookingId, $roomId)
    {
        $bookingRoom = BookingRoom::where('booking_id', $bookingId)->find($roomId);
        if (!$bookingRoom) {
            return response()->json(['success' => false, 'message' => 'Không tìm thấy phòng thuê!'], 404);
        }

        if ($bookingRoom->isVirtual()) {
            return response()->json(['success' => false, 'code' => 'virtual_room', 'message' => 'Folio phòng ảo không hỗ trợ khôi phục no-show.'], 422);
        }

        if (intval($bookingRoom->status) !== BookingRoom::STATUS_NOSHOW) {
            return response()->json([
                'success' => false,
                'message' => 'Phòng thuê không ở trạng thái Noshow, không thể khôi phục.',
            ], 422);
        }

        $systemDate = $this->avService->getSystemDate();
        $sysDateStr = $systemDate->toDateString();

        // 1. Validate Ngày đến: nếu arrival_date < system_date -> báo lỗi
        $arrivalStr = Carbon::parse($bookingRoom->arrival_date)->toDateString();
        if ($arrivalStr < $sysDateStr) {
            return response()->json([
                'success' => false,
                'message' => 'Ngày đến của phòng nhỏ hơn ngày hệ thống không thể cập nhật thông tin. Vui lòng cập nhật lại ngày đến của phòng trước.',
            ], 422);
        }

        // 2. Dòng 504: kiểm tra over + thông số TRƯỚC, rồi mới hỏi trùng số phòng (giống dòng 294).
        $allowOver = $this->allowOverAV();
        $force = filter_var($request->input('force'), FILTER_VALIDATE_BOOLEAN);
        $clearDuplicateRooms = filter_var($request->input('clear_duplicate_rooms'), FILTER_VALIDATE_BOOLEAN);

        $classId = $bookingRoom->room_class_id;
        $roomClass = \App\Models\RoomClass::find($classId);
        $className = $roomClass ? $roomClass->name : "ID $classId";

        $start = Carbon::parse($bookingRoom->arrival_date)->startOfDay();
        $end = Carbon::parse($bookingRoom->departure_date)->startOfDay();
        if ($start->gte($end)) {
            $end = $start->copy()->addDay();
        }

        // Phòng noshow chưa được tính vào số phòng đã đặt nên khôi phục cần thêm 1 phòng mỗi đêm.
        $overRooms = [];
        for ($d = $start->copy(); $d->lt($end); $d->addDay()) {
            $dateStr = $d->toDateString();
            $av = $this->avService->getAvailability($classId, $dateStr, $d->copy()->addDay()->toDateString());
            if ($av - 1 < 0) {
                $overRooms[$dateStr] = ['room_class_id' => (int) $classId, 'class_name' => $className, 'date' => $dateStr, 'av' => $av, 'needed' => 1];
            }
        }

        // AllowOverRoomTypeRoomKind = 0: tuyệt đối không cho over, kể cả khi client gửi force.
        if (count($overRooms) > 0 && !$allowOver) {
            return response()->json([
                'success'         => false,
                'blocked_by_over' => true,
                'over_rooms'      => array_values($overRooms),
                'message'         => "Loại phòng $className đã bị Over, không thể khôi phục phòng noshow.",
            ], 422);
        }

        // Trùng số phòng với đăng ký khác / phòng khóa OOO-OOS: hỏi xác nhận, chọn Có thì xóa số phòng bị trùng.
        $duplicateRooms = $this->avService->findDuplicateRoomNumbers([$bookingRoom]);
        if (count($duplicateRooms) > 0 && !$clearDuplicateRooms) {
            $conflictLines = collect($duplicateRooms)->map(function ($item) {
                $line = "- R: {$item['room_number']}";
                if (!empty($item['booking_code'])) {
                    $line .= " - BK: {$item['booking_code']}";
                }
                return $line;
            })->implode("\n");

            return response()->json([
                'success'                 => false,
                'needs_duplicate_confirm' => true,
                'duplicate_rooms'         => $duplicateRooms,
                'conflict_lines'          => $conflictLines,
                'message'                 => "Phòng được khôi phục có số phòng đã được đặt bởi đăng ký khác hoặc đang bị khóa. Bạn có muốn tiếp tục? (Số phòng bị trùng sẽ được xóa khi khôi phục)\n{$conflictLines}",
            ], 200);
        }

        // AllowOverRoomTypeRoomKind = 1: over thì hỏi xác nhận (client gửi force để đồng ý).
        if (count($overRooms) > 0 && !$force) {
            return response()->json([
                'success'            => false,
                'needs_over_confirm' => true,
                'needs_confirm'      => true,
                'over_rooms'         => array_values($overRooms),
                'message'            => 'Số lượng phòng trống sau khi khôi phục sẽ bị âm. Bạn có muốn tiếp tục thao tác?',
            ], 200);
        }

        // 3. Thực hiện khôi phục
        DB::transaction(function () use ($bookingRoom, $bookingId, $clearDuplicateRooms, $duplicateRooms) {
            // Cập nhật phòng thuê về STATUS_BOOKED; xóa số phòng bị trùng khi người dùng đồng ý (dòng 504)
            $roomUpdate = ['status' => BookingRoom::STATUS_BOOKED];
            if ($clearDuplicateRooms && count($duplicateRooms) > 0) {
                $roomUpdate['room_number'] = null;
            }
            $bookingRoom->update($roomUpdate);
            // Dòng 514: ngày phòng noshow có thể đã được sửa; dựng lại dòng tiền phòng/EB theo ngày ở hiện tại.
            app(\App\Services\BookingRoomLifecycleService::class)
                ->synchronize($bookingRoom->fresh(), false, true, true);

            // Khôi phục khách trong phòng
            $guestIds = BookingRoomGuest::where('booking_room_id', $bookingRoom->id)->pluck('guest_id');
            BookingRoomGuest::where('booking_room_id', $bookingRoom->id)
                ->where('status', 4)
                ->update(['status' => 0]);
            app(\App\Services\GuestStatusSyncService::class)->syncForGuestIds($guestIds);

            // Khôi phục trẻ em
            BookingChild::where('booking_room_id', $bookingRoom->id)
                ->where('child_status', 4)
                ->update(['child_status' => 0]);

            // Khôi phục booking nếu booking đang bị Noshow (status = 4).
            // Sau đó luôn chạy bộ tổng hợp header để một phòng in-house khác
            // (nếu có) không bị ghi đè nhầm về reservation.
            $booking = Booking::find($bookingId);
            if ($booking && intval($booking->status) === Booking::STATUS_NO_SHOW) {
                $newStatusId = RegistrationStatusMapper::codeFromLegacyCode(1);
                $booking->update([
                    'status'                 => Booking::STATUS_RESERVATION,
                    'registration_status_id' => $newStatusId ?? $booking->registration_status_id,
                    'updated_by'             => Auth::user()?->username ?? 'system',
                ]);
            }

            if ($booking) {
                $this->bookingStatusSyncService->sync($booking);
            }
        });

        event(new \App\Events\ReservationUpdated($bookingId, 'revert_room_noshow', "Khôi phục phòng noshow {$bookingRoom->room_number} thành công"));

        return response()->json([
            'success' => true,
            'message' => 'Khôi phục phòng noshow thành công!',
            'data'    => $bookingRoom->fresh()->load(['roomClass']),
        ]);
    }

    /**
     * Kiểm tra xem việc thêm 1 phòng vào loại phòng đích có làm over phòng (AV < 0) trong khoảng ngày không.
     */
    private function checkOverAvForRoomClass(int $roomClassId, string $startDateStr, string $endDateStr): array
    {
        $start = Carbon::parse($startDateStr)->startOfDay();
        $end   = Carbon::parse($endDateStr)->startOfDay();

        // A room move on its checkout date creates a zero-night target stay,
        // but the physical move still occupies the target room on that
        // business day. Check that day for overbooking confirmation without
        // changing the persisted stay range or room-night calculation.
        if ($end->equalTo($start)) {
            $end = $start->copy()->addDay();
            $endDateStr = $end->toDateString();
        }

        $totalRooms = Room::physical()
            ->where('room_class_id', $roomClassId)
            ->count();

        $bookings = BookingRoom::where('room_class_id', $roomClassId)
            ->stayOnly()
            ->whereIn('status', [
                BookingRoom::STATUS_BOOKED,
                BookingRoom::STATUS_CHECKED_IN,
                BookingRoom::STATUS_CHECKED_OUT,
            ])
            ->whereHas('booking', function ($q) {
                $q->whereNotIn('status', [Booking::STATUS_DELETED, Booking::STATUS_NO_SHOW])
                  ->whereHas('registrationStatus', function ($subQ) {
                      $subQ->where('is_availability', 1);
                  });
            })
            ->where('arrival_date', '<', $endDateStr)
            ->where('departure_date', '>', $startDateStr)
            ->get(['arrival_date', 'departure_date']);

        $locks = RoomLock::whereHas('room', fn($q) => $q->physical()->where('room_class_id', $roomClassId))
            ->whereIn('is_active', [1, 2])
            ->where('start_date', '<', $endDateStr . ' 23:59:59')
            ->where('end_date', '>', $startDateStr . ' 00:00:00')
            ->get(['room_number', 'start_date', 'end_date', 'is_active']);

        $defineLockTime = HotelConfig::where('name', 'FrmOOO_DefineLockByTime')->value('value') ?? '12:00';

        $curr = $start->copy();
        while ($curr->lt($end)) {
            $dateStr = $curr->toDateString();
            $nextDay = $curr->copy()->addDay()->toDateString();

            $bookedCount = $bookings->filter(fn($br) =>
                $br->arrival_date->toDateString() < $nextDay &&
                $br->departure_date->toDateString() > $dateStr
            )->count();

            $lockedCount = $locks->filter(function ($lk) use ($dateStr, $defineLockTime) {
                $lockStart = Carbon::parse($lk->start_date)->toDateString();
                $lockEnd = Carbon::parse($lk->end_date)->toDateString();
                if ($lockStart <= $dateStr && $lockEnd >= $dateStr) {
                    if ($lk->is_active == 2 && $dateStr === $lockEnd && $lockStart !== $lockEnd) {
                        $endTime = Carbon::parse($lk->end_date)->format('H:i');
                        if ($endTime < $defineLockTime) {
                            return false;
                        }
                    }
                    return true;
                }
                return false;
            })->pluck('room_number')->unique()->count();

            $currentAv = $totalRooms - $lockedCount - $bookedCount;
            if (($currentAv - 1) < 0) {
                return [
                    'is_over'    => true,
                    'date'       => $dateStr,
                    'current_av' => $currentAv,
                ];
            }

            $curr->addDay();
        }

        return ['is_over' => false];
    }
}
