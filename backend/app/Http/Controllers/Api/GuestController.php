<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\BookingCancelLog;
use App\Models\BookingChild;
use App\Models\BookingRoom;
use App\Models\BookingRoomGuest;
use App\Models\BookingRoomService;
use App\Models\CancelReason;
use App\Models\Guest;
use App\Models\Payment;
use App\Models\RoomLock;
use App\Models\ServiceBill;
use App\Models\SystemDateRoll;
use App\Services\BookingRoomStayChargeService;
use App\Services\BookingStatusSyncService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * GuestController — Epic 7: Thông tin khách lưu trú
 * Quản lý guests (người lớn), booking_room_guests (gán vào phòng),
 * booking_children (trẻ em + gán phòng), booking_child_breakfast_details
 */
class GuestController extends Controller
{
    /**
     * Room states shown by the guest-information screen. Cancelled and moved
     * rooms remain available to history/reporting endpoints, but they must
     * not create a second guest group in this screen.
     */
    private const GUEST_INFO_ROOM_STATUSES = [
        BookingRoom::STATUS_BOOKED,
        BookingRoom::STATUS_CHECKED_IN,
        BookingRoom::STATUS_CHECKED_OUT,
        BookingRoom::STATUS_NOSHOW,
    ];

    // =========================================
    // GUESTS (người lớn)
    // =========================================

    // GET /bookings/{bookingId}/guests
    public function bookingGuests($bookingId)
    {
        $booking = Booking::with([
            'bookingRooms' => function ($q) {
                $q->whereNull('deleted_at')
                  ->whereIn('status', self::GUEST_INFO_ROOM_STATUSES)
                  ->with(['roomClass', 'guests.guest', 'children']);
            }
        ])->findOrFail($bookingId);

        $grouped = $booking->bookingRooms->map(function ($room) {
            $guests = $room->guests
                ->whereIn('status', self::GUEST_INFO_ROOM_STATUSES)
                ->map(function ($roomGuest) {
                    if (!$roomGuest->guest) {
                        return null;
                    }

                    return array_merge(
                        $roomGuest->guest->toArray(),
                        [
                            'pivot_id'   => $roomGuest->id,
                            'is_primary' => (bool) $roomGuest->is_primary,
                            // Dòng 474: trạng thái lưu trú của khách trong phòng này (2 = đã trả phòng).
                            'stay_status' => (int) $roomGuest->status,
                        ]
                    );
                })
                ->filter()
                ->values()
                ->all();

            // assignedChildren() is status-aware for room moves. Fall back to
            // the direct relation for reservations where no assignment row
            // has been created yet, and always return a plain JSON array.
            $assignedChildren = $room->assignedChildren()
                ->whereIn('child_status', self::GUEST_INFO_ROOM_STATUSES)
                ->get();
            $children = ($assignedChildren->isNotEmpty()
                ? $assignedChildren
                : $room->children->whereIn('child_status', self::GUEST_INFO_ROOM_STATUSES))
                ->values()
                ->all();

            return [
                'booking_room_id'  => $room->id,
                'room_number'      => $room->room_number,
                'room_class_name'  => $room->roomClass?->name ?? '',
                'arrival_date'     => $room->arrival_date,
                'departure_date'   => $room->departure_date,
                'rate'             => $room->rate,
                'adults_count'     => $this->normalizeCount($room->adults, 1),
                'babies_count'     => $this->normalizeCount($room->babies),
                'children_count'   => $this->normalizeCount($room->children_qty),
                'status'           => (int) $room->status,
                'guests'           => $guests,
                'children'         => $children,
            ];
        })->values()->all();

        return response()->json(['success' => true, 'data' => $grouped]);
    }

    // POST /bookings/{bookingId}/init-guests
    public function initGuests($bookingId)
    {
        $booking = Booking::with([
            'bookingRooms' => function ($q) {
                $q->whereNull('deleted_at')
                  ->whereIn('status', self::GUEST_INFO_ROOM_STATUSES)
                  ->with(['guests', 'children']);
            }
        ])->findOrFail($bookingId);

        DB::beginTransaction();
        try {
            foreach ($booking->bookingRooms as $room) {
                // Status 2/4 remains visible for the guest-information
                // screen, but it is historical. Only a current reservation or
                // inhouse room may receive generated placeholder guests.
                if (!in_array((int) $room->status, [
                    BookingRoom::STATUS_BOOKED,
                    BookingRoom::STATUS_CHECKED_IN,
                ], true)) {
                    continue;
                }

                $existingGuestsCount = $room->guests
                    ->whereIn('status', self::GUEST_INFO_ROOM_STATUSES)
                    ->count();
                $existingBabies   = $room->children
                    ->whereIn('child_status', self::GUEST_INFO_ROOM_STATUSES)
                    ->where('age_group', 'baby')
                    ->count();
                $existingChildren = $room->children
                    ->whereIn('child_status', self::GUEST_INFO_ROOM_STATUSES)
                    ->where('age_group', 'child')
                    ->count();

                $numAdults   = max(1, intval($room->adults ?? 1));
                $targetBabies   = intval($room->babies ?? 0);
                $targetChildren = intval($room->children_qty ?? 0);

                // Tạo guests (người lớn) còn thiếu
                for ($i = $existingGuestsCount + 1; $i <= $numAdults; $i++) {
                    $guest = Guest::create([
                        'full_name'        => "Guest {$i}",
                        'title'            => 'Mr.',
                        'nationality_code' => 'VN',
                        'guest_status'     => 0,
                    ]);
                    BookingRoomGuest::firstOrCreate(
                        ['booking_room_id' => $room->id, 'guest_id' => $guest->id],
                        [
                            'is_primary'          => $i === 1,
                            'status'              => $room->status,
                            'actual_arrival_date' => $room->arrival_date,
                            'checkin_by'          => Auth::user()?->username ?? 'system',
                            'breakfast'           => $room->breakfast,
                        ]
                    );
                }

                // Tạo em bé còn thiếu
                for ($i = $existingBabies + 1; $i <= $targetBabies; $i++) {
                    $baby = BookingChild::create([
                        'booking_id'       => $bookingId,
                        'booking_room_id'  => $room->id,
                        'full_name'        => "Baby {$i}",
                        'title'            => 'Mr.',
                        'nationality_code' => 'VN',
                        'age_group'        => 'baby',
                        'child_status'     => 0,
                    ]);
                    $this->generateBreakfastDetails($baby);
                }

                // Tạo trẻ em còn thiếu
                for ($i = $existingChildren + 1; $i <= $targetChildren; $i++) {
                    $childRecord = BookingChild::create([
                        'booking_id'       => $bookingId,
                        'booking_room_id'  => $room->id,
                        'full_name'        => "Child {$i}",
                        'title'            => 'Mr.',
                        'nationality_code' => 'VN',
                        'age_group'        => 'child',
                        'child_status'     => 0,
                    ]);
                    $this->generateBreakfastDetails($childRecord);
                }


            }
            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }

        return response()->json(['success' => true, 'message' => 'Đã khởi tạo thông tin khách mẫu.']);
    }

    /** Khách (người lớn) chỉ còn lưu trú đã check out trong các phòng của booking. */
    private function isGuestCheckedOutInBooking(string $guestId, $bookingId): bool
    {
        $pivots = BookingRoomGuest::where('guest_id', $guestId)
            ->when($bookingId, fn ($q) => $q->whereIn('booking_room_id', BookingRoom::where('booking_id', $bookingId)->select('id')))
            ->pluck('status')
            ->map(fn ($status) => (int) $status);

        return $pivots->isNotEmpty()
            && $pivots->contains(BookingRoomGuest::STATUS_CHECKED_OUT)
            && !$pivots->contains(BookingRoomGuest::STATUS_ACTIVE)
            && !$pivots->contains(BookingRoomGuest::STATUS_CHECKED_IN);
    }

    private function isChildCheckedOut(BookingChild $child): bool
    {
        if ((int) $child->child_status === BookingRoomGuest::STATUS_CHECKED_OUT) {
            return true;
        }

        return $child->booking_room_id
            && \App\Models\BookingRoomChild::where('booking_room_id', $child->booking_room_id)
                ->where('booking_child_id', $child->id)
                ->where('status', BookingRoomGuest::STATUS_CHECKED_OUT)
                ->exists();
    }

    // GET /booking-rooms/{roomId}/guests
    public function roomGuests($roomId)
    {
        $room   = BookingRoom::findOrFail($roomId);
        $guests = $room->guests()->where('status', '!=', 100)->with(['guest' => function ($query) {
            $query->withCount('bookingRoomGuests');
        }])->get();

        return response()->json(['success' => true, 'data' => $guests]);
    }

    // POST /booking-rooms/{roomId}/guests — Thêm khách vào phòng
    public function addGuest(Request $request, $roomId)
    {
        $room = BookingRoom::findOrFail($roomId);

        if (!in_array($room->status, [\App\Models\BookingRoom::STATUS_BOOKED, \App\Models\BookingRoom::STATUS_CHECKED_IN])) {
            return response()->json(['success' => false, 'message' => 'Phòng không ở trạng thái hợp lệ.'], 422);
        }

        $request->validate([
            'full_name'       => 'required|string|max:200',
            'title'           => 'nullable|string|max:20',
            'id_type'         => 'nullable|string|max:50',
            'id_number'       => 'nullable|string|max:50',
            'id_issue_date'   => 'nullable|date',
            'passport_number' => 'nullable|string|max:50',
            'dob'             => 'nullable|date',
            'gender'          => 'nullable|integer|in:0,1,2',
            'nationality_code'=> 'nullable|string|max:5',
            'phone'           => 'nullable|string|max:20',
            'email'           => 'nullable|email|max:150',
            'address'         => 'nullable|string|max:500',
            'residence_type'  => 'nullable|string|max:20',
            'guest_type'      => 'nullable|string|max:50',
            'is_primary'      => 'nullable|boolean',
            'inherit_guest_id'=> 'nullable|exists:guests,id', // Kế thừa từ khách cũ
            'avatar'          => 'nullable|string|max:255',
        ]);

        $normDoc = static function (?string $value): ?string {
            $clean = mb_strtoupper(trim((string) $value));
            return $clean === '' ? null : $clean;
        };
        $normalizedIdNumber = $normDoc($request->input('id_number'));
        $normalizedPassportNumber = $normDoc($request->input('passport_number'));
        $idTypeLower = mb_strtolower(trim((string) $request->input('id_type', '')));
        if (
            $normalizedPassportNumber === null
            && $normalizedIdNumber !== null
            && (str_contains($idTypeLower, 'passport') || str_contains($idTypeLower, 'hộ chiếu'))
        ) {
            $normalizedPassportNumber = $normalizedIdNumber;
        }

        $inactiveGuestStatuses = array_merge(BookingRoomGuest::LEFT_STATUSES, [BookingRoomGuest::STATUS_NOSHOW]);

        DB::beginTransaction();
        try {
            // 1. Tra cứu khách trước (chưa sửa hồ sơ hay xóa cờ is_primary cho đến khi xác nhận không đụng bản ghi cũ).
            $existingGuest = null;
            $inherited = false;
            if ($request->filled('inherit_guest_id')) {
                $existingGuest = \App\Models\Guest::find($request->inherit_guest_id);
                if (!$existingGuest) {
                    DB::rollBack();
                    return response()->json(['success' => false, 'message' => 'Không tìm thấy khách kế thừa.'], 404);
                }
                $inherited = true;
            } else {
                $docValues = array_values(array_unique(array_filter([$normalizedIdNumber, $normalizedPassportNumber])));
                if ($docValues !== []) {
                    $existingGuest = \App\Models\Guest::where(function ($query) use ($docValues) {
                        foreach ($docValues as $idx => $docVal) {
                            $method = $idx === 0 ? 'whereRaw' : 'orWhereRaw';
                            $query->{$method}('UPPER(TRIM(id_number)) = ?', [$docVal])
                                ->orWhereRaw('UPPER(TRIM(passport_number)) = ?', [$docVal]);
                        }
                    })->first();
                } else {
                    $normalizedName = preg_replace('/\s+/u', ' ', mb_strtoupper(trim((string) $request->input('full_name', '')))) ?? '';
                    $dobInput = $request->input('dob');
                    $dobCarbon = $dobInput ? \Carbon\Carbon::parse($dobInput) : null;
                    $placeholders = ['GUEST', 'KHACH', 'KHÁCH', 'WALKIN', 'WALK-IN', 'WALK IN', 'N/A', 'NA', 'TBD', 'UNKNOWN', 'NONE', '-'];
                    if (
                        $normalizedName !== ''
                        && !in_array($normalizedName, $placeholders, true)
                        && $dobCarbon !== null
                        && $dobCarbon->year > 1900
                    ) {
                        $candidates = \App\Models\Guest::whereDate('dob', $dobCarbon->toDateString())
                            ->where(function ($q) {
                                $q->whereNull('id_number')->orWhereRaw("TRIM(id_number) = ''");
                            })
                            ->where(function ($q) {
                                $q->whereNull('passport_number')->orWhereRaw("TRIM(passport_number) = ''");
                            });
                        if (DB::connection()->getDriverName() === 'mysql') {
                            $existingGuest = $candidates
                                ->whereRaw("REGEXP_REPLACE(UPPER(TRIM(full_name)), '\\\\s+', ' ') = ?", [$normalizedName])
                                ->first();
                        } else {
                            $existingGuest = $candidates->get()->first(static function ($g) use ($normalizedName): bool {
                                $gName = preg_replace('/\s+/u', ' ', mb_strtoupper(trim((string) $g->full_name))) ?? '';
                                return $gName === $normalizedName;
                            });
                        }
                    }
                }
            }

            $existingPivot = $existingGuest
                ? \App\Models\BookingRoomGuest::where('booking_room_id', $roomId)
                    ->where('guest_id', $existingGuest->id)
                    ->first()
                : null;

            if ($existingPivot) {
                if ((int) $existingPivot->status === BookingRoomGuest::STATUS_CHECKED_OUT) {
                    DB::rollBack();
                    return response()->json([
                        'success' => false,
                        'message' => 'Khách đã check out khỏi phòng này, vui lòng dùng khôi phục check out.',
                    ], 422);
                }
                if (!in_array((int) $existingPivot->status, $inactiveGuestStatuses, true)) {
                    DB::rollBack();
                    return response()->json([
                        'success' => false,
                        'message' => 'Khách đã có trong phòng.',
                    ], 422);
                }
            }

            // 2. Tạo hoặc cập nhật hồ sơ khách (sau khi đã chắc chắn không đụng khách đã out / đang ở trong phòng).
            if ($existingGuest) {
                if (!$inherited) {
                    $candidateData = $request->only([
                        'full_name', 'title', 'id_type', 'id_issue_date', 'dob', 'gender',
                        'nationality_code', 'phone', 'email', 'address', 'residence_type', 'guest_type', 'avatar',
                    ]);
                    $candidateData['id_number'] = $normalizedIdNumber;
                    $candidateData['passport_number'] = $normalizedPassportNumber;
                    $updateData = [];
                    foreach ($candidateData as $field => $value) {
                        $hasNewValue = $value !== null && (!is_string($value) || trim($value) !== '');
                        if (!$hasNewValue) {
                            continue;
                        }
                        if ($field === 'passport_number' || $field === 'id_number') {
                            if (trim((string) ($existingGuest->{$field} ?? '')) === '') {
                                $updateData[$field] = $value;
                            }
                            continue;
                        }
                        $updateData[$field] = $value;
                    }
                    if ($updateData !== []) {
                        $existingGuest->update($updateData);
                    }
                }
                $guest = $existingGuest;
            } else {
                $createData = $request->only([
                    'full_name', 'title', 'id_type', 'id_issue_date',
                    'dob', 'gender', 'nationality_code', 'phone', 'email', 'address',
                    'residence_type', 'guest_type', 'avatar',
                ]);
                $createData['id_number'] = $normalizedIdNumber;
                $createData['passport_number'] = $normalizedPassportNumber;
                $guest = \App\Models\Guest::create($createData);
            }

            // 3. Gán vào phòng (hoặc kích hoạt lại bản ghi hủy/no-show/đã chuyển trước đó)
            // Dòng 538: phòng đang ở (status=1) lấy NGÀY HỆ THỐNG (không phải ngày thực tế của máy) và giờ hiện tại;
            // phòng chưa check-in (status=0) dùng arrival_date của phòng, chưa có giờ đến thực tế.
            $isInhouseRoom = (int) $room->status === \App\Models\BookingRoom::STATUS_CHECKED_IN;
            $actualArrival = $isInhouseRoom
                ? app(\App\Services\RoomAvailabilityService::class)->getSystemDate()->toDateString()
                : $room->arrival_date->toDateString();

            $wantPrimary = $request->boolean('is_primary', false);
            $hasActivePrimary = \App\Models\BookingRoomGuest::where('booking_room_id', $roomId)
                ->where('is_primary', true)
                ->whereNotIn('status', $inactiveGuestStatuses)
                ->exists();
            $assignPrimary = $wantPrimary || !$hasActivePrimary;

            if ($assignPrimary) {
                \App\Models\BookingRoomGuest::where('booking_room_id', $roomId)
                    ->where('is_primary', true)
                    ->update(['is_primary' => false]);
            }

            $pivotAttrs = [
                'is_primary'           => $assignPrimary,
                'status'               => $room->status,
                'actual_arrival_date'  => $actualArrival,
                'actual_arrival_time'  => $isInhouseRoom ? now()->format('H:i:s') : null,
                'actual_checkout_date' => $room->departure_date?->toDateString(),
                'actual_checkout_time' => \App\Support\StandardStayTimes::checkOut(),
                'checkin_by'           => Auth::user()?->username ?? 'system',
                'checkout_by'          => null,
                'breakfast'            => $room->breakfast,
            ];

            if ($existingPivot) {
                $existingPivot->update($pivotAttrs);
                $pivot = $existingPivot->fresh();
            } else {
                $pivot = \App\Models\BookingRoomGuest::create(array_merge([
                    'booking_room_id' => $roomId,
                    'guest_id'        => $guest->id,
                ], $pivotAttrs));
            }

            // Cập nhật lại số lượng adults trên booking_rooms (chỉ tính khách đang lưu trú/đang đặt, bỏ khách đã out/hủy/chuyển/no-show).
            // Với phòng chưa check-in (STATUS_BOOKED), giữ số khách dự kiến đã đặt nếu lớn hơn số hồ sơ khách đã nhập.
            $activeAdultsCount = $room->guests()->whereNotIn('status', $inactiveGuestStatuses)->count();
            $nextAdults = $isInhouseRoom
                ? max(1, $activeAdultsCount)
                : max(1, (int) $room->adults, $activeAdultsCount);
            $room->update(['adults' => $nextAdults]);

            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            return response()->json(['success' => false, 'message' => 'Lỗi: ' . $e->getMessage()], 500);
        }

        app(BookingStatusSyncService::class)->sync($room->booking_id);

        try {
            // Dòng 102: "Thêm người lớn: Mã khách: K.. - Danh xưng - Họ tên - Giới tính ..."
            $code = \App\Services\ActivityLogService::bookingCode($room->booking_id);
            $newGuest = $pivot->guest()->first();
            \App\Services\ActivityLogService::record('Add', "Thêm người lớn: Mã khách: {$newGuest?->id}\n" . \App\Support\GuestLogText::full($newGuest?->getAttributes() ?? []), [
                'screen' => \App\Support\ActivityScreen::ROOM_MAP,
                'booking_code' => $code,
                'room_code' => $room->id,
                'target_type' => 'Guest',
                'target_id' => $newGuest?->id,
                'target_label' => $code,
            ], $request);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Log add guest error: ' . $e->getMessage());
        }

        return response()->json([
            'success' => true,
            'data'    => $pivot->load('guest'),
            'message' => 'Đã thêm khách vào phòng.',
        ], 201);
    }

    // POST /booking-rooms/{roomId}/guests/{guestId}/checkout — Checkout lẻ từng khách
    // TODO: Tích hợp thêm nút "Checkout riêng" trên giao diện UI (tab Danh sách khách của phòng) sau.
    public function checkoutGuest(Request $request, $roomId, $guestId)
    {
        $inactiveGuestStatuses = array_merge(BookingRoomGuest::LEFT_STATUSES, [BookingRoomGuest::STATUS_NOSHOW]);
        $isFullRoomCheckout = false;
        $room = null;
        $pivot = null;

        $txResponse = DB::transaction(function () use ($request, $roomId, $guestId, $inactiveGuestStatuses, &$isFullRoomCheckout, &$room, &$pivot) {
            $room = BookingRoom::with('booking')->lockForUpdate()->findOrFail($roomId);

            if ($room->isVirtual()) {
                return response()->json(['success' => false, 'code' => 'virtual_room', 'message' => 'Phòng ảo chỉ dùng làm folio dịch vụ, không hỗ trợ checkout khách lưu trú.'], 422);
            }

            $pivot = BookingRoomGuest::where('booking_room_id', $roomId)
                ->where('guest_id', $guestId)
                ->lockForUpdate()
                ->firstOrFail();

            if ((int) $pivot->status === BookingRoomGuest::STATUS_CHECKED_OUT) {
                return response()->json(['success' => false, 'message' => 'Khách đã checkout rồi.'], 422);
            }
            if ((int) $pivot->status === BookingRoomGuest::STATUS_CANCELLED) {
                return response()->json(['success' => false, 'message' => 'Khách đã bị hủy.'], 422);
            }
            if ((int) $pivot->status === BookingRoomGuest::STATUS_MOVED) {
                return response()->json(['success' => false, 'message' => 'Khách đã chuyển sang phòng khác.'], 422);
            }
            if ((int) $pivot->status === BookingRoomGuest::STATUS_NOSHOW) {
                return response()->json(['success' => false, 'message' => 'Khách đã ở trạng thái No-show.'], 422);
            }
            if ((int) $room->status !== BookingRoom::STATUS_CHECKED_IN) {
                return response()->json(['success' => false, 'message' => 'Chỉ có thể checkout khách đang lưu trú (đã nhận phòng).'], 422);
            }

            $activeGuestIds = $room->guests()
                ->whereNotIn('status', $inactiveGuestStatuses)
                ->pluck('guest_id')
                ->map(fn ($id) => (string) $id);
            $isFullRoomCheckout = $activeGuestIds->diff([(string) $guestId])->isEmpty();

            if ($isFullRoomCheckout) {
                $eligibility = $this->validateFullCheckout($room, false, $request->boolean('skip_remaining_room_charge', false));
                if ($eligibility) {
                    return response()->json([
                        'success' => false,
                        'code' => $eligibility['code'],
                        'message' => $eligibility['message'],
                        'data' => $eligibility['data'] ?? null,
                    ], 422);
                }
            } else {
                $unpaidGuestNames = $this->unpaidGuestNames($room, collect([(string) $guestId]));
                if ($unpaidGuestNames) {
                    return response()->json([
                        'success' => false,
                        'code' => 'unpaid_guest_bill',
                        'message' => 'Khách ' . implode(', ', $unpaidGuestNames) . ' còn dịch vụ chưa thanh toán, không thể check out.',
                    ], 422);
                }
            }

            // Dùng wrap=true (SAVEPOINT trong transaction cha) để mọi thay đổi trong checkoutScope tự rollback nếu phát sinh lỗi 422.
            $scopeResponse = $this->checkoutScope($room, collect([(string) $guestId]), true, $isFullRoomCheckout);
            if (!($scopeResponse->getData()->success ?? false)) {
                return $scopeResponse;
            }

            if ($isFullRoomCheckout) {
                $booking = $room->booking()->first();
                $fallbackStatus = null;
                if ($booking) {
                    $hasActiveRooms = $booking->bookingRooms()
                        ->stayOnly()
                        ->whereIn('status', [BookingRoom::STATUS_BOOKED, BookingRoom::STATUS_CHECKED_IN])
                        ->exists();
                    if (!$hasActiveRooms) {
                        $fallbackStatus = $this->hasUnpaidMasterBills($booking)
                            ? Booking::STATUS_CHECKIN
                            : Booking::STATUS_CHECKOUT;
                    }
                    app(BookingStatusSyncService::class)->sync($booking, $fallbackStatus);
                }
            } else {
                app(BookingStatusSyncService::class)->sync($room->booking_id);
            }

            return null;
        });

        if ($txResponse !== null) {
            return $txResponse;
        }

        if ($isFullRoomCheckout) {
            try {
                \App\Services\ActivityLogService::logCheckOut($room->booking_id, [$room->fresh()], $request);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Log room checkout error: ' . $e->getMessage());
            }
        } else {
            \App\Services\ActivityLogService::logGuestCheckOut($room, $this->guestNames([$guestId]), false, $request);
        }

        return response()->json([
            'success' => true,
            'data'    => $pivot->fresh()->load('guest'),
            'message' => 'Checkout khách thành công.',
        ]);
    }

    // Checkout tạm cho tab Hóa đơn: chọn khách trong phòng hoặc toàn bộ Master.
    public function checkoutRoom(Request $request, $roomId)
    {
        $data = $request->validate(['guest_ids' => 'required|array|min:1', 'guest_ids.*' => 'string|max:50', 'skip_remaining_room_charge' => 'nullable|boolean']);
        $guestIds = collect($data['guest_ids']);
        $inactiveGuestStatuses = array_merge(BookingRoomGuest::LEFT_STATUSES, [BookingRoomGuest::STATUS_NOSHOW]);
        $isFullRoomCheckout = false;
        $leavingGuestIds = collect();
        $room = null;

        $response = DB::transaction(function () use ($data, $roomId, $guestIds, $inactiveGuestStatuses, &$isFullRoomCheckout, &$leavingGuestIds, &$room) {
            $room = BookingRoom::with('booking')->lockForUpdate()->findOrFail($roomId);
            if ($room->isVirtual()) {
                return response()->json(['success' => false, 'code' => 'virtual_room', 'message' => 'Phòng ảo chỉ dùng làm folio dịch vụ, không hỗ trợ checkout phòng.'], 422);
            }
            $activeGuestIds = $room->guests()->whereNotIn('status', $inactiveGuestStatuses)->pluck('guest_id');
            $isFullRoomCheckout = $activeGuestIds->diff($guestIds)->isEmpty();
            if ($isFullRoomCheckout) {
                $eligibility = $this->validateFullCheckout($room, false, (bool) ($data['skip_remaining_room_charge'] ?? false));
                if ($eligibility) {
                    return response()->json(['success' => false, 'code' => $eligibility['code'], 'message' => $eligibility['message'], 'data' => $eligibility['data'] ?? null], 422);
                }
            } else {
                // Dòng 546: check out lẻ khách còn dịch vụ chưa thanh toán thì cảnh báo, không cho out.
                $unpaidGuestNames = $this->unpaidGuestNames($room, $guestIds);
                if ($unpaidGuestNames) {
                    return response()->json(['success' => false, 'code' => 'unpaid_guest_bill', 'message' => 'Khách ' . implode(', ', $unpaidGuestNames) . ' còn dịch vụ chưa thanh toán, không thể check out.'], 422);
                }
            }
            $leavingGuestIds = $activeGuestIds->intersect($guestIds)->values();
            // Dùng wrap=true (SAVEPOINT trong transaction cha) để rollback sạch nếu checkoutScope ném ngoại lệ giữa chừng.
            $scopeRes = $this->checkoutScope($room, $guestIds, true, $isFullRoomCheckout);
            if ($isFullRoomCheckout && ($scopeRes->getData()->success ?? false)) {
                $booking = $room->booking()->first();
                if ($booking) {
                    $hasActiveRooms = $booking->bookingRooms()
                        ->stayOnly()
                        ->whereIn('status', [BookingRoom::STATUS_BOOKED, BookingRoom::STATUS_CHECKED_IN])
                        ->exists();
                    $fallbackStatus = null;
                    if (!$hasActiveRooms) {
                        $fallbackStatus = $this->hasUnpaidMasterBills($booking)
                            ? Booking::STATUS_CHECKIN
                            : Booking::STATUS_CHECKOUT;
                    }
                    // The sync service enforces the partial-check-in invariant while
                    // preserving the existing no-inhouse fallback above.
                    app(BookingStatusSyncService::class)->sync($booking, $fallbackStatus);
                }
            }
            return $scopeRes;
        });

        if (!$isFullRoomCheckout && ($response->getData()->success ?? false) && $leavingGuestIds->isNotEmpty()) {
            \App\Services\ActivityLogService::logGuestCheckOut($room, $this->guestNames($leavingGuestIds), false, $request);
        }
        if ($isFullRoomCheckout && ($response->getData()->success ?? false)) {
            try {
                // Dòng 62: "* Check Out Cho Đăng Ký GAL16 - Phòng: 405 (G0000028)"
                \App\Services\ActivityLogService::logCheckOut($room->booking_id, [$room->fresh()], $request);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Log room checkout error: ' . $e->getMessage());
            }
        }
        return $response;
    }

    /** Xem trước điều kiện checkout nhiều phòng trước khi thực hiện. */
    public function previewCheckoutRooms(Request $request, $bookingId)
    {
        $data = $request->validate(['room_ids' => 'required|array|min:1', 'room_ids.*' => 'string|max:50']);
        $booking = Booking::with('bookingRooms')->findOrFail($bookingId);
        $rooms = $booking->bookingRooms->whereIn('id', $data['room_ids']);
        $roomIds = $rooms->pluck('id')->map(fn ($id) => (string) $id)->all();
        $unpaidMasterBills = \App\Models\ServiceBill::query()
            ->where('Edit', 0)
            ->where(function ($q) { $q->whereNull('PaymentId')->orWhere('PaymentId', ''); })
            ->where('Status', '!=', 2)
            ->where(function ($q) use ($booking, $roomIds) {
                $q->whereRaw('CAST(RegisterID2 AS CHAR) = ?', [(string) $booking->id])
                    ->orWhereRaw('CAST(RegisterId1 AS CHAR) = ?', [(string) $booking->id]);
                if ($roomIds) {
                    $q->orWhereIn(DB::raw('CAST(RentalRoomId2 AS CHAR)'), $roomIds)
                        ->orWhereIn(DB::raw('CAST(RentalRoomId1 AS CHAR)'), $roomIds);
                }
            })
            ->get(['Ma', 'Date', 'CreatedDate', 'OpenTime', 'ServiceId', 'DescriptionServive', 'Amount', 'RentalRoomId2', 'CustomerId2', 'Folio', 'Status']);

        return response()->json([
            'success' => true,
            'data' => [
                'master_unpaid' => $this->hasUnpaidMasterBills($booking),
                'master_unpaid_bills' => $unpaidMasterBills->map(fn ($bill) => [
                    'id' => $bill->Ma,
                    'date' => $bill->Date ?: $bill->CreatedDate,
                    'time' => $bill->OpenTime,
                    'service' => $bill->DescriptionServive ?: $bill->ServiceId,
                    'amount' => (float) $bill->Amount,
                    'room_id' => $bill->RentalRoomId2,
                    'guest_id' => $bill->CustomerId2,
                    'folio' => $bill->Folio,
                ])->values(),
                'rooms' => $rooms->map(function (BookingRoom $room) {
                    if ($room->isVirtual()) {
                        return [
                            'room_id' => $room->id,
                            'room_number' => $room->room_number,
                            'eligible' => false,
                            'code' => 'virtual_room',
                            'message' => 'Phòng ảo chỉ dùng làm folio dịch vụ, không hỗ trợ checkout phòng.',
                        ];
                    }
                    $eligibility = $this->validateFullCheckout($room);
                    return [
                        'room_id' => $room->id,
                        'room_number' => $room->room_number,
                        'eligible' => !$eligibility,
                        'code' => $eligibility['code'] ?? null,
                        'message' => $eligibility['message'] ?? null,
                        'checked_out_guest_unpaid_bills' => $this->checkedOutGuestUnpaidBills($room),
                    ];
                })->values(),
            ],
        ]);
    }

    /** Checkout riêng một trẻ em; vẫn phải còn ít nhất một người lớn trong phòng. */
    public function checkoutChild($roomId, $childId)
    {
        $room = BookingRoom::findOrFail($roomId);
        if ($room->isVirtual()) {
            return response()->json(['success' => false, 'code' => 'virtual_room', 'message' => 'Phòng ảo không có khách lưu trú để checkout.'], 422);
        }
        $child = BookingChild::where('booking_room_id', $room->id)->findOrFail($childId);
        if ((int) $child->child_status === BookingRoomGuest::STATUS_CHECKED_OUT) {
            return response()->json(['success' => false, 'message' => 'Trẻ em đã checkout.'], 422);
        }
        $activeAdults = $room->guests()->whereNotIn('status', BookingRoomGuest::LEFT_STATUSES)->count();
        if ($activeAdults === 0) {
            return response()->json(['success' => false, 'message' => 'Phải còn ít nhất một người lớn trong phòng để checkout trẻ em.'], 422);
        }
        $systemDate = app(\App\Services\RoomAvailabilityService::class)->getSystemDate();
        $checkoutTime = now()->format('H:i:s');
        $child->update(['child_status' => BookingRoomGuest::STATUS_CHECKED_OUT]);
        \App\Models\BookingRoomChild::where('booking_room_id', $room->id)
            ->where('booking_child_id', $child->id)
            ->update([
                'status' => BookingRoomGuest::STATUS_CHECKED_OUT,
                'actual_checkout_date' => $systemDate->toDateString(),
                'actual_checkout_time' => $checkoutTime,
                'checkout_by' => Auth::user()?->username ?? 'system',
            ]);
        // Giảm số trẻ em/em bé đang ở trên booking_rooms theo nhóm tuổi của trẻ vừa checkout.
        $countColumn = $child->age_group === 'baby' ? 'babies' : 'children_qty';
        $room->update([$countColumn => max(0, (int) $room->{$countColumn} - 1)]);
        app(BookingStatusSyncService::class)->sync($room->booking_id);
        \App\Services\ActivityLogService::logGuestCheckOut($room, [$child->full_name], true);
        return response()->json(['success' => true, 'message' => 'Checkout trẻ em thành công.']);
    }

    public function checkoutBooking(Request $request, $bookingId)
    {
        $booking = \App\Models\Booking::with('bookingRooms.guests.guest')->findOrFail($bookingId);
        $allRooms = $booking->bookingRooms;
        $rooms = $allRooms
            ->where('status', BookingRoom::STATUS_CHECKED_IN)
            ->filter(fn (BookingRoom $room) => !$room->isVirtual());

        if ($booking->is_service_only || ($rooms->isEmpty() && $allRooms->contains(fn (BookingRoom $room) => $room->isVirtual()))) {
            return response()->json(['success' => false, 'code' => 'virtual_room', 'message' => 'Booking chỉ chứa folio phòng ảo, không hỗ trợ checkout lưu trú.'], 422);
        }

        // Checkout Master xét công nợ/cọc toàn Booking và chặn nếu còn phòng đang ở chưa đến ngày out.
        $eligibility = $this->validateMasterCheckout($booking, $rooms);
        if ($eligibility) {
            $response = ['success' => false, 'code' => $eligibility['code'], 'message' => $eligibility['message']];
            if (isset($eligibility['data'])) $response['data'] = $eligibility['data'];
            return response()->json($response, 422);
        }

        return DB::transaction(function () use ($booking, $rooms, $request) {
            foreach ($rooms->pluck('id') as $roomId) {
                $room = BookingRoom::with('booking')->findOrFail($roomId);
                $guestIds = $room->guests->whereNotIn('status', BookingRoomGuest::LEFT_STATUSES)->pluck('guest_id');
                if ($guestIds->isNotEmpty()) {
                    $result = $this->checkoutScope($room, $guestIds, false, true);
                    if ($result instanceof \Illuminate\Http\JsonResponse && !$result->getData()->success) {
                        throw new \RuntimeException($result->getData()->message ?? 'Không thể checkout phòng.');
                    }
                }
                // Phòng không còn khách nào lưu trú (đã trả / chuyển hết) nhưng vẫn "đang ở": đóng luôn để Master không còn phòng treo.
                else {
                    app(\App\Services\StuckRoomCloser::class)->close($room);
                }
            }
            $booking->refresh();
            app(BookingStatusSyncService::class)->sync($booking, Booking::STATUS_CHECKOUT);

            try {
                // Dòng 62: check out cấp đăng ký "* Check Out Cho Đăng Ký GAL16."
                \App\Services\ActivityLogService::logCheckOut($booking->id, null, $request);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Log booking checkout error: ' . $e->getMessage());
            }

            return response()->json(['success' => true, 'message' => 'Đã checkout toàn bộ Master.']);
        });
    }

    /**
     * Hoàn tác checkout của một phòng trong đúng ngày hệ thống.
     * Chỉ khôi phục nhóm khách được checkout sau cùng; khách checkout sớm giữ nguyên lịch sử.
     */
    public function restoreRoomCheckout($roomId)
    {
        if ($denied = $this->denyReCheckout()) {
            return $denied;
        }

        return DB::transaction(function () use ($roomId) {
            $room = BookingRoom::with(['booking', 'guests', 'children', 'room'])->lockForUpdate()->findOrFail($roomId);
            $systemDate = app(\App\Services\RoomAvailabilityService::class)->getSystemDate()->startOfDay();

            if ($room->isVirtual()) {
                return response()->json(['success' => false, 'code' => 'virtual_room', 'message' => 'Không thể khôi phục checkout cho folio phòng ảo.'], 422);
            }

            if ($room->status !== BookingRoom::STATUS_CHECKED_OUT) {
                return response()->json(['success' => false, 'message' => 'Chỉ có thể khôi phục phòng đã checkout.'], 422);
            }

            if (!$room->CheckoutDate || Carbon::parse($room->CheckoutDate)->startOfDay()->ne($systemDate)) {
                return response()->json(['success' => false, 'message' => 'Chỉ được khôi phục checkout của phòng trong ngày hệ thống.'], 422);
            }

            // Giữ ngày đi = ngày checkout (không trả về planned_departure_date) để tránh over phòng khi đã có booking mới.
            $restoredDepartureDate = Carbon::parse($room->CheckoutDate)->toDateString();

            if ($room->room_number) {
                $hasInhouseBooking = BookingRoom::where('room_number', $room->room_number)
                    ->where('id', '!=', $room->id)
                    ->where('status', BookingRoom::STATUS_CHECKED_IN)
                    ->exists();
                if ($hasInhouseBooking) {
                    return response()->json(['success' => false, 'message' => 'Phòng đã được booking khác check-in, không thể khôi phục checkout.'], 422);
                }

                $occupancyEnd = $systemDate->copy()->addDay();

                // Booking khác đã gán phòng này trong ngày hệ thống cũng xem là đang chiếm dụng.
                $hasOccupyingReservation = BookingRoom::where('room_number', $room->room_number)
                    ->where('id', '!=', $room->id)
                    ->where('status', BookingRoom::STATUS_BOOKED)
                    ->whereDate('arrival_date', '<', $occupancyEnd->toDateString())
                    ->whereDate('departure_date', '>=', $systemDate->toDateString())
                    ->exists();
                if ($hasOccupyingReservation) {
                    return response()->json(['success' => false, 'message' => 'Phòng đã được booking khác đặt trong thời gian lưu trú còn lại, không thể khôi phục checkout.'], 422);
                }

                $hasActiveLock = RoomLock::where('room_number', $room->room_number)
                    ->where('is_active', RoomLock::STATUS_ACTIVE)
                    ->where('start_date', '<', $occupancyEnd->copy()->startOfDay())
                    ->where('end_date', '>=', $systemDate->copy()->startOfDay())
                    ->exists();
                if ($hasActiveLock) {
                    return response()->json(['success' => false, 'message' => 'Phòng đang bị khóa, không thể khôi phục checkout.'], 422);
                }
            }

            $checkedOutGuests = $room->guests->where('status', BookingRoomGuest::STATUS_CHECKED_OUT);
            if ($checkedOutGuests->isEmpty()) {
                return response()->json(['success' => false, 'message' => 'Không tìm thấy khách checkout để khôi phục.'], 422);
            }

            // Chỉ khôi phục nhóm khách thuộc lần checkout cuối cùng; khách đã checkout lẻ trước đó giữ nguyên trạng thái đã đi.
            $lastCheckout = $checkedOutGuests->sortByDesc(fn ($guest) => sprintf(
                '%s %s',
                $guest->actual_checkout_date?->toDateString() ?? '',
                $guest->actual_checkout_time ?? ''
            ))->first();
            $lastCheckoutDate = $lastCheckout->actual_checkout_date?->toDateString();
            $lastCheckoutTime = $lastCheckout->actual_checkout_time;
            $restoredGuests = $checkedOutGuests->filter(fn ($guest) =>
                $guest->actual_checkout_date?->toDateString() === $lastCheckoutDate
                && $guest->actual_checkout_time === $lastCheckoutTime
            );

            BookingRoomGuest::whereIn('id', $restoredGuests->pluck('id'))->update([
                'status' => BookingRoomGuest::STATUS_CHECKED_IN,
                'actual_checkout_date' => null,
                'actual_checkout_time' => null,
                'checkout_by' => null,
            ]);
            app(\App\Services\GuestStatusSyncService::class)->syncForGuestIds($restoredGuests->pluck('guest_id'));

            // Chỉ khôi phục trẻ em checkout cùng lần cuối của phòng (không mở lại trẻ đã checkout lẻ trước đó hoặc đã chuyển phòng).
            $roomCheckoutTime = $room->CheckoutTime ? substr((string) $room->CheckoutTime, 0, 8) : null;
            $checkedOutChildAssignments = $room->childAssignments()
                ->where('status', BookingRoomGuest::STATUS_CHECKED_OUT)
                ->get();
            $restoredChildIds = $checkedOutChildAssignments->filter(function ($assignment) use ($restoredDepartureDate, $roomCheckoutTime, $lastCheckoutDate, $lastCheckoutTime) {
                $childDate = $assignment->actual_checkout_date?->toDateString();
                $childTime = $assignment->actual_checkout_time ? substr((string) $assignment->actual_checkout_time, 0, 8) : null;
                if (!$childDate && !$childTime) {
                    return true;
                }
                if ($roomCheckoutTime && $childDate === $restoredDepartureDate && $childTime === $roomCheckoutTime) {
                    return true;
                }
                return $childDate === $lastCheckoutDate && $childTime === ($lastCheckoutTime ? substr((string) $lastCheckoutTime, 0, 8) : null);
            })->pluck('booking_child_id')->filter()->values();

            if ($restoredChildIds->isNotEmpty()) {
                $room->children()
                    ->whereIn('id', $restoredChildIds)
                    ->where('child_status', BookingRoomGuest::STATUS_CHECKED_OUT)
                    ->update(['child_status' => BookingRoomGuest::STATUS_CHECKED_IN]);
                $room->childAssignments()
                    ->whereIn('booking_child_id', $restoredChildIds)
                    ->where('status', BookingRoomGuest::STATUS_CHECKED_OUT)
                    ->update([
                        'status' => BookingRoomGuest::STATUS_CHECKED_IN,
                        'actual_checkout_date' => $restoredDepartureDate,
                        'actual_checkout_time' => \App\Support\StandardStayTimes::checkOut(),
                        'checkout_by' => null,
                    ]);
            } elseif ($checkedOutChildAssignments->isEmpty()) {
                // Dữ liệu cũ không có bảng booking_room_children
                $room->children()
                    ->where('child_status', BookingRoomGuest::STATUS_CHECKED_OUT)
                    ->update(['child_status' => BookingRoomGuest::STATUS_CHECKED_IN]);
            }

            $activeAdults = $room->guests()->whereNotIn('status', [BookingRoomGuest::STATUS_CHECKED_OUT, BookingRoomGuest::STATUS_CANCELLED, 100])->count();
            $activeChildren = $room->children()->whereIn('child_status', [BookingRoomGuest::STATUS_ACTIVE, BookingRoomGuest::STATUS_CHECKED_IN])->get(['age_group']);
            $hasChildRecords = $room->children()->exists();
            $restoredNights = $room->is_day_use
                ? 0
                : max(0, Carbon::parse($room->arrival_date)->startOfDay()->diffInDays(Carbon::parse($restoredDepartureDate)->startOfDay()));

            $room->update([
                'adults' => max(1, $activeAdults),
                'children_qty' => $hasChildRecords ? $activeChildren->where('age_group', '!=', 'baby')->count() : (int) $room->children_qty,
                'babies' => $hasChildRecords ? $activeChildren->where('age_group', 'baby')->count() : (int) $room->babies,
                'status' => BookingRoom::STATUS_CHECKED_IN,
                'departure_date' => $restoredDepartureDate,
                'NumOfDays' => $restoredNights,
                'ActutalNumOfDays' => $restoredNights,
                'CheckoutDate' => $restoredDepartureDate,
                'CheckoutTime' => \App\Support\StandardStayTimes::checkOut(),
                'check_out_user' => null,
            ]);
            // Không ép phòng dơ về occupied_ready (phòng sạch sẵn sàng) khi khôi phục checkout.
            if ($room->room) {
                $roomStatusMap = [
                    'vacant_dirty' => 'occupied_dirty',
                    'vacant_ready' => 'occupied_ready',
                    'ooo' => 'occupied_ooo',
                ];
                $currentRoomStatusCode = $room->room->room_status_code;
                if (isset($roomStatusMap[$currentRoomStatusCode])) {
                    $room->room->update(['room_status_code' => $roomStatusMap[$currentRoomStatusCode]]);
                }
            }
            app(BookingStatusSyncService::class)->sync($room->booking_id);
            \App\Services\ActivityLogService::logRestoreRoomCheckOut($room, $this->guestNames($restoredGuests->pluck('guest_id')));

            return response()->json([
                'success' => true,
                'data' => ['room_id' => $room->id, 'restored_guest_ids' => $restoredGuests->pluck('guest_id')->values()],
                'message' => 'Khôi phục checkout phòng thành công.',
            ]);
        });
    }

    /**
     * Note 27/11 (dòng 474): khôi phục một khách đã check out lẻ khi phòng của khách vẫn đang inhouse,
     * cập nhật lại tình trạng khách và số lượng khách trên booking_rooms.
     * Phòng đã trả hết khách thì khôi phục theo phòng (restoreRoomCheckout).
     */
    public function restoreGuestCheckout($roomId, $guestId)
    {
        return DB::transaction(function () use ($roomId, $guestId) {
            $room = BookingRoom::lockForUpdate()->findOrFail($roomId);
            if ($room->isVirtual()) {
                return response()->json(['success' => false, 'code' => 'virtual_room', 'message' => 'Phòng ảo không có khách lưu trú để khôi phục.'], 422);
            }
            if ((int) $room->status !== BookingRoom::STATUS_CHECKED_IN) {
                return response()->json(['success' => false, 'message' => 'Phòng không còn khách ở, vui lòng khôi phục checkout theo phòng.'], 422);
            }

            $pivot = BookingRoomGuest::where('booking_room_id', $room->id)->where('guest_id', $guestId)->lockForUpdate()->firstOrFail();
            if ((int) $pivot->status !== BookingRoomGuest::STATUS_CHECKED_OUT) {
                return response()->json(['success' => false, 'message' => 'Khách chưa check out, không cần khôi phục.'], 422);
            }

            $inactiveGuestStatuses = array_merge(BookingRoomGuest::LEFT_STATUSES, [BookingRoomGuest::STATUS_NOSHOW]);
            $otherActiveHasPrimary = $room->guests()
                ->where('id', '!=', $pivot->id)
                ->where('is_primary', true)
                ->whereNotIn('status', $inactiveGuestStatuses)
                ->exists();

            // Khách đang ở mang ngày/giờ đi dự kiến của phòng (giống khách chưa check out, xem BookingRoom::updated).
            // Luôn dọn cờ is_primary=1 sót trên các khách đã rời phòng để đảm bảo chỉ có đúng 1 khách chính đang lưu trú.
            $room->guests()
                ->where('id', '!=', $pivot->id)
                ->whereIn('status', $inactiveGuestStatuses)
                ->where('is_primary', true)
                ->update(['is_primary' => false]);
            $restoredPrimary = $otherActiveHasPrimary ? false : true;

            $pivot->update([
                'status' => BookingRoomGuest::STATUS_CHECKED_IN,
                'is_primary' => $restoredPrimary,
                'actual_checkout_date' => $room->departure_date?->toDateString(),
                'actual_checkout_time' => \App\Support\StandardStayTimes::checkOut(),
                'checkout_by' => null,
            ]);
            app(\App\Services\GuestStatusSyncService::class)->syncForGuestIds([$pivot->guest_id]);

            // Đồng bộ số người lớn theo đúng số khách thực tế đang ở trong phòng (tránh phình adults khi khôi phục lặp).
            $activeAdults = $room->guests()->whereNotIn('status', $inactiveGuestStatuses)->count();
            $room->update(['adults' => max(1, $activeAdults)]);
            app(BookingStatusSyncService::class)->sync($room->booking_id);
            \App\Services\ActivityLogService::logRestoreGuestCheckOut($room, $this->guestNames([$pivot->guest_id])[0] ?? $pivot->guest_id);

            return response()->json([
                'success' => true,
                'data' => ['room_id' => $room->id, 'restored_guest_ids' => [$pivot->guest_id]],
                'message' => 'Khôi phục checkout khách thành công.',
            ]);
        });
    }

    /** Khôi phục checkout Master: chỉ mở lại trạng thái booking, không khôi phục phòng con. */
    public function restoreBookingCheckout($bookingId)
    {
        if ($denied = $this->denyReCheckout()) {
            return $denied;
        }

        return DB::transaction(function () use ($bookingId) {
            $booking = Booking::findOrFail($bookingId);
            if ($booking->is_service_only) {
                return response()->json(['success' => false, 'code' => 'virtual_room', 'message' => 'Booking folio ảo không có trạng thái checkout lưu trú để khôi phục.'], 422);
            }
            if ($booking->status !== Booking::STATUS_CHECKOUT) {
                return response()->json(['success' => false, 'message' => 'Chỉ có thể khôi phục Master đã checkout.'], 422);
            }

            // Chỉ mở lại trạng thái Master (2 -> 1). Phòng con giữ nguyên trạng thái checkout
            // và phải khôi phục riêng từng phòng theo điều kiện ngày hệ thống/phòng trống.
            $booking->update(['status' => Booking::STATUS_CHECKIN]);
            \App\Services\ActivityLogService::logRestoreBookingCheckOut($booking->id);
            return response()->json(['success' => true, 'message' => 'Khôi phục checkout Master thành công.']);
        });
    }

    /** Tên khách để ghi lịch sử thao tác, giữ đúng thứ tự mã khách truyền vào. */
    private function guestNames(iterable $guestIds): array
    {
        $ids = collect($guestIds)->values();
        $names = \App\Models\Guest::whereIn('id', $ids)->pluck('full_name', 'id');

        return $ids->map(fn ($id) => $names[$id] ?? (string) $id)->all();
    }

    private function timeToSeconds($time): int
    {
        $parts = array_map('intval', explode(':', (string) $time) + [0, 0, 0]);

        return $parts[0] * 3600 + ($parts[1] ?? 0) * 60 + ($parts[2] ?? 0);
    }

    /** Re checkout Master/phòng chỉ dành cho role cấu hình trong RoleUserReCheckout (để trống sẽ từ chối). */
    private function denyReCheckout(): ?\Illuminate\Http\JsonResponse
    {
        $allowed = app(\App\Services\CheckoutRoleConfigService::class)->canReCheckout(
            Auth::user(),
            request()->attributes->get('_branch_id')
        );

        return $allowed ? null : response()->json([
            'success' => false,
            'code' => 'recheckout_denied',
            'message' => 'Tài khoản không có quyền khôi phục checkout (RoleUserReCheckout).',
        ], 403);
    }

    private function checkoutScope(BookingRoom $room, $guestIds, bool $wrap = true, bool $fullRoom = false)
    {
        $work = function () use ($room, $guestIds, $fullRoom) {
            if ($room->status === BookingRoom::STATUS_CANCELLED) throw new \RuntimeException('Phòng đã hủy.');
            $allRequestedPivots = $room->guests()->whereIn('guest_id', $guestIds)->get();
            if ($allRequestedPivots->count() !== $guestIds->unique()->count()) throw new \RuntimeException('Có khách không thuộc phòng được chọn.');
            $inactiveGuestStatuses = array_merge(BookingRoomGuest::LEFT_STATUSES, [BookingRoomGuest::STATUS_NOSHOW]);
            $pivots = $allRequestedPivots->whereNotIn('status', $inactiveGuestStatuses);
            if ($pivots->isEmpty() && $allRequestedPivots->isNotEmpty() && $allRequestedPivots->every(fn ($pivot) => $pivot->status === BookingRoomGuest::STATUS_CHECKED_OUT)) {
                return ['room_id' => $room->id, 'checked_out_guest_ids' => $allRequestedPivots->pluck('guest_id')->values(), 'room_checked_out' => true, 'already_checked_out' => true];
            }
            if ((int) $room->status !== BookingRoom::STATUS_CHECKED_IN) {
                throw new \RuntimeException('Chỉ có thể checkout phòng đang lưu trú (đã nhận phòng).');
            }
            if ($pivots->isEmpty()) throw new \RuntimeException('Phải chọn ít nhất một khách đang lưu trú trong phòng.');
            $systemDate = app(\App\Services\RoomAvailabilityService::class)->getSystemDate();
            // Dòng 507: một lần trả phòng dùng chung một giờ check out cho mọi khách và phòng,
            // để khôi phục nhận đúng cả nhóm khách (ghi now() từng khách có thể lệch giây).
            $checkoutTime = now()->format('H:i:s');
            foreach ($pivots as $pivot) $pivot->update(['status' => BookingRoomGuest::STATUS_CHECKED_OUT, 'actual_checkout_date' => $systemDate->toDateString(), 'actual_checkout_time' => $checkoutTime, 'checkout_by' => Auth::user()?->username ?? 'system']);
            app(\App\Services\GuestStatusSyncService::class)->syncForGuestIds($pivots->pluck('guest_id')->all());
            $remaining = $room->guests()->whereNotIn('status', $inactiveGuestStatuses)->count();
            if ($remaining === 0) {
                if ($room->children()->exists() && !$fullRoom) throw new \RuntimeException('Không thể checkout hết người lớn để chỉ còn trẻ em trong phòng.');
                $room->children()->whereIn('child_status', [BookingRoomGuest::STATUS_ACTIVE, BookingRoomGuest::STATUS_CHECKED_IN])->update(['child_status' => BookingRoomGuest::STATUS_CHECKED_OUT]);
                $room->update([
                    'status' => BookingRoom::STATUS_CHECKED_OUT,
                    'CheckoutDate' => $systemDate->toDateString(),
                    'CheckoutTime' => $checkoutTime,
                    'departure_date' => $systemDate->toDateString(),
                    'check_out_user' => Auth::user()?->username ?? 'system',
                ]);
                // Sau trả phòng, chuyển buồng thực sang Trống dơ để Housekeeping xử lý.
                // Không gán status = checkout vì Room mutator sẽ đổi nó thành turndown.
                if ($room->room) $room->room->update(['room_status_code' => 'vacant_dirty']);
            } else {
                // Checkout lẻ (phòng vẫn còn khách): giảm số người lớn đang ở trên booking_rooms.
                $room->update(['adults' => max(1, (int) $room->adults - $pivots->count())]);
                // Dòng 546: tham số CheckOutGuest_TransferBillPaidToPrimaryGuest
                // 0 (mặc định): bill và thanh toán của khách out giữ nguyên ở khách đó; 1: chuyển sang khách đang ở còn lại.
                $transferToRemaining = (string) \App\Models\HotelConfig::where('name', 'CheckOutGuest_TransferBillPaidToPrimaryGuest')->value('value') === '1';
                $targetGuestId = $room->guests()->whereNotIn('status', $inactiveGuestStatuses)->orderByDesc('is_primary')->orderBy('id')->value('guest_id');
                if (!$transferToRemaining && $wasPrimaryGuestId = $pivots->firstWhere('is_primary', true)?->guest_id) {
                    // Bill/dịch vụ/thanh toán không ghi khách đang được hiểu là của khách chính: gắn hẳn vào khách chính vừa out
                    // để không tự rơi sang khách chính mới.
                    \App\Models\BookingRoomService::where('booking_room_id', $room->id)->whereNull('guest_id')->update(['guest_id' => $wasPrimaryGuestId]);
                    \App\Models\Payment::where('booking_room_id', $room->id)->whereNull('guest_id')->update(['guest_id' => $wasPrimaryGuestId]);
                    $this->currentRoomBillsQuery($room)->where(function ($q) {
                        $q->where(fn ($inner) => $inner->whereNull('CustomerId2')->orWhere('CustomerId2', '')->orWhere('CustomerId2', '0'))
                          ->where(fn ($inner) => $inner->whereNull('CustomerId1')->orWhere('CustomerId1', '')->orWhere('CustomerId1', '0'));
                    })->update(['CustomerId2' => $wasPrimaryGuestId]);
                }
                if ($transferToRemaining && $targetGuestId) {
                    \App\Models\BookingRoomService::where('booking_room_id', $room->id)->whereIn('guest_id', $pivots->pluck('guest_id'))->update(['guest_id' => $targetGuestId]);
                    \App\Models\Payment::where('booking_room_id', $room->id)->whereIn('guest_id', $pivots->pluck('guest_id'))->update(['guest_id' => $targetGuestId]);
                    $this->currentRoomBillsQuery($room)
                        ->where(function ($q) use ($pivots) {
                            $q->whereIn('CustomerId2', $pivots->pluck('guest_id'))
                              ->orWhere(function ($inner) use ($pivots) {
                                  $inner->where(fn ($blank) => $blank->whereNull('CustomerId2')->orWhere('CustomerId2', '')->orWhere('CustomerId2', '0'))
                                        ->whereIn('CustomerId1', $pivots->pluck('guest_id'));
                              });
                        })
                        ->update(['CustomerId2' => $targetGuestId]);
                }
                // Checkout lẻ: hạ cờ is_primary của khách đã rời phòng (sau khi đã đóng dấu bill cho khách chính cũ ở trên)
                // để không còn 2 khách is_primary=1 cùng tồn tại trong phòng đang ở (tránh nhân đôi báo cáo phòng ở).
                $room->guests()->whereIn('status', $inactiveGuestStatuses)->where('is_primary', true)->update(['is_primary' => false]);
                $hasPrimary = $room->guests()->where('is_primary', true)->whereNotIn('status', $inactiveGuestStatuses)->exists();
                if (!$hasPrimary) {
                    $room->guests()->whereNotIn('status', $inactiveGuestStatuses)->update(['is_primary' => false]);
                    $room->guests()->whereNotIn('status', $inactiveGuestStatuses)->orderBy('id')->limit(1)->update(['is_primary' => true]);
                }
            }
            return ['room_id' => $room->id, 'checked_out_guest_ids' => $pivots->pluck('guest_id')->values(), 'room_checked_out' => $remaining === 0];
        };
        try { $result = $wrap ? DB::transaction($work) : $work(); return response()->json(['success' => true, 'data' => $result, 'message' => 'Checkout thành công.']); }
        catch (\Throwable $e) { return response()->json(['success' => false, 'message' => $e->getMessage()], 422); }
    }

    /** Bill đang thuộc phòng (theo nơi hiện tại của bill), chưa xóa/chuyển đi. */
    private function currentRoomBillsQuery(BookingRoom $room)
    {
        return \App\Models\ServiceBill::query()
            ->where('Edit', 0)
            ->where(function ($q) use ($room) {
                $q->where('RentalRoomId2', (string) $room->id)
                    ->orWhere(function ($origin) use ($room) {
                        $origin->where('RentalRoomId1', (string) $room->id)
                            ->where(fn ($inner) => $inner->whereNull('RentalRoomId2')->orWhere('RentalRoomId2', '')->orWhere('RentalRoomId2', '0'))
                            // RegisterID2 là BIGINT UNSIGNED: tuyệt đối không so sánh với '' trong MariaDB/MySQL strict mode.
                            ->where(fn ($inner) => $inner->whereNull('RegisterID2')->orWhere('RegisterID2', 0));
                    });
            });
    }

    /** Dòng 546: tên các khách (trong số khách sắp out) còn bill chưa thanh toán; bill không ghi khách tính cho khách chính. */
    private function unpaidGuestNames(BookingRoom $room, $guestIds): array
    {
        $query = $this->currentRoomBillsQuery($room)
            ->where(function ($q) { $q->whereNull('PaymentId')->orWhere('PaymentId', ''); })
            ->where('Status', '!=', 2);
        if ((bool) $room->booking?->is_master_room_rate) {
            $query->whereNotIn('ServiceId', ['RM', 'RMS']);
        }
        $bills = $query->get(['CustomerId1', 'CustomerId2']);
        if ($bills->isEmpty()) return [];
        $inactiveGuestStatuses = array_merge(BookingRoomGuest::LEFT_STATUSES, [BookingRoomGuest::STATUS_NOSHOW]);
        $primaryGuestId = (string) $room->guests()->whereNotIn('status', $inactiveGuestStatuses)
            ->orderByDesc('is_primary')->orderBy('id')->value('guest_id');
        $requested = collect($guestIds)->map(fn ($id) => (string) $id);
        $owners = $bills->map(function ($bill) use ($primaryGuestId) {
            $owner = (string) ($bill->CustomerId2 ?: $bill->CustomerId1);
            return $owner !== '' ? $owner : $primaryGuestId;
        })->unique();
        $unpaidIds = $owners->intersect($requested)->values();
        if ($unpaidIds->isEmpty()) return [];
        return $room->guests()->with('guest')->whereIn('guest_id', $unpaidIds)->get()
            ->map(fn ($pivot) => $pivot->guest?->full_name ?: $pivot->guest_id)->all();
    }

    /** Bill chưa thanh toán đang nằm ở phòng (tiền phòng gửi Master thì không tính RM/RMS). */
    private function roomUnpaidBillsQuery(BookingRoom $room)
    {
        $query = \App\Models\ServiceBill::query()
            ->where('Edit', 0)
            ->where(function ($q) { $q->whereNull('PaymentId')->orWhere('PaymentId', ''); })
            ->where('Status', '!=', 2)
            ->whereRaw('CAST(RentalRoomId2 AS CHAR) = ?', [(string) $room->id]);
        if ((bool) $room->booking?->is_master_room_rate) {
            $query->whereNotIn('ServiceId', ['RM', 'RMS']);
        }
        return $query;
    }

    /** Cảnh báo khi trả phòng: bill chưa thanh toán của khách đã check out (không chặn, chỉ nhắc để không bị sót). */
    private function checkedOutGuestUnpaidBills(BookingRoom $room): array
    {
        $checkedOutGuestIds = $this->checkedOutGuestIds($room);
        if (!$checkedOutGuestIds) return [];
        $bills = $this->roomUnpaidBillsQuery($room)
            ->get(['Ma', 'Date', 'ServiceId', 'DescriptionServive', 'Amount', 'CustomerId1', 'CustomerId2'])
            ->filter(fn ($bill) => $this->billOwnedByGuests($bill, $checkedOutGuestIds));
        if ($bills->isEmpty()) return [];
        $names = $room->guests()->with('guest')->whereIn('guest_id', $checkedOutGuestIds)->get()
            ->mapWithKeys(fn ($pivot) => [(string) $pivot->guest_id => $pivot->guest?->full_name ?: $pivot->guest_id]);
        return $bills->map(function ($bill) use ($names) {
            $guestId = (string) ($bill->CustomerId2 ?: $bill->CustomerId1);
            return [
                'id' => $bill->Ma,
                'date' => $bill->Date,
                'service' => $bill->DescriptionServive ?: $bill->ServiceId,
                'amount' => (float) $bill->Amount,
                'guest_id' => $guestId,
                'guest_name' => $names->get($guestId, $guestId),
            ];
        })->values()->all();
    }

    /** Khách đã check out khỏi phòng (không còn đang ở trong phòng). */
    private function checkedOutGuestIds(BookingRoom $room): array
    {
        $guests = $room->guests()->get(['guest_id', 'status']);
        $active = $guests->whereNotIn('status', BookingRoomGuest::LEFT_STATUSES)
            ->pluck('guest_id')->map(fn ($id) => (string) $id);
        return $guests->where('status', BookingRoomGuest::STATUS_CHECKED_OUT)
            ->pluck('guest_id')->map(fn ($id) => (string) $id)
            ->diff($active)->unique()->values()->all();
    }

    /** Bill thuộc một trong các khách (khách hiện tại của bill, chưa có thì lấy khách gốc). */
    private function billOwnedByGuests($bill, array $guestIds): bool
    {
        if (!$guestIds) return false;
        $owner = (string) ($bill->CustomerId2 ?: $bill->CustomerId1);
        return $owner !== '' && in_array($owner, $guestIds, true);
    }

    private function validateFullCheckout(BookingRoom $room, bool $masterScope = false, bool $skipRemainingRoomCharge = false): ?array
    {
        if ($room->status === BookingRoom::STATUS_CANCELLED) return ['code' => 'room_cancelled', 'message' => 'Phòng đã hủy.'];
        $activeAdults = $room->guests()->whereNotIn('status', BookingRoomGuest::LEFT_STATUSES)->count();
        if ($activeAdults === 0 && !$room->children()->exists()) return ['code' => 'no_active_guest', 'message' => 'Phòng không còn khách đang lưu trú.'];

        $systemDate = app(\App\Services\RoomAvailabilityService::class)->getSystemDate()->startOfDay();
        $departure = Carbon::parse($room->departure_date)->startOfDay();
        $allowEarlyCheckout = in_array(
            strtolower((string) \App\Models\HotelConfig::where('name', 'AllowEarlyCheckout')->value('value')),
            ['1', 'true', 'yes'],
            true
        );
        if (!$masterScope && $departure->gt($systemDate)) {
            if (!$allowEarlyCheckout) {
                return ['code' => 'early_checkout_disabled', 'message' => 'Hệ thống không cho phép trả phòng sớm (AllowEarlyCheckout=0).'];
            }
            $unchargedDates = $this->remainingRoomChargeDates($room, $systemDate, $departure->copy()->subDay());
            if (!$skipRemainingRoomCharge && $unchargedDates->isNotEmpty()) {
                $earlyDays = $systemDate->diffInDays($departure);
                return ['code' => 'early_checkout', 'message' => 'Phòng ' . ($room->room_number ?: $room->id) . ' check out sớm ' . $earlyDays . ' ngày, bạn có muốn tính tiền cho những đêm còn lại?', 'data' => ['room_id' => $room->id, 'early_days' => $earlyDays, 'remaining_from' => $systemDate->toDateString(), 'remaining_to' => $departure->copy()->subDay()->toDateString(), 'remaining_dates' => $unchargedDates->values()]];
            }
        }

        // Khách đã check out thì không xét nữa: chỉ kiểm tra bill của khách đang ở (bill vẫn giữ ở khách đã out).
        $checkedOutGuestIds = $this->checkedOutGuestIds($room);
        $unpaid = $this->roomUnpaidBillsQuery($room)->get(['CustomerId1', 'CustomerId2'])
            ->contains(fn ($bill) => !$this->billOwnedByGuests($bill, $checkedOutGuestIds));
        if ($unpaid) return ['code' => 'unpaid_bill', 'message' => 'Phòng còn hóa đơn chưa thanh toán.'];
        // Công nợ AC (City ledger...) không chặn checkout: lễ tân giải trừ công nợ sau khi khách thanh toán.
        $unusedDepositQuery = \App\Models\Payment::where('booking_id', $room->booking_id)
            ->where('edit_flag', 0)
            ->whereNull('payment_id')
            ->where(function ($q) { $q->where('pack2', 'DPR')->orWhere('pack4', 'AP'); });
        if (!$masterScope) $unusedDepositQuery->where('booking_room_id', $room->id);
        $unusedDeposit = $unusedDepositQuery->exists();
        if ($unusedDeposit) return ['code' => 'unused_deposit', 'message' => 'Phòng/booking còn tiền cọc chưa dùng để thanh toán hóa đơn.'];
        if ($masterScope) {
            $bookingUnpaid = \App\Models\ServiceBill::query()->where('Edit', 0)->where(function ($q) use ($room) { $q->whereRaw('CAST(RegisterID2 AS CHAR) = ?', [(string) $room->booking_id])->orWhereRaw('CAST(RegisterId1 AS CHAR) = ?', [(string) $room->booking_id]); })->whereNull('PaymentId')->where('Status', '!=', 2)->exists();
            if ($bookingUnpaid) return ['code' => 'unpaid_master', 'message' => 'Master còn hóa đơn chưa thanh toán.'];
        }
        return null;
    }

    /** Master checkout requires every current bill/deposit to be settled and no active room to check out early. */
    private function validateMasterCheckout(Booking $booking, $rooms): ?array
    {
        $roomIds = $rooms->pluck('id')->map(fn ($id) => (string) $id)->all();
        // Chỉ kiểm tra các phòng đang thao tác out: bỏ qua hóa đơn/công nợ của phòng đã check out trước đó.
        $checkedOutRoomIds = $booking->bookingRooms
            ->where('status', BookingRoom::STATUS_CHECKED_OUT)
            ->pluck('id')
            ->map(fn ($id) => (string) $id)
            ->all();
        $unpaidBills = \App\Models\ServiceBill::query()
            ->where('Edit', 0)
            ->where(function ($q) { $q->whereNull('PaymentId')->orWhere('PaymentId', ''); })
            ->where('Status', '!=', 2)
            // Xét theo nơi bill đang nằm; chỉ dùng nơi gốc khi bill chưa có nơi hiện tại.
            // Bill đã chuyển sang booking khác là nợ của booking nhận, không chặn booking gốc.
            ->where(function ($q) use ($booking, $roomIds) {
                $q->whereRaw('CAST(RegisterID2 AS CHAR) = ?', [(string) $booking->id])
                    ->orWhereIn(DB::raw('CAST(RentalRoomId2 AS CHAR)'), $booking->bookingRooms->pluck('id')->map(fn ($id) => (string) $id)->all())
                    ->orWhere(function ($origin) use ($booking, $roomIds) {
                        $origin->where(fn ($o) => $o->whereNull('RegisterID2')->orWhereIn(DB::raw('CAST(RegisterID2 AS CHAR)'), ['', '0']))
                            ->where(fn ($o) => $o->whereNull('RentalRoomId2')->orWhereIn(DB::raw('CAST(RentalRoomId2 AS CHAR)'), ['', '0']))
                            ->where(fn ($o) => $o->whereRaw('CAST(RegisterId1 AS CHAR) = ?', [(string) $booking->id])
                                ->orWhereIn(DB::raw('CAST(RentalRoomId1 AS CHAR)'), $roomIds));
                    });
            })
            ->when($checkedOutRoomIds, function ($query) use ($checkedOutRoomIds) {
                $query->where(function ($q) use ($checkedOutRoomIds) {
                    $q->whereNull('RentalRoomId2')
                        ->orWhere('RentalRoomId2', '')
                        ->orWhereNotIn(DB::raw('CAST(RentalRoomId2 AS CHAR)'), $checkedOutRoomIds);
                });
            })
            ->get(['RentalRoomId1', 'RentalRoomId2', 'RegisterID2', 'CustomerId1', 'CustomerId2']);
        // Khách đã check out khỏi phòng thì không xét bill của khách đó nữa (bill vẫn giữ ở khách đã out).
        $checkedOutGuestsByRoom = $booking->bookingRooms
            ->mapWithKeys(fn (BookingRoom $room) => [(string) $room->id => $this->checkedOutGuestIds($room)]);
        $unpaidBills = $unpaidBills->reject(function ($bill) use ($checkedOutGuestsByRoom) {
            $roomId = trim((string) $bill->RentalRoomId2);
            if ($roomId === '' || $roomId === '0') {
                if (!in_array((string) $bill->RegisterID2, ['', '0'], true)) return false;
                $roomId = trim((string) $bill->RentalRoomId1);
            }
            return $this->billOwnedByGuests($bill, $checkedOutGuestsByRoom->get($roomId, []));
        })->values();

        if ($unpaidBills->isNotEmpty()) {
            $roomDetails = $this->masterCheckoutUnpaidRooms($booking, $unpaidBills);
            $code = 'unpaid_master';
            $message = 'Master còn hóa đơn chưa thanh toán.';
            if ($roomDetails['rooms']) {
                $message = $roomDetails['has_master_balance']
                    ? 'Bạn cần thanh toán hết công nợ của các phòng sau và Master:'
                    : 'Bạn cần thanh toán hết công nợ của các phòng sau:';
            }

            return [
                'code' => $code,
                'message' => $message,
                'data' => ['unpaid_rooms' => $roomDetails['rooms']],
            ];
        }

        $unusedDeposit = \App\Models\Payment::where('booking_id', $booking->id)
            ->where('edit_flag', 0)
            ->whereNull('payment_id')
            ->where(function ($q) { $q->where('pack2', 'DPR')->orWhere('pack4', 'AP'); })
            ->exists();
        if ($unusedDeposit) return ['code' => 'unused_deposit', 'message' => 'Master còn tiền cọc chưa dùng để thanh toán hóa đơn.'];

        $systemDate = app(\App\Services\RoomAvailabilityService::class)->getSystemDate()->startOfDay();
        $hasEarlyRoom = $rooms->contains(fn (BookingRoom $room) => Carbon::parse($room->departure_date)->startOfDay()->gt($systemDate));
        if ($hasEarlyRoom) {
            return ['code' => 'early_checkout_not_allowed', 'message' => 'Không thể check out sớm cho một số phòng'];
        }

        return null;
    }

    private function masterCheckoutUnpaidRooms(Booking $booking, $unpaidBills): array
    {
        $bookingRooms = $booking->bookingRooms->keyBy(fn (BookingRoom $room) => (string) $room->id);
        $unpaidRooms = [];
        $hasMasterBalance = false;

        foreach ($unpaidBills as $bill) {
            $currentRoomId = trim((string) $bill->RentalRoomId2);
            $hasCurrentBooking = !in_array((string) $bill->RegisterID2, ['', '0'], true);
            $roomId = $currentRoomId !== '' && $currentRoomId !== '0'
                ? $currentRoomId
                : ($hasCurrentBooking ? null : trim((string) $bill->RentalRoomId1));
            $room = $roomId ? $bookingRooms->get($roomId) : null;
            if (!$room) {
                $hasMasterBalance = true;
                continue;
            }

            $guestId = $currentRoomId !== '' && $currentRoomId !== '0'
                ? $bill->CustomerId2
                : $bill->CustomerId1;
            $unpaidRooms[(string) $room->id] = $this->masterCheckoutUnpaidRoomDetail($room, $guestId);
        }

        $rooms = array_values($unpaidRooms);
        usort($rooms, fn (array $a, array $b) => strnatcmp($a['room_number'], $b['room_number']));

        return ['rooms' => $rooms, 'has_master_balance' => $hasMasterBalance];
    }

    private function masterCheckoutUnpaidRoomDetail(BookingRoom $room, $guestId = null, $fallbackName = null): array
    {
        $roomGuests = $room->guests->filter(fn ($pivot) => (int) $pivot->status !== BookingRoomGuest::STATUS_CANCELLED && $pivot->guest);
        $guest = $guestId !== null && (string) $guestId !== ''
            ? $roomGuests->first(fn ($pivot) => (string) $pivot->guest_id === (string) $guestId)
            : null;
        $guest ??= $roomGuests->first(fn ($pivot) => (bool) $pivot->is_primary);
        $guest ??= $roomGuests->first();
        $guestName = trim((string) ($guest?->guest?->full_name ?: $fallbackName));

        return [
            'room_id' => (string) $room->id,
            'room_number' => (string) ($room->room_number ?: $room->id),
            'guest_name' => $guestName !== '' ? $guestName : 'Chưa xác định khách',
        ];
    }

    private function hasUnpaidMasterBills(Booking $booking): bool
    {
        $checkedOutRoomIds = $booking->bookingRooms()
            ->where('status', BookingRoom::STATUS_CHECKED_OUT)
            ->pluck('id')
            ->map(fn ($id) => (string) $id)
            ->all();

        return \App\Models\ServiceBill::query()
            ->where('Edit', 0)
            ->where(function ($q) { $q->whereNull('PaymentId')->orWhere('PaymentId', ''); })
            ->where('Status', '!=', 2)
            // Bill đã chuyển sang booking khác (RegisterID2) là nợ của booking nhận; chỉ dùng booking gốc khi chưa có RegisterID2.
            ->where(function ($q) use ($booking) {
                $q->whereRaw('CAST(RegisterID2 AS CHAR) = ?', [(string) $booking->id])
                    ->orWhere(function ($origin) use ($booking) {
                        $origin->whereRaw('CAST(RegisterId1 AS CHAR) = ?', [(string) $booking->id])
                            ->where(fn ($o) => $o->whereNull('RegisterID2')->orWhereIn(DB::raw('CAST(RegisterID2 AS CHAR)'), ['', '0']));
                    });
            })
            ->where(function ($q) use ($booking, $checkedOutRoomIds) {
                $q->whereNull('RentalRoomId2')->orWhere('RentalRoomId2', '')->orWhere('RentalRoomId2', '0');
                if ($checkedOutRoomIds) $q->orWhereIn(DB::raw('CAST(RentalRoomId2 AS CHAR)'), $checkedOutRoomIds);
            })
            ->exists();
    }

    private function hasRemainingRoomCharges(BookingRoom $room, Carbon $from, Carbon $to): bool
    {
        return $this->remainingRoomChargeDates($room, $from, $to)->isEmpty();
    }

    private function remainingRoomChargeDates(BookingRoom $room, Carbon $from, Carbon $to)
    {
        $requiredDates = collect();
        for ($date = $from->copy(); $date->lte($to); $date->addDay()) $requiredDates->push($date->toDateString());

        $chargedDates = \App\Models\ServiceBill::where('RegisterId1', $room->booking_id)
            ->where('RentalRoomId1', $room->id)
            ->where('ServiceId', 'RM')
            ->excludeSupplementalRoomCharge()
            ->where('Edit', 0)
            ->whereIn(DB::raw('DATE(Date)'), $requiredDates->all())
            ->pluck('Date')
            ->map(fn ($date) => Carbon::parse($date)->toDateString())
            ->unique();

        return $requiredDates->diff($chargedDates)->values();
    }

    // GET /booking-rooms/{roomId}/guests/on-date?date=YYYY-MM-DD — Khách đang ở trong phòng ngày X
    public function getGuestsOnDate(Request $request, $roomId)
    {
        $request->validate([
            'date' => 'required|date_format:Y-m-d',
        ]);

        $date = $request->date;

        $guests = BookingRoomGuest::where('booking_room_id', $roomId)
            ->where('actual_arrival_date', '<=', $date)
            ->where(function ($q) use ($date) {
                $q->whereNull('actual_checkout_date')
                  ->orWhere('actual_checkout_date', '>=', $date);
            })
            ->whereNotIn('status', [
                BookingRoomGuest::STATUS_CHECKED_OUT,
                BookingRoomGuest::STATUS_CANCELLED,
            ])
            ->with('guest')
            ->get();

        return response()->json(['success' => true, 'data' => $guests]);
    }

    // PUT /booking-rooms/{roomId}/guests/{guestId} — Cập nhật thông tin guest
    /**
     * Dòng 282 (note 23/10): mã giá không bắt buộc. Ô chưa chọn gửi lên chữ gợi ý thì coi
     * như không có mã giá; mã giá đang lưu của phòng gửi lại nguyên vẹn thì không chặn
     * lưu thông tin khách. Chỉ mã giá mới chọn mới phải có trong danh mục mã giá.
     */
    private function rateCodeRule(Request $request, ?BookingRoom $room): array
    {
        if ($request->has('rate_code')) {
            $request->merge(['rate_code' => BookingRoom::normalizeRateCode($request->input('rate_code'))]);
        }
        $storedCode = BookingRoom::normalizeRateCode($room?->rate_code);

        return [
            'nullable', 'string', 'max:100',
            function ($attribute, $value, $fail) use ($storedCode) {
                if ($value === $storedCode || \App\Models\RoomRateCode::where('Ma', $value)->exists()) {
                    return;
                }
                $fail('Mã giá phòng không tồn tại trong danh mục mã giá.');
            },
        ];
    }

    public function updateGuest(Request $request, $roomId, $guestId)
    {
        // Verify pivot exists
        $pivot = BookingRoomGuest::where('booking_room_id', $roomId)
            ->where('guest_id', $guestId)
            ->firstOrFail();

        // Dòng 474: khách đã check out (status = 2) không được sửa thông tin.
        if ((int) $pivot->status === BookingRoomGuest::STATUS_CHECKED_OUT) {
            return response()->json(['success' => false, 'message' => 'Khách đã check out, không được sửa thông tin.'], 422);
        }

        $guest = Guest::findOrFail($guestId);

        $request->validate([
            'full_name'         => 'nullable|string|max:200',
            'title'             => 'nullable|string|max:20',
            'id_type'           => 'nullable|string|max:50',
            'id_number'         => 'nullable|string|max:50',
            'id_issue_date'     => 'nullable|date',
            'passport_number'   => 'nullable|string|max:50',
            'passport_expiry'   => 'nullable|date',
            'dob'               => 'nullable|date',
            'gender'            => 'nullable|integer|in:0,1,2',
            'nationality_code'  => 'nullable|string|max:5',
            'phone'             => 'nullable|string|max:20',
            'email'             => 'nullable|email|max:150',
            'address'           => 'nullable|string|max:500',
            'guest_type'        => 'nullable|string|max:50',
            'province'          => 'nullable|string|max:100',
            'district'          => 'nullable|string|max:100',
            'ward'              => 'nullable|string|max:100',
            'residence_type'    => 'nullable|string|max:20',
            'temp_residence_to' => 'nullable|date',
            'visa_no'           => 'nullable|string|max:50',
            'entry_date'        => 'nullable|date',
            'visa_expiry_date'  => 'nullable|date',
            'entry_purpose'     => 'nullable|string|max:200',
            'border_gate'       => 'nullable|string|max:100',
            'occupation'        => 'nullable|string|max:200',
            'note'              => 'nullable|string',
            'avatar'            => 'nullable|string|max:255',
            'arrival_date'      => 'nullable|date',
            'arrival_time'      => 'nullable|date_format:H:i',
            'departure_date'    => 'nullable|date',
            'departure_time'    => 'nullable|date_format:H:i',
            'rate'              => 'nullable|numeric|min:0',
            'rate_code'         => $this->rateCodeRule($request, BookingRoom::find($roomId)),
            'extra_bed_qty'     => 'nullable|integer|min:0',
            'extra_bed_rate'    => 'nullable|numeric|min:0',
            'breakfast'         => 'nullable|boolean',
            'room_note'         => 'nullable|string',
        ]);

        $room = BookingRoom::find($roomId);
        if ($room) {
            $this->validateStayDates($request, $room);
        }

        $guestData = $request->only([
            'full_name', 'title', 'id_type', 'id_number', 'id_issue_date',
            'passport_number', 'passport_expiry', 'dob', 'gender', 'nationality_code',
            'phone', 'email', 'address', 'guest_type',
            'province', 'district', 'ward',
            'residence_type', 'temp_residence_to',
            'visa_no', 'entry_date', 'visa_expiry_date',
            'entry_purpose', 'border_gate', 'occupation', 'note', 'avatar',
        ]);

        $idType = mb_strtolower(trim((string) $request->input('id_type')));
        if (str_contains($idType, 'passport') || str_contains($idType, 'hộ chiếu')) {
            $guestData['passport_number'] = $request->input('id_number');
        }

        // Lịch sử thao tác (dòng 36, 49, 100): giá trị trước khi sửa của khách và phòng
        $logGuestBefore = $guest->getAttributes();
        $logRoomBefore = $room?->getAttributes() ?? [];
        $logBookingBefore = $room ? (\App\Models\Booking::find($room->booking_id)?->getRawOriginal() ?? []) : null;

        DB::transaction(function () use ($request, $guest, $guestData, $pivot, $room): void {
            $guest->update($guestData);

            $this->syncGeoFromData([$request->all()]);

            // Cập nhật các trường thông tin lưu trú vào pivot của khách.
            $pivotData = [];
            if ($request->filled('arrival_date'))   $pivotData['actual_arrival_date']  = $request->input('arrival_date');
            if ($request->filled('arrival_time'))   $pivotData['actual_arrival_time']  = $request->input('arrival_time');
            if ($request->filled('departure_date')) $pivotData['actual_checkout_date'] = $request->input('departure_date');
            if ($request->filled('departure_time')) $pivotData['actual_checkout_time'] = $request->input('departure_time');
            if ($request->has('breakfast'))         $pivotData['breakfast']            = $request->boolean('breakfast');
            if (!empty($pivotData)) {
                $pivot->update($pivotData);
            }

            // Cập nhật các trường thông tin lưu trú của BookingRoom cùng
            // transaction để guest/pivot không lệch nếu đồng bộ RM lỗi.
            if ($room) {
                $this->updateBookingRoomFromGuestRequest($request, $room);
            }
        });

        try {
            $code = $room ? \App\Services\ActivityLogService::bookingCode($room->booking_id) : null;
            $guestDiff = \App\Support\GuestLogText::diff($logGuestBefore, $guest->fresh()->getAttributes());
            if ($guestDiff !== '') {
                // "Cập nhật thông tin khách: Mã khách: K.. - Danh xưng: Mr. -> Ms. - Họ tên: ..." (cột Mã phòng = mã G)
                \App\Services\ActivityLogService::record('Modify', "Cập nhật thông tin khách: Mã khách: {$guest->id}\n{$guestDiff}", [
                    'screen' => \App\Support\ActivityScreen::ROOM_MAP,
                    'booking_code' => $code,
                    'room_code' => $room?->id,
                    'target_type' => 'Guest',
                    'target_id' => $guest->id,
                    'target_label' => $code,
                ], $request);
            }
            if ($room) {
                // Thay đổi giá phòng, EB, ngày đi... của phòng: "Thay đổi Mã Đăng Ký GAL.. - Phòng: 401 (G..) - Room Rate: 0 -> 900,000"
                \App\Services\ActivityLogService::logBookingRoomUpdated($room, $logRoomBefore, $room->fresh()->getAttributes(), $request, $logBookingBefore);
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Log update guest error: ' . $e->getMessage());
        }

        return response()->json(['success' => true, 'data' => $guest, 'message' => 'Cập nhật thông tin khách thành công.']);
    }

    /**
     * Dòng 474: gia hạn/đổi ngày ở màn hình thông tin phòng phải tuân thủ cùng quy tắc với màn hình đăng ký:
     * số phòng không được trùng giai đoạn với booking khác / phòng bị khóa, và không over loại phòng
     * khi thông số AllowOverRoomTypeRoomKind không cho phép.
     */
    private function assertStayPeriodAvailable(Request $request, BookingRoom $room): void
    {
        if (!in_array((int) $room->status, [BookingRoom::STATUS_BOOKED, BookingRoom::STATUS_CHECKED_IN], true)) {
            return;
        }

        $arrival = Carbon::parse($request->filled('arrival_date') ? $request->input('arrival_date') : $room->arrival_date)->toDateString();
        $departure = Carbon::parse($request->filled('departure_date') ? $request->input('departure_date') : $room->departure_date)->toDateString();
        $avService = app(\App\Services\RoomAvailabilityService::class);
        $period = Carbon::parse($arrival)->format('d/m/Y') . ' - ' . Carbon::parse($departure)->format('d/m/Y');

        if (filled($room->room_number)) {
            $roomNumber = (string) $room->room_number;
            $conflict = $avService->findRoomNumberConflict($roomNumber, $arrival, $departure, $room->id);
            if ($conflict) {
                $code = $conflict->booking?->booking_code ?: ('#' . $conflict->booking_id);
                $other = $conflict->arrival_date->format('d/m/Y') . ' - ' . $conflict->departure_date->format('d/m/Y');
                throw ValidationException::withMessages([
                    'departure_date' => "Số phòng {$roomNumber} bị trùng giai đoạn với đăng ký {$code} ({$other}). Không thể cập nhật giai đoạn {$period}.",
                ]);
            }
            if ($avService->hasBlockingLock($roomNumber, $arrival, $departure)) {
                throw ValidationException::withMessages([
                    'departure_date' => "Số phòng {$roomNumber} đang bị khóa (OOO/OOS) trong giai đoạn {$period}. Không thể cập nhật.",
                ]);
            }
        }

        if ($room->room_class_id && $arrival !== $departure) {
            $projectedAv = $avService->getAvailabilityAfterAddingNights(
                (int) $room->room_class_id,
                $arrival,
                $departure,
                $room->arrival_date->toDateString(),
                $room->departure_date->toDateString(),
                $room->id
            ) ?? 0;
            $allowOver = \App\Models\HotelConfig::where('name', 'AllowOverRoomTypeRoomKind')->first()?->value == '1';
            if ($projectedAv < 0 && !$allowOver) {
                throw ValidationException::withMessages([
                    'departure_date' => 'Không đủ phòng trống sau khi cập nhật. (AV = ' . $projectedAv . ')',
                ]);
            }
            // Cho phép over: người dùng phải xác nhận trước khi lưu (giống màn hình sửa phòng).
            if ($projectedAv < 0 && !$request->boolean('confirm_overbooking')) {
                throw new \Illuminate\Http\Exceptions\HttpResponseException(response()->json([
                    'success' => false,
                    'code'    => 'OVERBOOKING_CONFIRMATION_REQUIRED',
                    'message' => "Cập nhật giai đoạn {$period} sẽ làm âm phòng trống loại phòng (AV = {$projectedAv}). Bạn có muốn tiếp tục?",
                    'av'      => $projectedAv,
                ], 409));
            }
        }
    }

    private function validateStayDates(Request $request, BookingRoom $room): void
    {
        if (!$request->has('arrival_date') && !$request->has('departure_date')) {
            return;
        }

        $arrivalValue = $request->filled('arrival_date') ? $request->input('arrival_date') : $room->arrival_date;
        $departureValue = $request->filled('departure_date') ? $request->input('departure_date') : $room->departure_date;
        if (!$arrivalValue || !$departureValue) {
            return;
        }

        $arrival = Carbon::parse($arrivalValue);
        $departure = Carbon::parse($departureValue);

        if ($departure->lessThan($arrival)) {
            throw ValidationException::withMessages([
                'departure_date' => 'Ngày đi phải lớn hơn hoặc bằng ngày đến.',
            ]);
        }
    }

    private function updateBookingRoomFromGuestRequest(Request $request, BookingRoom $room): void
    {
        $roomData = [];
        if ($request->filled('arrival_date'))   $roomData['arrival_date']   = $request->input('arrival_date');
        if ($request->filled('departure_date')) $roomData['departure_date'] = $request->input('departure_date');
        if ($request->filled('arrival_time'))   $roomData['arrival_time']   = $request->input('arrival_time');
        if ($request->filled('departure_time')) $roomData['departure_time'] = $request->input('departure_time');
        if ($request->has('rate') && $request->input('rate') !== null) {
            $roomData['rate'] = (float) $request->input('rate');
            $roomData['base_price'] = (float) $request->input('rate');
        }
        if ($request->has('rate_code')) {
            $incomingCode = trim((string) $request->input('rate_code'));
            $roomData['rate_code'] = (filled($incomingCode) && $incomingCode !== 'Vui lòng chọn giá phòng') ? $incomingCode : null;
        }
        if ($request->has('breakfast')) {
            $roomData['breakfast'] = $request->boolean('breakfast');
        }
        if ($request->has('extra_bed_qty') && $request->input('extra_bed_qty') !== null) $roomData['extra_bed_qty'] = (int) $request->input('extra_bed_qty');
        if ($request->has('extra_bed_rate') && $request->input('extra_bed_rate') !== null) $roomData['extra_bed_rate'] = (float) $request->input('extra_bed_rate');
        if ($request->has('is_day_use')) {
            $isDayUse = filter_var($request->input('is_day_use'), FILTER_VALIDATE_BOOLEAN);
            $roomData['is_day_use'] = $isDayUse ? 1 : 0;
            if ($isDayUse) {
                $roomData['NumOfDays'] = 0;
                $roomData['ActutalNumOfDays'] = 0;
                if ($request->filled('arrival_date')) {
                    $roomData['departure_date'] = $request->input('arrival_date');
                } elseif ($room->arrival_date) {
                    $roomData['departure_date'] = $room->arrival_date->toDateString();
                }
            }
        }
        if ($request->has('room_note')) {
            $roomData['note'] = $request->input('room_note');
        }

        // BookingDetailModal sends the current rate and rate code together
        // with a date-only edit. Treat those fields as a pricing change only
        // when their normalized values differ from the persisted room values;
        // otherwise surviving manually agreed nightly rates must remain intact.
        $arrivalChanged = $request->filled('arrival_date')
            && Carbon::parse($request->input('arrival_date'))->toDateString() !== ($room->arrival_date ? Carbon::parse($room->arrival_date)->toDateString() : null);
        $departureChanged = $request->filled('departure_date')
            && Carbon::parse($request->input('departure_date'))->toDateString() !== ($room->departure_date ? Carbon::parse($room->departure_date)->toDateString() : null);
        $incomingRateCode = $request->has('rate_code') && filled($request->input('rate_code'))
            ? trim((string) $request->input('rate_code'))
            : null;
        $storedRateCode = filled($room->rate_code) ? trim((string) $room->rate_code) : null;
        $rateCodeChanged = $request->has('rate_code') && $incomingRateCode !== $storedRateCode;
        // Dòng 397: sửa giá phòng chỉ cập nhật rate/base_price ở booking_rooms,
        // không ghi giá từng ngày vào booking_room_services. Đồng bộ tiền phòng
        // theo ngày chỉ khi đổi ngày ở hoặc đổi mã giá.
        $stayFieldsChanged = $arrivalChanged || $departureChanged || $rateCodeChanged;

        $this->validateStayDates($request, $room);
        if ($arrivalChanged || $departureChanged) {
            $this->assertStayPeriodAvailable($request, $room);
        }

        $datesChanged = $arrivalChanged || $departureChanged || $request->has('is_day_use');
        // Dòng 366: màn hình luôn gửi kèm SL/giá EB của phòng. Chỉ ghi đè EB
        // các đêm khi giá trị thực sự đổi; đổi ngày thì giữ giá từng đêm.
        $extraBedChanged = (array_key_exists('extra_bed_qty', $roomData)
                && (int) $roomData['extra_bed_qty'] !== (int) ($room->extra_bed_qty ?? 0))
            || (array_key_exists('extra_bed_rate', $roomData)
                && (float) $roomData['extra_bed_rate'] !== (float) ($room->extra_bed_rate ?? 0));

        DB::transaction(function () use ($request, $room, $roomData, $stayFieldsChanged, $rateCodeChanged, $datesChanged, $extraBedChanged) {
            if ($roomData) $room->update($roomData);
            // Dòng 417: đổi tình trạng ăn sáng của phòng thì chi tiết ăn sáng của trẻ đổi theo.
            if ($roomData && $room->wasChanged('breakfast')) {
                app(\App\Services\ChildBreakfastService::class)->syncRoomBreakfast($room, (bool) $room->breakfast);
            }
            if ($stayFieldsChanged) {
                // Đêm đã có giá theo ngày giữ nguyên; chỉ đổi mã giá mới tính lại.
                $explicitRate = $request->has('rate') && $request->input('rate') !== null
                    ? (float) $request->input('rate')
                    : null;
                $freshRoom = $room->fresh();
                // Dòng 526: đổi sang mã giá theo ngày thì từng đêm lấy theo lịch giá của mã giá (TT/CT...),
                // không lấy một giá gửi kèm từ màn hình cho mọi đêm.
                if ($rateCodeChanged && filled($freshRoom->rate_code)
                    && \App\Models\RoomRateCode::find($freshRoom->rate_code)?->IsDaily) {
                    $explicitRate = null;
                }
                // Dòng 381: chỉ mã giá theo ngày (không có giá nhập) mới cần dòng RM cho từng đêm.
                app(BookingRoomStayChargeService::class)->synchronize(
                    $freshRoom,
                    $explicitRate,
                    $rateCodeChanged,
                    $explicitRate === null && filled($freshRoom->rate_code)
                );
            }
            if ($extraBedChanged) {
                $this->syncExtraBedServices($room->fresh());
            }
            if ($datesChanged) {
                // Child breakfast keeps its price/surcharge setup; only the
                // service dates follow the new stay.
                app(\App\Services\BookingRoomLifecycleService::class)
                    ->synchronize($room->fresh(), false, true, false);
                $this->syncBookingHeaderDates($room->fresh());
            }
        });
    }

    /**
     * Dòng 366: ngày đến/đi và số đêm của đăng ký đi theo các phòng còn hiệu
     * lực sau khi chỉnh ngày phòng ở màn hình thông tin phòng.
     */
    private function syncBookingHeaderDates(BookingRoom $room): void
    {
        $booking = $room->booking;
        if (!$booking) {
            return;
        }

        $activeRooms = $booking->bookingRooms()->active();
        $minArrival = (clone $activeRooms)->min('arrival_date');
        $maxDeparture = (clone $activeRooms)->max('departure_date');
        if (!$minArrival || !$maxDeparture) {
            return;
        }

        $arrival = Carbon::parse($minArrival)->toDateString();
        $departure = Carbon::parse($maxDeparture)->toDateString();
        $nights = (bool) $booking->is_day_use
            ? 0
            : max(0, (int) Carbon::parse($arrival)->diffInDays(Carbon::parse($departure)));

        $booking->update([
            'arrival_date' => $arrival,
            'departure_date' => $departure,
            'num_of_days' => $nights,
        ]);
    }

    private function syncExtraBedServices(BookingRoom $room): void
    {
        $arrivalDate   = $room->arrival_date ? $room->arrival_date->toDateString() : null;
        $departureDate = $room->departure_date ? $room->departure_date->toDateString() : null;
        if (!$arrivalDate || !$departureDate) return;

        if ((int)$room->extra_bed_qty <= 0) {
            // Giữ dòng EB với số lượng 0 (đồng bộ với chi tiết thêm giường).
            $room->services()
                ->where('service_code', BookingRoomService::CODE_EXTRA_BED)
                ->where('is_posted', 0)
                ->update([
                    'quantity' => 0,
                    'total_amount' => 0,
                    'updated_by' => Auth::user()?->username ?? 'system',
                ]);
            return;
        }

        $existingServices = $room->services()
            ->where('service_code', BookingRoomService::CODE_EXTRA_BED)
            ->get()
            ->keyBy(fn($item) => $item->service_date ? $item->service_date->toDateString() : '');

        // Dòng 368: đêm EB mới theo cờ phòng/master của các đêm EB đã có, tính
        // trước khi xóa các đêm ngoài giai đoạn ở mới.
        $defaultIsRoom = ($existingServices->isNotEmpty()
            && $existingServices->every(fn ($service) => (int) $service->is_room === 0)) ? 0 : 1;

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

        foreach ($stayDates as $dateStr) {
            $existing = $existingServices->get($dateStr);
            if ($existing && $existing->is_posted == 1) {
                continue;
            }

            BookingRoomService::withTrashed()->updateOrCreate(
                [
                    'booking_room_id' => $room->id,
                    'service_code'    => BookingRoomService::CODE_EXTRA_BED,
                    'service_date'    => $dateStr,
                ],
                [
                    'service_name' => BookingRoomService::catalogName(BookingRoomService::CODE_EXTRA_BED, 'Extra Bed'),
                    'quantity'     => $room->extra_bed_qty,
                    'rate'         => $room->extra_bed_rate,
                    'department'   => 'FO',
                    'is_room'      => $existing?->is_room ?? $defaultIsRoom,
                    'is_posted'    => 0,
                    'deleted_at'   => null,
                    'created_by'   => Auth::user()?->username ?? 'system',
                ]
            );
        }
    }

    // DELETE /booking-rooms/{roomId}/guests/{guestId}
    public function removeGuest($roomId, $guestId)
    {
        $room = BookingRoom::find($roomId);
        $pivot = BookingRoomGuest::where('booking_room_id', $roomId)
            ->where('guest_id', $guestId)
            ->first();

        if (!$pivot) {
            return response()->json(['success' => false, 'message' => 'Không tìm thấy khách trong phòng.'], 404);
        }

        // Dòng 474: khách đã check out (status = 2) không được xóa; khách đã hủy/no-show/chuyển phòng cũng là lịch sử không được xóa.
        $inactiveGuestStatuses = array_merge(BookingRoomGuest::LEFT_STATUSES, [BookingRoomGuest::STATUS_NOSHOW]);
        if ((int) $pivot->status === BookingRoomGuest::STATUS_CHECKED_OUT) {
            return response()->json(['success' => false, 'message' => 'Khách đã check out, không được xóa.'], 422);
        }
        if (in_array((int) $pivot->status, $inactiveGuestStatuses, true)) {
            return response()->json(['success' => false, 'message' => 'Khách đã rời phòng hoặc bị hủy, không được xóa.'], 422);
        }

        // 1. Ràng buộc tối thiểu 1 người lớn đang lưu trú/đang đặt trong phòng (Note 30/09 - Vy)
        $activeAdults = BookingRoomGuest::where('booking_room_id', $roomId)
            ->whereNotIn('status', $inactiveGuestStatuses)
            ->get();

        if ($activeAdults->count() <= 1) {
            return response()->json([
                'success' => false,
                'message' => 'Phòng phải giữ lại tối thiểu 1 người lớn để tính tiền phòng, không thể xóa khách!',
            ], 422);
        }

        // 2. Kiểm tra ngày check-in: Chỉ cho phép xóa khách khi vừa mới check in trong ngày. Đã qua ngày thì không cho phép xóa.
        $isStayed = ($room && $room->status === BookingRoom::STATUS_CHECKED_IN)
            || ($pivot && $pivot->status === BookingRoomGuest::STATUS_CHECKED_IN);

        if ($isStayed) {
            $arrivalDate = $pivot?->actual_arrival_date ?: ($room?->actual_arrival_date ?: $room?->arrival_date);
            if ($arrivalDate) {
                $systemDate = app(\App\Services\RoomAvailabilityService::class)->getSystemDate();
                if (Carbon::parse($arrivalDate)->startOfDay()->lt($systemDate)) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Chỉ cho phép xóa khách khi vừa mới check in trong ngày. Khách đã lưu trú qua ngày không thể xóa.',
                    ], 422);
                }
            }
        }

        // 3. Kiểm tra phát sinh hóa đơn hoặc thanh toán
        $hasBills = ServiceBill::where(function ($q) use ($guestId) {
                $q->whereRaw('CAST(CustomerId1 AS CHAR) = ?', [(string) $guestId])
                  ->orWhereRaw('CAST(CustomerId2 AS CHAR) = ?', [(string) $guestId]);
            })
            ->where('Edit', 0)
            ->where('Status', '!=', 2)
            ->exists();

        $hasPayments = Payment::where('guest_id', (string) $guestId)
            ->where(function ($q) {
                $q->where('edit_flag', 0)
                  ->orWhere('status', 0);
            })
            ->whereNull('deleted_at')
            ->exists();

        if ($hasBills || $hasPayments) {
            return response()->json([
                'success' => false,
                'message' => 'Khách đã phát sinh hóa đơn hoặc thanh toán không thể xóa khách.',
            ], 422);
        }

        $logGuestName = Guest::where('id', $guestId)->value('full_name');

        DB::transaction(function () use ($pivot, $guestId, $roomId, $room, $activeAdults, $inactiveGuestStatuses) {
            $isPrimary = (bool) ($pivot?->is_primary);

            if ($pivot) {
                $pivot->delete();
            }

            // Nếu xóa khách chính và chưa có khách đang ở khác là khách chính thì đẩy 1 khách phụ còn lại lên khách chính
            if ($isPrimary) {
                $stillHasPrimary = BookingRoomGuest::where('booking_room_id', $roomId)
                    ->where('is_primary', true)
                    ->whereNotIn('status', $inactiveGuestStatuses)
                    ->exists();
                if (!$stillHasPrimary) {
                    $nextPrimary = $activeAdults->where('guest_id', '!=', $guestId)->first();
                    if ($nextPrimary) {
                        $nextPrimary->update(['is_primary' => true]);
                    }
                }
            }

            // Xóa hẳn bản ghi trong bảng guests nếu khách không còn gán ở phòng nào khác
            $otherCount = BookingRoomGuest::where('guest_id', $guestId)->count();
            if ($otherCount === 0) {
                $guest = Guest::find($guestId);
                if ($guest) {
                    $guest->delete();
                }
            }

            if ($room) {
                $remainingAdults = BookingRoomGuest::where('booking_room_id', $roomId)
                    ->whereNotIn('status', $inactiveGuestStatuses)
                    ->count();
                $room->update(['adults' => max(1, $remainingAdults)]);
            }
        });

        try {
            // Dòng 101: "Xóa khách: Mã khách: K99887 - Tên khách: Nguyễn Văn A"
            $code = $room ? \App\Services\ActivityLogService::bookingCode($room->booking_id) : null;
            \App\Services\ActivityLogService::record('Cancel', "Xóa khách: Mã khách: {$guestId} - Tên khách: " . ($logGuestName ?? ''), [
                'screen' => \App\Support\ActivityScreen::ROOM_MAP,
                'booking_code' => $code,
                'room_code' => $room?->id ?? $roomId,
                'target_type' => 'Guest',
                'target_id' => $guestId,
                'target_label' => $code,
            ]);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Log remove guest error: ' . $e->getMessage());
        }

        return response()->json(['success' => true, 'message' => 'Đã xóa khách khỏi phòng và cơ sở dữ liệu.']);
    }

    /**
     * Dòng 303: đặt khách (người lớn) đang chọn làm khách chính của phòng,
     * khách chính cũ thành khách phụ. Trẻ em/em bé nằm ở bảng riêng nên không đặt được.
     */
    public function setPrimaryGuest($roomId, $guestId)
    {
        $pivot = BookingRoomGuest::where('booking_room_id', $roomId)
            ->where('guest_id', $guestId)
            ->first();

        if (!$pivot) {
            return response()->json(['success' => false, 'message' => 'Không tìm thấy khách trong phòng.'], 404);
        }

        if (in_array((int) $pivot->status, [
            BookingRoomGuest::STATUS_CHECKED_OUT,
            BookingRoomGuest::STATUS_CANCELLED,
            BookingRoomGuest::STATUS_NOSHOW,
            100,
        ], true)) {
            return response()->json(['success' => false, 'message' => 'Khách đã check out hoặc không còn ở phòng, không thể đặt làm khách chính.'], 422);
        }

        if (!$pivot->is_primary) {
            DB::transaction(function () use ($roomId, $pivot) {
                // Dòng 556 (note 01/12): dịch vụ/bill của phòng chưa ghi rõ khách được coi là của khách chính.
                // Đổi khách chính thì "đóng dấu" các khoản đã post cho khách chính cũ để khách mới không nhận thêm
                // (màn Hóa đơn bị nhân đôi doanh thu). Dịch vụ dự kiến chưa post vẫn theo khách chính mới.
                $previousPrimaryId = BookingRoomGuest::where('booking_room_id', $roomId)
                    ->where('is_primary', true)
                    ->where('id', '!=', $pivot->id)
                    ->value('guest_id');
                if ($previousPrimaryId) {
                    \App\Models\BookingRoomService::where('booking_room_id', $roomId)
                        ->where(fn ($q) => $q->whereNull('guest_id')->orWhere('guest_id', ''))
                        ->where(fn ($q) => $q->where('is_posted', 1)->orWhereNotNull('service_bill_id'))
                        ->update(['guest_id' => $previousPrimaryId]);

                    $roomBills = fn () => \App\Models\ServiceBill::where('RentalRoomId2', $roomId)
                        ->where(fn ($q) => $q->whereNull('CustomerId2')->orWhere('CustomerId2', ''));
                    // Bill đã ghi khách phát sinh (CustomerId1) thì giữ nguyên chủ đó; bill chưa có chủ thì về khách chính cũ.
                    $roomBills()->whereNotNull('CustomerId1')->where('CustomerId1', '!=', '')->update(['CustomerId2' => DB::raw('CustomerId1')]);
                    $roomBills()->update(['CustomerId2' => $previousPrimaryId]);
                }

                BookingRoomGuest::where('booking_room_id', $roomId)
                    ->where('id', '!=', $pivot->id)
                    ->update(['is_primary' => false]);
                $pivot->update(['is_primary' => true]);
            });

            try {
                $room = BookingRoom::find($roomId);
                $code = $room ? \App\Services\ActivityLogService::bookingCode($room->booking_id) : null;
                $guestName = Guest::where('id', $guestId)->value('full_name');
                \App\Services\ActivityLogService::record('Modify', "Đổi khách chính: Mã khách: {$guestId} - Tên khách: " . ($guestName ?? ''), [
                    'screen' => \App\Support\ActivityScreen::ROOM_MAP,
                    'booking_code' => $code,
                    'room_code' => $room?->id ?? $roomId,
                    'target_type' => 'Guest',
                    'target_id' => $guestId,
                    'target_label' => $code,
                ]);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Log set primary guest error: ' . $e->getMessage());
            }
        }

        return response()->json(['success' => true, 'message' => 'Đã cập nhật khách chính của phòng.']);
    }

    // GET /guests/search?q=keyword — Tìm khách để kế thừa thông tin
    public function searchGuests(Request $request)
    {
        $q = trim((string)$request->input('q', ''));
        if ($q === '') {
            return response()->json(['success' => true, 'data' => []]);
        }

        $guests = \App\Models\Guest::where(function ($query) use ($q) {
                $query->where('full_name', 'like', "%{$q}%")
                    ->orWhere('id_number', 'like', "%{$q}%")
                    ->orWhere('passport_number', 'like', "%{$q}%")
                    ->orWhere('phone', 'like', "%{$q}%");
            })
            ->withCount('bookingRoomGuests')
            ->limit(20)
            ->get();

        $data = $guests->map(function ($g) {
            $stayCount = max(1, (int)($g->booking_room_guests_count ?? 1));
            $revenue = (float) \App\Models\ServiceBill::where(function ($query) use ($g) {
                $query->whereRaw('CAST(CustomerId1 AS CHAR) = ?', [(string)$g->id])
                    ->orWhereRaw('CAST(CustomerId2 AS CHAR) = ?', [(string)$g->id]);
            })->where('Edit', 0)->whereNotIn('Status', [3, 4])->sum('Amount');
            // Dòng 282 (note 23/10): gợi ý hiển thị giá phòng hiện tại của lần lưu trú gần nhất
            // (đã đổi mã giá thì lấy giá mới), không phải bill đã post theo giá cũ
            $lastRoomRate = BookingRoom::query()
                ->whereIn('id', BookingRoomGuest::where('guest_id', $g->id)->select('booking_room_id'))
                ->whereIn('status', [BookingRoom::STATUS_BOOKED, BookingRoom::STATUS_CHECKED_IN, BookingRoom::STATUS_CHECKED_OUT])
                ->orderByDesc('arrival_date')
                ->orderByDesc('updated_at')
                ->value('rate');

            return [
                'id'              => $g->id,
                'full_name'       => $g->full_name,
                'title'           => $g->title ?: 'Mr.',
                'dob'             => $g->dob ? $g->dob->format('Y-m-d') : null,
                'id_type'         => $g->id_type ?: 'CCCD',
                'id_number'       => $g->id_number ?: $g->passport_number,
                'passport_number' => $g->passport_number,
                'id_issue_date'   => $g->id_issue_date ? $g->id_issue_date->format('Y-m-d') : null,
                'nationality_code'=> $g->nationality_code ?: 'VN',
                'phone'           => $g->phone ?: '',
                'email'           => $g->email ?: '',
                'address'         => $g->address ?: '',
                'residence_type'  => $g->residence_type ?: 'Thường trú',
                'avatar'          => $g->avatar ?: '',
                'stay_count'      => $stayCount,
                'total_revenue'   => $revenue,
                'last_room_rate'  => $lastRoomRate !== null ? (float) $lastRoomRate : null,
            ];
        });

        return response()->json(['success' => true, 'data' => $data]);
    }

    // =========================================
    // CHILDREN (trẻ em)
    // =========================================

    // GET /bookings/{bookingId}/children
    public function bookingChildren(Request $request, $bookingId)
    {
        $booking  = Booking::findOrFail($bookingId);
        $query    = $booking->children()
            ->with('bookingRoom', 'breakfastDetails')
            ->whereIn('child_status', self::GUEST_INFO_ROOM_STATUSES)
            ->where(function ($q) {
                $q->whereNull('booking_room_id')
                    ->orWhereHas('bookingRoom', function ($roomQuery) {
                        $roomQuery->whereNull('deleted_at')
                            ->whereIn('status', self::GUEST_INFO_ROOM_STATUSES);
                    })
                    // A moved child keeps its original booking_room_id while
                    // the active assignment points at the destination room.
                    // Include that child through the same room whitelist.
                    ->orWhereExists(function ($assignmentQuery) {
                        $assignmentQuery->selectRaw('1')
                            ->from('booking_room_children as assigned_children')
                            ->join('booking_rooms as assigned_rooms', 'assigned_rooms.id', '=', 'assigned_children.booking_room_id')
                            ->whereColumn('assigned_children.booking_child_id', 'booking_children.id')
                            ->where('assigned_children.status', 1)
                            ->whereNull('assigned_rooms.deleted_at')
                            ->whereIn('assigned_rooms.status', self::GUEST_INFO_ROOM_STATUSES);
                    });
            });
        $roomId = $request->input('booking_room_id');

        if ($roomId) {
            $room = BookingRoom::where('booking_id', $bookingId)->findOrFail($roomId);
            if (!in_array((int) $room->status, self::GUEST_INFO_ROOM_STATUSES, true)) {
                return response()->json(['success' => true, 'data' => []]);
            }

            // Vị trí hiện tại của trẻ được lưu ở bảng phân bổ khi chuyển khách.
            $assignedIds = \App\Models\BookingRoomChild::where('booking_room_id', $roomId)
                ->where('status', 1)->pluck('booking_child_id');
            if ($assignedIds->isNotEmpty()) {
                $query->whereIn('id', $assignedIds);
            } else {
                $query->where('booking_room_id', $roomId)
                    ->whereIn('child_status', self::GUEST_INFO_ROOM_STATUSES);
            }
        }

        $children = $query->get()->values();
        if ($children->isNotEmpty()) {
            $activeAssignments = \App\Models\BookingRoomChild::with('room')
                ->whereIn('booking_child_id', $children->pluck('id'))
                ->where('status', 1)
                ->whereHas('room', function ($roomQuery) {
                    $roomQuery->whereNull('deleted_at')
                        ->whereIn('status', self::GUEST_INFO_ROOM_STATUSES);
                })
                ->get()
                ->keyBy('booking_child_id');

            $children->each(function ($child) use ($activeAssignments) {
                $assignment = $activeAssignments->get($child->id);
                if ($assignment) {
                    $child->booking_room_id = $assignment->booking_room_id;
                }
            });
        }
        if ($roomId) {
            $children->each(function ($child) use ($roomId) {
                $child->booking_room_id = $roomId;
            });
        }

        return response()->json(['success' => true, 'data' => $children->values()->all()]);
    }
    // POST /bookings/{bookingId}/children — Thêm trẻ em vào booking
    public function addChild(Request $request, $bookingId)
    {
        Booking::findOrFail($bookingId);

        $request->validate([
            'booking_room_id'   => 'nullable|exists:booking_rooms,id',
            'full_name'         => 'nullable|string|max:200',
            'title'             => 'nullable|string|max:20',
            'dob'               => 'nullable|date',
            'nationality_code'  => 'nullable|string|max:5',
            'age_group'         => 'nullable|in:baby,child',
            'gender'            => 'nullable|integer|in:0,1,2',
            'id_type'           => 'nullable|string|max:50',
            'id_number'         => 'nullable|string|max:50',
            'id_issue_date'     => 'nullable|date',
            'passport_number'   => 'nullable|string|max:50',
            'passport_expiry'   => 'nullable|date',
            'phone'             => 'nullable|string|max:20',
            'email'             => 'nullable|string|max:150',
            'address'           => 'nullable|string|max:500',
            'province'          => 'nullable|string|max:100',
            'district'          => 'nullable|string|max:100',
            'ward'              => 'nullable|string|max:100',
            'residence_type'    => 'nullable|string|max:20',
            'temp_residence_to' => 'nullable|date',
            'visa_no'           => 'nullable|string|max:50',
            'entry_date'        => 'nullable|date',
            'visa_expiry_date'  => 'nullable|date',
            'entry_purpose'     => 'nullable|string|max:200',
            'border_gate'       => 'nullable|string|max:100',
            'note'              => 'nullable|string',
            'arrival_date'      => 'nullable|date',
            'arrival_time'      => 'nullable|date_format:H:i',
            'departure_date'    => 'nullable|date',
            'departure_time'    => 'nullable|date_format:H:i',
            'rate'              => 'nullable|numeric|min:0',
            'rate_code'         => $this->rateCodeRule($request, ($request->filled('booking_room_id') ? BookingRoom::find($request->input('booking_room_id')) : null)),
            'extra_bed_qty'     => 'nullable|integer|min:0',
            'extra_bed_rate'    => 'nullable|numeric|min:0',
        ]);

        $room = null;
        if ($request->filled('booking_room_id')) {
            $room = BookingRoom::where('booking_id', $bookingId)
                ->findOrFail($request->booking_room_id);
            if (!in_array((int) $room->status, [
                BookingRoom::STATUS_BOOKED,
                BookingRoom::STATUS_CHECKED_IN,
            ], true)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Không thể tạo khách mới cho phòng đã kết thúc hoặc đã chuyển.',
                ], 422);
            }
        }

        $childData = $request->only([
            'booking_room_id', 'full_name', 'title', 'dob', 'nationality_code',
            'age_group', 'gender', 'id_type', 'id_number', 'id_issue_date',
            'passport_number', 'passport_expiry', 'phone', 'email', 'address',
            'province', 'district', 'ward', 'residence_type', 'temp_residence_to',
            'visa_no', 'entry_date', 'visa_expiry_date', 'entry_purpose',
            'border_gate', 'note',
        ]);
        $childData['booking_id'] = $bookingId;
        $childData['child_status'] = 0;
        if (empty($childData['age_group'])) {
            $childData['age_group'] = 'child';
        }
        $idType = mb_strtolower(trim((string) $request->input('id_type')));
        if (str_contains($idType, 'passport') || str_contains($idType, 'hộ chiếu')) {
            $childData['passport_number'] = $request->input('id_number');
        }

        $child = \App\Models\BookingChild::create($childData);

        // Dòng 417: lưu thông tin phòng (ăn sáng, giai đoạn ở) trước để trẻ mới
        // thêm ăn sáng theo đúng tình trạng ăn sáng vừa lưu của phòng.
        if ($room) {
            $this->validateStayDates($request, $room);
            $this->updateBookingRoomFromGuestRequest($request, $room);
        }

        // Auto-generate breakfast detail rows cho mỗi ngày nếu có room
        if ($request->booking_room_id) {
            $this->generateBreakfastDetails($child);
            $r = $room ?: BookingRoom::find($request->booking_room_id);
            if ($r) {
                $r->update([
                    'children_qty' => $r->children()->where('age_group', 'child')->count(),
                    'babies'       => $r->children()->where('age_group', 'baby')->count(),
                ]);
            }
        }

        $this->syncGeoFromData([$request->all()]);

        // Dòng 102: "Thêm trẻ em: Mã trẻ: 12\n- Danh xưng - Họ tên - Giới tính ..."
        $this->logChild('Add', ($child->age_group === 'baby' ? 'Thêm em bé' : 'Thêm trẻ em') . ": Mã trẻ: {$child->id}\n"
            . \App\Support\GuestLogText::full($child->fresh()->getAttributes()), $child, $request);

        return response()->json([
            'success' => true,
            'data'    => $child->load('breakfastDetails'),
            'message' => 'Đã thêm trẻ em.',
        ], 201);
    }

    // PUT /booking-children/{childId} — Cập nhật thông tin trẻ em
    public function updateChild(Request $request, $childId)
    {
        $child = BookingChild::findOrFail($childId);

        // Dòng 474: trẻ em/em bé đã check out không được sửa thông tin.
        if ($this->isChildCheckedOut($child)) {
            return response()->json(['success' => false, 'message' => 'Khách đã check out, không được sửa thông tin.'], 422);
        }

        $request->validate([
            'full_name'         => 'nullable|string|max:200',
            'title'             => 'nullable|string|max:20',
            'dob'               => 'nullable|date',
            'nationality_code'  => 'nullable|string|max:5',
            'age_group'         => 'nullable|in:baby,child',
            'gender'            => 'nullable|integer|in:0,1,2',
            'id_type'           => 'nullable|string|max:50',
            'id_number'         => 'nullable|string|max:50',
            'id_issue_date'     => 'nullable|date',
            'passport_number'   => 'nullable|string|max:50',
            'passport_expiry'   => 'nullable|date',
            'phone'             => 'nullable|string|max:20',
            'email'             => 'nullable|string|max:150',
            'address'           => 'nullable|string|max:500',
            'province'          => 'nullable|string|max:100',
            'district'          => 'nullable|string|max:100',
            'ward'              => 'nullable|string|max:100',
            'residence_type'    => 'nullable|string|max:20',
            'temp_residence_to' => 'nullable|date',
            'visa_no'           => 'nullable|string|max:50',
            'entry_date'        => 'nullable|date',
            'visa_expiry_date'  => 'nullable|date',
            'entry_purpose'     => 'nullable|string|max:200',
            'border_gate'       => 'nullable|string|max:100',
            'note'              => 'nullable|string',
            'arrival_date'      => 'nullable|date',
            'arrival_time'      => 'nullable|date_format:H:i',
            'departure_date'    => 'nullable|date',
            'departure_time'    => 'nullable|date_format:H:i',
            'rate'              => 'nullable|numeric|min:0',
            'rate_code'         => $this->rateCodeRule($request, ($child->booking_room_id ? BookingRoom::find($child->booking_room_id) : null)),
            'extra_bed_qty'     => 'nullable|integer|min:0',
            'extra_bed_rate'    => 'nullable|numeric|min:0',
            'breakfast'         => 'nullable|boolean',
            'room_note'         => 'nullable|string',
        ]);

        $room = $child->booking_room_id
            ? BookingRoom::find($child->booking_room_id)
            : null;
        if ($room) {
            $this->validateStayDates($request, $room);
        }

        $childData = $request->only([
            'full_name', 'title', 'dob', 'nationality_code', 'age_group',
            'gender', 'id_type', 'id_number', 'id_issue_date',
            'passport_number', 'passport_expiry', 'phone', 'email',
            'address', 'province', 'district', 'ward',
            'residence_type', 'temp_residence_to',
            'visa_no', 'entry_date', 'visa_expiry_date',
            'entry_purpose', 'border_gate', 'note',
        ]);
        $idType = mb_strtolower(trim((string) $request->input('id_type')));
        if (str_contains($idType, 'passport') || str_contains($idType, 'hộ chiếu')) {
            $childData['passport_number'] = $request->input('id_number');
        }

        $logChildBefore = $child->getAttributes();
        $logRoomBefore = $room?->getAttributes() ?? [];
        $logBookingBefore = $room ? (\App\Models\Booking::find($room->booking_id)?->getRawOriginal() ?? []) : null;

        DB::transaction(function () use ($request, $child, $childData, $room): void {
            $child->update($childData);

            $this->syncGeoFromData([$request->all()]);

            if ($room) {
                $this->updateBookingRoomFromGuestRequest($request, $room);
            }
        });

        // Chỉ ghi các thông tin trẻ / phòng thực sự thay đổi
        $diff = \App\Support\GuestLogText::diff($logChildBefore, $child->fresh()->getAttributes());
        if ($diff !== '') {
            $this->logChild('Modify', "Cập nhật thông tin trẻ em: Mã trẻ: {$child->id}\n{$diff}", $child, $request);
        }
        if ($room) {
            try {
                \App\Services\ActivityLogService::logBookingRoomUpdated($room, $logRoomBefore, $room->fresh()->getAttributes(), $request, $logBookingBefore);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Log child room update error: ' . $e->getMessage());
            }
        }

        return response()->json(['success' => true, 'data' => $child, 'message' => 'Cập nhật thông tin trẻ em thành công.']);
    }

    // DELETE /bookings/{bookingId}/children/{childId}
    public function removeChild($bookingId, $childId)
    {
        $child = BookingChild::where('booking_id', $bookingId)->findOrFail($childId);
        // Dòng 474: trẻ em/em bé đã check out không được xóa.
        if ($this->isChildCheckedOut($child)) {
            return response()->json(['success' => false, 'message' => 'Khách đã check out, không được xóa.'], 422);
        }
        $roomId = $child->booking_room_id;
        $room = $roomId ? BookingRoom::find($roomId) : null;
        $childAssignment = $roomId ? \App\Models\BookingRoomChild::where('booking_room_id', $roomId)->where('booking_child_id', $childId)->first() : null;

        // 1. Kiểm tra ngày check-in: Chỉ cho phép xóa khách khi vừa mới check in trong ngày. Đã qua ngày thì không cho phép xóa.
        $isStayed = ($room && $room->status === BookingRoom::STATUS_CHECKED_IN)
            || ((int) $child->child_status === BookingRoomGuest::STATUS_CHECKED_IN)
            || ($childAssignment && (int) $childAssignment->status === BookingRoomGuest::STATUS_CHECKED_IN);

        if ($isStayed) {
            $arrivalDate = $childAssignment?->actual_arrival_date ?: ($room?->actual_arrival_date ?: $room?->arrival_date);
            if ($arrivalDate) {
                $systemDate = app(\App\Services\RoomAvailabilityService::class)->getSystemDate();
                if (Carbon::parse($arrivalDate)->startOfDay()->lt($systemDate)) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Chỉ cho phép xóa khách khi vừa mới check in trong ngày. Khách đã lưu trú qua ngày không thể xóa.',
                    ], 422);
                }
            }
        }

        // 2. Kiểm tra phát sinh hóa đơn hoặc thanh toán
        $hasBills = ServiceBill::where(function ($q) use ($childId) {
                $q->whereRaw('CAST(CustomerId1 AS CHAR) = ?', [(string) $childId])
                  ->orWhereRaw('CAST(CustomerId2 AS CHAR) = ?', [(string) $childId]);
            })
            ->where('Edit', 0)
            ->where('Status', '!=', 2)
            ->exists();

        $hasPayments = Payment::where('guest_id', (string) $childId)
            ->where(function ($q) {
                $q->where('edit_flag', 0)
                  ->orWhere('status', 0);
            })
            ->whereNull('deleted_at')
            ->exists();

        if ($hasBills || $hasPayments) {
            return response()->json([
                'success' => false,
                'message' => 'Khách đã phát sinh hóa đơn hoặc thanh toán không thể xóa khách.',
            ], 422);
        }

        $child->breakfastDetails()->delete();
        if ($childAssignment) {
            $childAssignment->delete();
        }
        $child->delete();

        // Xóa các dịch vụ ăn sáng trẻ em tương ứng trong booking_room_services
        if ($roomId) {
            $serviceCode = \App\Models\HotelConfig::where('name', 'Booking_BFChildSetServiceId')->value('value') ?: 'BD';
            \App\Models\BookingRoomService::where('booking_room_id', $roomId)
                ->where('service_code', $serviceCode)
                ->where('is_posted', 0)
                ->where('note', "Phụ thu ăn sáng trẻ em: {$child->full_name}")
                ->delete();

            $r = BookingRoom::find($roomId);
            if ($r) {
                $r->update([
                    'children_qty' => $r->children()->where('age_group', 'child')->count(),
                    'babies'       => $r->children()->where('age_group', 'baby')->count(),
                ]);
            }
        }

        // Dòng 101/102: "Xóa trẻ em: Mã trẻ: 12 - Tên: ..."
        $this->logChild('Cancel', ($child->age_group === 'baby' ? 'Xóa em bé' : 'Xóa trẻ em') . ": Mã trẻ: {$child->id} - Tên: {$child->full_name}", $child, request());

        return response()->json(['success' => true, 'message' => 'Đã xóa trẻ em.']);
    }

    /** Lịch sử thao tác cho trẻ em / em bé, cột Mã phòng = mã G phòng của trẻ. */
    private function logChild(string $action, string $description, BookingChild $child, ?Request $request): void
    {
        try {
            $code = \App\Services\ActivityLogService::bookingCode($child->booking_id);
            \App\Services\ActivityLogService::record($action, $description, [
                'screen' => \App\Support\ActivityScreen::ROOM_MAP,
                'booking_code' => $code,
                'room_code' => $child->booking_room_id,
                'target_type' => 'BookingChild',
                'target_id' => $child->id,
                'target_label' => $code,
            ], $request);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Log child error: ' . $e->getMessage());
        }
    }

    // =========================================
    // BREAKFAST DETAILS (Epic 13)
    // =========================================

    // GET /booking-children/{childId}/breakfast-details
    public function breakfastDetails($childId)
    {
        $child   = \App\Models\BookingChild::findOrFail($childId);
        $details = $child->breakfastDetails()->orderBy('service_date')->get();

        return response()->json(['success' => true, 'data' => $details]);
    }

    // PATCH /booking-children/{childId}/breakfast-details/{detailId}
    public function updateBreakfastDetail(Request $request, $childId, $detailId)
    {
        $detail = \App\Models\BookingChildBreakfastDetail::where('booking_child_id', $childId)
            ->findOrFail($detailId);

        $request->validate([
            'breakfast'       => 'nullable|boolean',
            'is_free'         => 'nullable|boolean',
            'is_extra_charge' => 'nullable|boolean',
            'is_room'         => 'nullable|boolean',
            'amount'          => 'nullable|numeric|min:0',
        ]);

        $updateData = $request->only(['breakfast', 'is_free', 'is_extra_charge', 'is_room', 'amount']);

        // Tự động tính toán lại amount nếu client không gửi kèm
        if (!$request->has('amount')) {
            $breakfast = $request->has('breakfast')
                ? filter_var($request->breakfast, FILTER_VALIDATE_BOOLEAN)
                : (bool) $detail->breakfast;

            $isExtraCharge = $request->has('is_extra_charge')
                ? filter_var($request->is_extra_charge, FILTER_VALIDATE_BOOLEAN)
                : (bool) $detail->is_extra_charge;

            $isFree = $request->has('is_free')
                ? filter_var($request->is_free, FILTER_VALIDATE_BOOLEAN)
                : (bool) $detail->is_free;

            // Loại trừ tương hỗ giữa Miễn phí (is_free) và Phụ phí (is_extra_charge)
            if ($request->has('is_extra_charge') && filter_var($request->is_extra_charge, FILTER_VALIDATE_BOOLEAN)) {
                $isFree = false;
                $updateData['is_free'] = false;
            }
            if ($request->has('is_free') && filter_var($request->is_free, FILTER_VALIDATE_BOOLEAN)) {
                $isExtraCharge = false;
                $updateData['is_extra_charge'] = false;
            }

            if (!$breakfast || $isFree) {
                $updateData['amount'] = 0.0;
            } else {
                $setting = \App\Models\HotelSetting::first();
                if ($isExtraCharge) {
                    // Bật phụ phí → lấy giá ăn sáng trẻ em từ cấu hình công ty
                    $updateData['amount'] = (float) ($setting?->breakfast_child_rate ?? 0);
                } else {
                    // Tắt phụ phí → lấy giá từ tham số BreakfastRateChild
                    $bfRateChild = \App\Models\HotelConfig::where('name', 'BreakfastRateChild')->value('value');
                    $updateData['amount'] = (float) ($bfRateChild ?? $setting?->breakfast_child_rate ?? 0);
                }
            }
        }

        $logBefore = $detail->only(['breakfast', 'is_free', 'is_extra_charge', 'is_room', 'amount']);
        $detail->update($updateData);

        try {
            // Dòng 29: "* Cập nhật chi tiết ăn sáng - phòng: G.. - từ ngày - đến ngày - giá - extra change - FIT - Ăn sáng"
            $fresh = $detail->fresh();
            $changed = collect($logBefore)->contains(fn ($value, $key) => (string) (float) $value !== (string) (float) $fresh->{$key});
            if ($changed) {
                \App\Services\ActivityLogService::logChildBreakfast(\App\Models\BookingChild::find($childId), $fresh, $request);
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Log child breakfast error: ' . $e->getMessage());
        }

        return response()->json(['success' => true, 'data' => $detail->fresh(), 'message' => 'Cập nhật ăn sáng trẻ em thành công.']);
    }

    // =========================================
    // CANCEL REASONS catalog
    // =========================================

    // GET /cancel-reasons
    public function cancelReasons()
    {
        $reasons = CancelReason::where('is_active', true)->get();
        return response()->json(['success' => true, 'data' => $reasons]);
    }

    // POST /bookings/{bookingId}/bulk-update-guests
    /** TC_LT_27 (dòng 369): đọc file Excel/CSV khách, trả về các dòng để điền vào bảng; chưa lưu. */
    public function importPreview(Request $request, $bookingId)
    {
        $request->validate(['file' => 'required|file|max:5120']);
        Booking::findOrFail($bookingId);

        try {
            $result = app(\App\Services\GuestExcelImportService::class)->parse($request->file('file')->getRealPath());
        } catch (\InvalidArgumentException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            return response()->json(['success' => false, 'message' => 'Không đọc được file. Vui lòng dùng file Excel (.xlsx, .xls) hoặc CSV theo mẫu.'], 422);
        }

        return response()->json(['success' => true, 'data' => $result['rows'], 'skipped' => $result['skipped']]);
    }

    public function importTemplate()
    {
        return response(app(\App\Services\GuestExcelImportService::class)->templateCsv(), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="mau_nhap_khach.csv"',
        ]);
    }

    public function bulkUpdate(Request $request)
    {
        $guestsData = $request->input('guests', []);
        $childrenData = $request->input('children', []);
        $logGuestChanges = [];

        // Dòng 474: khách/trẻ em đã check out (status = 2) không được sửa thông tin.
        $lockedNames = [];
        foreach ($guestsData as $gData) {
            if (!empty($gData['id']) && $this->isGuestCheckedOutInBooking((string) $gData['id'], $request->route('bookingId'))) {
                $lockedNames[] = $gData['full_name'] ?? $gData['id'];
            }
        }
        foreach ($childrenData as $cData) {
            $lockedChild = !empty($cData['id']) ? BookingChild::find($cData['id']) : null;
            if ($lockedChild && $this->isChildCheckedOut($lockedChild)) {
                $lockedNames[] = $cData['full_name'] ?? $cData['id'];
            }
        }
        if ($lockedNames) {
            return response()->json([
                'success' => false,
                'message' => 'Khách đã check out, không được sửa thông tin: ' . implode(', ', $lockedNames),
            ], 422);
        }

        DB::beginTransaction();
        try {
            // Update người lớn (guests)
            foreach ($guestsData as $gData) {
                if (empty($gData['id'])) continue;
                $guest = Guest::find($gData['id']);
                if ($guest) {
                    $gender = $gData['gender'] ?? null;
                    if (($gender === null || $gender === '') && !empty($gData['title'])) {
                        $matchedTitle = \App\Models\GuestTitle::where('name', $gData['title'])->orWhere('code', $gData['title'])->first();
                        if ($matchedTitle) {
                            $gender = $matchedTitle->gender;
                        }
                    }

                    $guestData = [
                        'full_name'         => $gData['full_name'] ?? '',
                        'title'             => $gData['title'] ?? null,
                        'gender'            => $gender !== null && $gender !== '' ? (int) $gender : null,
                        'dob'               => $gData['dob'] ?? null,
                        'nationality_code'  => $gData['nationality_code'] ?? null,
                        'id_type'           => $gData['id_type'] ?? null,
                        'id_number'         => $gData['id_number'] ?? null,
                        'id_issue_date'     => $gData['id_issue_date'] ?? null,
                        'passport_expiry'   => $gData['passport_expiry'] ?? null,
                        'address'           => $gData['address'] ?? null,
                        'province'          => $gData['province'] ?? null,
                        'district'          => $gData['district'] ?? null,
                        'ward'              => $gData['ward'] ?? null,
                        'residence_type'    => $gData['residence_type'] ?? null,
                        'temp_residence_to' => $gData['temp_residence_to'] ?? null,
                        'phone'             => $gData['phone'] ?? null,
                        'email'             => $gData['email'] ?? null,
                        'guest_type'        => $gData['guest_type'] ?? null,
                        'visa_no'           => $gData['visa_no'] ?? null,
                        'entry_date'        => $gData['entry_date'] ?? null,
                        'visa_expiry_date'  => $gData['visa_expiry_date'] ?? null,
                        'entry_purpose'     => $gData['entry_purpose'] ?? null,
                        'border_gate'       => $gData['border_gate'] ?? null,
                        'occupation'        => $gData['occupation'] ?? null,
                        'note'              => $gData['note'] ?? null,
                    ];

                    $idType = mb_strtolower(trim((string) ($gData['id_type'] ?? '')));
                    if (str_contains($idType, 'passport') || str_contains($idType, 'hộ chiếu')) {
                        $guestData['passport_number'] = $gData['id_number'] ?? null;
                    } else {
                        $guestData['passport_number'] = $gData['passport_number'] ?? $guest->passport_number;
                    }

                    $logBefore = $guest->getAttributes();
                    $guest->update($guestData);
                    $logGuestChanges[] = [$guest->id, $logBefore, $guest->fresh()->getAttributes()];
                }
            }

            // Update trẻ em / em bé
            foreach ($childrenData as $cData) {
                if (empty($cData['id'])) continue;
                $child = BookingChild::find($cData['id']);
                if ($child) {
                    $childGender = $cData['gender'] ?? null;
                    if (($childGender === null || $childGender === '') && !empty($cData['title'])) {
                        $matchedTitle = \App\Models\GuestTitle::where('name', $cData['title'])->orWhere('code', $cData['title'])->first();
                        if ($matchedTitle) {
                            $childGender = $matchedTitle->gender;
                        }
                    }

                    $childIdType = mb_strtolower(trim((string) ($cData['id_type'] ?? '')));
                    $childPassportNumber = (str_contains($childIdType, 'passport') || str_contains($childIdType, 'hộ chiếu'))
                        ? ($cData['id_number'] ?? null)
                        : ($cData['passport_number'] ?? $child->passport_number);

                    $child->update([
                        'full_name'         => $cData['full_name'] ?? '',
                        'title'             => $cData['title'] ?? null,
                        'gender'            => $childGender !== null && $childGender !== '' ? (int) $childGender : null,
                        'dob'               => $cData['dob'] ?? null,
                        'nationality_code'  => $cData['nationality_code'] ?? null,
                        'id_type'           => $cData['id_type'] ?? null,
                        'id_number'         => $cData['id_number'] ?? null,
                        'passport_number'   => $childPassportNumber,
                        'id_issue_date'     => $cData['id_issue_date'] ?? null,
                        'passport_expiry'   => $cData['passport_expiry'] ?? null,
                        'address'           => $cData['address'] ?? null,
                        'province'          => $cData['province'] ?? null,
                        'district'          => $cData['district'] ?? null,
                        'ward'              => $cData['ward'] ?? null,
                        'residence_type'    => $cData['residence_type'] ?? null,
                        'temp_residence_to' => $cData['temp_residence_to'] ?? null,
                        'phone'             => $cData['phone'] ?? null,
                        'email'             => $cData['email'] ?? null,
                        'guest_type'        => $cData['guest_type'] ?? null,
                        'visa_no'           => $cData['visa_no'] ?? null,
                        'entry_date'        => $cData['entry_date'] ?? null,
                        'visa_expiry_date'  => $cData['visa_expiry_date'] ?? null,
                        'entry_purpose'     => $cData['entry_purpose'] ?? null,
                        'border_gate'       => $cData['border_gate'] ?? null,
                        'occupation'        => $cData['occupation'] ?? null,
                        'note'              => $cData['note'] ?? null,
                    ]);
                    $this->generateBreakfastDetails($child);
                }
            }

            $this->syncGeoFromData(array_merge($guestsData, $childrenData));

            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }

        // Task 325: lưu bảng không đổi gì thì không ghi dòng log chung chung "Thêm mới Quản lý Đặt phòng"
        $request->attributes->set('_activity_logged', true);

        // Dòng 36: mỗi khách thay đổi một dòng "* Cập nhật thông tin khách: Mã khách: K.." , cột Mã phòng = mã G của khách
        $bookingId = (int) $request->route('bookingId');
        foreach ($logGuestChanges as [$guestId, $before, $after]) {
            try {
                $diff = \App\Support\GuestLogText::diff($before, $after);
                if ($diff === '') {
                    continue;
                }
                $room = \App\Support\GuestLogText::roomOf((string) $guestId, $bookingId ?: null);
                $code = \App\Services\ActivityLogService::bookingCode($room?->booking_id ?? $bookingId);
                \App\Services\ActivityLogService::record('Modify', "* Cập nhật thông tin khách: Mã khách: {$guestId}\n{$diff}", [
                    'screen' => \App\Support\ActivityScreen::REGISTRATION,
                    'booking_code' => $code,
                    'room_code' => $room?->id,
                    'target_type' => 'Guest',
                    'target_id' => $guestId,
                    'target_label' => $code,
                ], $request);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Log bulk guest update error: ' . $e->getMessage());
            }
        }

        return response()->json(['success' => true, 'message' => 'Cập nhật thông tin khách hàng loạt thành công!']);
    }

    private function normalizeCount(mixed $value, int $default = 0): int
    {
        if ($value === null || $value === '') {
            return $default;
        }

        return max(0, (int) $value);
    }

    /**
     * Tự động lưu địa giới hành chính vào các bảng provinces, districts, wards khi lưu khách
     */
    private function syncGeoFromData(array $items): void
    {
        foreach ($items as $item) {
            if (!is_array($item)) continue;
            $p = !empty($item['province']) ? trim($item['province']) : null;
            $d = !empty($item['district']) ? trim($item['district']) : null;
            $w = !empty($item['ward']) ? trim($item['ward']) : null;

            if ($p) {
                \App\Models\Province::firstOrCreate(['name' => $p], ['is_active' => true]);
            }
            if ($d) {
                \App\Models\District::firstOrCreate(['name' => $d, 'province_name' => $p], ['is_active' => true]);
            }
            if ($w) {
                \App\Models\Ward::firstOrCreate(['name' => $w, 'district_name' => $d, 'province_name' => $p], ['is_active' => true]);
            }
        }
    }

    public function uploadAvatar(Request $request, $id)
    {
        $request->validate([
            'avatar' => 'required|image|max:10240',
        ], [
            'avatar.required' => 'Vui lòng chọn ảnh đại diện.',
            'avatar.image' => 'File tải lên phải là hình ảnh.',
            'avatar.max' => 'Dung lượng ảnh không được vượt quá 10MB.',
            'avatar.uploaded' => 'Tải ảnh lên thất bại. Vui lòng kiểm tra lại dung lượng file (tối đa 10MB) hoặc cấu hình máy chủ PHP.',
        ]);

        $guest = Guest::find($id);
        if (!$guest) {
            return response()->json(['success' => false, 'message' => 'Không tìm thấy khách hàng'], 404);
        }

        if ($request->hasFile('avatar')) {
            $file = $request->file('avatar');
            // Dòng 333: không dùng tên file gốc (tên dài / có dấu làm lỗi lưu file và vượt độ dài cột avatar)
            $extension = strtolower($file->guessExtension() ?: $file->getClientOriginalExtension() ?: 'jpg');
            $filename = 'avatar_' . preg_replace('/[^A-Za-z0-9_-]/', '', (string) $guest->id) . '_' . now()->format('YmdHis') . '_' . \Illuminate\Support\Str::random(6) . '.' . $extension;

            $dirPath = public_path('uploads/avatars');
            if (!is_dir($dirPath) && !@mkdir($dirPath, 0755, true) && !is_dir($dirPath)) {
                \Log::error("Không tạo được thư mục lưu ảnh khách: {$dirPath}");
                return response()->json(['success' => false, 'message' => 'Máy chủ chưa cấp quyền tạo thư mục lưu ảnh (public/uploads/avatars). Vui lòng liên hệ quản trị.'], 500);
            }

            try {
                $file->move($dirPath, $filename);
            } catch (\Throwable $e) {
                \Log::error('Lỗi lưu ảnh khách: ' . $e->getMessage());
                return response()->json(['success' => false, 'message' => 'Không lưu được ảnh lên máy chủ. Vui lòng kiểm tra quyền ghi thư mục public/uploads/avatars.'], 500);
            }

            // Xóa ảnh cũ sau khi đã lưu ảnh mới thành công
            if ($guest->avatar && is_file(public_path($guest->avatar))) {
                @unlink(public_path($guest->avatar));
            }

            $guest->avatar = 'uploads/avatars/' . $filename;
            $guest->save();
        }

        return response()->json([
            'success' => true,
            'avatar' => $guest->avatar,
            'message' => 'Tải ảnh đại diện lên thành công.',
        ]);
    }

    // =========================================
    // PRIVATE
    // =========================================

    /**
     * Tự động tạo booking_child_breakfast_details cho mỗi ngày trong giai đoạn ở.
     *
     * Logic tham số:
     *  - Booking_AutoExtraChargeBFChild = 1 → is_extra_charge = true (mặc định thu phụ phí)
     *                                         amount = hotel_settings.breakfast_child_rate (giá màn hình công ty)
     *  - Booking_AutoExtraChargeBFChild = 0 → is_extra_charge = false (không thu phụ phí mặc định)
     *                                         amount = HotelConfig['BreakfastRateChild'] (giá từ tham số hệ thống)
     *  - Em bé (baby): luôn miễn phí, is_extra_charge = false, amount = 0
     */
    private function generateBreakfastDetails(\App\Models\BookingChild $child): void
    {
        if (!$child->booking_room_id) return;

        $room = BookingRoom::find($child->booking_room_id);
        if (!$room) return;

        if (!in_array((int) $room->status, [
            BookingRoom::STATUS_BOOKED,
            BookingRoom::STATUS_CHECKED_IN,
        ], true)) {
            return;
        }

        // Trẻ đã có chi tiết: giữ giá, phụ phí, miễn phí, FIT/GIT của trẻ và chỉ
        // dời ngày theo giai đoạn ở. Trẻ mới: tạo theo tham số mặc định.
        $childBreakfast = app(\App\Services\ChildBreakfastService::class);
        $childBreakfast->syncChildToStay($child, $childBreakfast->stayDatesForRoom($room));
    }

}
