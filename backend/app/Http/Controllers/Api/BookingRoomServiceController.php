<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\BookingRoom;
use App\Models\BookingRoomService;
use App\Models\HotelConfig;
use App\Models\HotelService;
use App\Models\HotelSetting;
use App\Models\HousekeepingServiceBill;
use App\Models\HousekeepingServiceBillDetail;
use App\Models\HousekeepingOutlet;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\RoomNightBill;
use App\Models\ServiceBill;
use App\Models\ServiceBillDetail;
use App\Models\SystemDateRoll;
use App\Services\RoomAvailabilityService;
use App\Services\TaxBreakdownService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * BookingRoomServiceController
 * Quản lý dịch vụ bổ sung set-up trước (Epic 4) và phụ thu Extra Bed (Epic 14)
 */
class BookingRoomServiceController extends Controller
{
    public function __construct(protected RoomAvailabilityService $avService) {}

    // =========================================
    // GET: Danh sách dịch vụ của 1 phòng
    // GET /booking-rooms/{roomId}/services
    // =========================================
    public function index($roomId)
    {
        $room     = BookingRoom::findOrFail($roomId);
        // Dòng 381: dịch vụ chưa post nằm ngoài giai đoạn ở của phòng (sau khi đổi ngày đến/đi)
        // vẫn được giữ trong DB để gia hạn lại không phải nhập lại, nhưng không hiển thị/tính tiền.
        // Dòng đã post (bill) luôn hiển thị vì là lịch sử tiền.
        $services = $room->services()
            ->orderBy('service_date')
            ->orderBy('id')
            ->get()
            ->filter(fn (BookingRoomService $service) => $this->serviceInsideStay($room, $service))
            ->values();

        return response()->json([
            'success' => true,
            'data' => $services,
            'move_history_bills' => app(\App\Services\BookingRoomMoveService::class)->postedHistoryBills($room),
        ]);
    }

    /** Dịch vụ thuộc giai đoạn [ngày đến, ngày đi) của phòng (day-use/cùng ngày: đúng ngày đến); dòng đã post luôn thuộc. */
    private function serviceInsideStay(BookingRoom $room, BookingRoomService $service): bool
    {
        if ((int) $service->is_posted === 1 || !$room->arrival_date || !$room->departure_date || !$service->service_date) {
            return true;
        }

        $date = Carbon::parse($service->service_date)->toDateString();
        $arrival = $room->arrival_date->toDateString();
        $departure = $room->departure_date->toDateString();

        if ($departure <= $arrival) {
            return $date === $arrival;
        }

        return $date >= $arrival && $date < $departure;
    }

    public function billDetails($billId)
    {
        $bill = ServiceBill::findOrFail($billId);
        $details = ServiceBillDetail::where('BillServiceId', $bill->Ma)
            ->orderBy('Ma')
            ->get();
        $housekeepingBill = HousekeepingServiceBill::where('BillServiceId', $bill->Ma)->first();

        if ($housekeepingBill) {
            $housekeepingDetails = HousekeepingServiceBillDetail::query()
                ->where('BillId', $housekeepingBill->Ma)
                ->where(function ($query) {
                    $query->whereNull('Deleted')->orWhere('Deleted', 0);
                })
                ->get(['DetailId', 'MaProduct', 'Rate', 'Discount', 'DiscountAmount', 'Increase', 'IncreaseAmount'])
                ->keyBy(fn ($detail) => (string) $detail->DetailId);

            $productIds = $housekeepingDetails->pluck('MaProduct')
                ->filter(fn ($id) => is_numeric($id))
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->values();
            $products = $productIds->isEmpty()
                ? collect()
                : Product::query()->whereIn('id', $productIds)
                    ->get(['id', 'original_amount', 'price'])
                    ->keyBy('id');

            $details->each(function (ServiceBillDetail $detail) use ($housekeepingDetails, $products) {
                $housekeepingDetail = $housekeepingDetails->get((string) $detail->Ma);
                if (!$housekeepingDetail) {
                    return;
                }

                // Dòng 456/536: đơn giá sản phẩm trên bill (giá lúc post, gồm thuế phí), không phải giá trước thuế.
                if ($housekeepingDetail->Rate !== null && $housekeepingDetail->Rate !== '') {
                    $detail->setAttribute('product_unit_price', $housekeepingDetail->Rate);
                }

                $product = is_numeric($housekeepingDetail->MaProduct)
                    ? $products->get((int) $housekeepingDetail->MaProduct)
                    : null;
                if ($product) {
                    $originalPrice = $product->original_amount;
                    if ($originalPrice === null || $originalPrice === '') {
                        $originalPrice = $product->price;
                    }
                    if ($originalPrice !== null && $originalPrice !== '') {
                        $detail->setAttribute('product_original_price', $originalPrice);
                    }
                }

                $billDiscount = $detail->DiscountAmount;
                $housekeepingDiscount = $housekeepingDetail->DiscountAmount;
                if (($billDiscount === null || (float) $billDiscount === 0.0)
                    && $housekeepingDiscount !== null
                    && (float) $housekeepingDiscount !== 0.0) {
                    $detail->setAttribute('DiscountAmount', $housekeepingDiscount);
                }

                foreach (['Discount', 'Increase', 'IncreaseAmount'] as $field) {
                    if (($detail->getAttribute($field) === null || (float) $detail->getAttribute($field) === 0.0)
                        && $housekeepingDetail->getAttribute($field) !== null
                        && (float) $housekeepingDetail->getAttribute($field) !== 0.0) {
                        $detail->setAttribute($field, $housekeepingDetail->getAttribute($field));
                    }
                }
            });
        }

        return response()->json([
            'success' => true,
            'data' => $details,
            'is_free' => (float) ($housekeepingBill?->BillDiscount ?? 0) >= 100
                || ((float) ($housekeepingBill?->BillOriginalAmount ?? 0) > 0 && (float) ($bill->Amount ?? 0) == 0),
        ]);
    }

    public function updateDescription(Request $request, $billId)
    {
        $validated = $request->validate([
            'description' => 'nullable|string|max:950',
        ]);
        $description = trim((string) ($validated['description'] ?? ''));

        DB::transaction(function () use ($billId, $description) {
            $bill = ServiceBill::whereKey($billId)->lockForUpdate()->firstOrFail();
            if ((int) $bill->Edit === 1) {
                abort(422, 'Không thể sửa mô tả bill đã bị hủy hoặc đối trừ.');
            }

            $bill->DescriptionServive = $description;
            $bill->UpdatedDate = now();
            // Dòng 230: UpdatedHour varchar(5), UpdatedUser varchar(10) — ghi dài hơn thì MySQL strict báo lỗi 500.
            $bill->UpdatedHour = now()->format('H:i');
            $bill->UpdatedUser = mb_substr(Auth::user()?->username ?? 'system', 0, 10);
            $bill->save();

            BookingRoomService::where('service_bill_id', $bill->Ma)
                ->whereNull('deleted_at')
                ->update([
                    'note' => $description,
                    'updated_by' => Auth::user()?->username ?? 'system',
                ]);
        });

        return response()->json([
            'success' => true,
            'message' => 'Đã cập nhật mô tả bill.',
        ]);
    }

    // =========================================
    // GET: Danh sách dịch vụ FO khả dụng (dùng để populate dropdown chọn dịch vụ)
    // GET /booking-room-services/fo-list
    // =========================================
    public function foServiceList()
    {
        $services = HotelService::where('is_active', true)
            ->whereHas('departments', function ($query) {
                $query->where('code', 'FO');
            })
            ->orderBy('name')
            // The dropdown must show the configured full service name only.
            ->get(['code', 'name', 'price', 'unit']);

        return response()->json(['success' => true, 'data' => $services]);
    }

    // =========================================
    // POST: Thêm/Cập nhật dịch vụ cho phòng (Epic 4)
    // POST /booking-rooms/{roomId}/services
    // =========================================
    public function store(Request $request, $roomId)
    {
        $room = BookingRoom::findOrFail($roomId);

        if (!in_array($room->status, [BookingRoom::STATUS_BOOKED, BookingRoom::STATUS_CHECKED_IN])) {
            return response()->json(['success' => false, 'message' => 'Phòng không ở trạng thái hợp lệ để thêm dịch vụ.'], 422);
        }

        $request->validate([
            'service_code'  => 'required|string|max:30',
            'service_name'  => 'nullable|string|max:100',
            'guest_id'      => 'nullable|string|max:50',
            'service_date'  => 'required|date',
            'quantity'      => 'nullable|numeric|min:0',
            'rate'          => 'nullable|numeric',
            'is_room'       => 'nullable|boolean',
            'folio'         => 'nullable|integer|between:1,3',
        ]);

        // Tất cả các dịch vụ không được điều chỉnh cho ngày cũ (trước ngày hệ thống)
        $systemDate = $this->avService->getSystemDate();
        $svcDate = \Carbon\Carbon::parse($request->service_date)->startOfDay();
        if ($svcDate->lt($systemDate)) {
            return response()->json([
                'success' => false,
                'message' => 'Không thể thêm hoặc điều chỉnh dịch vụ cho ngày cũ (trước ngày hệ thống ' . $systemDate->toDateString() . ').',
            ], 422);
        }

        // Kiểm tra service_code phải tồn tại trong hệ thống (ngoại trừ mã RM hoặc ROOM_CHARGE)
        $foService = null;
        if ($request->service_code !== 'RM' && $request->service_code !== 'ROOM_CHARGE') {
            $foService = HotelService::where('code', $request->service_code)->first();
            if (!$foService) {
                return response()->json([
                    'success' => false,
                    'message' => 'Mã dịch vụ "' . $request->service_code . '" không tồn tại trong hệ thống.',
                ], 422);
            }
        }

        if ($request->filled('guest_id') && !$room->guests()->where('guest_id', $request->guest_id)->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'Khách được chọn không thuộc phòng này.',
            ], 422);
        }

        // Booking_BFChildSetServiceId trùng mã dịch vụ "Breakfast Child": phụ
        // thu ăn sáng trẻ chỉ lưu ở booking_child_breakfast_details.
        $childBreakfast = app(\App\Services\ChildBreakfastService::class);
        if ($childBreakfast->isDetailMode() && $childBreakfast->isChildBreakfastCode($request->service_code)) {
            $updated = DB::transaction(fn () => $childBreakfast->applyServiceRate(
                $room,
                Carbon::parse($request->service_date)->toDateString(),
                (float) ($request->rate ?? 0),
                (float) ($request->quantity ?? 1),
                $request->has('is_room') ? $request->boolean('is_room') : null,
            ));

            if ($updated === 0) {
                return response()->json([
                    'success' => false,
                    'message' => 'Phòng chưa có trẻ em để áp dụng phụ thu ăn sáng trẻ em.',
                ], 422);
            }

            return response()->json([
                'success' => true,
                'child_breakfast' => true,
                'message' => 'Đã cập nhật phụ thu ăn sáng trẻ em vào chi tiết ăn sáng.',
            ]);
        }

        // Nếu số lượng <= 0:
        if (isset($request->quantity) && (float)$request->quantity <= 0) {
            $isEb = $request->service_code === BookingRoomService::CODE_EXTRA_BED
                || $request->service_code === 'EB'
                || strcasecmp((string)$request->service_code, BookingRoomService::catalogCode(BookingRoomService::CODE_EXTRA_BED)) === 0;

            if ($isEb) {
                // Đối với Extra Bed: Cập nhật quantity = 0, total_amount = 0 vào booking_room_services (giữ record với sl = 0)
                $ebDate = Carbon::parse($request->service_date)->toDateString();
                $ebRow = BookingRoomService::withTrashed()
                    ->where('booking_room_id', $roomId)
                    ->where('service_code', BookingRoomService::CODE_EXTRA_BED)
                    ->whereDate('service_date', $ebDate)
                    ->first();
                // Dòng 368: xóa/đưa EB một ngày về 0 chỉ đổi số lượng; không đổi
                // cờ phòng/master của ngày đó. Ngày chưa có dòng thì theo các ngày khác.
                $ebIsRoom = $ebRow
                    ? (int) $ebRow->is_room
                    : ($request->has('is_room')
                        ? (int) $request->boolean('is_room')
                        : BookingRoomService::defaultExtraBedIsRoom($roomId));
                $ebValues = [
                    'service_name' => BookingRoomService::catalogName(BookingRoomService::CODE_EXTRA_BED, 'Extra Bed'),
                    'quantity'     => 0,
                    'rate'         => $request->rate ?? 0,
                    'total_amount' => 0,
                    'department'   => 'FO',
                    'is_room'      => $ebIsRoom,
                    'folio'        => $request->folio ?? 1,
                    'is_posted'    => 0,
                    'deleted_at'   => null,
                    'created_by'   => Auth::user()?->username ?? 'system',
                ];
                if ($ebRow && (int) $ebRow->is_posted === 1) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Extra Bed ngày ' . $ebDate . ' đã được post, không thể cập nhật số lượng.',
                    ], 422);
                }
                if ($ebRow) {
                    $ebRow->fill($ebValues)->save();
                } else {
                    BookingRoomService::create([
                        'booking_room_id' => $roomId,
                        'service_code'    => BookingRoomService::CODE_EXTRA_BED,
                        'service_date'    => $ebDate,
                    ] + $ebValues);
                }

                $remainingEB = BookingRoomService::where('booking_room_id', $roomId)
                    ->where('service_code', BookingRoomService::CODE_EXTRA_BED)
                    ->where('quantity', '>', 0)
                    ->get();

                if ($remainingEB->isEmpty()) {
                    $room->update(['extra_bed_qty' => 0, 'extra_bed_rate' => 0]);
                } else {
                    $maxQty = $remainingEB->max('quantity') ?? 0;
                    $latestRate = (float) ($room->extra_bed_rate ?? 0) > 0
                        ? (float) $room->extra_bed_rate
                        : ($remainingEB->firstWhere('rate', '>', 0)?->rate ?? 0);
                    $room->update(['extra_bed_qty' => $maxQty, 'extra_bed_rate' => $latestRate]);
                }

                return response()->json([
                    'success' => true,
                    'message' => 'Đã cập nhật số lượng Extra Bed về 0 cho ngày này.',
                ]);
            }

            BookingRoomService::where('booking_room_id', $roomId)
                ->where('service_code', $request->service_code)
                ->where('service_date', $request->service_date)
                ->where('is_posted', 0)
                ->delete();

            return response()->json([
                'success' => true,
                'message' => 'Đã xóa dịch vụ do số lượng bằng 0.',
            ]);
        }

        // Nếu là tiền phòng (RM/ROOM_CHARGE) và đã tồn tại ServiceBill chưa thanh toán của phòng cho ngày này -> Cập nhật bill
        $isRoomCharge = ($request->service_code === 'RM' || $request->service_code === 'ROOM_CHARGE');
        $svcDateStr   = Carbon::parse($request->service_date)->toDateString();
        $rate         = round((float) ($request->rate ?? 0), 2);
        $quantity     = (float) ($request->quantity ?? 1);
        $totalAmount  = round($rate * $quantity, 2);

        $existingBill = null;
        if ($isRoomCharge) {
            $existingBill = ServiceBill::where(function ($q) use ($room) {
                    $q->where('RentalRoomId1', $room->id)
                      ->orWhere('RentalRoomId2', $room->id);
                })
                ->where('ServiceId', 'RM')
                ->excludeSupplementalRoomCharge()
                ->whereDate('Date', $svcDateStr)
                ->where('Edit', 0)
                ->whereIn('Status', [1, 2])
                ->latest('Ma')
                ->first();

            if ($existingBill) {
                if ((int) $existingBill->Status !== 1) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Hóa đơn tiền phòng ngày ' . $svcDateStr . ' đã được post và không thể tạo hoặc điều chỉnh lần nữa.',
                    ], 422);
                }
                if ($existingBill->PaymentId !== null) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Hóa đơn tiền phòng ngày ' . $svcDateStr . ' đã được thanh toán, không thể điều chỉnh đơn giá.',
                    ], 422);
                }
                if ($existingBill->VatId !== null) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Hóa đơn tiền phòng ngày ' . $svcDateStr . ' đã xuất hóa đơn VAT, không thể điều chỉnh đơn giá.',
                    ], 422);
                }

                // Dòng 351: ngày đã chạy bill tiền phòng ở màn hình hóa đơn thì chỉnh
                // giá ở màn hình đăng ký chỉ lưu vào booking_room_services (dòng kế
                // hoạch chưa post). Không sửa bill/chi tiết bill/room_night_bills và
                // không đụng dòng đã post hay đã xóa của bill đó. Muốn chạy lại giá
                // mới thì người dùng xóa bill rồi post lại tiền phòng.
                $service = DB::transaction(function () use ($room, $request, $existingBill, $svcDateStr, $rate, $quantity, $totalAmount) {
                    $plan = BookingRoomService::withTrashed()
                        ->where('booking_room_id', $room->id)
                        ->where('service_code', 'RM')
                        ->whereDate('service_date', $svcDateStr)
                        ->where('is_posted', 0)
                        ->whereNull('service_bill_id')
                        ->orderBy('id')
                        ->first();
                    $values = [
                        'service_name' => $request->service_name ?: BookingRoomService::catalogName(BookingRoomService::CODE_ROOM, 'Dịch vụ phòng nghỉ'),
                        'guest_id' => $request->guest_id,
                        'quantity' => $quantity,
                        'rate' => $rate,
                        'total_amount' => $totalAmount,
                        'department' => 'FO',
                        'is_room' => 1,
                        'folio' => $existingBill->Folio ?? 1,
                        'is_posted' => 0,
                        'deleted_at' => null,
                        'created_by' => Auth::user()?->username ?? 'system',
                    ];
                    if ($plan) {
                        $plan->fill($values)->save();

                        return $plan;
                    }

                    return BookingRoomService::create([
                        'booking_room_id' => $room->id,
                        'service_code' => 'RM',
                        'service_date' => $svcDateStr,
                        ...$values,
                    ]);
                });

                try {
                    // Dòng 28: sửa tiền phòng một đêm
                    \App\Services\ActivityLogService::logRoomService($room, $service, false, $request);
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning('Log room service error: ' . $e->getMessage());
                }

                return response()->json([
                    'success' => true,
                    'data'    => $service,
                    'message' => 'Đã cập nhật đơn giá. Bill tiền phòng đã chạy không đổi; muốn áp dụng giá mới hãy xóa bill và post lại tiền phòng.',
                ], 200);
            }
        }

        // Dòng 351 (note 29/10): dịch vụ bổ sung của ngày đã post bill cũng giữ
        // nguyên dòng đã post (màn hình hóa đơn đọc số tiền từ dòng này). Giá mới
        // chỉ lưu vào dòng kế hoạch chưa post; muốn chạy giá mới thì xóa bill rồi post lại.
        if (!$isRoomCharge) {
            $postedService = BookingRoomService::where('booking_room_id', $room->id)
                ->where('service_code', $request->service_code)
                ->whereDate('service_date', $svcDateStr)
                ->where(fn ($q) => $q->where('is_posted', 1)->orWhereNotNull('service_bill_id'))
                ->latest('id')
                ->first();

            if ($postedService) {
                $postedBill = $postedService->service_bill_id ? ServiceBill::find($postedService->service_bill_id) : null;
                if ($postedBill && ($postedBill->PaymentId !== null || $postedBill->VatId !== null)) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Dịch vụ ngày ' . $svcDateStr . ' đã thanh toán hoặc xuất hóa đơn VAT, không thể điều chỉnh đơn giá.',
                    ], 422);
                }

                $service = DB::transaction(function () use ($room, $request, $postedService, $svcDateStr, $rate, $quantity) {
                    $plan = BookingRoomService::withTrashed()
                        ->where('booking_room_id', $room->id)
                        ->where('service_code', $request->service_code)
                        ->whereDate('service_date', $svcDateStr)
                        ->where('is_posted', 0)
                        ->whereNull('service_bill_id')
                        ->orderBy('id')
                        ->first();
                    $values = [
                        'service_name' => $request->service_name ?: $postedService->service_name,
                        'guest_id'     => $request->guest_id ?? $postedService->guest_id,
                        'quantity'     => $quantity,
                        'rate'         => $rate,
                        'department'   => 'FO',
                        'is_room'      => $request->has('is_room') ? (int) $request->boolean('is_room') : (int) $postedService->is_room,
                        'folio'        => $postedService->folio ?? 1,
                        'is_posted'    => 0,
                        'deleted_at'   => null,
                        'created_by'   => Auth::user()?->username ?? 'system',
                    ];
                    if ($plan) {
                        $plan->fill($values)->save();

                        return $plan;
                    }

                    return BookingRoomService::create([
                        'booking_room_id' => $room->id,
                        'service_code'    => $request->service_code,
                        'service_date'    => $svcDateStr,
                        ...$values,
                    ]);
                });

                return response()->json([
                    'success' => true,
                    'data'    => $service,
                    'message' => 'Đã cập nhật đơn giá. Bill dịch vụ đã chạy không đổi; muốn áp dụng giá mới hãy xóa bill và post lại dịch vụ.',
                ], 200);
            }
        }

        // Dòng 368: không gửi is_room thì EB giữ cờ của dòng đã có, ngày mới theo các ngày khác.
        $isRoomValue = $request->has('is_room') ? (int) $request->boolean('is_room') : 1;
        if (!$request->has('is_room')
            && ($request->service_code === BookingRoomService::CODE_EXTRA_BED || $request->service_code === 'EB')) {
            $sameDayEb = BookingRoomService::withTrashed()
                ->where('booking_room_id', $roomId)
                ->where('service_code', $request->service_code)
                ->whereDate('service_date', Carbon::parse($request->service_date)->toDateString())
                ->first();
            $isRoomValue = $sameDayEb ? (int) $sameDayEb->is_room : BookingRoomService::defaultExtraBedIsRoom($roomId);
        }

        // Nếu trùng ngày + service_code → update giá, không cộng dồn.
        // Dòng 214: so theo ngày (whereDate) để khớp cả khi service_date lưu kèm giờ.
        $serviceValues = [
            'service_name' => $request->service_name,
            'quantity'     => $request->quantity ?? 1,
            'rate'         => $request->rate ?? 0,
            'department'  => 'FO',
            'is_room'      => $isRoomValue,
            'folio'        => $request->folio ?? 1,
            'is_posted'    => 0,
            'deleted_at'   => null,
            'created_by'   => Auth::user()?->username ?? 'system',
        ];
        $service = BookingRoomService::withTrashed()
            ->where('booking_room_id', $roomId)
            ->where('guest_id', $request->guest_id)
            ->where('service_code', $request->service_code)
            ->whereDate('service_date', Carbon::parse($request->service_date)->toDateString())
            ->first();
        // Lịch sử thao tác: "thêm" khi chưa có hoặc đã xóa trước đó, ngược lại là "cập nhật" đêm đó
        $logCreated = !$service || $service->trashed();
        if ($service) {
            $service->fill($serviceValues)->save();
        } else {
            $service = BookingRoomService::create([
                'booking_room_id' => $roomId,
                'guest_id'        => $request->guest_id,
                'service_code'    => $request->service_code,
                'service_date'    => $request->service_date,
                ...$serviceValues,
            ]);
        }

        if ($request->service_code === BookingRoomService::CODE_EXTRA_BED || $request->service_code === 'EB') {
            $remainingEB = BookingRoomService::where('booking_room_id', $roomId)
                ->where('service_code', BookingRoomService::CODE_EXTRA_BED)
                ->get();
            $maxQty = $remainingEB->max('quantity') ?? 0;
            // Dòng 366: sửa giá EB của MỘT đêm (kể cả 0đ) không đổi giá EB mặc
            // định của phòng, vì giá đó dùng cho các đêm gia hạn sau này.
            $latestRate = (float) ($room->extra_bed_rate ?? 0) > 0
                ? (float) $room->extra_bed_rate
                : ((float) $request->rate > 0
                    ? (float) $request->rate
                    : ($remainingEB->firstWhere('rate', '>', 0)?->rate ?? 0));
            $room->update(['extra_bed_qty' => $maxQty, 'extra_bed_rate' => $latestRate]);
        }

        // Sửa giá tiền phòng của MỘT đêm chỉ lưu dòng RM của đêm đó. Không đổi
        // booking_rooms.rate/base_price, nếu không các đêm khác (chưa có dòng RM
        // riêng, hiển thị theo giá phòng) sẽ nhảy theo giá vừa sửa.

        try {
            \App\Services\ActivityLogService::logRoomService($room, $service, $logCreated, $request);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Log room service error: ' . $e->getMessage());
        }

        return response()->json([
            'success' => true,
            'data'    => $service,
            'message' => 'Đã thêm/cập nhật dịch vụ thành công.',
        ], 201);
    }

    // =========================================
    // DELETE: Xóa hàng loạt dịch vụ (Epic 10)
    // DELETE /booking-rooms/{roomId}/services
    // =========================================
    public function bulkDelete(Request $request, $roomId)
    {
        $room = BookingRoom::findOrFail($roomId);

        if (!in_array($room->status, [BookingRoom::STATUS_BOOKED, BookingRoom::STATUS_CHECKED_IN])) {
            return response()->json(['success' => false, 'message' => 'Phòng không ở trạng thái hợp lệ để xóa dịch vụ.'], 422);
        }

        $request->validate([
            'service_ids'   => 'required|array',
            'service_ids.*' => 'integer',
        ]);

        $systemDate = $this->avService->getSystemDate();

        $services    = BookingRoomService::where('booking_room_id', $roomId)
            ->whereIn('id', $request->service_ids)
            ->get();

        $deletedCount = 0;
        $hasEbDeleted = false;

        foreach ($services as $svc) {
            // Bill đã post phải hủy theo luồng đối trừ; dịch vụ ngày cũ cần quyền đặc thù của Role.
            if ($svc->is_posted == 1 || (Carbon::parse($svc->service_date)->lt($systemDate) && !$this->canOperateOldDay())) {
                return response()->json([
                    'success' => false,
                    'message' => 'Không thể xóa dịch vụ bổ sung trong quá khứ hoặc đã được post sang Folio (Dịch vụ: ' . ($svc->service_name ?: $svc->service_code) . ' ngày ' . $svc->service_date->toDateString() . ').',
                ], 422);
            }

            if ($svc->service_code === BookingRoomService::CODE_EXTRA_BED) {
                $hasEbDeleted = true;
            }
            $svc->delete();
            $deletedCount++;
        }

        // Nếu xóa EB → cập nhật lại extra_bed_qty và extra_bed_rate
        if ($hasEbDeleted) {
            $remainingEB = BookingRoomService::where('booking_room_id', $roomId)
                ->where('service_code', BookingRoomService::CODE_EXTRA_BED)
                ->get();
            if ($remainingEB->isEmpty()) {
                $room->update(['extra_bed_qty' => 0, 'extra_bed_rate' => 0]);
            } else {
                $maxQty = $remainingEB->max('quantity') ?? 0;
                $latestRate = (float) ($room->extra_bed_rate ?? 0) > 0
                    ? (float) $room->extra_bed_rate
                    : ($remainingEB->firstWhere('rate', '>', 0)?->rate ?? 0);
                $room->update(['extra_bed_qty' => $maxQty, 'extra_bed_rate' => $latestRate]);
            }
        }

        try {
            // Dòng 39: "* Xóa Dịch Vụ Tự Động Cho Mã Đăng Ký GAL22 - Phòng: G.. - Dịch Vụ: X - Các ngày: A, B"
            $code = \App\Services\ActivityLogService::bookingCode($room->booking_id);
            $lines = $services->groupBy(fn ($svc) => $svc->service_name ?: $svc->service_code)
                ->map(fn ($group, $name) => "* Xóa Dịch Vụ Tự Động Cho Mã Đăng Ký {$code} - Phòng: {$room->id} - Dịch Vụ: {$name} - Các ngày: "
                    . $group->sortBy('service_date')->map(fn ($svc) => \App\Services\ActivityLogService::d($svc->service_date))->implode(', '))
                ->values();
            if ($lines->isNotEmpty()) {
                \App\Services\ActivityLogService::record('Cancel', $lines->implode("\n"), [
                    'screen' => \App\Support\ActivityScreen::REGISTRATION,
                    'booking_code' => $code,
                    'room_code' => $room->id,
                    'target_type' => 'BookingRoomService',
                    'target_id' => $room->id,
                    'target_label' => $code,
                ], $request);
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Log delete room services error: ' . $e->getMessage());
        }

        return response()->json([
            'success' => true,
            'deleted' => $deletedCount,
            'message' => "Đã xóa $deletedCount dịch vụ.",
        ]);
    }

    private function negateAmount(float $value): float
    {
        $negated = -$value;

        return abs($negated) < 0.0000001 ? 0.0 : $negated;
    }

    /**
     * BILL-001: Đảo dấu chính xác Amount và chỉ đảo các cột tiền quy đổi/tổng gốc khi != null
     * (tránh biến NULL thành 0 làm hỏng COALESCE(TotalAmount0, Amount) trong báo cáo).
     */
    private function negateMirroredBillAmounts(ServiceBill $source, ServiceBill $reversal): void
    {
        $reversal->Amount = $this->negateAmount((float) $source->Amount);
        foreach (['TotalAmount0', 'TotalAmount1', 'TotalAmount2', 'BillExchangeAmount', 'ConvertAmount', 'ConvertAmount2'] as $column) {
            $value = $source->getAttribute($column);
            if ($value !== null) {
                $reversal->setAttribute($column, $this->negateAmount((float) $value));
            }
        }
    }

    private function negateMirroredDetailAmounts(ServiceBillDetail $source, ServiceBillDetail $reversal): void
    {
        $reversal->Amount = $this->negateAmount((float) $source->Amount);
        foreach ([
            'ServiceChargeAmount', 'SpecialTaxAmount', 'TaxAmount',
            'DetailBillOriginalAmount', 'OriginalAmount', 'DiscountAmount', 'IncreaseAmount',
            'BillExchangeAmount', 'DetailBillTotalAmount',
            'DetailBillServiceChargeAmount', 'DetailBillSpecialTaxAmount', 'DetailBillTaxAmount',
        ] as $column) {
            $value = $source->getAttribute($column);
            if ($value !== null) {
                $reversal->setAttribute($column, $this->negateAmount((float) $value));
            }
        }
    }

    private function hasVatInvoice(ServiceBill $bill): bool
    {
        return $bill->VatId !== null || trim((string) ($bill->VATNumber ?? '')) !== '';
    }

    /**
     * HK-001: Xác định ca làm việc theo giờ thao tác (fallback SystemDateRoll -> '1') cho cả Payment.shift (string) và BillShift (int).
     *
     * @return array{shift_str: string, shift_int: ?int}
     */
    private function resolveHousekeepingShift(?string $time = null): array
    {
        $hhmm = substr($time ?: now()->format('H:i'), 0, 5);
        $shiftStr = trim((string) \App\Services\ActivityLogService::shiftAt($hhmm));
        if ($shiftStr === '') {
            $shiftStr = trim((string) (SystemDateRoll::latest('id')->value('shift') ?? ''));
        }
        if ($shiftStr === '') {
            $shiftStr = '1';
        }

        $shiftInt = null;
        if (is_numeric($shiftStr)) {
            $shiftInt = (int) $shiftStr;
        } elseif (preg_match('/(\d+)/', $shiftStr, $matches)) {
            $shiftInt = (int) $matches[1];
        } else {
            $shiftInt = 1;
        }

        return [
            'shift_str' => $shiftStr,
            'shift_int' => $shiftInt,
        ];
    }

    private function stampReversalLineAtSystemDate(ServiceBill $negative): void
    {
        $date = Carbon::parse($this->avService->getSystemDate())->startOfDay();
        $operationTime = now();
        $operator = Auth::user();
        $user = $operator?->username ?: 'system';
        $negative->Date = $date->toDateTimeString();
        $negative->OpenTime = $operationTime->format('H:i');
        $negative->Year = $date->year;
        $negative->Month = $date->month;
        $negative->Day = $date->day;
        $negative->Username = $user;
        $negative->CreatedUser = $user;
        $negative->CreatedDate = $operationTime;
        $negative->CreatedHour = $negative->OpenTime;
        $negative->UpdatedDate = $operationTime;
        $negative->user_id = $operator?->getAuthIdentifier();
    }

    public function cancel(Request $request, $roomId)
    {
        if (str_starts_with((string) $roomId, 'master-')) {
            $validated = $request->validate([
                'service_bill_ids' => 'required|array|min:1',
                'service_bill_ids.*' => 'integer',
                'reason' => 'required|string|max:255',
            ]);
            $bookingId = (int) substr((string) $roomId, 7);
            $systemDate = Carbon::parse($this->avService->getSystemDate())->startOfDay();
            $logCancelled = [];
            DB::transaction(function () use ($validated, $bookingId, $systemDate, &$logCancelled) {
                $bills = ServiceBill::whereIn('Ma', array_unique($validated['service_bill_ids']))
                    ->where('RegisterID2', $bookingId)->whereNull('RentalRoomId2')
                    ->lockForUpdate()->get();
                if ($bills->count() !== count(array_unique($validated['service_bill_ids']))) {
                    abort(422, 'Có bill không thuộc Master đang chọn.');
                }
                foreach ($bills as $bill) {
                    $this->ensureFoCanCancelBill($bill);
                    if ($bill->PaymentId !== null || $this->hasVatInvoice($bill) || (int) $bill->Status !== 1 || (int) $bill->Edit === 1) {
                        abort(422, 'Chỉ được xóa dịch vụ Master chưa thanh toán và chưa xuất hóa đơn VAT.');
                    }
                    $serviceDate = Carbon::parse($bill->Date ?: $bill->CreatedDate ?: now())->startOfDay();
                    if ($serviceDate->lt($systemDate) && !$this->canOperateOldDay()) {
                        abort(403, 'Tài khoản không có quyền xóa dịch vụ ngày cũ.');
                    }
                    $logCancelled[] = $this->billLogInfo($bill);
                    $description = trim(($bill->DescriptionServive ?: $bill->ServiceId) . ' (Correct : ' . trim($validated['reason']) . ')');
                    $negative = $bill->replicate();
                    $this->negateMirroredBillAmounts($bill, $negative);
                    $negative->DescriptionServive = $description;
                    $negative->Edit = 1; $negative->Status = 3; $negative->Pack1 = (string) $bill->Ma;
                    $this->stampReversalLineAtSystemDate($negative);
                    $negative->save();
                    $bill->DescriptionServive = $description;
                    $bill->Edit = 1; $bill->Status = 3; $bill->Pack1 = (string) $negative->Ma; $bill->UpdatedDate = now(); $bill->save();
                    $this->reverseHousekeepingBills($bill, $negative, trim($validated['reason']));
                    ServiceBillDetail::where('BillServiceId', $bill->Ma)->delete();
                    RoomNightBill::where('bill_id', $bill->Ma)->delete();
                    $masterServices = BookingRoomService::where('service_bill_id', $bill->Ma)->lockForUpdate()->get();
                    $released = $this->releaseSetupServicesOfCancelledBill($bill, $masterServices);
                    $masterServices->reject(fn (BookingRoomService $service) => $released->contains($service->id))->each->delete();
                }
            });
            $this->logCancelledBills($logCancelled, $validated['reason'], $request);

            return response()->json(['success' => true, 'message' => 'Đã xóa dịch vụ Master và tạo dòng đối trừ.']);
        }
        $validated = $request->validate([
            'service_ids' => 'required_without:service_bill_ids|array|min:1',
            'service_ids.*' => 'integer',
            'service_bill_ids' => 'required_without:service_ids|array|min:1',
            'service_bill_ids.*' => 'integer',
            'reason' => 'required|string|max:255',
        ]);
        $room = BookingRoom::findOrFail($roomId);
        $cancelByBill = isset($validated['service_bill_ids']);
        $requestedIds = array_values(array_unique(array_map(
            'intval',
            $cancelByBill ? $validated['service_bill_ids'] : $validated['service_ids']
        )));

        $logCancelled = [];
        DB::transaction(function () use ($validated, $room, $cancelByBill, $requestedIds, &$logCancelled) {
            if ($cancelByBill) {
                // Checkout gửi ServiceBill.Ma cho cả Master và folio phòng.
                // Xác thực owner hiện tại trước khi hủy để không nhận bill phòng/Master khác.
                $bills = ServiceBill::whereIn('Ma', $requestedIds)->lockForUpdate()->get()->keyBy('Ma');
                if ($bills->count() !== count($requestedIds)
                    || $bills->contains(fn (ServiceBill $bill) => !$this->serviceBillBelongsToRoom($bill, $room))) {
                    abort(422, 'Có bill không thuộc phòng đã chọn.');
                }
                $billIds = $requestedIds;
                $requestedMirrorIds = array_values(array_unique(array_map('intval', $validated['service_ids'] ?? [])));
                $selectedRoomServices = empty($requestedMirrorIds)
                    ? collect()
                    : BookingRoomService::where('booking_room_id', $room->id)
                        ->whereIn('service_bill_id', $billIds)
                        ->whereIn('id', $requestedMirrorIds)
                        ->lockForUpdate()
                        ->get();
                if ($selectedRoomServices->count() !== count($requestedMirrorIds)) {
                    abort(422, 'Có dịch vụ không thuộc phòng đã chọn.');
                }
                $selectedServicesByBill = $selectedRoomServices->groupBy('service_bill_id');
            } else {
                // Giữ contract service_ids cũ để không phá các caller đang gửi khóa mirror.
                $services = BookingRoomService::where('booking_room_id', $room->id)
                    ->whereIn('id', $requestedIds)
                    ->lockForUpdate()
                    ->get();
                if ($services->count() !== count($requestedIds)) {
                    abort(422, 'Có dịch vụ không thuộc phòng đã chọn.');
                }
                if ($services->contains(fn (BookingRoomService $service) => !$service->service_bill_id)) {
                    abort(422, 'Dịch vụ chưa có liên kết bill để thực hiện xóa.');
                }
                $selectedServicesByBill = $services->groupBy('service_bill_id');
                $billIds = $selectedServicesByBill->keys()->all();
                $bills = collect();
            }

            $systemDate = Carbon::parse($this->avService->getSystemDate())->startOfDay();
            foreach ($billIds as $billId) {
                $billServices = $selectedServicesByBill->get($billId, collect());
                $bill = $bills->get($billId) ?: ServiceBill::whereKey($billId)->lockForUpdate()->firstOrFail();
                $this->ensureFoCanCancelBill($bill);
                if ($bill->PaymentId !== null || $this->hasVatInvoice($bill) || (int) $bill->Status !== 1 || (int) $bill->Edit === 1) {
                    abort(422, 'Chỉ được xóa dịch vụ chưa thanh toán và chưa xuất hóa đơn VAT.');
                }

                $allBillServices = BookingRoomService::where('booking_room_id', $room->id)
                    ->where('service_bill_id', $bill->Ma)
                    ->lockForUpdate()
                    ->get();
                // Bill hiển thị dạng ServiceBill (mirror bị ẩn, vd dịch vụ is_room=0 tập hợp từ Master về phòng)
                // không gửi kèm id mirror → xóa trọn bill thì lấy toàn bộ mirror tại server.
                if ($cancelByBill && $billServices->isEmpty()) {
                    $billServices = $allBillServices;
                }
                if ($allBillServices->count() !== $billServices->count()) {
                    abort(422, 'Phải chọn toàn bộ chi tiết của cùng một hóa đơn dịch vụ để xóa.');
                }

                $serviceDate = Carbon::parse($bill->Date ?: $billServices->first()?->service_date ?: now())->startOfDay();
                if ($serviceDate->lt($systemDate) && !$this->canOperateOldDay()) {
                    abort(403, 'Tài khoản không có quyền xóa dịch vụ ngày cũ (RuleUserCorrectOrPostBillPaymentOldDay).');
                }

                $logCancelled[] = $this->billLogInfo($bill);
                $description = trim(($bill->DescriptionServive ?: $bill->ServiceId) . ' (Correct : ' . trim($validated['reason']) . ')');
                $negative = $bill->replicate();
                $this->negateMirroredBillAmounts($bill, $negative);
                $negative->DescriptionServive = $description;
                $negative->Edit = 1;
                $negative->Status = 3;
                $negative->Pack1 = (string) $bill->Ma;
                $this->stampReversalLineAtSystemDate($negative);
                $negative->save();

                $bill->DescriptionServive = $description;
                $bill->Edit = 1;
                $bill->Status = 3;
                $bill->Pack1 = (string) $negative->Ma;
                $bill->UpdatedDate = now();
                $bill->save();

                $this->reverseHousekeepingBills($bill, $negative, trim($validated['reason']));

                ServiceBillDetail::where('BillServiceId', $bill->Ma)->delete();
                RoomNightBill::where('bill_id', $bill->Ma)->delete();
                $released = $this->releaseSetupServicesOfCancelledBill($bill, $allBillServices);
                $allBillServices->reject(fn (BookingRoomService $service) => $released->contains($service->id))->each->delete();
            }
        });

        $this->logCancelledBills($logCancelled, $validated['reason'], $request);

        return response()->json(['success' => true, 'message' => 'Đã xóa dịch vụ và tạo dòng đối trừ.']);
    }

    /**
     * Task 477: xóa bill của dịch vụ đã set up theo ngày (EB, dịch vụ set up...) chỉ hủy bill,
     * dòng set up trở lại "chờ post" để lần post tiền phòng/khóa sổ sau post lại đúng dịch vụ đó.
     * Không áp cho tiền phòng (RM), dòng Housekeeping, bản sao dịch vụ chuyển từ phòng khác
     * và bill đã chuyển đi (positive của chuyển bill), vì các dòng này không phải kế hoạch set up của phòng.
     *
     * @return \Illuminate\Support\Collection<int, int> id các dòng đã trả về chờ post
     */
    private function releaseSetupServicesOfCancelledBill(ServiceBill $bill, \Illuminate\Support\Collection $services): \Illuminate\Support\Collection
    {
        $roomCodes = [BookingRoomService::CODE_ROOM, BookingRoomService::catalogCode(BookingRoomService::CODE_ROOM)];
        $isTransferredBill = ServiceBill::where('Pack1', (string) $bill->Ma)->where('Status', 4)->exists();
        if ($isTransferredBill || in_array(strtoupper((string) $bill->ServiceId), $roomCodes, true)) {
            return collect();
        }

        // Dòng set up được tạo trước ở trạng thái chờ rồi mới post (posted_at >= created_at);
        // mirror tạo kèm bill (minibar, chuyển bill) không có posted_at hoặc posted_at sớm hơn lúc tạo.
        $setupRows = $services->filter(fn (BookingRoomService $service) => !in_array(strtoupper((string) $service->service_code), $roomCodes, true)
            && $service->housekeeping_service_bill_id === null
            && (string) $service->booking_room_id === (string) $bill->RentalRoomId1
            && $service->posted_at !== null && $service->created_at !== null
            && Carbon::parse($service->created_at)->lte(Carbon::parse($service->posted_at)));

        $user = Auth::user()?->username ?? 'system';
        $setupRows->each(fn (BookingRoomService $service) => $service->update([
            'service_bill_id'        => null,
            'service_bill_detail_no' => null,
            'is_posted'              => 0,
            'posted_at'              => null,
            'updated_by'             => $user,
        ]));

        return $setupRows->pluck('id');
    }

    /** Thông tin bill (trước khi đối trừ) dùng cho lịch sử thao tác. */
    private function billLogInfo(ServiceBill $bill): array
    {
        $blank = static fn ($v) => $v === null || trim((string) $v) === '' || (string) $v === '0';

        return [
            'booking' => !$blank($bill->RegisterID2) ? $bill->RegisterID2 : $bill->RegisterId1,
            'room' => !$blank($bill->RentalRoomId2) ? $bill->RentalRoomId2 : (!$blank($bill->RegisterID2) ? null : $bill->RentalRoomId1),
            'guest' => !$blank($bill->CustomerId2) ? $bill->CustomerId2 : $bill->CustomerId1,
            'service' => $bill->ServiceId,
            'description' => $bill->DescriptionServive,
            'amount' => (float) $bill->Amount,
        ];
    }

    /**
     * Dòng 58: "* Correct Hóa Đơn: - Mã Đăng Ký GAL9 - Mã Phòng Thuê: G.. - Mã Khách: K.. - Dịch vụ: KE -  Key card
     * - Số Tiền: 250,000 - Lý do: post nhầm"
     */
    private function logCancelledBills(array $bills, string $reason, Request $request): void
    {
        foreach ($bills as $info) {
            try {
                $code = \App\Services\ActivityLogService::bookingCode($info['booking']);
                $desc = "* Correct Hóa Đơn: - Mã Đăng Ký {$code}"
                    . ($info['room'] ? " - Mã Phòng Thuê: {$info['room']}" : '')
                    . ($info['guest'] ? " - Mã Khách: {$info['guest']}" : '')
                    . " - Dịch vụ: {$info['service']} -  {$info['description']}"
                    . ' - Số Tiền: ' . \App\Services\ActivityLogService::money($info['amount'])
                    . ' - Lý do: ' . trim($reason);
                \App\Services\ActivityLogService::record('Cancel', $desc, [
                    'screen' => \App\Support\ActivityScreen::CHECKOUT,
                    'booking_code' => $code,
                    'room_code' => $info['room'],
                    'target_type' => 'ServiceBill',
                    'target_label' => $code,
                ], $request);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Log cancel bill error: ' . $e->getMessage());
            }
        }
    }

    /** Kiểm tra ServiceBill đang thuộc folio của phòng theo owner hiện tại, fallback owner legacy. */
    private function serviceBillBelongsToRoom(ServiceBill $bill, BookingRoom $room): bool
    {
        $hasValue = static fn ($value): bool => $value !== null && trim((string) $value) !== '' && (string) $value !== '0';
        if ($hasValue($bill->RentalRoomId2)) {
            return (string) $bill->RentalRoomId2 === (string) $room->id
                && (!$hasValue($bill->RegisterID2) || (string) $bill->RegisterID2 === (string) $room->booking_id);
        }

        // RegisterID2 set without RentalRoomId2 means the bill is currently on Master.
        if ($hasValue($bill->RegisterID2)
            || !$hasValue($bill->RentalRoomId1)
            || (string) $bill->RentalRoomId1 !== (string) $room->id) {
            return false;
        }

        return !$hasValue($bill->RegisterId1) || (string) $bill->RegisterId1 === (string) $room->booking_id;
    }

    // =========================================
    // GET: Lấy giá Extra Bed mặc định từ hotel_settings (Epic 14)
    // GET /booking-rooms/{roomId}/services/extra-bed-rate
    // =========================================
    public function quickTransferCandidates($roomId)
    {
        $targetGuestId = request()->input('target_guest_id');
        $isMaster = str_starts_with((string) $roomId, 'master-');
        $targetRoom = $isMaster ? null : BookingRoom::findOrFail($roomId);
        $bookingId = $isMaster ? (int) substr((string) $roomId, 7) : $targetRoom->booking_id;
        $booking = Booking::findOrFail($bookingId);
        $roomIds = BookingRoom::where('booking_id', $bookingId)
            ->when($targetRoom, fn ($query) => $query->where('id', '!=', $targetRoom->id))
            ->whereIn('status', [BookingRoom::STATUS_BOOKED, BookingRoom::STATUS_CHECKED_IN])
            ->pluck('id');
        $sourceRoomIds = $roomIds->values();
        $services = BookingRoomService::where(function ($query) use ($sourceRoomIds, $targetRoom, $targetGuestId) {
            if ($sourceRoomIds->isNotEmpty()) {
                $query->whereIn('booking_room_id', $sourceRoomIds);
            } else {
                $query->whereRaw('1 = 0');
            }
            if ($targetRoom && $targetGuestId) {
                $query->orWhere(function ($sameRoom) use ($targetRoom, $targetGuestId) {
                    $sameRoom->where('booking_room_id', $targetRoom->id)
                        ->where(function ($guest) use ($targetGuestId) {
                            $guest->whereNull('guest_id')->orWhere('guest_id', '!=', $targetGuestId);
                        });
                });
            }
        })
            ->whereNotNull('service_bill_id')
            ->get();
        $bills = ServiceBill::whereIn('Ma', $services->pluck('service_bill_id')->unique())
            ->whereNull('PaymentId')->where('Status', 1)->where('Edit', 0)->get()->keyBy('Ma');
        $roomLookupIds = $sourceRoomIds;
        if ($targetRoom && $targetGuestId) {
            $roomLookupIds = $roomLookupIds->push($targetRoom->id)->unique()->values();
        }
        $rooms = BookingRoom::with('guests.guest', 'booking')->whereIn('id', $roomLookupIds)->get()->keyBy('id');

        $items = $services->groupBy('service_bill_id')->map(function ($billServices, $billId) use ($bills, $rooms) {
            $bill = $bills->get($billId);
            $sourceRoom = $rooms->get($billServices->first()->booking_room_id);
            if (!$bill || !$sourceRoom) return null;
            $first = $billServices->first();
            $code = strtoupper(trim((string) ($bill->ServiceId ?: 'DV')));
            $serviceGuest = $first->guest_id
                ? $sourceRoom->guests->firstWhere('guest_id', (string) $first->guest_id)
                : null;
            $guest = optional($serviceGuest?->guest)->full_name
                ?: optional($sourceRoom->guests->firstWhere('is_primary', 1)?->guest)->full_name
                ?: $bill->Guest;
            return ['bill_id' => $bill->Ma, 'category' => $code, 'booking_code' => $sourceRoom->booking?->booking_code ?: $sourceRoom->booking_id,
                'guest_id' => $first->guest_id, 'guest_name' => $guest, 'room_number' => $sourceRoom->room_number, 'amount' => (float) $bill->Amount,
                'description' => $bill->DescriptionServive, 'source_room_id' => $sourceRoom->id];
        })->filter()->values();

        // Một số bill Checkout/legacy không có mirror trong booking_room_services.
        // Đọc trực tiếp owner hiện tại của ServiceBill để không bỏ sót các bill này.
        $directRoomBills = ServiceBill::whereNull('PaymentId')
            ->where('Status', 1)
            ->where('Edit', 0)
            ->where(function ($query) use ($roomLookupIds) {
                $query->whereIn('RentalRoomId2', $roomLookupIds)
                    ->orWhereIn('RentalRoomId1', $roomLookupIds);
            })
            ->get()
            ->map(function (ServiceBill $bill) use ($rooms, $targetRoom, $targetGuestId) {
                $sourceRoom = $rooms->first(fn (BookingRoom $room) => $this->serviceBillBelongsToRoom($bill, $room));
                if (!$sourceRoom) return null;

                $billGuestId = $bill->CustomerId2 ?: $bill->CustomerId1;
                if ($targetRoom
                    && $targetGuestId
                    && (string) $sourceRoom->id === (string) $targetRoom->id
                    && $billGuestId
                    && (string) $billGuestId === (string) $targetGuestId) {
                    return null;
                }

                $serviceGuest = $billGuestId
                    ? $sourceRoom->guests->firstWhere('guest_id', (string) $billGuestId)
                    : null;
                $guest = optional($serviceGuest?->guest)->full_name
                    ?: optional($sourceRoom->guests->firstWhere('is_primary', 1)?->guest)->full_name
                    ?: $bill->Guest;

                return [
                    'bill_id' => $bill->Ma,
                    'category' => strtoupper(trim((string) ($bill->ServiceId ?: 'DV'))),
                    'booking_code' => $sourceRoom->booking?->booking_code ?: $sourceRoom->booking_id,
                    'guest_id' => $billGuestId,
                    'guest_name' => $guest,
                    'room_number' => $sourceRoom->room_number,
                    'amount' => (float) $bill->Amount,
                    'description' => $bill->DescriptionServive,
                    'source_room_id' => $sourceRoom->id,
                ];
            })
            ->filter()
            ->values();

        $items = $items->concat($directRoomBills)->unique('bill_id')->values();

        // A bill already collected to Master has no booking_room_services row by design.
        // Keep it transferable to another room in the same booking.
        if ($targetRoom) {
            $masterItems = ServiceBill::where('RegisterID2', $booking->id)
                ->whereNull('RentalRoomId2')
                ->whereNull('PaymentId')
                ->where('Status', 1)
                ->where('Edit', 0)
                ->get()
                ->map(fn (ServiceBill $bill) => [
                    'bill_id' => $bill->Ma,
                    'category' => strtoupper(trim((string) ($bill->ServiceId ?: 'DV'))),
                    'booking_code' => $booking->booking_code ?: $booking->id,
                    'guest_name' => $bill->Guest ?: $booking->booking_name,
                    'room_number' => 'Master',
                    'amount' => (float) $bill->Amount,
                    'description' => $bill->DescriptionServive,
                    'source_room_id' => null,
                ]);
            $items = $items->concat($masterItems)->unique('bill_id')->values();
        }

        $categoryCodes = $items->pluck('category')->filter()->unique()->values();
        $catalogServices = HotelService::with([
            'departments' => fn ($query) => $query->where('departments.code', 'FO'),
        ])
            ->whereIn('code', $categoryCodes)
            ->get()
            ->keyBy(fn (HotelService $service) => strtoupper((string) $service->code));

        $items = $items->map(function (array $item) use ($catalogServices) {
            $category = strtoupper(trim((string) ($item['category'] ?: 'DV')));
            $catalogService = $catalogServices->get($category);
            $departmentDescription = trim((string) ($catalogService?->departments->first()?->pivot?->description ?? ''));

            $item['category'] = $category;
            $item['category_label'] = $departmentDescription
                ?: trim((string) ($catalogService?->name ?: $category));

            return $item;
        })->values();

        return response()->json(['success' => true, 'data' => $items]);
    }

    public function quickTransfer(Request $request, $roomId)
    {
        $request->validate([
            'bill_ids' => 'required|array|min:1',
            'bill_ids.*' => 'integer',
            'target_guest_id' => 'nullable|string|exists:guests,id',
        ]);
        $isMaster = str_starts_with((string) $roomId, 'master-');
        $targetRoom = $isMaster ? null : BookingRoom::with('guests.guest', 'booking')->findOrFail($roomId);
        $targetBooking = $isMaster ? Booking::findOrFail((int) substr((string) $roomId, 7)) : $targetRoom->booking;
        if (!$isMaster && !in_array((int) $targetRoom->status, [BookingRoom::STATUS_BOOKED, BookingRoom::STATUS_CHECKED_IN], true)) abort(422, 'Phòng nhận phải ở trạng thái Reservation hoặc Inhouse.');
        $targetGuest = null;
        if ($targetRoom) {
            $targetGuest = $request->filled('target_guest_id')
                ? $targetRoom->guests->firstWhere('guest_id', (string) $request->target_guest_id)
                : $targetRoom->guests->firstWhere('is_primary', 1);

            if ($request->filled('target_guest_id') && !$targetGuest) {
                abort(422, 'Khách nhận không thuộc phòng đã chọn.');
            }
        }

        $logBills = ServiceBill::whereIn('Ma', array_unique($request->bill_ids))->get()->map(fn ($bill) => $this->billLogInfo($bill))->all();

        DB::transaction(function () use ($request, $targetRoom, $targetBooking, $targetGuest) {
            foreach (array_unique($request->bill_ids) as $billId) {
                $bill = ServiceBill::lockForUpdate()->findOrFail($billId);
                if ($bill->PaymentId !== null || (int) $bill->Status !== 1 || (int) $bill->Edit === 1) abort(422, 'Chỉ được chuyển bill chưa thanh toán.');
                $isMasterSource = (int) $bill->RegisterID2 === (int) $targetBooking->id && empty($bill->RentalRoomId2);
                $sourceRoomId = $bill->RentalRoomId2 ?: $bill->RentalRoomId1;
                $sourceRoom = $isMasterSource ? null : BookingRoom::where('id', $sourceRoomId)->where('booking_id', $targetBooking->id)->lockForUpdate()->first();
                if ($sourceRoom && !$this->serviceBillBelongsToRoom($bill, $sourceRoom)) $sourceRoom = null;
                $sameRoomGuestTransfer = false;
                if (!$isMasterSource && $sourceRoom && $targetRoom && $sourceRoom->id === $targetRoom->id && $targetGuest) {
                    $sameRoomGuestTransfer = true;
                }
                if (!$isMasterSource && (!$sourceRoom || (!$sameRoomGuestTransfer && $targetRoom && $sourceRoom->id === $targetRoom->id) || !in_array((int) $sourceRoom->status, [0, 1], true))) abort(422, 'Bill phải thuộc một phòng Reservation/Inhouse khác trong cùng booking.');
                if ($isMasterSource && !$targetRoom) abort(422, 'Bill đang ở Master; hãy chọn một phòng nhận dịch vụ.');
                $services = $sourceRoom
                    ? BookingRoomService::where('booking_room_id', $sourceRoom->id)->where('service_bill_id', $bill->Ma)->lockForUpdate()->get()
                    : collect();
                $billGuestId = $bill->CustomerId2 ?: $bill->CustomerId1;
                if ($sameRoomGuestTransfer && $billGuestId && (string) $billGuestId === (string) $targetGuest->guest_id) {
                    abort(422, 'Không được chuyển dịch vụ của chính khách đang nhận bill.');
                }
                if ($sameRoomGuestTransfer && $services->contains(fn ($service) => (string) $service->guest_id === (string) $targetGuest->guest_id)) {
                    abort(422, 'Không được chuyển dịch vụ của chính khách đang nhận bill.');
                }

                $originCreatedAt = $bill->CreatedDate ?: $bill->created_at;
                $positive = $bill->replicate();
                $positive->RegisterID2 = $targetRoom ? null : $targetBooking->id; $positive->RentalRoomId2 = $targetRoom?->id; $positive->CustomerId2 = $targetGuest?->guest_id;
                $positive->CompanyId2 = $targetBooking->company_id; $positive->Guest = $targetGuest?->guest?->full_name ?: $targetBooking->booking_name;
                $sourceLocation = $sourceRoom ? 'R_' . ($sourceRoom->room_number ?: $sourceRoom->id) : 'BK_' . $targetBooking->id;
                $targetLocation = $targetRoom ? 'R_' . ($targetRoom->room_number ?: $targetRoom->id) : 'BK_' . $targetBooking->id;
                $rawDesc = trim(($bill->DescriptionServive ?: $bill->ServiceId) . ' (' . $sourceLocation . '=>' . $targetLocation . ')');
                if (mb_strlen($rawDesc) > 950) {
                    $rawDesc = mb_substr($rawDesc, 0, 950);
                }
                $positive->Folio = '1'; $positive->DescriptionServive = $rawDesc;
                $positive->Edit = 0; $positive->Status = 1; $positive->Pack1 = null; $positive->UpdatedDate = now(); $positive->save();
                $negative = $bill->replicate();
                $this->negateMirroredBillAmounts($bill, $negative);
                $negative->Edit = 1;
                $negative->Status = 4;
                $negative->Pack1 = (string) $positive->Ma;
                $this->stampReversalLineAtSystemDate($negative);
                $negative->save();
                $bill->Edit = 1; $bill->Status = 4; $bill->UpdatedDate = now(); $bill->save();
                $this->relinkHousekeepingBillsAfterTransfer((int) $bill->Ma, (int) $positive->Ma);
                $details = ServiceBillDetail::where('BillServiceId', $bill->Ma)->get();
                foreach ($details as $detail) { $p = $detail->replicate(); $p->BillServiceId = $positive->Ma; $p->save(); $n = $detail->replicate(); $n->BillServiceId = $negative->Ma; $this->negateMirroredDetailAmounts($detail, $n); $n->save(); }
                $services->each(function (BookingRoomService $service) use ($targetRoom, $targetGuest, $positive) { $copy = $service->replicate(); $service->delete(); if (!$targetRoom) return; $copy->booking_room_id = $targetRoom->id; $copy->guest_id = $targetGuest?->guest_id; $copy->service_bill_id = $positive->Ma; $copy->folio = 1; $copy->note = mb_substr((string)$positive->DescriptionServive, 0, 950); $copy->service_name = mb_substr((string)($service->service_name ?: $positive->DescriptionServive), 0, 950); $copy->posted_at = $service->posted_at; $copy->created_at = $service->created_at; $copy->deleted_at = null; $copy->save(); });

                if ($services->isEmpty() && $targetRoom) {
                    $quantity = max((float) ($positive->Quantity ?: 1), 1);
                    $targetService = new BookingRoomService([
                        'booking_room_id' => $targetRoom->id,
                        'guest_id' => $targetGuest?->guest_id,
                        'service_bill_id' => $positive->Ma,
                        'service_bill_detail_no' => null,
                        'service_code' => $positive->ServiceId ?: ($positive->Outlet ?: 'DV'),
                        'service_name' => mb_substr((string) ($positive->DescriptionServive ?: $positive->ServiceId), 0, 950),
                        'service_date' => $positive->Date,
                        'quantity' => $quantity,
                        'rate' => (float) $positive->Amount / $quantity,
                        'total_amount' => (float) $positive->Amount,
                        'department' => $positive->DepartmentId,
                        'note' => mb_substr((string) $positive->DescriptionServive, 0, 950),
                        'tax' => $positive->Tax,
                        'service_charge' => $positive->ServiceCharge,
                        'unit' => $positive->Currency ?: 'VND',
                        'folio' => 1,
                        'is_room' => strtoupper((string) $positive->ServiceId) === BookingRoomService::CODE_ROOM ? 1 : 0,
                        'is_posted' => 1,
                        'posted_at' => $originCreatedAt,
                        'created_by' => Auth::user()?->username ?: 'system',
                        'updated_by' => Auth::user()?->username ?: 'system',
                    ]);
                    $targetService->preserveTotalAmount = true;
                    $targetService->created_at = $originCreatedAt;
                    $targetService->save();
                }

            }

        });
        try {
            // Dòng 57: "* Tập hợp các bill - Broken/Phí Hư Hỏng - 60,000 từ phòng 412, ... tới BK 9 - Walkin Guest"
            $code = \App\Services\ActivityLogService::bookingCode($targetBooking->id);
            $parts = collect($logBills)->map(fn ($info) => "- {$info['description']} - " . \App\Services\ActivityLogService::money($info['amount'])
                . ' từ ' . ($info['room'] ? 'phòng ' . (BookingRoom::whereKey($info['room'])->value('room_number') ?: $info['room']) : 'BK ' . $info['booking']))->implode(', ');
            $target = $targetRoom ? 'phòng ' . ($targetRoom->room_number ?: $targetRoom->id) . " ({$targetRoom->id})" : "BK {$targetBooking->id} - {$targetBooking->booking_name}";
            \App\Services\ActivityLogService::record('Modify', "* Tập hợp các bill {$parts} tới {$target}", [
                'screen' => \App\Support\ActivityScreen::CHECKOUT,
                'booking_code' => $code,
                'room_code' => $targetRoom?->id,
                'target_type' => 'ServiceBill',
                'target_label' => $code,
            ], $request);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Log quick transfer error: ' . $e->getMessage());
        }

        return response()->json(['success' => true, 'message' => 'Đã tập hợp dịch vụ về phòng đã chọn.']);
    }

    public function transferFolio(Request $request, $roomId)
    {
        if ($request->has('folio') && !$request->has('target_booking_id')) {
            if (str_starts_with((string) $roomId, 'master-')) {
                $validated = $request->validate([
                    'service_bill_ids' => 'required|array|min:1',
                    'service_bill_ids.*' => 'integer',
                    'folio' => 'required|integer|between:1,3',
                ]);
                $bookingId = (int) substr((string) $roomId, 7);
                // Dòng 476: bill Master đã thanh toán vẫn đổi folio được; chỉ chặn bill đã xóa / đã chuyển đi.
                $bills = ServiceBill::whereIn('Ma', array_unique($validated['service_bill_ids']))
                    ->where('RegisterID2', $bookingId)->whereNull('RentalRoomId2')
                    ->where('Edit', 0)->whereNotIn('Status', [3, 4])->get();
                if ($bills->count() !== count(array_unique($validated['service_bill_ids']))) {
                    abort(422, 'Có bill Master không hợp lệ, đã xóa hoặc đã chuyển đi.');
                }
                ServiceBill::whereIn('Ma', $bills->pluck('Ma'))->update(['Folio' => (string) $validated['folio']]);
                // Task 570: cập nhật hàng loạt không phát sự kiện model, báo tay để Hóa đơn ở máy khác tải lại.
                event(new \App\Events\ReservationUpdated($bookingId, 'updated', 'Service bill folio updated'));
                $items = $bills->map(fn ($bill) => $bill->DescriptionServive . ' - ' . \App\Services\ActivityLogService::money($bill->Amount))->implode(', ');
                $this->logMasterBill('Modify', "* Chuyển bill - ( {$items}) mã đăng ký " . \App\Services\ActivityLogService::bookingCode($bookingId)
                    . " - Master sang folio {$validated['folio']}", $bookingId, null, $request);
                return response()->json(['success' => true, 'message' => 'Đã chuyển dịch vụ Master sang Folio mới.']);
            }
            $validated = $request->validate([
                'service_ids'   => 'required_without:service_bill_ids|array|min:1',
                'service_ids.*' => 'integer',
                // Bill thuần trên Hóa đơn (không có dòng booking_room_services, vd bill chuyển từ phòng khác sang).
                'service_bill_ids'   => 'required_without:service_ids|array|min:1',
                'service_bill_ids.*' => 'integer',
                'folio'         => 'required|integer|between:1,3',
            ]);
            $validated['service_ids'] = $validated['service_ids'] ?? [];
            $room = BookingRoom::find($roomId) ?? BookingRoom::where('booking_id', $roomId)->first();
            if (!$room) {
                abort(404, 'Không tìm thấy phòng.');
            }

            DB::transaction(function () use ($validated, $room) {
                $serviceIds = array_values(array_unique(array_map('intval', $validated['service_ids'])));
                $directBillIds = array_values(array_unique(array_map('intval', $validated['service_bill_ids'] ?? [])));

                // Chỉ cho phép cập nhật dòng dịch vụ thuộc phòng đang thao tác.
                $services = $serviceIds === [] ? collect() : BookingRoomService::where('booking_room_id', $room->id)
                    ->whereIn('id', $serviceIds)
                    ->lockForUpdate()
                    ->get();

                if ($services->count() !== count($serviceIds)) {
                    abort(422, 'Có dịch vụ không thuộc phòng đang chọn.');
                }

                // Bill thuần: phải đang thuộc phòng này (RentalRoomId2, hoặc bill gốc chưa chuyển đi).
                if ($directBillIds !== []) {
                    $directBills = ServiceBill::whereIn('Ma', $directBillIds)
                        ->where('Edit', 0)
                        ->where(function ($query) use ($room) {
                            $query->where('RentalRoomId2', $room->id)
                                ->orWhere(function ($origin) use ($room) {
                                    $origin->where('RentalRoomId1', $room->id)
                                        ->where(fn ($q) => $q->whereNull('RentalRoomId2')->orWhere('RentalRoomId2', ''))
                                        ->where(fn ($q) => $q->whereNull('RegisterID2')->orWhere('RegisterID2', 0));
                                });
                        })
                        ->lockForUpdate()
                        ->get();
                    if ($directBills->count() !== count($directBillIds)) {
                        abort(422, 'Có dịch vụ không thuộc phòng đang chọn.');
                    }
                }

                $billIdsFromServices = $services->pluck('service_bill_id')->filter()
                    ->merge($directBillIds)->unique()->values();
                // Dòng 476 (note 28/11): bill đã thanh toán vẫn được đổi folio (chia folio để in bill);
                // chỉ chặn bill đã xóa / đã chuyển đi (Edit = 1, Status 3/4).
                $hasClosedBill = $billIdsFromServices->isNotEmpty()
                    && ServiceBill::whereIn('Ma', $billIdsFromServices)
                        ->where(function ($query) {
                            $query->where('Edit', 1)->orWhereIn('Status', [3, 4]);
                        })
                        ->exists();
                $hasClosedHousekeepingBill = $billIdsFromServices->isNotEmpty()
                    && HousekeepingServiceBill::whereIn('BillServiceId', $billIdsFromServices)
                        ->where('BillEdit', 1)
                        ->exists();
                if ($hasClosedBill || $hasClosedHousekeepingBill) {
                    abort(422, 'Không thể chuyển folio dịch vụ đã xóa hoặc đã chuyển đi.');
                }

                $services->each(function (BookingRoomService $service) use ($validated) {
                    $service->folio = $validated['folio'];
                    $service->save();
                });

                // Chỉ cập nhật ServiceBill được liên kết từ các dòng dịch vụ đã xác thực.
                if ($billIdsFromServices->isNotEmpty()) {
                    ServiceBill::whereIn('Ma', $billIdsFromServices)
                        ->update(['Folio' => (string) $validated['folio']]);
                }
                // Dòng 476: đổi theo mã bill thì dòng mirror cùng bill của phòng này cũng đổi folio cho đồng bộ.
                if ($directBillIds !== []) {
                    BookingRoomService::where('booking_room_id', $room->id)
                        ->whereIn('service_bill_id', $directBillIds)
                        ->update(['folio' => $validated['folio']]);
                }
                // Task 570: cập nhật hàng loạt không phát sự kiện model, báo tay để Hóa đơn ở máy khác tải lại.
                if ($billIdsFromServices->isNotEmpty() && $room->booking_id) {
                    event(new \App\Events\ReservationUpdated($room->booking_id, 'updated', 'Service bill folio updated'));
                }
            });

            try {
                $code = \App\Services\ActivityLogService::bookingCode($room->booking_id);
                $items = BookingRoomService::whereIn('id', $validated['service_ids'])->get()
                    ->map(fn ($svc) => ($svc->service_name ?: $svc->service_code) . ' - ' . \App\Services\ActivityLogService::money($svc->total_amount))
                    ->merge(ServiceBill::whereIn('Ma', $validated['service_bill_ids'] ?? [])->get()
                        ->map(fn ($bill) => ($bill->DescriptionServive ?: $bill->ServiceId) . ' - ' . \App\Services\ActivityLogService::money($bill->Amount)))
                    ->implode(', ');
                \App\Services\ActivityLogService::record('Modify', "* Chuyển bill - ( {$items}) mã đăng ký {$code} - phòng: " . ($room->room_number ?: $room->id) . " sang folio {$validated['folio']}", [
                    'screen' => \App\Support\ActivityScreen::CHECKOUT,
                    'booking_code' => $code,
                    'room_code' => $room->id,
                    'target_type' => 'ServiceBill',
                    'target_label' => $code,
                ], $request);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Log folio transfer error: ' . $e->getMessage());
            }

            return response()->json(['success' => true, 'message' => 'Đã chuyển dịch vụ sang Folio mới.']);
        }

        if (str_starts_with((string) $roomId, 'master-')) {
            return $this->transferMasterBillsAcrossBookings($request, $roomId);
        }

        $validated = $request->validate([
            'service_ids'   => 'required_without:service_bill_ids|array|min:1',
            'service_ids.*' => 'integer',
            'service_bill_ids' => 'required_without:service_ids|array|min:1',
            'service_bill_ids.*' => 'integer',
            // Đích là folio phòng ảo (không có booking) thì chỉ cần target_room_id.
            'target_booking_id' => 'required_without:target_room_id|nullable|integer|exists:bookings,id',
            'target_room_id' => 'nullable|string|exists:booking_rooms,id',
            'target_guest_id' => 'nullable|string|exists:guests,id',
        ]);

        $sourceRoom = BookingRoom::findOrFail($roomId);
        $targetBooking = !empty($validated['target_booking_id']) ? Booking::findOrFail($validated['target_booking_id']) : null;
        $targetRoom = !empty($validated['target_room_id'])
            ? ($targetBooking
                ? BookingRoom::where('booking_id', $targetBooking->id)->findOrFail($validated['target_room_id'])
                : BookingRoom::whereNull('booking_id')->findOrFail($validated['target_room_id']))
            : null;
        $transferByBill = isset($validated['service_bill_ids']);
        $requestedIds = array_values(array_unique(array_map(
            'intval',
            $transferByBill ? $validated['service_bill_ids'] : $validated['service_ids']
        )));
        $activeRoomStatuses = [BookingRoom::STATUS_BOOKED, BookingRoom::STATUS_CHECKED_IN];
        if (!in_array((int) $sourceRoom->status, $activeRoomStatuses, true)) {
            abort(422, 'Chỉ được chuyển dịch vụ từ phòng Reservation hoặc Inhouse.');
        }
        if ($targetBooking && !in_array((int) $targetBooking->status, [Booking::STATUS_RESERVATION, Booking::STATUS_CHECKIN], true)) {
            abort(422, 'Chỉ được chuyển dịch vụ đến booking Reservation hoặc Inhouse.');
        }
        if ($targetRoom && !in_array((int) $targetRoom->status, $activeRoomStatuses, true)) {
            abort(422, 'Chỉ được chuyển dịch vụ đến phòng Reservation hoặc Inhouse.');
        }
        $targetGuest = $targetRoom
            ? ($request->target_guest_id ? $targetRoom->guests()->with('guest')->where('guest_id', $request->target_guest_id)->firstOrFail() : $targetRoom->guests()->with('guest')->where('is_primary', 1)->first())
            : null;
        $sourceLocation = 'R_' . ($sourceRoom->room_number ?: $sourceRoom->id);
        $targetLocation = $targetRoom
            ? 'R_' . ($targetRoom->room_number ?: $targetRoom->id)
            : 'BK_' . $targetBooking?->id;

        $logBillIds = $transferByBill
            ? $requestedIds
            : BookingRoomService::whereIn('id', $requestedIds)->pluck('service_bill_id')->filter()->unique()->all();
        $logBills = ServiceBill::whereIn('Ma', $logBillIds)->get()->map(fn ($bill) => $this->billLogInfo($bill))->all();

        DB::transaction(function () use ($validated, $sourceRoom, $targetBooking, $targetRoom, $targetGuest, $sourceLocation, $targetLocation, $transferByBill, $requestedIds) {
            if ($transferByBill) {
                $bills = ServiceBill::whereIn('Ma', $requestedIds)->lockForUpdate()->get()->keyBy('Ma');
                if ($bills->count() !== count($requestedIds)
                    || $bills->contains(fn (ServiceBill $bill) => !$this->serviceBillBelongsToRoom($bill, $sourceRoom))) {
                    abort(422, 'Có bill không thuộc phòng đã chọn.');
                }
                $billIds = $requestedIds;
                // Chuyển theo bill luôn chuyển trọn bill: lấy toàn bộ dòng chi tiết của bill tại server,
                // không phụ thuộc id chi tiết client gửi (có thể đã cũ sau lần chuyển trước → lúc được lúc không).
                $services = BookingRoomService::where('booking_room_id', $sourceRoom->id)
                    ->whereIn('service_bill_id', $billIds)
                    ->lockForUpdate()
                    ->get();
                $servicesByBill = $services->groupBy('service_bill_id');
            } else {
                $services = BookingRoomService::where('booking_room_id', $sourceRoom->id)
                    ->whereIn('id', $requestedIds)->lockForUpdate()->get();
                if ($services->count() !== count($requestedIds)) abort(422, 'Có dịch vụ không thuộc phòng đã chọn.');
                if ($services->contains(fn ($service) => !$service->service_bill_id)) abort(422, 'Dịch vụ chưa có liên kết bill để thực hiện chuyển.');
                $servicesByBill = $services->groupBy('service_bill_id');
                $billIds = $servicesByBill->keys()->all();
                $bills = collect();
            }

            foreach ($billIds as $serviceBillId) {
                $billServices = $servicesByBill->get($serviceBillId, collect());
                $bill = $bills->get($serviceBillId) ?: ServiceBill::whereKey($serviceBillId)->lockForUpdate()->firstOrFail();
                if ((int) $sourceRoom->booking_id !== (int) $targetBooking?->id
                    && Carbon::parse($bill->Date)->toDateString() < $this->avService->getSystemDate()->toDateString()
                    && !app(\App\Services\CheckoutRoleConfigService::class)->canTransferPastDateToAnotherBooking(
                        Auth::user(),
                        request()->attributes->get('_branch_id')
                    )) {
                    abort(403, 'Không có quyền chuyển bill ngày cũ sang Booking khác.');
                }
                if ($bill->PaymentId !== null || (int) $bill->Status !== 1 || (int) $bill->Edit === 1) abort(422, 'Chỉ được chuyển dịch vụ chưa thanh toán.');
                // Task 566: bill chính đã được kiểm tra chưa thanh toán ở trên; bản sao buồng phòng chỉ chặn khi đã hủy/sửa (BillEdit),
                // không dựa vào Status vì có thể bị ghi lệch.
                $hasPaidHousekeepingBill = HousekeepingServiceBill::where('BillServiceId', $bill->Ma)
                    ->where('BillEdit', 1)
                    ->exists();
                if ($hasPaidHousekeepingBill) abort(422, 'Cannot transfer a paid service.');

                $allBillServices = BookingRoomService::where('booking_room_id', $sourceRoom->id)
                    ->where('service_bill_id', $bill->Ma)->lockForUpdate()->get();
                if ($allBillServices->count() !== $billServices->count()) abort(422, 'Phải chọn toàn bộ chi tiết của cùng một hóa đơn dịch vụ để chuyển.');

                $positive = $bill->replicate();
                $positive->RegisterID2 = $targetRoom ? null : $targetBooking->id;
                $positive->RentalRoomId2 = $targetRoom?->id;
                $positive->CustomerId2 = $targetGuest?->guest_id;
                $positive->CompanyId2 = $targetBooking?->company_id;
                $positive->Guest = $targetGuest?->guest?->full_name ?: ($targetBooking?->booking_name ?: $targetRoom?->guests()->with('guest')->first()?->guest?->full_name);
                $rawDesc = trim(($bill->DescriptionServive ?: $bill->ServiceId) . " ({$sourceLocation}=>{$targetLocation})");
                if (mb_strlen($rawDesc) > 950) {
                    $rawDesc = mb_substr($rawDesc, 0, 950);
                }
                $positive->DescriptionServive = $rawDesc;
                if ($targetRoom) $positive->Folio = '1';
                $positive->Edit = 0;
                $positive->Status = 1;
                $positive->Pack1 = null;
                $positive->UpdatedDate = now();
                $positive->save();

                $negative = $bill->replicate();
                $this->negateMirroredBillAmounts($bill, $negative);
                $negative->Edit = 1;
                $negative->Status = 4;
                $negative->Pack1 = (string) $positive->Ma;
                $this->stampReversalLineAtSystemDate($negative);
                $negative->save();

                $bill->Edit = 1;
                $bill->Status = 4;
                $bill->UpdatedDate = now();
                $bill->save();
                $this->relinkHousekeepingBillsAfterTransfer((int) $bill->Ma, (int) $positive->Ma);

                foreach (ServiceBillDetail::where('BillServiceId', $bill->Ma)->get() as $detail) {
                    $positiveDetail = $detail->replicate();
                    $positiveDetail->BillServiceId = $positive->Ma;
                    $positiveDetail->save();
                    $negativeDetail = $detail->replicate();
                    $negativeDetail->BillServiceId = $negative->Ma;
                    $this->negateMirroredDetailAmounts($detail, $negativeDetail);
                    $negativeDetail->save();
                }

                $billServices->each(function (BookingRoomService $service) use ($targetRoom, $targetGuest, $positive) {
                    $targetService = $service->replicate();
                    $service->delete();
                    if (!$targetRoom) return;
                    $targetService->booking_room_id = $targetRoom->id;
                    $targetService->guest_id = $targetGuest?->guest_id;
                    $targetService->service_bill_id = $positive->Ma;
                    $targetService->note = mb_substr((string)$positive->DescriptionServive, 0, 950);
                    $targetService->service_name = mb_substr((string)($service->service_name ?: $positive->DescriptionServive), 0, 950);
                    $targetService->folio = 1;
                    $targetService->posted_at = $service->posted_at;
                    $targetService->created_at = $service->created_at;
                    $targetService->deleted_at = null;
                    $targetService->save();
                });
            }
        });

        try {
            // Dòng 56: "* Chuyển bill - ( Key card - 125,000) từ mã đăng ký GAL9 - phòng: 105 đến mã đăng ký GAL27 - phòng: 102"
            $fromCode = \App\Services\ActivityLogService::bookingCode($sourceRoom->booking_id);
            $toCode = \App\Services\ActivityLogService::bookingCode($targetBooking?->id);
            $items = collect($logBills)->map(fn ($info) => "{$info['description']} - " . \App\Services\ActivityLogService::money($info['amount']))->implode(', ');
            $desc = "* Chuyển bill - ( {$items}) từ mã đăng ký {$fromCode} - phòng: " . ($sourceRoom->room_number ?: $sourceRoom->id)
                . ' đến ' . ($toCode ? "mã đăng ký {$toCode}" : 'folio phòng ảo')
                . ($targetRoom ? ' - phòng: ' . ($targetRoom->room_number ?: $targetRoom->id) : ' - Master');
            \App\Services\ActivityLogService::record('Modify', $desc, [
                'screen' => \App\Support\ActivityScreen::CHECKOUT,
                'booking_code' => $fromCode,
                'room_code' => array_filter([$sourceRoom->id, $targetRoom?->id]),
                'target_type' => 'ServiceBill',
                'target_label' => $fromCode,
            ], $request);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Log bill transfer error: ' . $e->getMessage());
        }

        return response()->json([
            'success' => true,
            'message' => 'Đã chuyển dịch vụ thành công.',
        ]);
    }

    private function transferMasterBillsAcrossBookings(Request $request, string $roomId)
    {
        $validated = $request->validate([
            'service_bill_ids' => 'required|array|min:1',
            'service_bill_ids.*' => 'integer',
            'target_booking_id' => 'required|integer|exists:bookings,id',
            'target_room_id' => 'nullable|string|exists:booking_rooms,id',
            'target_guest_id' => 'nullable|string|exists:guests,id',
        ]);

        $sourceBookingId = (int) substr($roomId, 7);
        $sourceBooking = Booking::findOrFail($sourceBookingId);
        $targetBooking = Booking::findOrFail($validated['target_booking_id']);
        if ((int) $sourceBooking->id === (int) $targetBooking->id) {
            abort(422, 'Booking nguồn và đích phải khác nhau khi chuyển Master liên booking.');
        }

        $activeBookingStatuses = [Booking::STATUS_RESERVATION, Booking::STATUS_CHECKIN];
        if (!in_array((int) $sourceBooking->status, $activeBookingStatuses, true)) {
            abort(422, 'Chỉ được chuyển dịch vụ từ booking Reservation hoặc Inhouse.');
        }
        if (!in_array((int) $targetBooking->status, $activeBookingStatuses, true)) {
            abort(422, 'Chỉ được chuyển dịch vụ đến booking Reservation hoặc Inhouse.');
        }

        $targetRoom = !empty($validated['target_room_id'])
            ? BookingRoom::with('guests.guest')
                ->where('booking_id', $targetBooking->id)
                ->findOrFail($validated['target_room_id'])
            : null;
        if ($targetRoom && !in_array((int) $targetRoom->status, [BookingRoom::STATUS_BOOKED, BookingRoom::STATUS_CHECKED_IN], true)) {
            abort(422, 'Chỉ được chuyển dịch vụ đến phòng Reservation hoặc Inhouse.');
        }

        $targetGuest = null;
        if ($targetRoom) {
            $targetGuest = $request->filled('target_guest_id')
                ? $targetRoom->guests->firstWhere('guest_id', (string) $request->target_guest_id)
                : $targetRoom->guests->firstWhere('is_primary', 1);
            if ($request->filled('target_guest_id') && !$targetGuest) {
                abort(422, 'Khách nhận không thuộc phòng đã chọn.');
            }
        }

        $billIds = array_values(array_unique(array_map('intval', $validated['service_bill_ids'])));
        $hasValue = static fn ($value): bool => $value !== null && trim((string) $value) !== '' && (string) $value !== '0';
        $sourceLocation = 'BK_' . $sourceBooking->id;
        $targetLocation = $targetRoom
            ? 'R_' . ($targetRoom->room_number ?: $targetRoom->id)
            : 'BK_' . $targetBooking->id;
        $logBills = ServiceBill::whereIn('Ma', $billIds)->get()->map(fn ($bill) => $this->billLogInfo($bill))->all();

        DB::transaction(function () use (
            $billIds,
            $sourceBooking,
            $targetBooking,
            $targetRoom,
            $targetGuest,
            $sourceLocation,
            $targetLocation,
            $hasValue
        ) {
            foreach ($billIds as $billId) {
                $bill = ServiceBill::lockForUpdate()->findOrFail($billId);
                $isCurrentMasterOwner = $hasValue($bill->RegisterID2)
                    && (int) $bill->RegisterID2 === (int) $sourceBooking->id
                    && !$hasValue($bill->RentalRoomId2)
                    && !$hasValue($bill->CustomerId2);
                $isOriginalMasterBill = !$hasValue($bill->RegisterID2)
                    && (int) $bill->RegisterId1 === (int) $sourceBooking->id
                    && !$hasValue($bill->RentalRoomId1);
                if (!$isCurrentMasterOwner && !$isOriginalMasterBill) {
                    abort(422, 'Có bill không thuộc Master của booking nguồn.');
                }
                if ($bill->PaymentId !== null || (int) $bill->Status !== 1 || (int) $bill->Edit === 1) {
                    abort(422, 'Chỉ được chuyển bill Master chưa thanh toán.');
                }
                if (Carbon::parse($bill->Date)->toDateString() < $this->avService->getSystemDate()->toDateString()
                    && !app(\App\Services\CheckoutRoleConfigService::class)->canTransferPastDateToAnotherBooking(
                        Auth::user(),
                        request()->attributes->get('_branch_id')
                    )) {
                    abort(403, 'Không có quyền chuyển bill ngày cũ sang Booking khác.');
                }

                $hasPaidHousekeepingBill = HousekeepingServiceBill::where('BillServiceId', $bill->Ma)
                    ->where('BillEdit', 1)
                    ->exists();
                if ($hasPaidHousekeepingBill) {
                    abort(422, 'Không thể chuyển dịch vụ đã thanh toán, hủy hoặc đã chỉnh sửa.');
                }

                $originCreatedAt = $bill->CreatedDate ?: $bill->created_at;
                $positive = $bill->replicate();
                $positive->RegisterID2 = $targetRoom ? null : $targetBooking->id;
                $positive->RentalRoomId2 = $targetRoom?->id;
                $positive->CustomerId2 = $targetGuest?->guest_id;
                $positive->CompanyId2 = $targetBooking->company_id;
                $positive->Guest = $targetGuest?->guest?->full_name ?: $targetBooking->booking_name;
                $rawDescription = trim(($bill->DescriptionServive ?: $bill->ServiceId) . " ({$sourceLocation}=>{$targetLocation})");
                $positive->DescriptionServive = mb_strlen($rawDescription) > 950
                    ? mb_substr($rawDescription, 0, 950)
                    : $rawDescription;
                if ($targetRoom) {
                    $positive->Folio = '1';
                }
                $positive->Edit = 0;
                $positive->Status = 1;
                $positive->Pack1 = null;
                $positive->UpdatedDate = now();
                $positive->save();

                $negative = $bill->replicate();
                $this->negateMirroredBillAmounts($bill, $negative);
                $negative->Edit = 1;
                $negative->Status = 4;
                $negative->Pack1 = (string) $positive->Ma;
                $this->stampReversalLineAtSystemDate($negative);
                $negative->save();

                $bill->Edit = 1;
                $bill->Status = 4;
                $bill->UpdatedDate = now();
                $bill->save();
                $this->relinkHousekeepingBillsAfterTransfer((int) $bill->Ma, (int) $positive->Ma);

                foreach (ServiceBillDetail::where('BillServiceId', $bill->Ma)->lockForUpdate()->get() as $detail) {
                    $positiveDetail = $detail->replicate();
                    $positiveDetail->BillServiceId = $positive->Ma;
                    $positiveDetail->save();

                    $negativeDetail = $detail->replicate();
                    $negativeDetail->BillServiceId = $negative->Ma;
                    $this->negateMirroredDetailAmounts($detail, $negativeDetail);
                    $negativeDetail->save();
                }

                if ($targetRoom) {
                    $quantity = max((float) ($positive->Quantity ?: 1), 1);
                    $roomService = new BookingRoomService([
                        'booking_room_id' => $targetRoom->id,
                        'guest_id' => $targetGuest?->guest_id,
                        'service_bill_id' => $positive->Ma,
                        'service_bill_detail_no' => null,
                        'service_code' => $positive->ServiceId ?: ($positive->Outlet ?: 'DV'),
                        'service_name' => mb_substr((string) ($positive->DescriptionServive ?: $positive->ServiceId), 0, 950),
                        'service_date' => $positive->Date,
                        'quantity' => $quantity,
                        'rate' => (float) $positive->Amount / $quantity,
                        'total_amount' => (float) $positive->Amount,
                        'department' => $positive->DepartmentId,
                        'note' => mb_substr((string) $positive->DescriptionServive, 0, 950),
                        'tax' => $positive->Tax,
                        'service_charge' => $positive->ServiceCharge,
                        'unit' => $positive->Currency ?: 'VND',
                        'folio' => 1,
                        'is_room' => strtoupper((string) $positive->ServiceId) === BookingRoomService::CODE_ROOM ? 1 : 0,
                        'is_posted' => 1,
                        'posted_at' => $originCreatedAt,
                        'created_by' => Auth::user()?->username ?: 'system',
                        'updated_by' => Auth::user()?->username ?: 'system',
                    ]);
                    $roomService->preserveTotalAmount = true;
                    $roomService->created_at = $originCreatedAt;
                    $roomService->save();
                }
            }
        });

        // Dòng 56 (dòng Master): "* Chuyển bill - ( X - 125,000) từ mã đăng ký GAL9 - Master đến mã đăng ký GAL27 - phòng: 102"
        $items = collect($logBills)->map(fn ($info) => "{$info['description']} - " . \App\Services\ActivityLogService::money($info['amount']))->implode(', ');
        $this->logMasterBill('Modify', "* Chuyển bill - ( {$items}) từ mã đăng ký " . \App\Services\ActivityLogService::bookingCode($sourceBooking->id)
            . ' - Master đến mã đăng ký ' . \App\Services\ActivityLogService::bookingCode($targetBooking->id)
            . ($targetRoom ? ' - phòng: ' . ($targetRoom->room_number ?: $targetRoom->id) : ' - Master'), $sourceBooking->id, $targetRoom?->id, $request);

        return response()->json([
            'success' => true,
            'message' => 'Đã chuyển dịch vụ Master sang Booking nhận.',
        ]);
    }

    /** Lịch sử thao tác cho bill ở dòng Master (cột Mã phòng để trống trừ khi chuyển xuống phòng). */
    /** Tách một bill không có dòng booking_room_services (bill Master hoặc bill gắn thẳng vào phòng) theo số tiền. */
    private function splitWholeBillByAmount(ServiceBill $bill, float $amount, int $folio, string $notAllowedMessage): ServiceBill
    {
        if ($bill->PaymentId !== null || $bill->VatId !== null || (int) $bill->Status !== 1 || (int) $bill->Edit === 1) abort(422, $notAllowedMessage);
        $total = round((float) $bill->Amount, 2); $target = round($amount, 2);
        if ($target <= 0 || $target >= $total) abort(422, 'Số tiền tách phải lớn hơn 0 và nhỏ hơn tổng tiền bill.');
        $source = round($total - $target, 2); $now = now();
        $split = $bill->replicate(); $split->Amount = $target; $split->Folio = (string) $folio; $split->UpdatedDate = $now; $split->save();
        $bill->Amount = $source; $bill->UpdatedDate = $now; $bill->save();
        $details = ServiceBillDetail::where('BillServiceId', $bill->Ma)->lockForUpdate()->get();
        $allocated = 0;
        foreach ($details as $index => $detail) {
            $lineTotal = (float) $detail->Amount;
            $lineTarget = $index === $details->count() - 1 ? round($target - $allocated, 2) : round($target * ($lineTotal / ($total ?: 1)), 2);
            $allocated += $lineTarget;
            $this->splitBillDetailByAmount($detail, $split->Ma, $lineTarget);
        }
        return $split;
    }

    /**
     * Task 610: tách một dòng chi tiết theo số tiền; số lượng và các cột tiền/thuế phí chia cùng tỷ lệ, hai phần cộng lại bằng dòng gốc.
     * service_bill_details dùng khóa ghép (BillServiceId, Ma) nên KHÔNG được gọi $detail->save() trên dòng đã có:
     * Eloquent sinh UPDATE không WHERE, ghi đè chi tiết của mọi bill.
     */
    private function splitBillDetailByAmount(ServiceBillDetail $detail, int $splitBillId, float $targetAmount): void
    {
        $total = (float) $detail->Amount;
        $target = ['Amount' => $targetAmount];
        $source = ['Amount' => round($total - $targetAmount, 2)];
        if ($total != 0) {
            foreach (['Quantity', 'ServiceChargeAmount', 'SpecialTaxAmount', 'TaxAmount', 'OriginalAmount', 'DetailBillOriginalAmount',
                'DetailBillServiceChargeAmount', 'DetailBillSpecialTaxAmount', 'DetailBillTaxAmount', 'DetailBillTotalAmount',
                'BillExchangeAmount', 'DiscountAmount', 'IncreaseAmount'] as $column) {
                if ($detail->$column === null) continue;
                $target[$column] = round((float) $detail->$column * $targetAmount / $total, 2);
                $source[$column] = round((float) $detail->$column - $target[$column], 2);
            }
        }

        $detail->replicate()->fill($target + ['BillServiceId' => $splitBillId])->save();
        ServiceBillDetail::where('BillServiceId', $detail->BillServiceId)->where('Ma', $detail->Ma)->update($source);
    }

    /** Dòng 55: "* Dịch vụ X, số tiền: 500,000, tách làm 2, số tiền 1 250,000, folio 1, số tiền 2 250,000, folio 1" */
    private function logSplitBill(?ServiceBill $logBill, Request $request, $bookingId, ?string $roomId): void
    {
        if (! $logBill) return;
        $money = fn ($v) => \App\Services\ActivityLogService::money($v);
        $total = (float) $logBill->Amount;
        $part2 = (float) $request->amount;
        $this->logMasterBill('Modify', "* Dịch vụ {$logBill->DescriptionServive}, số tiền: {$money($total)}, tách làm 2, số tiền 1 {$money($total - $part2)}, folio "
            . ($logBill->Folio ?: 1) . ", số tiền 2 {$money($part2)}, folio {$request->folio}", $bookingId, $roomId, $request);
    }

    private function logMasterBill(string $action, string $description, $bookingId, ?string $roomId, Request $request): void
    {
        try {
            $code = \App\Services\ActivityLogService::bookingCode($bookingId);
            \App\Services\ActivityLogService::record($action, $description, [
                'screen' => \App\Support\ActivityScreen::CHECKOUT,
                'booking_code' => $code,
                'room_code' => $roomId,
                'target_type' => 'ServiceBill',
                'target_label' => $code,
            ], $request);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Log master bill error: ' . $e->getMessage());
        }
    }

    public function splitFolio(Request $request, $roomId)
    {
        if (str_starts_with((string) $roomId, 'master-')) {
            $request->validate([
                'bill_ids' => 'required|array|size:1',
                'bill_ids.*' => 'integer',
                'folio' => 'required|integer|between:1,3',
                'amount' => 'required|numeric|gt:0',
            ]);
            $bookingId = (int) substr((string) $roomId, 7);
            $logBill = ServiceBill::whereKey($request->bill_ids[0])->first();
            $result = DB::transaction(function () use ($request, $bookingId) {
                $bill = ServiceBill::whereKey($request->bill_ids[0])->where('RegisterID2', $bookingId)->whereNull('RentalRoomId2')->lockForUpdate()->firstOrFail();
                return $this->splitWholeBillByAmount($bill, (float) $request->amount, (int) $request->folio, 'Chỉ được tách dịch vụ Master chưa thanh toán và chưa xuất VAT.');
            });
            // Dòng 55 (dòng Master)
            $this->logSplitBill($logBill, $request, $bookingId, null);
            return response()->json(['success' => true, 'message' => 'Đã tách dịch vụ Master theo số tiền thành công.', 'data' => ['service_bill_id' => $result->Ma]]);
        }
        // Bill gắn thẳng vào phòng (vd. bill FO chuyển/tập hợp sang, không có dòng booking_room_services):
        // tách theo bill như Master, trước đây bị báo "Có dịch vụ không thuộc phòng đã chọn".
        if ($request->filled('bill_ids') && ! $request->filled('service_ids')) {
            $request->validate([
                'bill_ids' => 'required|array|size:1',
                'bill_ids.*' => 'integer',
                'folio' => 'required|integer|between:1,3',
                'amount' => 'required|numeric|gt:0',
            ]);
            $room = BookingRoom::findOrFail($roomId);
            $logBill = ServiceBill::whereKey($request->bill_ids[0])->first();
            $result = DB::transaction(function () use ($request, $room) {
                $bill = ServiceBill::whereKey($request->bill_ids[0])->lockForUpdate()->first();
                if (! $bill || ! $this->serviceBillBelongsToRoom($bill, $room)) abort(422, 'Có bill không thuộc phòng đã chọn.');
                if (BookingRoomService::where('booking_room_id', $room->id)->where('service_bill_id', $bill->Ma)->exists()) {
                    abort(422, 'Bill có chi tiết dịch vụ phòng, vui lòng tải lại và chọn dịch vụ để tách.');
                }
                return $this->splitWholeBillByAmount($bill, (float) $request->amount, (int) $request->folio, 'Chỉ được tách dịch vụ chưa thanh toán và chưa xuất VAT.');
            });
            $this->logSplitBill($logBill, $request, $room->booking_id, (string) $room->id);
            return response()->json(['success' => true, 'message' => 'Đã tách dịch vụ theo số tiền thành công.', 'data' => ['service_bill_id' => $result->Ma]]);
        }
        $request->validate([
            'service_ids'   => 'required|array|min:1',
            'service_ids.*' => 'integer',
            'folio'         => 'required|integer|between:1,3',
            'amount'        => 'required|numeric|gt:0',
        ]);

        $room = BookingRoom::findOrFail($roomId);
        $logBill = ServiceBill::whereKey(BookingRoomService::whereIn('id', $request->service_ids)->value('service_bill_id'))->first();
        $result = DB::transaction(function () use ($request, $room) {
            $services = BookingRoomService::where('booking_room_id', $room->id)
                ->whereIn('id', $request->service_ids)
                ->lockForUpdate()
                ->get();

            if ($services->count() !== count(array_unique($request->service_ids))) {
                abort(422, 'Có dịch vụ không thuộc phòng đã chọn.');
            }
            if ($services->contains(fn ($service) => $service->service_code === BookingRoomService::CODE_ROOM)) {
                abort(422, 'Không được tách dịch vụ tiền phòng.');
            }

            $serviceBillIds = $services->pluck('service_bill_id')->filter()->unique()->values();
            if ($serviceBillIds->count() !== 1 || $services->contains(fn ($service) => !$service->service_bill_id)) {
                abort(422, 'Chỉ có thể tách hóa đơn dịch vụ đã được liên kết dữ liệu bill.');
            }

            $serviceBill = ServiceBill::whereKey($serviceBillIds->first())->lockForUpdate()->firstOrFail();
            if ($serviceBill->PaymentId !== null || $serviceBill->VatId !== null || (int) $serviceBill->Status !== 1) {
                abort(422, 'Chỉ được tách dịch vụ chưa thanh toán và chưa xuất VAT.');
            }

            $allBillServices = BookingRoomService::where('booking_room_id', $room->id)
                ->where('service_bill_id', $serviceBill->Ma)
                ->lockForUpdate()
                ->get();
            if ($allBillServices->count() !== $services->count() || $allBillServices->pluck('id')->diff($services->pluck('id'))->isNotEmpty()) {
                abort(422, 'Phải chọn toàn bộ chi tiết của cùng một hóa đơn dịch vụ để tách.');
            }

            $details = ServiceBillDetail::where('BillServiceId', $serviceBill->Ma)->lockForUpdate()->get()->keyBy('Ma');
            if ($details->count() !== $services->count() || $details->contains(fn ($detail) => $detail->VatId !== null)) {
                abort(422, 'Hóa đơn dịch vụ không đủ điều kiện tách hoặc đã xuất VAT.');
            }

            $totalAmount = round((float) $serviceBill->Amount, 2);
            $requestedAmount = round((float) $request->amount, 2);
            if ($requestedAmount <= 0 || $requestedAmount >= $totalAmount) {
                abort(422, 'Số tiền tách phải lớn hơn 0 và nhỏ hơn tổng tiền hóa đơn dịch vụ.');
            }

            $operationTime = now();
            $sourceAmount = round($totalAmount - $requestedAmount, 2);
            $splitBill = $serviceBill->replicate();
            $splitBill->Amount = $requestedAmount;
            $splitBill->Folio = (string) $request->folio;
            $splitBill->UpdatedDate = $operationTime;
            $splitBill->save();

            $serviceBill->Amount = $sourceAmount;
            $serviceBill->UpdatedDate = $operationTime;
            $serviceBill->save();

            $housekeepingBill = HousekeepingServiceBill::where('BillServiceId', $serviceBill->Ma)->lockForUpdate()->first();
            $splitHousekeepingBill = $this->splitHousekeepingBill($housekeepingBill, $splitBill->Ma, $totalAmount, $requestedAmount, $operationTime);

            $allocatedAmount = 0;
            foreach ($services->values() as $index => $service) {
                $originalAmount = round((float) $service->total_amount, 2);
                $targetAmount = $index === $services->count() - 1
                    ? round($requestedAmount - $allocatedAmount, 2)
                    : round($requestedAmount * ($originalAmount / $totalAmount), 2);
                $allocatedAmount += $targetAmount;
                $sourceLineAmount = round($originalAmount - $targetAmount, 2);
                $detail = $details->get($service->service_bill_detail_no);
                if (!$detail) abort(422, 'Thiếu chi tiết hóa đơn dịch vụ để thực hiện tách.');

                $splitService = $this->splitServiceByAmount($service, (int) $request->folio, $targetAmount);
                $splitService->update([
                    'service_bill_id' => $splitBill->Ma,
                    'service_bill_detail_no' => $detail->Ma,
                    'housekeeping_service_bill_id' => $splitHousekeepingBill?->Ma,
                    'housekeeping_service_bill_detail_no' => $service->housekeeping_service_bill_detail_no,
                ]);

                $this->splitBillDetailByAmount($detail, $splitBill->Ma, $targetAmount);

                $this->splitHousekeepingBillDetail($service, $splitHousekeepingBill, $sourceLineAmount, $targetAmount);
            }

            return $splitBill;
        });

        try {
            // Dòng 55: "* Dịch vụ X, số tiền: 250,000, tách làm 2, số tiền 1 125,000, folio 1, số tiền 2 125,000, folio 1"
            if ($logBill) {
                $total = (float) $logBill->Amount;
                $part2 = (float) $request->amount;
                $code = \App\Services\ActivityLogService::bookingCode($room->booking_id);
                $money = fn ($v) => \App\Services\ActivityLogService::money($v);
                \App\Services\ActivityLogService::record('Modify', "* Dịch vụ {$logBill->DescriptionServive}, số tiền: {$money($total)}, tách làm 2, số tiền 1 {$money($total - $part2)}, folio "
                    . ($logBill->Folio ?: 1) . ", số tiền 2 {$money($part2)}, folio {$request->folio}", [
                    'screen' => \App\Support\ActivityScreen::CHECKOUT,
                    'booking_code' => $code,
                    'room_code' => $room->id,
                    'target_type' => 'ServiceBill',
                    'target_id' => $logBill->Ma,
                    'target_label' => $code,
                ], $request);
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Log split bill error: ' . $e->getMessage());
        }

        return response()->json(['success' => true, 'message' => 'Đã tách dịch vụ theo số tiền thành công.', 'data' => ['service_bill_id' => $result->Ma]]);
    }

    protected function splitServiceByAmount(BookingRoomService $service, int $folio, float $targetAmount): BookingRoomService
    {
        $originalAmount = round((float) $service->total_amount, 2);
        $sourceAmount = round($originalAmount - $targetAmount, 2);
        $rate = (float) $service->rate;
        $targetQty = round($targetAmount / $rate, 6);
        $sourceQty = round($sourceAmount / $rate, 6);
        if ($sourceQty <= 0 || $targetQty <= 0) abort(422, 'Không thể tách chính xác số tiền này với số lượng dịch vụ hiện có.');

        $splitService = $service->replicate();
        $splitService->folio = $folio;
        $splitService->quantity = $targetQty;
        $splitService->total_amount = $targetAmount;
        $splitService->preserveTotalAmount = true;
        $splitService->save();

        $service->preserveTotalAmount = true;
        $service->update(['quantity' => $sourceQty, 'total_amount' => $sourceAmount]);

        return $splitService;
    }

    protected function splitHousekeepingBill(?HousekeepingServiceBill $bill, int $splitServiceBillId, float $totalAmount, float $splitAmount, $operationTime): ?HousekeepingServiceBill
    {
        if (!$bill) return null;

        $sourceAmount = round($totalAmount - $splitAmount, 2);
        $splitOriginalAmount = round((float) $bill->BillOriginalAmount * ($splitAmount / $totalAmount), 6);
        $splitDiscountAmount = round((float) $bill->BillDiscountAmount * ($splitAmount / $totalAmount), 6);
        $splitBill = $bill->replicate();
        $splitBill->BillServiceId = $splitServiceBillId;
        $splitBill->BillAmount = $splitAmount;
        $splitBill->BillOriginalAmount = $splitOriginalAmount;
        $splitBill->BillDiscountAmount = $splitDiscountAmount;
        $splitBill->save();

        $bill->BillAmount = $sourceAmount;
        $bill->BillOriginalAmount = round((float) $bill->BillOriginalAmount - $splitOriginalAmount, 6);
        $bill->BillDiscountAmount = round((float) $bill->BillDiscountAmount - $splitDiscountAmount, 6);
        $bill->save();

        return $splitBill;
    }

    protected function splitHousekeepingBillDetail(BookingRoomService $service, ?HousekeepingServiceBill $splitBill, float $sourceAmount, float $splitAmount): void
    {
        if (!$splitBill || !$service->housekeeping_service_bill_id || !$service->housekeeping_service_bill_detail_no) return;

        $detail = HousekeepingServiceBillDetail::where('BillId', $service->housekeeping_service_bill_id)
            ->where('DetailId', $service->housekeeping_service_bill_detail_no)
            ->lockForUpdate()
            ->first();
        if (!$detail) return;

        HousekeepingServiceBillDetail::where('BillId', $service->housekeeping_service_bill_id)
            ->where('DetailId', $service->housekeeping_service_bill_detail_no)
            ->update(['TotalAmount' => $sourceAmount]);
        $splitDetail = $detail->replicate();
        $splitDetail->BillId = $splitBill->Ma;
        $splitDetail->DetailId = $detail->DetailId;
        $splitDetail->TotalAmount = $splitAmount;
        $splitDetail->save();
    }

    public function defaultExtraBedRate()
    {
        $setting = HotelSetting::first();
        $rate    = $setting?->extra_bed_rate ?? 0;

        return response()->json(['success' => true, 'extra_bed_rate' => $rate]);
    }

    // =========================================
    // POST: Post bill dịch vụ buồng phòng (Minibar, Giặt ủi, Đền bù)
    // Tách mỗi nhóm dịch vụ thành bill CSDL riêng biệt
    // POST /api/booking-room-services/post-housekeeping-bill
    // =========================================
    public function postHousekeepingBill(Request $request)
    {
        $request->validate([
            'booking_room_id' => 'required',
            'service_bill_id' => 'nullable|integer|min:1|exists:service_bills,Ma',
            'guest_id'         => 'nullable|string|max:50',
            'department'      => 'nullable|string|max:20',
            'posting_source'  => 'nullable|string|in:FO,HK,FB',
            'service_date'    => 'nullable|date',
            'is_free'         => 'nullable|boolean',
            'folio'           => 'nullable|integer|between:1,3',
            'is_room'         => 'nullable|boolean',
            'note'            => 'nullable|string|max:255',
            'bills'           => 'required|array',
            'bills.*.group'   => 'required|string',
            'bills.*.items'   => 'required|array',
            'bills.*.items.*.price' => 'nullable|numeric|min:0',
            'bills.*.items.*.original_rate' => 'nullable|numeric|min:0',
            'bills.*.items.*.tax' => 'nullable|numeric|min:0|max:100',
            'bills.*.items.*.special_tax' => 'nullable|numeric|min:0|max:100',
            'bills.*.items.*.service_charge' => 'nullable|numeric|min:0|max:100',
        ]);

        $room = BookingRoom::find($request->booking_room_id);

        if (!$room) {
            return response()->json(['success' => false, 'message' => 'Không tìm thấy phòng tương ứng.'], 404);
        }

        // Note 27/11: phòng ảo vẫn cho phép tạo bill buồng phòng.

        if ($request->filled('service_bill_id')
            && !app(\App\Services\CheckoutRoleConfigService::class)->canModifyRateBillService(
                Auth::user(),
                request()->attributes->get('_branch_id')
            )) {
            abort(403, 'Tài khoản không có quyền điều chỉnh giá bill dịch vụ (RuleUserModifyRateBillService).');
        }

        $postingSource = strtoupper($request->input('posting_source', 'HK'));
        if ($room->no_post || $room->booking?->no_post) {
            return response()->json([
                'success' => false,
                'message' => 'Phòng đang ở trạng thái No Post. Vui lòng kiểm tra lại thông tin.',
            ], 422);
        }
        $this->ensureCheckedOutPostingAllowed($room, $room->booking);

        $guestPivot = $request->filled('guest_id')
            ? $room->guests()->with('guest')->where('guest_id', $request->guest_id)->first()
            : ($room->guests()->where('is_primary', 1)->with('guest')->first() ?: $room->guests()->with('guest')->first());

        if ($request->filled('guest_id') && !$guestPivot) {
            return response()->json(['success' => false, 'message' => 'Khách được chọn không thuộc phòng này.'], 422);
        }

        // Nguồn Lễ tân hạch toán FO; thao tác từ Buồng phòng vẫn hạch toán HK.
        $department = $postingSource === 'FO' ? 'FO' : 'HK';
        $serviceDate = $request->service_date ?: now()->toDateString();
        $systemDate = $this->avService->getSystemDate();
        $serviceDateCarbon = Carbon::parse($serviceDate);
        // Giống dịch vụ FO: được post trước trong giai đoạn ở (từ ngày đến ban đầu đến ngày check out), ngày hệ thống luôn hợp lệ.
        $stayStart = $this->originalArrivalDate($room);
        $stayEnd = Carbon::parse($room->departure_date ?: $room->booking?->departure_date)->startOfDay();
        if (!$this->isSystemDatePosting($serviceDateCarbon, $serviceDateCarbon, $systemDate)
            && ($serviceDateCarbon->copy()->startOfDay()->lt($stayStart) || $serviceDateCarbon->copy()->startOfDay()->gt($stayEnd))) {
            return response()->json(['success' => false, 'message' => 'Ngày post bill phải nằm trong thời gian lưu trú của phòng (từ ngày đến đến ngày đi) hoặc là ngày hệ thống.'], 422);
        }
        if ($serviceDateCarbon->lt(Carbon::parse($systemDate)) && !$this->canOperateOldDay()) {
            return response()->json(['success' => false, 'message' => 'Tài khoản không có quyền post dịch vụ cho ngày cũ (RuleUserCorrectOrPostBillPaymentOldDay).'], 403);
        }
        $folio = $request->folio ?? 1;
        $isFree = $request->boolean('is_free');
        $complimentaryMethod = null;
        if ($isFree) {
            $complimentaryMethod = PaymentMethod::where('code', 'CL')->where('is_free', true)->first();
            if (!$complimentaryMethod) {
                return response()->json(['success' => false, 'message' => 'Chưa cấu hình phương thức thanh toán Complimentary (CL).'], 422);
            }
        }
        $user = Auth::user()?->username ?? 'Admin';
        $postingCreatedAt = Carbon::parse($systemDate)->setTimeFromTimeString(now()->format('H:i:s'));
        $createdRecords = [];
        $groupMeta = HousekeepingOutlet::where('is_active', true)
            ->orderBy('order_index')
            ->get()
            ->keyBy(fn ($outlet) => strtolower($outlet->code))
            ->map(fn ($outlet) => [
                'label' => $outlet->name,
                'service' => $outlet->service_code ?: $outlet->code,
                'outlet' => $outlet->code,
                'default_service_charge' => (float) $outlet->default_service_charge_percent,
                'default_special_tax' => (float) $outlet->default_special_tax_percent,
                'default_tax' => (float) $outlet->default_tax_percent,
            ])
            ->all();

        DB::transaction(function () use ($request, $room, $guestPivot, $department, $serviceDate, $serviceDateCarbon, $folio, $isFree, $complimentaryMethod, $user, $postingCreatedAt, $groupMeta, &$createdRecords) {
            $booking = $room->booking;
            $guestId = $guestPivot?->guest_id;
            $guestName = $guestPivot?->guest?->full_name ?: ($booking?->booking_name ?: 'Khách lẻ');

            foreach ($request->bills as $billGroup) {
                $groupKey = strtolower($billGroup['group'] ?? 'minibar');
                $items = $billGroup['items'] ?? [];
                if (empty($items)) continue;

                if (!isset($groupMeta[$groupKey])) continue;
                $meta = $groupMeta[$groupKey];
                $groupTitle = $meta['label'];
                $products = Product::whereIn('id', collect($items)->pluck('id')->filter()->all())
                    ->get()
                    ->keyBy('id');

                // Giá linh động chỉ áp dụng cho sản phẩm đã được cấu hình tại Menu HK.
                // Điều chỉnh bill cũ giữ nguyên quyền/logic lịch sử hiện có.
                if (!$request->filled('service_bill_id')) {
                    foreach ($items as $item) {
                        $product = $products->get($item['id'] ?? null);
                        if (!$product || $product->flexible_price) {
                            continue;
                        }

                        $requestedPrice = (float) ($item['original_rate'] ?? $item['price'] ?? $product->price);
                        if (abs($requestedPrice - (float) $product->price) > 0.0001) {
                            abort(422, 'Sản phẩm có giá cố định không được phép thay đổi đơn giá.');
                        }
                    }
                }

                $targetServiceBillId = $request->filled('service_bill_id') ? (int) $request->service_bill_id : null;
                $existingServiceBill = $targetServiceBillId ? ServiceBill::whereKey($targetServiceBillId)->lockForUpdate()->first() : null;

                if ($targetServiceBillId && !$existingServiceBill) {
                    abort(404, 'Không tìm thấy bill dịch vụ cần điều chỉnh.');
                }

                // Bill mới snapshot thuế/phí mặc định của outlet; nếu outlet đang để 0/0/0 thì fallback sang hotel_services rồi tỷ lệ sản phẩm đầu tiên.
                // Điều chỉnh bill cũ bảo toàn header lịch sử nếu đã có thuế/phí; nếu bill lịch sử bị 0/0/0 thì tự fallback để khắc phục.
                $existingTaxProfile = $existingServiceBill
                    ? [
                        'service_charge' => (float) $existingServiceBill->ServiceCharge,
                        'special_tax' => (float) $existingServiceBill->SpecialTax,
                        'tax' => (float) $existingServiceBill->Tax,
                    ]
                    : null;
                $billTaxProfile = ($existingTaxProfile && ($existingTaxProfile['service_charge'] > 0 || $existingTaxProfile['special_tax'] > 0 || $existingTaxProfile['tax'] > 0))
                    ? $existingTaxProfile
                    : $this->resolveNewHousekeepingBillTaxProfile($meta, $items, $products);
                $effectiveFolio = $isFree ? 3 : $folio;
                $billTime = now()->format('H:i');
                $shiftInfo = $this->resolveHousekeepingShift($billTime);

                // HK-001: Chuẩn hóa tính toán item trước khi ghi header để ép 0đ phía server khi is_free=true
                // (vẫn giữ BillOriginalAmount/BillDiscount=100%/BillDiscountAmount cho Task 545 & báo cáo Free)
                // và tính đủ tiền thuế/phí + BillTotalAmount (NET, 0 khi miễn phí).
                $preparedItems = [];
                $originalAmount = 0.0;
                $billAmount = 0.0;
                $discountAmount = 0.0;
                $billServicesChargeAmount = 0.0;
                $billSpecialTaxAmount = 0.0;
                $billTaxAmount = 0.0;

                foreach ($items as $index => $item) {
                    $pName = $item['name'] ?? ($item['product']['name'] ?? 'Sản phẩm buồng phòng');
                    $qty = floatval($item['qty'] ?? 1);
                    $unitRate = (float) ($item['original_rate'] ?? $item['price'] ?? 0);
                    $lineOriginal = round($unitRate * $qty, 2);
                    $itemNetPrice = $isFree ? 0.0 : floatval($item['net_price'] ?? ($item['price'] ?? 0));
                    $itemLineAmount = $isFree
                        ? 0.0
                        : (isset($item['total_amount']) && $item['total_amount'] !== ''
                            ? (float) $item['total_amount']
                            : round($itemNetPrice * $qty, 2));
                    $itemDiscountPct = $isFree ? 100.0 : (float) ($item['discount_pct'] ?? 0);
                    $itemDiscountAmt = $isFree ? $lineOriginal : (float) ($item['discount_amount'] ?? 0);
                    $itemIncreasePct = $isFree ? 0.0 : (float) ($item['increase_pct'] ?? 0);
                    $itemIncreaseAmt = $isFree ? 0.0 : (float) ($item['increase_amount'] ?? 0);

                    $itemTaxProfile = $this->housekeepingItemTaxProfile($item, $products->get($item['id'] ?? null), $billTaxProfile);
                    $bd = TaxBreakdownService::breakdown(
                        $itemLineAmount,
                        $itemTaxProfile['service_charge'],
                        $itemTaxProfile['special_tax'],
                        $itemTaxProfile['tax'],
                        $qty
                    );

                    $originalAmount += $lineOriginal;
                    $billAmount += $itemLineAmount;
                    $discountAmount += $itemDiscountAmt;
                    $billServicesChargeAmount += (float) $bd['service_charge_amount'];
                    $billSpecialTaxAmount += (float) $bd['special_tax_amount'];
                    $billTaxAmount += (float) $bd['tax_amount'];

                    $preparedItems[] = [
                        'index' => $index,
                        'item' => $item,
                        'name' => $pName,
                        'qty' => $qty,
                        'unit_rate' => $unitRate,
                        'net_price' => $itemNetPrice,
                        'line_amount' => $itemLineAmount,
                        'discount_pct' => $itemDiscountPct,
                        'discount_amount' => $itemDiscountAmt,
                        'increase_pct' => $itemIncreasePct,
                        'increase_amount' => $itemIncreaseAmt,
                        'tax_profile' => $itemTaxProfile,
                        'breakdown' => $bd,
                    ];
                }

                $originalAmount = round($originalAmount, 2);
                $billAmount = $isFree ? 0.0 : round($billAmount, 2);
                $discountAmount = $isFree ? $originalAmount : round($discountAmount, 2);
                $billServicesChargeAmount = round($billServicesChargeAmount, 2);
                $billSpecialTaxAmount = round($billSpecialTaxAmount, 2);
                $billTaxAmount = round($billTaxAmount, 2);
                $billDiscountPct = $originalAmount > 0 ? ($discountAmount / $originalAmount) * 100 : ($isFree ? 100.0 : 0.0);

                $existingClPayments = collect();
                if ($existingServiceBill) {
                    if (!$this->serviceBillBelongsToRoom($existingServiceBill, $room)) {
                        abort(422, 'Bill dịch vụ không thuộc phòng đang được điều chỉnh.');
                    }
                    if ((int) $existingServiceBill->Edit === 1 || in_array((int) $existingServiceBill->Status, [3, 4], true)) {
                        abort(422, 'Không thể điều chỉnh bill dịch vụ đã hủy hoặc đã chuyển.');
                    }
                    if ($this->hasVatInvoice($existingServiceBill)) {
                        abort(422, 'Không thể điều chỉnh bill dịch vụ đã xuất hóa đơn VAT.');
                    }
                    if (filled($existingServiceBill->InvoiceId)) {
                        abort(422, 'Không thể điều chỉnh bill dịch vụ đã thanh toán.');
                    }
                    if (filled($existingServiceBill->PaymentId)) {
                        $activePaymentsForBill = Payment::where('payment_id', $existingServiceBill->PaymentId)
                            ->where('edit_flag', 0)
                            ->whereNull('deleted_at')
                            ->lockForUpdate()
                            ->get();
                        $clCodes = PaymentMethod::where('is_free', true)
                            ->pluck('code')
                            ->map(fn ($code) => strtoupper((string) $code))
                            ->push('CL')
                            ->unique()
                            ->all();
                        $onlyFreeClPayments = $activePaymentsForBill->isNotEmpty()
                            && $activePaymentsForBill->every(fn (Payment $p) => in_array(strtoupper((string) $p->payment_method_id), $clCodes, true));
                        if (!$onlyFreeClPayments) {
                            abort(422, 'Không thể điều chỉnh bill dịch vụ đã thanh toán.');
                        }
                        $existingClPayments = $activePaymentsForBill;
                    }

                    $serviceBill = $existingServiceBill;
                    $reopeningFromFree = !$isFree && $existingClPayments->isNotEmpty();
                    if ($reopeningFromFree) {
                        $sysDateForRev = $this->avService->getSystemDate();
                        foreach ($existingClPayments as $oldClPayment) {
                            $revDesc = mb_substr(rtrim((string) $oldClPayment->description) . ' Correct: Bỏ miễn phí bill buồng phòng', 0, 255);
                            $clReversal = Payment::create([
                                'booking_id' => $oldClPayment->booking_id,
                                'booking_room_id' => $oldClPayment->booking_room_id,
                                'company_id' => $oldClPayment->company_id,
                                'date' => $sysDateForRev,
                                'open_time' => now()->format('H:i:s'),
                                'shift' => $shiftInfo['shift_str'],
                                'guest_display' => $oldClPayment->guest_display,
                                'description' => $revDesc,
                                'reason' => 'Bỏ miễn phí bill buồng phòng',
                                'amount' => 0.0,
                                'total_amount_before_split' => 0.0,
                                'guest_id' => $oldClPayment->guest_id,
                                'folio_id' => $oldClPayment->folio_id,
                                'pack2' => $oldClPayment->pack2,
                                'pack4' => $oldClPayment->pack4,
                                'payment_method_id' => $oldClPayment->payment_method_id,
                                'currency' => $oldClPayment->currency,
                                'department_id' => $oldClPayment->department_id,
                                'outlet' => $oldClPayment->outlet,
                                'reversal_ref' => $oldClPayment->id,
                                'status' => Payment::STATUS_DELETED,
                                'edit_flag' => 1,
                                'created_by' => $user,
                            ]);
                            $oldClPayment->update([
                                'status' => Payment::STATUS_DELETED,
                                'edit_flag' => 1,
                                'description' => $revDesc,
                                'payment_id' => null,
                                'reversal_ref' => $clReversal->id,
                                'updated_by' => $user,
                            ]);
                            $oldClPayment->delete();
                        }
                        $existingClPayments = collect();
                    }

                    $serviceBill->update([
                        'Date' => $serviceDateCarbon->startOfDay(),
                        'Guest' => $guestName,
                        'DescriptionServive' => $groupTitle,
                        'Quantity' => 1,
                        'Amount' => $billAmount,
                        'ServiceCharge' => $billTaxProfile['service_charge'],
                        'SpecialTax' => $billTaxProfile['special_tax'],
                        'Tax' => $billTaxProfile['tax'],
                        'Folio' => (string)$effectiveFolio,
                        'PaymentId' => $reopeningFromFree ? null : $serviceBill->PaymentId,
                        'Status' => $isFree ? 2 : ($reopeningFromFree ? 1 : $serviceBill->Status),
                        'UpdatedDate' => now(),
                        'UpdatedHour' => $billTime,
                        'updated_at' => now(),
                    ]);

                    $bill = HousekeepingServiceBill::where('BillServiceId', $serviceBill->Ma)->lockForUpdate()->first();
                    if ($bill) {
                        $bill->update([
                            'BillOriginalAmount' => $originalAmount,
                            'BillServicesChargeAmount' => $billServicesChargeAmount,
                            'BillSpecialTaxAmount' => $billSpecialTaxAmount,
                            'BillTaxAmount' => $billTaxAmount,
                            'BillTotalAmount' => $billAmount,
                            'BillDiscountAmount' => $discountAmount,
                            'BillAmount' => $billAmount,
                            'BillServicesCharge' => $billTaxProfile['service_charge'],
                            'BillSpecialTax' => $billTaxProfile['special_tax'],
                            'BillTax' => $billTaxProfile['tax'],
                            'BillDiscount' => $billDiscountPct,
                            'FOCType' => $isFree ? 1 : 0,
                            'BillTime' => $bill->BillTime ?: $billTime,
                            'BillShift' => $bill->BillShift ?? $shiftInfo['shift_int'],
                            'BillNote' => $request->note,
                            'Date' => $serviceDateCarbon->startOfDay(),
                            'RoomNo' => $room->room_number,
                            'Status' => $isFree ? 2 : ($reopeningFromFree ? 1 : $bill->Status),
                            'UpdatedDate' => now(),
                            'updated_at' => now(),
                        ]);
                    } else {
                        $bill = HousekeepingServiceBill::create([
                            'BookingId' => $booking?->id, 'GuestId' => $guestId, 'BillOriginalAmount' => $originalAmount,
                            'BillServicesChargeAmount' => $billServicesChargeAmount, 'BillSpecialTaxAmount' => $billSpecialTaxAmount,
                            'BillTaxAmount' => $billTaxAmount, 'BillTotalAmount' => $billAmount,
                            'BillDiscountAmount' => $discountAmount, 'BillAmount' => $billAmount,
                            'BillDiscount' => $billDiscountPct,
                            'BillServicesCharge' => $billTaxProfile['service_charge'], 'BillSpecialTax' => $billTaxProfile['special_tax'], 'BillTax' => $billTaxProfile['tax'],
                            'FOCType' => $isFree ? 1 : 0, 'BillTime' => $billTime, 'BillShift' => $shiftInfo['shift_int'],
                            'BillNote' => $request->note, 'Status' => $isFree ? 2 : 1, 'Outlet' => $meta['outlet'],
                            'Date' => $serviceDateCarbon->startOfDay(), 'Department' => $department,
                            'RoomNo' => $room->room_number, 'BillServiceId' => $serviceBill->Ma,
                            'Currency' => 'VND', 'ExchangeRate' => 1, 'BillUsername' => $user, 'BillEdit' => 0,
                        ]);
                    }

                    BookingRoomService::where('service_bill_id', $serviceBill->Ma)->delete();
                    HousekeepingServiceBillDetail::where('BillId', $bill->Ma)->delete();
                    ServiceBillDetail::where('BillServiceId', $serviceBill->Ma)->delete();
                } else {
                    $serviceBill = ServiceBill::create([
                        'Date' => $serviceDateCarbon->startOfDay(), 'OpenTime' => $billTime,
                        'Guest' => $guestName, 'DepartmentId' => $department, 'ServiceId' => $meta['service'],
                        'DescriptionServive' => $groupTitle, 'Quantity' => 1, 'Amount' => $billAmount,
                        'ServiceCharge' => $billTaxProfile['service_charge'], 'SpecialTax' => $billTaxProfile['special_tax'], 'Tax' => $billTaxProfile['tax'],
                        'Currency' => 'VND', 'Exchange' => 1, 'Edit' => 0, 'Folio' => (string)$effectiveFolio,
                        'RentalRoomId1' => $room->id, 'CustomerId1' => $guestId, 'RegisterId1' => $booking?->id,
                        'CompanyId1' => $booking?->company_id, 'RegisterID2' => $booking?->id,
                        'RentalRoomId2' => $room->id, 'CustomerId2' => $guestId, 'CompanyId2' => $booking?->company_id,
                        'Username' => $user, 'Status' => $isFree ? 2 : 1, 'Outlet' => $meta['outlet'],
                        'Year' => $serviceDateCarbon->year, 'Month' => $serviceDateCarbon->month, 'Day' => $serviceDateCarbon->day,
                        'CreatedUser' => $user, 'CreatedDate' => $postingCreatedAt, 'CreatedHour' => $postingCreatedAt->format('H:i'),
                    ]);
                    $bill = HousekeepingServiceBill::create([
                        'BookingId' => $booking?->id, 'GuestId' => $guestId, 'BillOriginalAmount' => $originalAmount,
                        'BillServicesChargeAmount' => $billServicesChargeAmount, 'BillSpecialTaxAmount' => $billSpecialTaxAmount,
                        'BillTaxAmount' => $billTaxAmount, 'BillTotalAmount' => $billAmount,
                        'BillDiscountAmount' => $discountAmount, 'BillAmount' => $billAmount,
                        'BillDiscount' => $billDiscountPct,
                        'BillServicesCharge' => $billTaxProfile['service_charge'], 'BillSpecialTax' => $billTaxProfile['special_tax'], 'BillTax' => $billTaxProfile['tax'],
                        'FOCType' => $isFree ? 1 : 0, 'BillTime' => $billTime, 'BillShift' => $shiftInfo['shift_int'],
                        'BillNote' => $request->note, 'Status' => $isFree ? 2 : 1, 'Outlet' => $meta['outlet'],
                        'Date' => $serviceDateCarbon->startOfDay(), 'Department' => $department,
                        'RoomNo' => $room->room_number, 'BillServiceId' => $serviceBill->Ma,
                        'Currency' => 'VND', 'ExchangeRate' => 1, 'BillUsername' => $user, 'BillEdit' => 0,
                    ]);
                }

                if ($isFree) {
                    $existingClPayment = filled($serviceBill->PaymentId)
                        ? Payment::where('payment_id', $serviceBill->PaymentId)
                            ->where('payment_method_id', $complimentaryMethod->code)
                            ->where('edit_flag', 0)
                            ->whereNull('deleted_at')
                            ->lockForUpdate()
                            ->first()
                        : null;

                    if ($existingClPayment) {
                        $existingClPayment->update([
                            'guest_id' => $guestId,
                            'date' => $serviceDateCarbon->toDateString(),
                            'guest_display' => trim(($booking?->booking_code ?: '') . ' - ' . $guestName, ' -'),
                            'department_id' => $department,
                            'outlet' => $meta['outlet'],
                            'updated_by' => $user,
                        ]);
                        $serviceBill->update(['Folio' => '3', 'Status' => 2]);
                        $bill->update(['Status' => 2]);
                    } else {
                        $payment = Payment::create([
                            'booking_id' => $booking?->id, 'booking_room_id' => $room->id, 'guest_id' => $guestId,
                            'company_id' => $booking?->company_id, 'date' => $serviceDateCarbon->toDateString(),
                            'open_time' => now()->format('H:i:s'), 'guest_display' => trim(($booking?->booking_code ?: '') . ' - ' . $guestName, ' -'),
                            'description' => $complimentaryMethod->name ?: $complimentaryMethod->code, 'amount' => 0, 'total_amount_before_split' => 0,
                            'pack4' => 'PY', 'folio_id' => 3, 'payment_method_id' => $complimentaryMethod->code,
                            'department_id' => $department, 'outlet' => $meta['outlet'], 'status' => Payment::STATUS_PAID,
                            'edit_flag' => 0, 'shift' => $shiftInfo['shift_str'], 'created_by' => $user,
                        ]);
                        // Mã thanh toán lấy lũy tiến từ bảng mã thanh toán (payment_sequences) như thanh toán thường,
                        // không dùng id tự tăng của bảng payments (trùng với mã đã cấp cho phòng khác).
                        $settlementCode = app(\App\Services\PaymentSettlementCodeService::class)->next();
                        $payment->update(['payment_id' => $settlementCode]);
                        $serviceBill->update(['Folio' => '3', 'PaymentId' => $settlementCode, 'Status' => 2]);
                        $bill->update(['Status' => 2]);
                    }
                }

                foreach ($preparedItems as $prepared) {
                    $index = $prepared['index'];
                    $item = $prepared['item'];
                    $pName = $prepared['name'];
                    $qty = $prepared['qty'];
                    $netPrice = $prepared['net_price'];
                    $itemLineAmount = $prepared['line_amount'];
                    $svcChargeAmt = $prepared['tax_profile']['service_charge'];
                    $specialTaxAmt = $prepared['tax_profile']['special_tax'];
                    $taxAmt = $prepared['tax_profile']['tax'];
                    $bd = $prepared['breakdown'];

                    $createdRecords[] = [
                        'name' => $pName,
                        'qty' => $qty,
                        'price' => $netPrice,
                        'total_amount' => $itemLineAmount,
                    ];

                    HousekeepingServiceBillDetail::create([
                        'BillId' => $bill->Ma, 'DetailId' => $index + 1,
                        'MaProduct' => is_numeric($item['id'] ?? null) ? $item['id'] : null,
                        'ProductGroupId' => $item['product_group_id'] ?? null, 'Product' => $pName,
                        'Rate' => $prepared['unit_rate'], 'Quantity' => $qty,
                        'Discount' => $prepared['discount_pct'], 'DiscountAmount' => $prepared['discount_amount'],
                        'Increase' => $prepared['increase_pct'], 'IncreaseAmount' => $prepared['increase_amount'],
                        'TotalAmount' => $itemLineAmount, 'Note' => $request->note,
                    ]);

                    ServiceBillDetail::create([
                        'BillServiceId' => $serviceBill->Ma, 'Ma' => $index + 1,
                        'DepartmentId' => $department, 'ServiceId' => $meta['service'],
                        'DescriptionServive' => $pName, 'OriginalRate' => $bd['original_rate'], 'Quantity' => $qty,
                        'ServiceCharge' => $svcChargeAmt, 'SpecialTax' => $specialTaxAmt, 'Tax' => $taxAmt,
                        'ServiceChargeAmount' => $bd['service_charge_amount'],
                        'SpecialTaxAmount'    => $bd['special_tax_amount'],
                        'TaxAmount'           => $bd['tax_amount'],
                        'Amount' => $itemLineAmount, 'Currency' => 'VND', 'Exchange' => 1,
                        'DetailBillOriginalAmount' => $bd['net_total'],
                        'OriginalAmount' => $bd['net_total'],
                        'DiscountAmount' => $prepared['discount_amount'], 'IncreaseAmount' => $prepared['increase_amount'],
                    ]);
                }
            }
        });

        try {
            // Dòng 54, 94: "* Gửi hoá đơn về mã đăng ký GAL27 - số phòng: 102 - Ngày - Giờ - Ca - Bộ Phận -Mã dịch vụ: MB
            //  - Mô tả dịch vụ: Minibar ( SP -SL:3 - Giá:25,000 - Discount: 0% - Surcharge: 0%, ... ) - Số tiền: 100,000"
            $code = \App\Services\ActivityLogService::bookingCode($room->booking_id);
            $time = now('Asia/Ho_Chi_Minh')->format('H:i');
            $lines = [];
            foreach ($request->bills as $billGroup) {
                $meta = $groupMeta[strtolower($billGroup['group'] ?? 'minibar')] ?? null;
                $items = $billGroup['items'] ?? [];
                if (!$meta || !$items) {
                    continue;
                }
                $itemText = collect($items)->map(fn ($item) => ($item['name'] ?? ($item['product']['name'] ?? 'Sản phẩm'))
                    . ' -SL:' . (float) ($item['qty'] ?? 1)
                    . ' - Giá:' . \App\Services\ActivityLogService::money($item['original_rate'] ?? $item['price'] ?? 0)
                    . ' - Discount: ' . (float) ($isFree ? 100 : ($item['discount_pct'] ?? 0)) . '%'
                    . ' - Surcharge: ' . (float) ($item['surcharge_pct'] ?? 0) . '%')->implode(', ');
                $total = collect($items)->sum(fn ($item) => (float) ($item['total_amount'] ?? $item['net_price'] ?? $item['price'] ?? 0));
                $lines[] = "* Gửi hoá đơn về mã đăng ký {$code} - số phòng: " . ($room->room_number ?: $room->id)
                    . ' - Ngày: ' . \App\Services\ActivityLogService::d($serviceDate)
                    . " - Giờ: {$time} - Ca: " . \App\Services\ActivityLogService::shiftAt($time)
                    . " - Bộ Phận: {$department} -Mã dịch vụ: {$meta['service']} - Mô tả dịch vụ: {$meta['label']} ( {$itemText} )"
                    . ' - Số tiền: ' . \App\Services\ActivityLogService::money($isFree ? 0 : $total);
            }
            if ($lines) {
                \App\Services\ActivityLogService::record('Add', implode("\n", $lines), [
                    'screen' => \App\Support\ActivityScreen::HK_SERVICE,
                    'booking_code' => $code,
                    'room_code' => $room->id,
                    'target_type' => 'HousekeepingServiceBill',
                    'target_id' => $room->id,
                    'target_label' => $code,
                ], $request);
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Log housekeeping bill error: ' . $e->getMessage());
        }

        return response()->json([
            'success' => true,
            'message' => 'Đã lưu hóa đơn dịch vụ thành công!',
            'data'    => $createdRecords
        ]);
    }

    /** Danh sách hóa đơn Buồng phòng, bao gồm bill được post từ FO. */
    public function searchHousekeepingInvoices(Request $request)
    {
        $validated = $request->validate([
            'date_from' => 'nullable|date',
            'date_to' => 'nullable|date|after_or_equal:date_from',
            'room_no' => 'nullable|string|max:20',
            'department' => 'nullable|string|in:FO,HK',
            'username' => 'nullable|string|max:50',
            'outlet' => 'nullable|string|max:10',
            'status' => 'nullable|string|in:all,paid,unpaid,deleted',
        ]);

        $query = HousekeepingServiceBill::query();
        if (!empty($validated['date_from'])) $query->whereDate('Date', '>=', $validated['date_from']);
        if (!empty($validated['date_to'])) $query->whereDate('Date', '<=', $validated['date_to']);
        if (!empty($validated['room_no'])) $query->where('RoomNo', 'like', '%' . $validated['room_no'] . '%');
        if (!empty($validated['department'])) $query->where('Department', $validated['department']);
        if (!empty($validated['username'])) $query->where('BillUsername', $validated['username']);
        if (!empty($validated['outlet'])) $query->where('Outlet', $validated['outlet']);

        $status = $validated['status'] ?? 'all';
        if ($status === 'deleted') {
            $query->where('BillEdit', 1);
        } elseif ($status === 'paid') {
            $query->where('BillEdit', 0)->whereIn('BillServiceId', ServiceBill::query()
                ->whereNotNull('PaymentId')->where('PaymentId', '!=', '')->pluck('Ma'));
        } elseif ($status === 'unpaid') {
            $query->where('BillEdit', 0)->whereIn('BillServiceId', ServiceBill::query()
                ->where(fn ($payment) => $payment->whereNull('PaymentId')->orWhere('PaymentId', ''))->pluck('Ma'));
        } else {
            $query->where('BillEdit', 0);
        }

        $bills = $query->orderByDesc('Date')->orderByDesc('Ma')->get();
        $serviceBills = ServiceBill::whereIn('Ma', $bills->pluck('BillServiceId')->filter())->get()->keyBy('Ma');
        $freePaymentIds = Payment::whereIn('payment_id', $serviceBills->pluck('PaymentId')->filter())
            ->where('payment_method_id', 'CL')->pluck('payment_id')->mapWithKeys(fn ($id) => [(string) $id => true]);
        $details = HousekeepingServiceBillDetail::whereIn('BillId', $bills->pluck('Ma'))
            ->where(function ($query) use ($bills) {
                $query->where('Deleted', 0)->orWhereIn('BillId', $bills->where('BillEdit', 1)->pluck('Ma'));
            })->orderBy('DetailId')->get()->groupBy('BillId');
        $bookings = \App\Models\Booking::withTrashed()->whereIn('id', $bills->pluck('BookingId')->filter())->get()->keyBy('id');
        $allowHkCorrectFoBill = $this->allowHkCorrectFoBill();
        $rows = $bills->map(function (HousekeepingServiceBill $bill) use ($serviceBills, $freePaymentIds, $details, $bookings, $allowHkCorrectFoBill) {
            $booking = $bookings->get($bill->BookingId);
            $bookingCode = $booking?->booking_code ?? '';
            $serviceBill = $serviceBills->get($bill->BillServiceId);
            $items = ($details->get($bill->Ma) ?? collect())->map(fn ($item) => [
                'name' => $item->Product,
                'quantity' => (float) $item->Quantity,
                'rate' => (float) $item->Rate,
                'amount' => (float) $item->TotalAmount,
            ])->values();

            $billDate = $serviceBill?->Date ?: $bill->Date;
            return [
                'id' => $bill->Ma,
                'service_bill_id' => $bill->BillServiceId,
                'booking_code' => $bookingCode,
                'guest_name' => $serviceBill?->Guest ?: ($booking?->booking_name ?? ''),
                'room_no' => $bill->RoomNo,
                'date' => $billDate ? Carbon::parse($billDate)->format('Y-m-d') : null,
                'time' => $serviceBill?->OpenTime ?: ($billDate ? Carbon::parse($billDate)->format('H:i') : null),
                'outlet' => $bill->Outlet,
                'service' => $serviceBill?->DescriptionServive ?: ($serviceBill?->ServiceId ?: ($bill->Outlet ?: 'Dịch vụ HK')),
                'products' => $items,
                'is_free' => $serviceBill?->PaymentId && $freePaymentIds->has((string) $serviceBill->PaymentId),
                'amount' => (float) $bill->BillAmount,
                'note' => $bill->BillNote,
                'payment_id' => $serviceBill?->PaymentId,
                'manual_invoice_code' => $serviceBill?->InvoiceId,
                'department' => $bill->Department,
                'username' => $bill->BillUsername,
                'is_deleted' => (bool) $bill->BillEdit,
                // Dòng 341: bill do Lễ tân (FO) post vẫn hiện nút hủy; thông số quyết định có được hủy không
                'can_cancel' => !$bill->BillEdit
                    && in_array($bill->Department, ['HK', 'FO'], true)
                    && empty($serviceBill?->PaymentId)
                    && empty($serviceBill?->VatId)
                    && empty($serviceBill?->VATNumber),
                'fo_cancel_blocked' => $bill->Department === 'FO' && !$allowHkCorrectFoBill,
            ];
        })->filter()->values();

        return response()->json(['success' => true, 'data' => $rows]);
    }

    public const FO_BILL_CANCEL_BLOCKED_MESSAGE = 'Hóa đơn được tạo bởi bộ phận lễ tân. Vui lòng liên hệ bộ phận lễ tân để xử lý';

    private function ensureFoCanCancelBill(ServiceBill $bill): void
    {
        if (strtoupper(trim((string) $bill->DepartmentId)) === 'HK'
            || HousekeepingServiceBill::where('BillServiceId', $bill->Ma)->where('Department', 'HK')->exists()) {
            abort(422, 'Vui lòng liên hệ bộ phận HK để xóa bill.');
        }
    }

    private function reverseHousekeepingBills(ServiceBill $source, ServiceBill $negative, string $reason): void
    {
        $opTime = substr((string) ($negative->OpenTime ?: now()->format('H:i')), 0, 5);
        $shiftInfo = $this->resolveHousekeepingShift($opTime);
        $opDate = $negative->Date ?: Carbon::parse($this->avService->getSystemDate())->startOfDay();
        $opUser = $negative->Username ?: (Auth::user()?->username ?: 'system');
        $opUserId = $negative->user_id ?? Auth::id();

        foreach (HousekeepingServiceBill::where('BillServiceId', $source->Ma)->lockForUpdate()->get() as $bill) {
            $negativeBill = $bill->replicate();
            $negativeBill->BillServiceId = $negative->Ma;
            foreach (['BillOriginalAmount', 'BillServicesChargeAmount', 'BillSpecialTaxAmount', 'BillTaxAmount', 'BillTotalAmount', 'BillDiscountAmount', 'BillAmount'] as $field) {
                if ($bill->getAttribute($field) !== null) {
                    $negativeBill->setAttribute($field, $this->negateAmount((float) $bill->getAttribute($field)));
                }
            }
            $negativeBill->Date = $opDate;
            $negativeBill->BillTime = $opTime;
            $negativeBill->BillShift = $shiftInfo['shift_int'];
            $negativeBill->BillUsername = $opUser;
            $negativeBill->user_id = $opUserId;
            $negativeBill->BillNote = trim(($bill->BillNote ?: '') . ' (Correct : ' . $reason . ')');
            $negativeBill->BillEdit = 1;
            $negativeBill->Status = 3;
            $negativeBill->save();

            $details = HousekeepingServiceBillDetail::where('BillId', $bill->Ma)->lockForUpdate()->get();
            foreach ($details as $detail) {
                $negativeDetail = $detail->replicate();
                $negativeDetail->BillId = $negativeBill->Ma;
                // Reverse quantity and line amounts; the unit price stays unchanged.
                foreach (['Quantity', 'DiscountAmount', 'IncreaseAmount', 'TotalAmount'] as $field) {
                    $negativeDetail->setAttribute($field, $this->negateAmount((float) $detail->getAttribute($field)));
                }
                $negativeDetail->Deleted = 1;
                $negativeDetail->save();
            }
            HousekeepingServiceBillDetail::where('BillId', $bill->Ma)->update(['Deleted' => 1]);
            $bill->BillEdit = 1;
            $bill->Status = 3;
            $bill->save();
        }
    }

    /** Dòng 341: thông số SearchHouseKeeping_AllowHKCorrectBillFO cho phép Buồng phòng hủy bill do Lễ tân post. */
    private function relinkHousekeepingBillsAfterTransfer(int $fromServiceBillId, int $toServiceBillId): void
    {
        // Legacy SP6000 preserves original BookingId/RoomNo/NumOfRoom while moving BillServiceId to the active folio row.
        HousekeepingServiceBill::where('BillServiceId', $fromServiceBillId)
            ->update(['BillServiceId' => $toServiceBillId]);
    }

    private function allowHkCorrectFoBill(): bool
    {
        return trim((string) \App\Models\HotelConfig::where('name', 'SearchHouseKeeping_AllowHKCorrectBillFO')->value('value')) === '1';
    }

    /** Hủy bill HK chưa thanh toán bằng các dòng âm audit theo nghiệp vụ SP6000/SP3000. */
    public function cancelHousekeepingInvoice(Request $request, $billId)
    {
        $validated = $request->validate(['reason' => 'required|string|max:255']);

        DB::transaction(function () use ($billId, $validated) {
            $bill = HousekeepingServiceBill::whereKey($billId)->lockForUpdate()->firstOrFail();
            $serviceBill = ServiceBill::whereKey($bill->BillServiceId)->lockForUpdate()->firstOrFail();
            if ($bill->Department === 'FO' && !$this->allowHkCorrectFoBill()) {
                abort(422, self::FO_BILL_CANCEL_BLOCKED_MESSAGE);
            }
            if (!in_array($bill->Department, ['HK', 'FO'], true) || $bill->BillEdit || !empty($serviceBill->PaymentId) || !empty($serviceBill->VatId) || !empty($serviceBill->VATNumber)) {
                abort(422, 'Chỉ được xóa hóa đơn Buồng phòng chưa thanh toán.');
            }
            if ((int) $serviceBill->Status !== 1 || (int) $serviceBill->Edit === 1) {
                abort(422, 'Hóa đơn không còn ở trạng thái có thể xóa.');
            }
            $serviceDate = Carbon::parse($serviceBill->Date)->startOfDay();
            if ($serviceDate->lt(Carbon::parse($this->avService->getSystemDate())->startOfDay()) && !$this->canOperateOldDay()) {
                abort(403, 'Tài khoản không có quyền xóa hóa đơn ngày cũ (RuleUserCorrectOrPostBillPaymentOldDay).');
            }

            $reason = trim($validated['reason']);
            $description = trim(($serviceBill->DescriptionServive ?: $serviceBill->ServiceId) . ' (Correct : ' . $reason . ')');
            $negativeServiceBill = $serviceBill->replicate();
            $this->negateMirroredBillAmounts($serviceBill, $negativeServiceBill);
            $negativeServiceBill->DescriptionServive = $description;
            $negativeServiceBill->Edit = 1;
            $negativeServiceBill->Status = 3;
            $negativeServiceBill->Pack1 = (string) $serviceBill->Ma;
            $this->stampReversalLineAtSystemDate($negativeServiceBill);
            $negativeServiceBill->save();

            $serviceBill->DescriptionServive = $description;
            $serviceBill->Edit = 1;
            $serviceBill->Status = 3;
            $serviceBill->Pack1 = (string) $negativeServiceBill->Ma;
            $serviceBill->UpdatedDate = now();
            $serviceBill->save();

            $this->reverseHousekeepingBills($serviceBill, $negativeServiceBill, $reason);
            ServiceBillDetail::where('BillServiceId', $serviceBill->Ma)->delete();
            BookingRoomService::where('service_bill_id', $serviceBill->Ma)->delete();
        });

        return response()->json(['success' => true, 'message' => 'Đã xóa hóa đơn và tạo dòng âm đối trừ.']);
    }

    // =========================================
    // POST: Post bill dịch vụ FO (Tab Dịch vụ)
    // POST /booking-room-services/post-fo-service-bill
    // =========================================
    public function postFoServiceBill(Request $request)
    {
        $request->validate([
            'booking_room_id' => 'required_without:booking_id|nullable|string',
            'guest_id'        => 'nullable|string|max:50',
            'booking_id'      => 'nullable',
            'date_from'       => 'required|date',
            'date_to'         => 'required|date|after_or_equal:date_from',
            'service_code'    => 'required|string|max:30',
            'quantity'        => 'required|numeric|min:0.01',
            // Cho phép đơn giá âm để post bill cấn trừ (một số KS không dùng xóa bill).
            'rate'            => 'required|numeric',
            'folio'           => 'nullable|integer|between:1,3',
            'description'     => 'nullable|string|max:400',
            'currency'        => 'nullable|string|max:3',
        ]);

        $roomId = $request->booking_room_id;
        $bookingId = $request->booking_id;

        $room = $roomId ? BookingRoom::find($roomId) : null;
        $booking = $room ? $room->booking : ($bookingId ? \App\Models\Booking::find($bookingId) : null);

        $selectedGuest = null;
        if ($room && $request->filled('guest_id')) {
            $selectedGuest = $room->guests()->with('guest')->where('guest_id', $request->guest_id)->first();
            if (!$selectedGuest) {
                return response()->json(['success' => false, 'message' => 'Khách được chọn không thuộc phòng này.'], 422);
            }
        }

        if (!$room && !$booking) {
            return response()->json(['success' => false, 'message' => 'Không tìm thấy phòng hoặc booking tương ứng.'], 404);
        }

        if (($room && $room->no_post) || ($booking && $booking->no_post)) {
            return response()->json([
                'success' => false,
                'message' => 'Phòng đang ở trạng thái No Post. Vui lòng kiểm tra lại thông tin.',
            ], 422);
        }

        $this->ensureCheckedOutPostingAllowed($room, $booking);

        $systemDate = $this->avService->getSystemDate();
        $dateFrom   = Carbon::parse($request->date_from);
        $dateTo     = Carbon::parse($request->date_to);

        // Giai đoạn post dịch vụ: từ ngày đến ban đầu (tính cả late check-in) đến ngày check out,
        // được post trước cho tương lai; riêng ngày hệ thống luôn được post để bổ sung dịch vụ sau check out.
        $stayStart = $room ? $this->originalArrivalDate($room) : Carbon::parse($booking->arrival_date)->startOfDay();
        $stayEnd = Carbon::parse($room?->departure_date ?: $booking->departure_date)->startOfDay();
        if (!$this->isSystemDatePosting($dateFrom, $dateTo, $systemDate)
            && ($dateFrom->copy()->startOfDay()->lt($stayStart) || $dateTo->copy()->startOfDay()->gt($stayEnd))) {
            return response()->json([
                'success' => false,
                'message' => 'Ngày dịch vụ phải nằm trong thời gian lưu trú, từ ngày đến đến ngày đi.',
            ], 422);
        }

        // Validate ngày cũ
        if ($dateFrom->lt(Carbon::parse($systemDate)) && !$this->canOperateOldDay()) {
            return response()->json(['success' => false, 'message' => 'Không có quyền post bill cho ngày cũ.'], 403);
        }

        // Lấy thông tin dịch vụ FO
        $foService = HotelService::where('code', $request->service_code)
            ->where('is_active', true)
            ->whereHas('departments', fn ($query) => $query->where('code', 'FO'))
            ->first();
        if (!$foService) {
            return response()->json(['success' => false, 'message' => 'Mã dịch vụ không tồn tại.'], 422);
        }

        $folio       = $request->folio ?? 1;
        $currency    = $request->currency ?? 'VND';
        $qty         = (float)$request->quantity;
        $rate        = (float)$request->rate;
        $totalAmount = $qty * $rate;
        $isRoomFolio = $request->has('is_room') ? (int) $request->boolean('is_room') : 1;
        $user        = Auth::user()?->username ?? 'system';
        // Mô tả bill phải đúng như người dùng nhập ở màn hình Post bill; chỉ khi bỏ trống mới dùng mô tả mặc định theo mã dịch vụ.
        $description = trim((string) $request->input('description', '')) ?: $foService->billDescription($room?->room_number, 'FO');
        $primaryGuest = $room ? ($room->guests()->where('is_primary', 1)->with('guest')->first() ?: $room->guests()->with('guest')->first()) : null;
        $billGuest = $selectedGuest ?: $primaryGuest;
        $guestId   = $billGuest?->guest_id;
        $guestName = $billGuest?->guest?->full_name ?: ($booking?->booking_name ?: 'Khách lẻ');

        $currentGuestId = $isRoomFolio ? $guestId : null;
        $currentGuestName = $isRoomFolio
            ? $guestName
            : ($booking?->booking_name ?: $guestName);

        $createdBills = [];

        DB::transaction(function () use (
            $room, $booking, $guestId, $currentGuestId, $currentGuestName, $foService,
            $dateFrom, $dateTo, $folio, $currency, $qty, $rate,
            $totalAmount, $user, $description, $isRoomFolio, &$createdBills
        ) {
            $current = $dateFrom->copy();
            $detailSeq = 1;

            while ($current->lte($dateTo)) {
                $bill = ServiceBill::create([
                    'Date'               => $current->startOfDay()->toDateTimeString(),
                    'OpenTime'           => now()->format('H:i'),
                    'Guest'              => $currentGuestName,
                    'DepartmentId'       => 'FO',
                    'ServiceId'          => $foService->code,
                    'DescriptionServive' => $description,
                    'Quantity'           => $qty,
                    'Amount'             => $totalAmount,
                    'ServiceCharge'      => (float)($foService->service_charge ?? 0),
                    'SpecialTax'         => (float)($foService->special_tax ?? 0),
                    'Tax'                => (float)($foService->tax ?? 0),
                    'Currency'           => $currency,
                    'Exchange'           => 1,
                    'Edit'               => 0,
                    'Folio'              => (string)$folio,
                    'RegisterId1'        => $booking?->id,
                    'RentalRoomId1'      => $room?->id,
                    'CustomerId1'        => $guestId,
                    'CompanyId1'         => $booking?->company_id,
                    'RegisterID2'        => $booking?->id,
                    'RentalRoomId2'      => $isRoomFolio ? $room?->id : null,
                    'CustomerId2'        => $currentGuestId,
                    'CompanyId2'         => $booking?->company_id,
                    'Username'           => $user,
                    'Status'             => 1,
                    'Outlet'             => 'FO',
                    'Year'               => $current->year,
                    'Month'              => $current->month,
                    'Day'                => $current->day,
                    'CreatedUser'        => $user,
                    'CreatedDate'        => now(),
                    'CreatedHour'        => now()->format('H:i'),
                ]);

                $bd = TaxBreakdownService::breakdown($totalAmount, (float)($foService->service_charge ?? 0), (float)($foService->special_tax ?? 0), (float)($foService->tax ?? 0), $qty);

                ServiceBillDetail::create([
                    'BillServiceId'            => $bill->Ma,
                    'Ma'                       => $detailSeq,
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
                    'Currency'                 => $currency,
                    'Exchange'                 => 1,
                    'DetailBillOriginalAmount' => $bd['net_total'],
                    'OriginalAmount'           => $bd['net_total'],
                    'DiscountAmount'           => 0,
                    'IncreaseAmount'           => 0,
                ]);

                // Nếu có sẵn bản ghi dịch vụ đặt trước ở booking chờ post thì liên kết service_bill_id, không tạo thêm bản ghi mới
                if ($room) {
                    $existingBrs = BookingRoomService::where('booking_room_id', $room->id)
                        ->where('service_code', $foService->code)
                        ->where('service_date', $current->toDateString())
                        ->where(function ($query) use ($guestId) {
                            $query->whereNull('guest_id')->orWhere('guest_id', $guestId);
                        })
                        ->whereNull('service_bill_id')
                        ->first();

                    if ($existingBrs) {
                        $existingBrs->update([
                            'service_bill_id'        => $bill->Ma,
                            'service_bill_detail_no' => $detailSeq,
                            'guest_id'               => $guestId,
                            'quantity'               => $qty,
                            'rate'                   => $rate,
                            'total_amount'           => $totalAmount,
                            'folio'                  => $folio,
                            'tax'                    => (float)($foService->tax ?? 0),
                            'service_charge'         => (float)($foService->service_charge ?? 0),
                            'is_posted'              => 1,
                            'posted_at'              => now(),
                            'note'                   => $description,
                            'is_room'                => $isRoomFolio,
                        ]);
                    }
                }

                $createdBills[] = $bill->Ma;
                $current->addDay();
                $detailSeq++;
            }
        });

        try {
            // Dòng 53: "Gửi hoá đơn về mã đăng ký GAL27 - Số phòng:102 - Khách - Từ ngày - Đến ngày - Giờ - Ca - Bộ Phận
            //  - Mã dịch vụ - Mô tả dịch vụ - Số tiền"
            $code = \App\Services\ActivityLogService::bookingCode($booking?->id);
            $time = now('Asia/Ho_Chi_Minh')->format('H:i');
            $desc = "Gửi hoá đơn về mã đăng ký {$code}"
                . ($room ? ' - Số phòng:' . ($room->room_number ?: $room->id) : '')
                . ($room ? " - Khách: {$guestName}" : '')
                . ' - Từ ngày: ' . \App\Services\ActivityLogService::d($request->date_from)
                . ' - Đến ngày: ' . \App\Services\ActivityLogService::d($request->date_to)
                . " - Giờ: {$time} - Ca: " . \App\Services\ActivityLogService::shiftAt($time)
                . ' - Bộ Phận: ' . \App\Support\ActivityScreen::department($request)
                . " -Mã dịch vụ: {$foService->code} - Mô tả dịch vụ: " . ($request->description ?: $foService->name)
                . "\n- Số tiền: " . \App\Services\ActivityLogService::money((float) $request->quantity * (float) $request->rate);
            \App\Services\ActivityLogService::record('Add', $desc, [
                'screen' => \App\Support\ActivityScreen::CHECKOUT,
                'booking_code' => $code,
                'room_code' => $room?->id,
                'target_type' => 'ServiceBill',
                'target_id' => implode(',', $createdBills),
                'target_label' => $code,
            ], $request);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Log post service bill error: ' . $e->getMessage());
        }

        return response()->json([
            'success'  => true,
            'message'  => 'Đã post ' . count($createdBills) . ' dịch vụ thành công.',
            'bill_ids' => $createdBills,
        ]);
    }

    // =========================================
    // POST: Post tiền phòng (Tab Tiền phòng)
    // POST /booking-room-services/post-room-charge
    // mode: 'auto' | 'update' | 'surcharge'
    // =========================================
    /** Điều chỉnh tiền phòng tại Master theo nghiệp vụ Hóa đơn dòng 66. */
    public function adjustRoomRate(Request $request, $bookingId)
    {
        // Điều chỉnh nhiều phòng một lúc: gửi booking_room_ids + service_dates; kiểm tra hết rồi ghi trong một transaction.
        if ($request->has('booking_room_ids')) {
            return $this->adjustRoomRateForRooms($request, $bookingId);
        }
        $data = $request->validate(['booking_room_id' => 'required|string|max:50', 'service_date' => 'required|date', 'rate' => 'required|numeric|min:0', 'description' => 'nullable|string|max:400', 'reason' => 'required|string|max:400', 'update_room_rate' => 'nullable|boolean', 'update_room_rate_scope' => 'nullable|in:room,booking']);
        $booking = Booking::findOrFail($bookingId);
        $room = $booking->bookingRooms()->with('guests.guest')->findOrFail($data['booking_room_id']);
        if (!app(\App\Services\CheckoutRoleConfigService::class)->canAdjustRoomRate(
            Auth::user(),
            request()->attributes->get('_branch_id')
        )) {
            return response()->json(['success' => false, 'message' => 'Tài khoản không có quyền điều chỉnh tiền phòng (RoleUserAdjustRoomRate).'], 403);
        }
        if ($booking->no_post || $room->no_post) {
            return response()->json([
                'success' => false,
                'message' => 'Phòng đang ở trạng thái No Post. Vui lòng kiểm tra lại thông tin.',
            ], 422);
        }
        if (!in_array((int) $room->status, [BookingRoom::STATUS_CHECKED_IN, BookingRoom::STATUS_CHECKED_OUT], true)) return response()->json(['success' => false, 'message' => 'Chỉ điều chỉnh tiền phòng của phòng đang ở hoặc đã checkout.'], 422);
        $date = Carbon::parse($data['service_date'])->startOfDay();
        $systemDate = SystemDateRoll::latest('id')->value('system_date');
        $systemDate = $systemDate ? Carbon::parse($systemDate)->startOfDay() : now('Asia/Ho_Chi_Minh')->startOfDay();
        $arrivalDate = Carbon::parse($booking->arrival_date)->startOfDay();
        $departureDate = Carbon::parse($booking->departure_date)->startOfDay();
        if ($date->lt($arrivalDate) || $date->gte($departureDate) || $date->gt($systemDate)) {
            return response()->json(['success' => false, 'message' => 'Ngày điều chỉnh phải trong thời gian ở và không được sau ngày hệ thống.', 'data' => ['arrival_date' => $arrivalDate->toDateString(), 'departure_date' => $departureDate->toDateString(), 'system_date' => $systemDate->toDateString()]], 422);
        }
        $original = ServiceBill::where('RegisterId1', $booking->id)->where('RentalRoomId1', $room->id)->where('ServiceId', 'RM')->excludeSupplementalRoomCharge()->whereDate('Date', $date)->where('Edit', 0)->latest('Ma')->first();
        if ($original && ($original->PaymentId !== null || $this->hasVatInvoice($original))) return response()->json(['success' => false, 'message' => 'Chỉ điều chỉnh bill tiền phòng chưa thanh toán và chưa xuất VAT.'], 422);

        $result = DB::transaction(fn () => $this->applyRoomRateAdjustment($booking, $room, $date, $original, $data));
        return response()->json(['success' => true, 'message' => 'Đã điều chỉnh tiền phòng.', 'data' => $result]);
    }

    /** Điều chỉnh tiền phòng cho nhiều phòng × nhiều đêm; chỉ áp các đêm nằm trong thời gian ở của từng phòng. */
    private function adjustRoomRateForRooms(Request $request, $bookingId)
    {
        $data = $request->validate([
            'booking_room_ids' => 'required|array|min:1',
            'booking_room_ids.*' => 'required',
            'service_dates' => 'required|array|min:1',
            'service_dates.*' => 'required|date',
            'rate' => 'required|numeric|min:0',
            'description' => 'nullable|string|max:400',
            'reason' => 'required|string|max:400',
            'update_room_rate' => 'nullable|boolean',
            'update_room_rate_scope' => 'nullable|in:room,booking',
        ]);
        $booking = Booking::findOrFail($bookingId);
        if (!app(\App\Services\CheckoutRoleConfigService::class)->canAdjustRoomRate(
            Auth::user(),
            request()->attributes->get('_branch_id')
        )) {
            return response()->json(['success' => false, 'message' => 'Tài khoản không có quyền điều chỉnh tiền phòng (RoleUserAdjustRoomRate).'], 403);
        }

        $roomIds = collect($data['booking_room_ids'])->map(fn ($id) => (string) $id)->unique()->values();
        $rooms = $booking->bookingRooms()->with('guests.guest')->whereIn('id', $roomIds->all())->get()->keyBy(fn ($room) => (string) $room->id);
        if ($rooms->count() !== $roomIds->count()) {
            return response()->json(['success' => false, 'message' => 'Có phòng không thuộc booking đang chọn.'], 422);
        }
        $dates = collect($data['service_dates'])
            ->map(fn ($value) => Carbon::parse($value)->startOfDay())
            ->unique(fn (Carbon $date) => $date->toDateString())
            ->sortBy(fn (Carbon $date) => $date->toDateString())
            ->values();
        $systemDate = SystemDateRoll::latest('id')->value('system_date');
        $systemDate = $systemDate ? Carbon::parse($systemDate)->startOfDay() : now('Asia/Ho_Chi_Minh')->startOfDay();
        $bookingArrival = Carbon::parse($booking->arrival_date)->startOfDay();
        $bookingDeparture = Carbon::parse($booking->departure_date)->startOfDay();

        $items = [];
        foreach ($roomIds as $roomId) {
            $room = $rooms->get($roomId);
            $roomLabel = $room->room_number ?: $room->id;
            if ($booking->no_post || $room->no_post) {
                return response()->json(['success' => false, 'message' => "Phòng {$roomLabel} đang ở trạng thái No Post. Vui lòng kiểm tra lại thông tin."], 422);
            }
            if (!in_array((int) $room->status, [BookingRoom::STATUS_CHECKED_IN, BookingRoom::STATUS_CHECKED_OUT], true)) {
                return response()->json(['success' => false, 'message' => "Phòng {$roomLabel}: chỉ điều chỉnh tiền phòng của phòng đang ở hoặc đã checkout."], 422);
            }
            $arrival = Carbon::parse($room->arrival_date ?: $booking->arrival_date)->startOfDay();
            $departure = Carbon::parse($room->departure_date ?: $booking->departure_date)->startOfDay();
            $roomDates = $dates->filter(fn (Carbon $date) => $date->gte($arrival) && $date->lt($departure)
                && $date->gte($bookingArrival) && $date->lt($bookingDeparture) && $date->lte($systemDate));
            if ($roomDates->isEmpty()) {
                return response()->json(['success' => false, 'message' => "Phòng {$roomLabel} không có đêm nào hợp lệ trong khoảng ngày đã chọn (trong thời gian ở và không sau ngày hệ thống)."], 422);
            }
            foreach ($roomDates as $date) {
                $original = ServiceBill::where('RegisterId1', $booking->id)->where('RentalRoomId1', $room->id)->where('ServiceId', 'RM')->excludeSupplementalRoomCharge()->whereDate('Date', $date)->where('Edit', 0)->latest('Ma')->first();
                if ($original && ($original->PaymentId !== null || $this->hasVatInvoice($original))) {
                    return response()->json(['success' => false, 'message' => "Phòng {$roomLabel} ngày {$date->format('d/m/Y')}: chỉ điều chỉnh bill tiền phòng chưa thanh toán và chưa xuất VAT."], 422);
                }
                $items[] = [$room, $date, $original];
            }
        }

        $results = DB::transaction(function () use ($booking, $items, $data) {
            return array_map(fn (array $item) => $this->applyRoomRateAdjustment($booking, $item[0], $item[1], $item[2], $data), $items);
        });

        return response()->json([
            'success' => true,
            'message' => 'Đã điều chỉnh tiền phòng ' . count($results) . ' đêm.',
            'data' => ['count' => count($results), 'items' => $results],
        ]);
    }

    private function applyRoomRateAdjustment(Booking $booking, BookingRoom $room, Carbon $date, ?ServiceBill $original, array $data): array
    {
            $user = Auth::user()?->username ?? 'system'; $rate = round((float) $data['rate'], 2); $reason = trim($data['reason']);
            $guest = $room->guests->firstWhere('is_primary', true) ?: $room->guests->first();
            $originalAtMaster = $original && (!$original->RentalRoomId2 || (string) $original->RentalRoomId2 === '0') && (!$original->CustomerId2 || (string) $original->CustomerId2 === '0');
            $atMaster = $original ? (bool) $originalAtMaster : (bool) $booking->is_master_room_rate; $negative = null; $oldAmount = (float) ($original?->Amount ?? 0);
            if ($original) {
                $original->update(['Edit' => 1, 'Status' => 3, 'IsAdjustment' => true, 'UpdatedDate' => now(), 'DescriptionServive' => trim(($original->DescriptionServive ?: 'Dịch vụ phòng nghỉ') . ' (Điều chỉnh: ' . $reason . ')')]);
                $negative = $original->replicate();
                $this->negateMirroredBillAmounts($original, $negative); $negative->Edit = 1; $negative->Status = 3; $negative->PaymentId = null; $negative->VatId = null;
                $negative->Pack1 = (string) $original->Ma; $negative->AdjustmentBillId = $original->Ma; $negative->IsAdjustment = true;
                /* Task 459 (note 09/12): dòng âm là bản đảo của bill gốc nên mang đúng mô tả bill gốc (replicate sau khi đã ghi chú điều chỉnh). */ $this->stampReversalLineAtSystemDate($negative); $negative->save();
                $original->Pack1 = (string) $negative->Ma; $original->save();
                ServiceBillDetail::where('BillServiceId', $original->Ma)->delete(); BookingRoomService::where('service_bill_id', $original->Ma)->delete(); RoomNightBill::where('bill_id', $original->Ma)->delete();
            }
            $roomService = HotelService::where('code', 'RM')->first();
            $roomTaxProfile = HotelService::taxProfile($roomService);
            $baseDescription = $roomService
                ? $roomService->billDescription($room->room_number ?: $room->id, 'FO')
                : HotelService::describeForRoom('Dịch vụ phòng nghỉ', $room->room_number ?: $room->id);
            $bill = ServiceBill::create(['Date' => $date->toDateTimeString(), 'OpenTime' => now()->format('H:i'), 'Guest' => $guest?->guest?->full_name ?: $booking->booking_name, /* Dòng 543 (01/12): master vẫn lấy tên khách phòng */ 'DepartmentId' => 'FO', 'ServiceId' => 'RM', 'DescriptionServive' => $baseDescription, 'Quantity' => 1, 'Amount' => $rate, 'ServiceCharge' => $roomTaxProfile['service_charge'], 'SpecialTax' => $roomTaxProfile['special_tax'], 'Tax' => $roomTaxProfile['tax'], 'Currency' => $original?->Currency ?: 'VND', 'Exchange' => 1, 'Edit' => 0, 'Folio' => $original?->Folio ?: '1', 'RegisterId1' => $booking->id, 'RentalRoomId1' => $room->id, 'CustomerId1' => $guest?->guest_id, 'CompanyId1' => $booking->company_id, 'RegisterID2' => $booking->id, 'RentalRoomId2' => $atMaster ? null : $room->id, 'CustomerId2' => $atMaster ? null : $guest?->guest_id, 'CompanyId2' => $booking->company_id, 'Username' => $user, 'Status' => 1, 'Outlet' => 'FO', 'Year' => $date->year, 'Month' => $date->month, 'Day' => $date->day, 'CreatedUser' => $user, 'CreatedDate' => now(), 'CreatedHour' => now()->format('H:i'), 'AdjustmentBillId' => $original?->Ma, 'IsAdjustment' => true]);
            $adults = max(1, (int) $room->adults);
            $breakfastRate = (float) (HotelSetting::first()?->breakfast_adult_rate ?? 0);
            $breakfastAmount = $room->breakfast ? round($breakfastRate * $adults, 2) : 0;
            // Dòng 415/480: cộng ăn sáng trẻ em không phụ phí (nằm trong tiền phòng).
            $childBreakfast = app(\App\Services\ChildBreakfastService::class)->roomIncludedBreakfast($room, $date);
            $breakfastAmount = round($breakfastAmount + $childBreakfast['amount'], 2);
            $breakfastQuantity = ($room->breakfast ? $adults : 0) + $childBreakfast['quantity'];
            $breakfastService = HotelService::where('code', 'BF')->first();
            $breakfastTaxProfile = HotelService::taxProfile($breakfastService);
            $breakfastDescription = $breakfastService
                ? $breakfastService->billDescription($room->room_number ?: $room->id, 'FO')
                : HotelService::describeForRoom('Tiền ăn sáng người lớn', $room->room_number ?: $room->id);
            $rmBreakdown = TaxBreakdownService::breakdown($rate, $roomTaxProfile['service_charge'], $roomTaxProfile['special_tax'], $roomTaxProfile['tax']);
            $bfBreakdown = TaxBreakdownService::breakdown($breakfastAmount, $breakfastTaxProfile['service_charge'], $breakfastTaxProfile['special_tax'], $breakfastTaxProfile['tax']);
            $rmMinusBreakdown = TaxBreakdownService::breakdown(-$breakfastAmount, $roomTaxProfile['service_charge'], $roomTaxProfile['special_tax'], $roomTaxProfile['tax']);

            ServiceBillDetail::insert([
                ['BillServiceId' => $bill->Ma, 'Ma' => 1, 'DepartmentId' => 'FO', 'ServiceId' => 'RM', 'DescriptionServive' => $bill->DescriptionServive, 'OriginalRate' => $rmBreakdown['original_rate'], 'ServiceCharge' => $roomTaxProfile['service_charge'], 'SpecialTax' => $roomTaxProfile['special_tax'], 'Tax' => $roomTaxProfile['tax'], 'ServiceChargeAmount' => $rmBreakdown['service_charge_amount'], 'SpecialTaxAmount' => $rmBreakdown['special_tax_amount'], 'TaxAmount' => $rmBreakdown['tax_amount'], 'Amount' => $rate, 'Currency' => $bill->Currency, 'Exchange' => 1, 'DetailBillOriginalAmount' => $rmBreakdown['net_total'], 'OriginalAmount' => $rmBreakdown['net_total']],
                ['BillServiceId' => $bill->Ma, 'Ma' => 2, 'DepartmentId' => 'FO', 'ServiceId' => 'BF', 'DescriptionServive' => $breakfastDescription, 'OriginalRate' => $bfBreakdown['original_rate'], 'ServiceCharge' => $breakfastTaxProfile['service_charge'], 'SpecialTax' => $breakfastTaxProfile['special_tax'], 'Tax' => $breakfastTaxProfile['tax'], 'ServiceChargeAmount' => $bfBreakdown['service_charge_amount'], 'SpecialTaxAmount' => $bfBreakdown['special_tax_amount'], 'TaxAmount' => $bfBreakdown['tax_amount'], 'Amount' => $breakfastAmount, 'Currency' => $bill->Currency, 'Exchange' => 1, 'DetailBillOriginalAmount' => $bfBreakdown['net_total'], 'OriginalAmount' => $bfBreakdown['net_total']],
                ['BillServiceId' => $bill->Ma, 'Ma' => 3, 'DepartmentId' => 'FO', 'ServiceId' => 'RM', 'DescriptionServive' => $breakfastDescription, 'OriginalRate' => $rmMinusBreakdown['original_rate'], 'ServiceCharge' => $roomTaxProfile['service_charge'], 'SpecialTax' => $roomTaxProfile['special_tax'], 'Tax' => $roomTaxProfile['tax'], 'ServiceChargeAmount' => $rmMinusBreakdown['service_charge_amount'], 'SpecialTaxAmount' => $rmMinusBreakdown['special_tax_amount'], 'TaxAmount' => $rmMinusBreakdown['tax_amount'], 'Amount' => -$breakfastAmount, 'Currency' => $bill->Currency, 'Exchange' => 1, 'DetailBillOriginalAmount' => $rmMinusBreakdown['net_total'], 'OriginalAmount' => $rmMinusBreakdown['net_total']],
            ]);
            RoomNightBill::create(['bill_id' => $bill->Ma, 'adult' => $adults, 'child' => (int) $room->children_qty, 'is_room_night' => $this->roomNightFlag($room, $booking), 'breakfast_amount' => $breakfastAmount, 'date' => $date->toDateString(), 'room' => $room->room_number, 'room_type_id' => $room->room_class_id, 'breakfast' => $breakfastQuantity, 'extra_bed' => (int) $room->extra_bed_qty, 'rate_code' => $room->rate_code, 'rate' => $rate]);
            if (!$atMaster) BookingRoomService::updateOrCreate(['booking_room_id' => $room->id, 'service_code' => BookingRoomService::catalogCode(BookingRoomService::CODE_ROOM), 'service_date' => $date->toDateString()], ['guest_id' => $guest?->guest_id, 'service_bill_id' => $bill->Ma, 'service_bill_detail_no' => 1, 'service_name' => BookingRoomService::catalogName(BookingRoomService::CODE_ROOM, 'Tiền phòng'), 'quantity' => 1, 'rate' => $rate, 'total_amount' => $rate, 'department' => 'FO', 'note' => $bill->DescriptionServive, 'tax' => $roomTaxProfile['tax'], 'service_charge' => $roomTaxProfile['service_charge'], 'unit' => 'Đêm', 'folio' => $bill->Folio, 'is_room' => 1, 'is_posted' => 1, 'posted_at' => now(), 'created_by' => $user]);
            if ((bool) ($data['update_room_rate'] ?? false)) {
                if (($data['update_room_rate_scope'] ?? 'room') === 'booking') {
                    $booking->bookingRooms()->update(['rate' => $rate, 'base_price' => $rate]);
                } else {
                    $room->update(['rate' => $rate, 'base_price' => $rate]);
                }
            }
            return ['original_bill_id' => $original?->Ma, 'negative_bill_id' => $negative?->Ma, 'new_bill_id' => $bill->Ma];
    }

    public function postRoomCharge(Request $request)
    {
        $request->validate([
            'booking_room_id' => 'required_without:booking_id|nullable|string',
            'guest_id'        => 'nullable|string|max:50',
            'booking_id'      => 'nullable',
            'date_from'       => 'required|date',
            'date_to'         => 'required|date|after_or_equal:date_from',
            'mode'            => 'required|in:auto,update,surcharge',
            // Tự nhập tiền phòng được phép 0đ hoặc âm (cấn trừ tiền phòng).
            'rate'            => 'nullable|required_if:mode,update,surcharge|numeric',
            'charge_percent'  => 'nullable|numeric|min:0|max:100',
            'folio'           => 'nullable|integer|between:1,3',
            'description'     => 'nullable|string|max:400',
            'currency'        => 'nullable|string|max:3',
        ]);

        $roomId = $request->booking_room_id;
        $bookingId = $request->booking_id;

        $room = $roomId ? BookingRoom::find($roomId) : null;
        $booking = $room ? $room->booking : ($bookingId ? \App\Models\Booking::with('bookingRooms')->find($bookingId) : null);

        $selectedGuest = null;
        if ($room && $request->filled('guest_id')) {
            $selectedGuest = $room->guests()->with('guest')->where('guest_id', $request->guest_id)->first();
            if (!$selectedGuest) {
                return response()->json(['success' => false, 'message' => 'Khách được chọn không thuộc phòng này.'], 422);
            }
        }

        if (!$room && !$booking) {
            return response()->json(['success' => false, 'message' => 'Không tìm thấy phòng hoặc booking tương ứng.'], 404);
        }

        // Phòng day use = có bật "Ở theo giờ" (phòng hoặc booking) VÀ ngày đến
        // = ngày đi: được post tiền phòng đúng ngày đó. Phòng cùng ngày không bật
        // day use thì không có tiền phòng (Dòng 391/253).
        // Post tay cho 1 phòng: phòng ngày đến = ngày đi (kể cả không tick Ở theo giờ) vẫn post được tiền phòng
        // vào đúng ngày ở, khớp với form Thêm dịch vụ. Post từ Master giữ quy tắc Dòng 391.
        $allowSameDayWithoutDayUse = (bool) $room;
        $isDayUseStay = function (?BookingRoom $targetRoom, ?Booking $targetBooking = null) use ($allowSameDayWithoutDayUse): bool {
            if (!$allowSameDayWithoutDayUse && !($targetRoom?->is_day_use || $targetBooking?->is_day_use)) {
                return false;
            }
            $arr = $targetRoom?->arrival_date ?: $targetBooking?->arrival_date;
            $dep = $targetRoom?->departure_date ?: $targetBooking?->departure_date;
            if ($arr && $dep) {
                return Carbon::parse($arr)->startOfDay()->equalTo(Carbon::parse($dep)->startOfDay());
            }
            return false;
        };

        $isBookingPost = !$room && (bool) $booking;
        $roomsToPost = $room ? collect([$room]) : ($booking ? $booking->bookingRooms : collect());
        if ($room && $room->isVirtual()) {
            return response()->json(['success' => false, 'code' => 'virtual_room', 'message' => 'Không thể post tiền phòng RM vào folio phòng ảo.'], 422);
        }
        if ($isBookingPost) {
            $roomsToPost = $roomsToPost->reject(fn (BookingRoom $targetRoom) => $targetRoom->isVirtual())->values();
        }
        $roomsToPost = $roomsToPost->reject(fn (BookingRoom $targetRoom): bool =>
            !$isDayUseStay($targetRoom, $booking)
            && $targetRoom->arrival_date
            && $targetRoom->departure_date
            && $targetRoom->departure_date->lessThanOrEqualTo($targetRoom->arrival_date)
        )->values();
        if ($roomsToPost->isEmpty()) {
            $virtualOnly = $booking?->is_service_only || ($booking && $booking->bookingRooms->contains(fn (BookingRoom $targetRoom) => $targetRoom->isVirtual()));
            return response()->json([
                'success' => false,
                'code' => $virtualOnly ? 'virtual_room' : null,
                'message' => $virtualOnly
                    ? 'Booking chỉ chứa folio phòng ảo, không có tiền phòng để post.'
                    : 'Không có đêm lưu trú hợp lệ để post tiền phòng.',
            ], 422);
        }

        if (($booking && $booking->no_post) || ($room && $room->no_post)) {
            return response()->json([
                'success' => false,
                'message' => 'Phòng đang ở trạng thái No Post. Vui lòng kiểm tra lại thông tin.',
            ], 422);
        }

        // Phòng đã checkout vẫn được post lại tiền phòng (xóa bill rồi post lại khi
        // cần chỉnh giá), theo cấu hình AllowPostBillCheckedOutRoom và quyền user.
        $isCheckedOutRoom = $room && (int) $room->status === BookingRoom::STATUS_CHECKED_OUT;
        if ($isCheckedOutRoom) {
            $this->ensureCheckedOutPostingAllowed($room, $booking);
        }

        $systemDate = $this->avService->getSystemDate();
        $dateFrom   = Carbon::parse($request->date_from);
        $dateTo     = Carbon::parse($request->date_to);

        if ($isBookingPost && $request->mode === 'auto') {
            // Tiền phòng tự động từ Master chỉ áp dụng cho phòng đã gán số và đang Inhouse.
            $roomsToPost = $roomsToPost->filter(function ($targetRoom) {
                return (int) $targetRoom->status === BookingRoom::STATUS_CHECKED_IN
                    && filled(trim((string) $targetRoom->room_number));
            })->values();
            if ($roomsToPost->isEmpty()) {
                return response()->json(['success' => false, 'message' => 'Không có phòng Inhouse đã gán số phòng để post tiền phòng tự động.'], 422);
            }
        } elseif ($isBookingPost) {
            // Các chế độ Master khác vẫn bỏ qua phòng chưa đến trong toàn bộ khoảng ngày.
            $roomsToPost = $roomsToPost->filter(function ($targetRoom) use ($dateTo) {
                if (in_array((int) $targetRoom->status, [BookingRoom::STATUS_CANCELLED, BookingRoom::STATUS_CHECKED_OUT], true)) {
                    return false;
                }
                return Carbon::parse($targetRoom->arrival_date)->startOfDay()->lte($dateTo->copy()->startOfDay());
            })->values();
            if ($roomsToPost->isEmpty()) {
                return response()->json(['success' => false, 'message' => 'Không có phòng nào đã đến trong khoảng ngày được chọn để post tiền phòng.'], 422);
            }
        }

        $noPostSkippedRooms = [];
        if ($isBookingPost) {
            $noPostSkippedRooms = $roomsToPost
                ->filter(fn (BookingRoom $targetRoom) => (bool) $targetRoom->no_post)
                ->map(fn (BookingRoom $targetRoom) => $targetRoom->room_number ?: 'Phòng ' . $targetRoom->id)
                ->values()
                ->all();
            $roomsToPost = $roomsToPost
                ->reject(fn (BookingRoom $targetRoom) => (bool) $targetRoom->no_post)
                ->values();
        }

        $isDayUse = $isDayUseStay($room, $booking);
        // Giai đoạn post tiền phòng: từ ngày đến ban đầu (phòng late check-in vẫn charge lại được đêm cũ)
        // đến đêm cuối trước ngày đi, được post trước cho tương lai. Phòng lẻ luôn được post bù vào ngày hệ thống.
        $systemDay = Carbon::parse($systemDate)->startOfDay();
        // Phòng đã checkout chỉ post lại trong giai đoạn đã ở, không post bù vào ngày hệ thống.
        $systemDatePosting = !$isBookingPost && !$isCheckedOutRoom && $this->isSystemDatePosting($dateFrom, $dateTo, $systemDate);
        $actualArrival = Carbon::parse($room?->arrival_date ?: $booking->arrival_date)->startOfDay();
        $stayStart = $room ? $this->originalArrivalDate($room) : $actualArrival->copy();
        $rawDeparture = Carbon::parse($room?->departure_date ?: $booking->departure_date)->startOfDay();
        $stayEnd = $isDayUse
            ? $actualArrival->copy()
            : $rawDeparture->copy()->subDay();
        if (!$systemDatePosting && ($stayEnd->lt($stayStart)
            || $dateFrom->copy()->startOfDay()->lt($stayStart)
            || $dateTo->copy()->startOfDay()->gt($stayEnd))) {
            return response()->json([
                'success' => false,
                'message' => $isDayUse
                    ? 'Ngày tiền phòng phải nằm trong ngày lưu trú của phòng trong ngày (Day use).'
                    : 'Ngày tiền phòng phải nằm từ ngày đến đến đêm cuối trước ngày đi.',
            ], 422);
        }

        foreach ($roomsToPost as $targetRoom) {
            $roomArrival = $this->originalArrivalDate($targetRoom);
            if ((int) $targetRoom->status === BookingRoom::STATUS_CANCELLED) {
                return response()->json(['success' => false, 'message' => 'Phòng đã hủy, không thể post tiền phòng.'], 422);
            }
            if (!$isBookingPost && !$systemDatePosting && $dateFrom->copy()->startOfDay()->lt($roomArrival)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Không thể post tiền phòng trước ngày đến của phòng ' . ($targetRoom->room_number ?: $targetRoom->id) . '.',
                ], 422);
            }
        }

        if ($dateFrom->lt(Carbon::parse($systemDate)) && !$this->canOperateOldDay()) {
            return response()->json(['success' => false, 'message' => 'Không có quyền post bill cho ngày cũ.'], 403);
        }

        $folio    = $request->folio ?? 1;
        $currency = $request->currency ?? 'VND';
        $mode     = $request->mode; // 'auto' | 'update' | 'surcharge'
        $chargePercent = (float) ($request->charge_percent ?? 100);
        $user     = Auth::user()?->username ?? 'system';
        $roomService = HotelService::where('code', 'RM')->first();
        $breakfastService = HotelService::where('code', 'BF')->first();
        $roomTaxProfile = HotelService::taxProfile($roomService);
        $breakfastTaxProfile = HotelService::taxProfile($breakfastService);

        $setting = HotelSetting::first();
        $createdBills = [];
        $postedRooms = [];
        $skippedRooms = [];
        $logPostedRooms = [];

        DB::transaction(function () use (
            $roomsToPost, $booking, $setting, $isBookingPost,
            $dateFrom, $dateTo, $folio, $currency, $mode,
            $request, $selectedGuest, $user, $roomService, $breakfastService,
            $roomTaxProfile, $breakfastTaxProfile,
            $chargePercent, &$createdBills,
            &$postedRooms, &$logPostedRooms, &$skippedRooms, $isDayUseStay,
            $systemDatePosting, $systemDay
        ) {
            foreach ($roomsToPost as $targetRoom) {
                $roomLabel = $targetRoom->room_number ?: 'Phòng ' . $targetRoom->id;
                $primaryGuest = $targetRoom->guests()->where('is_primary', 1)->with('guest')->first()
                                ?: $targetRoom->guests()->with('guest')->first();
                $billGuest = (!$isBookingPost && $selectedGuest) ? $selectedGuest : $primaryGuest;
                $guestId   = $billGuest?->guest_id;
                $guestName = $billGuest?->guest?->full_name ?: ($booking?->booking_name ?: 'Khách lẻ');
                $sendRoomRateToMaster = (bool) ($booking?->is_master_room_rate);
                // Dòng 543 (note 01/12): bill tự động chuyển về master vẫn ghi Guest = tên khách phát sinh của mã phòng thuê 1 (CustomerId1), không lấy tên đăng ký.
                $currentGuestName = $guestName;
                $currentRentalRoomId = $sendRoomRateToMaster ? null : $targetRoom->id;
                $currentGuestId = $sendRoomRateToMaster ? null : $guestId;

                $current = $dateFrom->copy()->startOfDay();
                $roomArrival = $this->originalArrivalDate($targetRoom);
                $roomDeparture = Carbon::parse($targetRoom->departure_date ?: $booking?->departure_date)->startOfDay();
                $isTargetRoomDayUse = $isDayUseStay($targetRoom, $booking);
                $roomLastOccupiedNight = $isTargetRoomDayUse
                    ? Carbon::parse($targetRoom->arrival_date)->startOfDay()
                    : $roomDeparture->copy()->subDay();
                // Post từ Master: mỗi phòng chỉ chạy các đêm thuộc giai đoạn ở của chính phòng đó.
                if ($isBookingPost && $current->lt($roomArrival)) {
                    $current = $roomArrival->copy();
                }

                while ($current->lte($dateTo)
                    && ($current->lte($roomLastOccupiedNight) || ($systemDatePosting && $current->eq($systemDay)))) {
                    // Xác định giá phòng theo mode
                    if ($mode === 'auto') {
                        // Tự động: ưu tiên giá dịch vụ tự động (booking_room_services service_code=RM)
                        $rmService = BookingRoomService::where('booking_room_id', $targetRoom->id)
                            ->where('service_code', BookingRoomService::CODE_ROOM)
                            ->whereDate('service_date', $current->toDateString())
                            ->first();

                        $rate = 0.0;
                        // Phản hồi HKT 22/12 + Dòng 371:
                        // - Mã giá FOC*/HU* luôn giữ 0đ (không rơi xuống base_price/RoomRatePlan/StandardRate).
                        // - Tôn trọng giá RM theo đêm (booking_room_services) và giá booking_rooms.rate kể cả 0đ;
                        //   chỉ fallback khi rate thực sự NULL.
                        $rateCodeUpper = strtoupper(trim((string) ($targetRoom->rate_code ?? '')));
                        $isComplimentaryRateCode = str_starts_with($rateCodeUpper, 'FOC')
                            || str_starts_with($rateCodeUpper, 'HU');

                        $hasExplicitNightRate = false;
                        if ($isComplimentaryRateCode) {
                            $rate = 0.0;
                            $hasExplicitNightRate = true;
                        } elseif ($rmService && $rmService->rate !== null) {
                            $rate = (float) $rmService->rate;
                            $hasExplicitNightRate = true;
                        } elseif ($targetRoom->rate !== null) {
                            $rate = (float) $targetRoom->rate;
                            $hasExplicitNightRate = true;
                        } elseif ((float) $targetRoom->base_price > 0) {
                            $rate = (float) $targetRoom->base_price;
                        }

                        // Tra cứu theo mã giá phòng (rate_code) và loại phòng (room_class_id) nếu giá bằng 0
                        if (!$hasExplicitNightRate && $rate <= 0 && !empty($targetRoom->rate_code)) {
                            $plan = \App\Models\RoomRatePlan::where('RateCode', $targetRoom->rate_code)->first();
                            if ($plan && is_array($plan->Period)) {
                                foreach ($plan->Period as $row) {
                                    if (isset($row['roomClassId']) && (string)$row['roomClassId'] === (string)$targetRoom->room_class_id) {
                                        $rate = (float)($row['price'] ?? 0);
                                        if ($rate > 0) break;
                                    }
                                }
                            }
                        }

                        // Tra cứu theo giá chuẩn (StandardRate) của loại phòng nếu vẫn bằng 0
                        if (!$hasExplicitNightRate && $rate <= 0 && !empty($targetRoom->room_class_id)) {
                            $stdRate = \App\Models\StandardRate::where('room_class_id', $targetRoom->room_class_id)->value('room_price');
                            if ($stdRate && (float)$stdRate > 0) {
                                $rate = (float)$stdRate;
                            }
                        }
                    } else { // update hoặc surcharge
                        $rate = (float)$request->rate;
                    }

                    if ($mode === 'auto') $rate = round($rate * $chargePercent / 100, 2);

                    $isRoomNight = ($mode === 'surcharge')
                        ? 0
                        : $this->roomNightFlag($targetRoom, $booking);
                    $totalAmount = $rate;

                    // Lấy giá ăn sáng (chỉ tách ăn sáng khi mode === 'auto' và có ăn sáng)
                    $breakfastAmount = 0;
                    $breakfastQuantity = 0;
                    if ($mode === 'auto' && $targetRoom->breakfast) {
                        $breakfastRate   = (float)($setting?->breakfast_adult_rate ?? 0);
                        $breakfastAmount = round($breakfastRate * max(1, (int)$targetRoom->adults) * $chargePercent / 100, 2);
                        $breakfastQuantity = $breakfastAmount > 0 ? max(1, (int)$targetRoom->adults) : 0;
                    }
                    // Dòng 415/480: ăn sáng trẻ em không phụ phí nằm trong tiền phòng -> tách cùng dòng BF.
                    if ($mode === 'auto') {
                        $childBreakfast = app(\App\Services\ChildBreakfastService::class)->roomIncludedBreakfast($targetRoom, $current);
                        $breakfastAmount = round($breakfastAmount + $childBreakfast['amount'] * $chargePercent / 100, 2);
                        $breakfastQuantity += $childBreakfast['quantity'];
                    }

                    // Bổ sung tiền phòng (surcharge) vẫn là tiền phòng RM, chỉ khác is_room_night = 0
                    // và không tách ăn sáng; không dùng mã ER (phụ thu).
                    $serviceCode = 'RM';
                    $serviceName = BookingRoomService::catalogName('RM', 'Dịch vụ phòng nghỉ');
                    $serviceTaxProfile = $roomTaxProfile;
                    // Mô tả tiền phòng đúng như người dùng nhập ở màn hình post; bỏ trống hoặc chỉ là tên dịch vụ mặc định
                    // thì dùng mô tả "Tên dịch vụ + số phòng" (dòng 543, vd "Dịch vụ phòng nghỉ 101").
                    $defaultTargetDesc = $roomService
                        ? $roomService->billDescription($targetRoom->room_number ?: $targetRoom->id, 'FO')
                        : HotelService::describeForRoom($serviceName, $targetRoom->room_number ?: $targetRoom->id);
                    $inputDesc = trim((string) $request->input('description', ''));
                    $plainServiceNames = array_filter([
                        'Dịch vụ phòng nghỉ', $serviceName, $roomService?->name, $roomService?->billDescription(null, 'FO'),
                    ]);
                    $targetDesc = ($inputDesc === '' || in_array($inputDesc, $plainServiceNames, true))
                        ? $defaultTargetDesc
                        : $inputDesc;
                    $breakfastDesc = $breakfastService
                        ? $breakfastService->billDescription($targetRoom->room_number ?: $targetRoom->id, 'FO')
                        : HotelService::describeForRoom('Tiền ăn sáng người lớn', $targetRoom->room_number ?: $targetRoom->id);

                    $setupBillIds = $this->postPendingSetupServicesForDate($targetRoom, $current, $user);
                    array_push($createdBills, ...$setupBillIds);

                    if ($mode === 'auto') {
                        $existingBill = ServiceBill::where('RegisterId1', $booking?->id)
                            ->where('RentalRoomId1', $targetRoom->id)
                            ->where('ServiceId', 'RM')
                            ->whereDate('Date', $current->toDateString())
                            ->where('Status', 1)
                            ->where('Edit', 0)
                            ->when($isRoomNight, fn ($q) => $q->excludeSupplementalRoomCharge())
                            ->first();
                        $hasMovedRoomNight = !$existingBill
                            && app(\App\Services\BookingRoomMoveService::class)
                                ->hasPostedRoomNight($targetRoom, $current, (bool) $isRoomNight);
                        if ($existingBill || $hasMovedRoomNight) {
                            // Phòng đã có tiền phòng cho ngày này -> Bỏ qua không thêm lại
                            if (!in_array($roomLabel, $skippedRooms)) {
                                $skippedRooms[] = $roomLabel;
                            }
                            $current->addDay();
                            continue;
                        }
                    }

                    if ($mode === 'update') {
                        $existingBill = ServiceBill::where('RegisterId1', $booking?->id)
                            ->where('RentalRoomId1', $targetRoom->id)
                            ->where('ServiceId', 'RM')
                            ->whereDate('Date', $current->toDateString())
                            ->where('Status', 1)
                            ->where('Edit', 0)
                            ->when($isRoomNight, fn ($q) => $q->excludeSupplementalRoomCharge())
                            ->first();
                        if (!$existingBill && app(\App\Services\BookingRoomMoveService::class)
                            ->hasPostedRoomNight($targetRoom, $current, (bool) $isRoomNight)) {
                            if (!in_array($roomLabel, $skippedRooms)) {
                                $skippedRooms[] = $roomLabel;
                            }
                            $current->addDay();
                            continue;
                        }
                        if ($existingBill) {
                            $existingBill->update([
                                'Amount'             => $totalAmount,
                                'DescriptionServive' => $targetDesc,
                                'ServiceCharge'      => $serviceTaxProfile['service_charge'],
                                'SpecialTax'         => $serviceTaxProfile['special_tax'],
                                'Tax'                => $serviceTaxProfile['tax'],
                                'Folio'              => (string)$folio,
                                'Username'           => $user,
                            ]);
                            $bill = $existingBill;
                        } else {
                            $bill = ServiceBill::create([
                                'Date'               => $current->startOfDay()->toDateTimeString(),
                                'OpenTime'           => now()->format('H:i'),
                                'Guest'              => $currentGuestName,
                                'DepartmentId'       => 'FO',
                                'ServiceId'          => $serviceCode,
                                'DescriptionServive' => $targetDesc,
                                'Quantity'           => 1,
                                'Amount'             => $totalAmount,
                                'ServiceCharge'      => $serviceTaxProfile['service_charge'],
                                'SpecialTax'         => $serviceTaxProfile['special_tax'],
                                'Tax'                => $serviceTaxProfile['tax'],
                                'Currency'           => $currency,
                                'Exchange'           => 1,
                                'Edit'               => 0,
                                'Folio'              => (string)$folio,
                                'RegisterId1'        => $booking?->id,
                                'RentalRoomId1'      => $targetRoom->id,
                                'CustomerId1'        => $guestId,
                                'CompanyId1'         => $booking?->company_id,
                                'RegisterID2'        => $booking?->id,
                                'RentalRoomId2'      => $currentRentalRoomId,
                                'CustomerId2'        => $currentGuestId,
                                'CompanyId2'         => $booking?->company_id,
                                'Username'           => $user,
                                'Status'             => 1,
                                'Outlet'             => 'FO',
                                'Year'               => $current->year,
                                'Month'              => $current->month,
                                'Day'                => $current->day,
                                'CreatedUser'        => $user,
                                'CreatedDate'        => now(),
                                'CreatedHour'        => now()->format('H:i'),
                            ]);
                        }
                    } else {
                        $bill = ServiceBill::create([
                            'Date'               => $current->startOfDay()->toDateTimeString(),
                            'OpenTime'           => now()->format('H:i'),
                            'Guest'              => $currentGuestName,
                            'DepartmentId'       => 'FO',
                            'ServiceId'          => $serviceCode,
                            'DescriptionServive' => $targetDesc,
                            'Quantity'           => 1,
                            'Amount'             => $totalAmount,
                            'ServiceCharge'      => $serviceTaxProfile['service_charge'],
                            'SpecialTax'         => $serviceTaxProfile['special_tax'],
                            'Tax'                => $serviceTaxProfile['tax'],
                            'Currency'           => $currency,
                            'Exchange'           => 1,
                            'Edit'               => 0,
                            'Folio'              => (string)$folio,
                            'RegisterId1'        => $booking?->id,
                            'RentalRoomId1'      => $targetRoom->id,
                            'CustomerId1'        => $guestId,
                            'CompanyId1'         => $booking?->company_id,
                            'RegisterID2'        => $booking?->id,
                            'RentalRoomId2'      => $currentRentalRoomId,
                            'CustomerId2'        => $currentGuestId,
                            'CompanyId2'         => $booking?->company_id,
                            'Username'           => $user,
                            'Status'             => 1,
                            'Outlet'             => 'FO',
                            'Year'               => $current->year,
                            'Month'              => $current->month,
                            'Day'                => $current->day,
                            'CreatedUser'        => $user,
                            'CreatedDate'        => now(),
                            'CreatedHour'        => now()->format('H:i'),
                        ]);
                    }

                // Insert Sp3001 (service_bill_details)
                // Nghiệp vụ: Nếu mode == 'auto' và phòng có ăn sáng (breakfast=true) & breakfastAmount > 0:
                // Insert 3 dòng:
                // 1. Dòng RM: Amount = totalAmount
                // 2. Dòng BF: Amount = breakfastAmount
                // 3. Dòng RM trừ: Amount = -breakfastAmount
                if ($mode === 'auto' && $breakfastAmount > 0) {
                    // Dòng 1: RM (Tiền phòng gốc)
                    $rmBreakdown = TaxBreakdownService::breakdown($totalAmount, $serviceTaxProfile['service_charge'], $serviceTaxProfile['special_tax'], $serviceTaxProfile['tax']);
                    ServiceBillDetail::create([
                        'BillServiceId'            => $bill->Ma,
                        'Ma'                       => 1,
                        'DepartmentId'             => 'FO',
                        'ServiceId'                => $serviceCode,
                        'DescriptionServive'       => $targetDesc,
                        'OriginalRate'             => $rmBreakdown['original_rate'],
                        'ServiceCharge'            => $serviceTaxProfile['service_charge'],
                        'SpecialTax'               => $serviceTaxProfile['special_tax'],
                        'Tax'                      => $serviceTaxProfile['tax'],
                        'ServiceChargeAmount'      => $rmBreakdown['service_charge_amount'],
                        'SpecialTaxAmount'         => $rmBreakdown['special_tax_amount'],
                        'TaxAmount'                => $rmBreakdown['tax_amount'],
                        'Amount'                   => $totalAmount,
                        'Currency'                 => $currency,
                        'Exchange'                 => 1,
                        'DetailBillOriginalAmount' => $rmBreakdown['net_total'],
                        'OriginalAmount'           => $rmBreakdown['net_total'],
                        'DiscountAmount'           => 0,
                        'IncreaseAmount'           => 0,
                    ]);

                    // Dòng 2: BF (Tiền ăn sáng)
                    $bfBreakdown = TaxBreakdownService::breakdown($breakfastAmount, $breakfastTaxProfile['service_charge'], $breakfastTaxProfile['special_tax'], $breakfastTaxProfile['tax'], max(1, $breakfastQuantity));
                    ServiceBillDetail::create([
                        'BillServiceId'            => $bill->Ma,
                        'Ma'                       => 2,
                        'Quantity'                 => max(1, $breakfastQuantity),
                        'DepartmentId'             => 'FO',
                        'ServiceId'                => 'BF',
                        'DescriptionServive'       => $breakfastDesc,
                        'OriginalRate'             => $bfBreakdown['original_rate'],
                        'ServiceCharge'            => $breakfastTaxProfile['service_charge'],
                        'SpecialTax'               => $breakfastTaxProfile['special_tax'],
                        'Tax'                      => $breakfastTaxProfile['tax'],
                        'ServiceChargeAmount'      => $bfBreakdown['service_charge_amount'],
                        'SpecialTaxAmount'         => $bfBreakdown['special_tax_amount'],
                        'TaxAmount'                => $bfBreakdown['tax_amount'],
                        'Amount'                   => $breakfastAmount,
                        'Currency'                 => $currency,
                        'Exchange'                 => 1,
                        'DetailBillOriginalAmount' => $bfBreakdown['net_total'],
                        'OriginalAmount'           => $bfBreakdown['net_total'],
                        'DiscountAmount'           => 0,
                        'IncreaseAmount'           => 0,
                    ]);

                    // Dòng 3: RM trừ (Trừ tiền ăn sáng trong tiền phòng)
                    $rmMinusBreakdown = TaxBreakdownService::breakdown(-$breakfastAmount, $roomTaxProfile['service_charge'], $roomTaxProfile['special_tax'], $roomTaxProfile['tax']);
                    ServiceBillDetail::create([
                        'BillServiceId'            => $bill->Ma,
                        'Ma'                       => 3,
                        'DepartmentId'             => 'FO',
                        'ServiceId'                => 'RM',
                        'DescriptionServive'       => $breakfastDesc, // Dòng 416: RM âm cùng mô tả với BF
                        'OriginalRate'             => $rmMinusBreakdown['original_rate'],
                        'ServiceCharge'            => $roomTaxProfile['service_charge'],
                        'SpecialTax'               => $roomTaxProfile['special_tax'],
                        'Tax'                      => $roomTaxProfile['tax'],
                        'ServiceChargeAmount'      => $rmMinusBreakdown['service_charge_amount'],
                        'SpecialTaxAmount'         => $rmMinusBreakdown['special_tax_amount'],
                        'TaxAmount'                => $rmMinusBreakdown['tax_amount'],
                        'Amount'                   => -$breakfastAmount,
                        'Currency'                 => $currency,
                        'Exchange'                 => 1,
                        'DetailBillOriginalAmount' => $rmMinusBreakdown['net_total'],
                        'OriginalAmount'           => $rmMinusBreakdown['net_total'],
                        'DiscountAmount'           => 0,
                        'IncreaseAmount'           => 0,
                    ]);
                } else {
                    // Mode 'update' hoặc 'surcharge' hoặc không có ăn sáng: Chỉ 1 dòng dịch vụ
                    $singleBreakdown = TaxBreakdownService::breakdown($totalAmount, $serviceTaxProfile['service_charge'], $serviceTaxProfile['special_tax'], $serviceTaxProfile['tax']);
                    ServiceBillDetail::create([
                        'BillServiceId'            => $bill->Ma,
                        'Ma'                       => 1,
                        'DepartmentId'             => 'FO',
                        'ServiceId'                => $serviceCode,
                        'DescriptionServive'       => $targetDesc,
                        'OriginalRate'             => $singleBreakdown['original_rate'],
                        'ServiceCharge'            => $serviceTaxProfile['service_charge'],
                        'SpecialTax'               => $serviceTaxProfile['special_tax'],
                        'Tax'                      => $serviceTaxProfile['tax'],
                        'ServiceChargeAmount'      => $singleBreakdown['service_charge_amount'],
                        'SpecialTaxAmount'         => $singleBreakdown['special_tax_amount'],
                        'TaxAmount'                => $singleBreakdown['tax_amount'],
                        'Amount'                   => $totalAmount,
                        'Currency'                 => $currency,
                        'Exchange'                 => 1,
                        'DetailBillOriginalAmount' => $singleBreakdown['net_total'],
                        'OriginalAmount'           => $singleBreakdown['net_total'],
                        'DiscountAmount'           => 0,
                        'IncreaseAmount'           => 0,
                    ]);
                }

                // Insert room_night_bills (SP3004)
                // Mode 'surcharge' -> IsRoomNight = 0
                // Mode 'auto' hoặc 'update' -> IsRoomNight = 1
                RoomNightBill::create([
                    'bill_id'          => $bill->Ma,
                    'adult'            => max(1, (int)$targetRoom->adults),
                    'child'            => (int)$targetRoom->children_qty,
                    'is_room_night'    => $isRoomNight,
                    'breakfast_amount' => $breakfastAmount,
                    'extrabed_amount'  => (float)($targetRoom->extra_bed_rate ?? 0) * (int)($targetRoom->extra_bed_qty ?? 0),
                    'date'             => $current->toDateString(),
                    'room'             => $targetRoom->room_number,
                    'room_type_id'     => $targetRoom->room_class_id,
                    'breakfast'        => $breakfastQuantity ?? ($targetRoom->breakfast ? max(1, (int)$targetRoom->adults) : 0),
                    'extra_bed'        => (int)($targetRoom->extra_bed_qty ?? 0),
                    'rate_code'        => $targetRoom->rate_code,
                    'rate'             => $rate,
                ]);

                // Lưu vào booking_room_services
                // Bills sent to Master render from service_bills. Keeping a room row
                // would make Checkout count the same room charge twice.
                $billIsAtMaster = !$bill->RentalRoomId2 || (string) $bill->RentalRoomId2 === '0';
                if ($billIsAtMaster) {
                    BookingRoomService::where('booking_room_id', $targetRoom->id)
                        ->where('service_bill_id', $bill->Ma)
                        ->delete();
                } elseif ($mode !== 'surcharge') {
                    // Cập nhật / Tự động: Cập nhật tiền phòng chuẩn của ngày đó
                    BookingRoomService::updateOrCreate(
                        [
                            'booking_room_id' => $targetRoom->id,
                            'service_code'    => 'RM',
                            'service_date'    => $current->toDateString(),
                        ],
                        [
                            'service_name'   => BookingRoomService::catalogName(BookingRoomService::CODE_ROOM, 'Tiền phòng'),
                            'guest_id'       => $guestId,
                            'service_bill_id' => $bill->Ma,
                            'service_bill_detail_no' => 1,
                            'quantity'       => 1,
                            'rate'           => $rate,
                            'total_amount'   => $totalAmount,
                            'department'     => 'FO',
                            'note'           => $targetDesc,
                            'tax'            => $roomTaxProfile['tax'],
                            'service_charge' => $roomTaxProfile['service_charge'],
                            'unit'           => 'Đêm',
                            'folio'          => $folio,
                            'is_room'        => 1,
                            'is_posted'      => 1,
                            'posted_at'      => now(),
                            'created_by'     => $user,
                        ]
                    );
                }

                $createdBills[] = $bill->Ma;
                if (!in_array($roomLabel, $postedRooms)) {
                    $postedRooms[] = $roomLabel;
                }
                $logPostedRooms[(string) $targetRoom->id] = $targetRoom->room_number ?: (string) $targetRoom->id;
                $current->addDay();
            }
            }
        });

        // Xây dựng thông báo chi tiết
        $msgParts = [];
        if (count($postedRooms) > 0) {
            $msgParts[] = 'đã post tiền phòng thành công cho các phòng: ' . implode(', ', $postedRooms);
        }
        if (count($skippedRooms) > 0) {
            $msgParts[] = 'bỏ qua các phòng đã được post trước đó: ' . implode(', ', $skippedRooms);
        }
        if (count($noPostSkippedRooms) > 0) {
            $msgParts[] = 'bỏ qua các phòng đang bật No Post: ' . implode(', ', $noPostSkippedRooms);
        }
        $finalMessage = ucfirst(implode('; ', $msgParts) ?: 'Không có phòng nào được xử lý.');

        try {
            // Dòng 53, 67: log thêm tiền phòng (tự động / nhập tay có hoặc không tính công suất)
            \App\Services\ActivityLogService::logRoomCharge(
                $booking?->id,
                $logPostedRooms,
                (string) $request->mode,
                $dateFrom->toDateString(),
                $dateTo->toDateString(),
                $request->filled('rate') ? (float) $request->rate : null,
                $request
            );
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Log room charge error: ' . $e->getMessage());
        }

        return response()->json([
            'success'       => true,
            'message'       => $finalMessage,
            'posted_rooms'  => $postedRooms,
            'skipped_rooms' => $skippedRooms,
            'skipped_no_post_rooms' => $noPostSkippedRooms,
            'bill_ids'      => $createdBills,
        ]);
    }

    /**
     * Post các dịch vụ đã setup trong Booking cùng ngày với tiền phòng.
     *
     * @return array<int, int>
     */
    private function postPendingSetupServicesForDate(BookingRoom $room, Carbon $serviceDate, string $user): array
    {
        // Phụ thu ăn sáng trẻ em lưu ở chi tiết ăn sáng được post cùng tiền phòng.
        // Chạy trước để dòng phụ thu cũ cùng ngày (nếu có) không bị post trùng.
        $childBreakfastBillIds = app(\App\Services\ChildBreakfastService::class)
            ->postForDate($room, $serviceDate, $user);

        // Dòng 465: dữ liệu cũ (trước khi có releaseSetupServicesOfCancelledBill) còn dòng cài sẵn trỏ tới bill
        // đã xóa (Status 3, Edit 1) và is_posted = 1 -> coi như chưa post để post lại. Mirror thật của bill
        // đã xóa bị xóa mềm khi hủy nên không lọt vào đây; bỏ dòng buồng phòng và phụ thu ăn sáng trẻ em (xử lý riêng).
        $childBreakfast = app(\App\Services\ChildBreakfastService::class);
        $services = BookingRoomService::where('booking_room_id', $room->id)
            ->whereDate('service_date', $serviceDate->toDateString())
            ->where('service_code', '!=', BookingRoomService::CODE_ROOM)
            ->where(function ($query) {
                $query->where(function ($pending) {
                    $pending->where('is_posted', 0)->whereNull('service_bill_id');
                })->orWhere(function ($stale) {
                    $stale->whereNull('housekeeping_service_bill_id')
                        ->whereIn('service_bill_id', ServiceBill::query()->select('Ma')->where('Status', 3)->where('Edit', 1));
                });
            })
            ->lockForUpdate()
            ->get()
            ->reject(fn (BookingRoomService $service) => $service->service_bill_id !== null
                && $childBreakfast->isChildBreakfastCode((string) $service->service_code))
            ->values();
        // Cùng mã dịch vụ đã có dòng chờ post (vd dòng kế hoạch giá mới - dòng 351) thì bỏ dòng cũ trỏ bill đã xóa,
        // tránh post trùng.
        $pendingCodes = $services->whereNull('service_bill_id')
            ->map(fn (BookingRoomService $service) => strtoupper((string) $service->service_code))
            ->unique();
        $services = $services->reject(fn (BookingRoomService $service) => $service->service_bill_id !== null
            && $pendingCodes->contains(strtoupper((string) $service->service_code)))->values();

        if ($services->isEmpty()) {
            return $childBreakfastBillIds;
        }

        $booking = $room->booking;
        $primaryGuest = $room->guests()->where('is_primary', 1)->with('guest')->first()
            ?: $room->guests()->with('guest')->first();
        $guestId = $primaryGuest?->guest_id;
        $guestName = $primaryGuest?->guest?->full_name ?: ($booking?->booking_name ?: 'Khách lẻ');
        $createdBillIds = $childBreakfastBillIds;

        foreach ($services as $service) {
            $foService = HotelService::where('code', $service->service_code)->first();
            if (!$foService) {
                continue;
            }

            // Dòng 351: dòng kế hoạch (giá sửa sau khi đã post) chỉ được post khi
            // bill cũ cùng mã/ngày đã bị xóa, tránh chạy trùng dịch vụ.
            $alreadyPosted = BookingRoomService::where('booking_room_id', $room->id)
                ->where('service_code', $service->service_code)
                ->whereDate('service_date', $serviceDate->toDateString())
                ->where('id', '!=', $service->id)
                ->whereIn('service_bill_id', ServiceBill::query()->select('Ma')->where('Status', '!=', 3))
                ->exists();
            if ($alreadyPosted) {
                continue;
            }

            $quantity = (float) $service->quantity;
            $rate = (float) $service->rate;
            $totalAmount = $quantity * $rate;
            $description = $this->setupServiceBillDescription($service, $foService, $room->room_number ?: $room->id);
            $isRoomFolio = (int) $service->is_room === 1;
            $date = Carbon::parse($service->service_date);

            $bill = ServiceBill::create([
                'Date'               => $date->copy()->startOfDay()->toDateTimeString(),
                'OpenTime'           => now()->format('H:i'),
                'Guest'              => $guestName,
                'DepartmentId'       => 'FO',
                'ServiceId'          => $foService->code,
                'DescriptionServive' => $description,
                'Quantity'           => $quantity,
                'Amount'             => $totalAmount,
                'ServiceCharge'      => (float) ($foService->service_charge ?? 0),
                'SpecialTax'         => (float) ($foService->special_tax ?? 0),
                'Tax'                => (float) ($foService->tax ?? 0),
                'Currency'           => 'VND',
                'Exchange'           => 1,
                'Edit'               => 0,
                'Folio'              => (string) $service->folio,
                'RegisterId1'        => $booking?->id,
                'RentalRoomId1'      => $room->id,
                'CustomerId1'        => $guestId,
                'CompanyId1'         => $booking?->company_id,
                'RegisterID2'        => $booking?->id,
                'RentalRoomId2'      => $isRoomFolio ? $room->id : null,
                'CustomerId2'        => $isRoomFolio ? $guestId : null,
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

            $bd = TaxBreakdownService::breakdown($totalAmount, (float) ($foService->service_charge ?? 0), (float) ($foService->special_tax ?? 0), (float) ($foService->tax ?? 0));
            ServiceBillDetail::create([
                'BillServiceId'            => $bill->Ma,
                'Ma'                       => 1,
                'DepartmentId'             => 'FO',
                'ServiceId'                => $foService->code,
                'DescriptionServive'       => $description,
                'OriginalRate'             => $bd['original_rate'],
                'ServiceCharge'            => (float) ($foService->service_charge ?? 0),
                'SpecialTax'               => (float) ($foService->special_tax ?? 0),
                'Tax'                      => (float) ($foService->tax ?? 0),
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
                'updated_by'             => $user,
            ]);

            $createdBillIds[] = $bill->Ma;
        }

        return $createdBillIds;
    }

    private function resolveNewHousekeepingBillTaxProfile(array $meta, array $items, $products): array
    {
        $outletProfile = [
            'service_charge' => (float) ($meta['default_service_charge'] ?? 0),
            'special_tax' => (float) ($meta['default_special_tax'] ?? 0),
            'tax' => (float) ($meta['default_tax'] ?? 0),
        ];

        if ($outletProfile['service_charge'] > 0 || $outletProfile['special_tax'] > 0 || $outletProfile['tax'] > 0) {
            return $outletProfile;
        }

        $serviceCode = (string) ($meta['service'] ?? $meta['outlet'] ?? '');
        if ($serviceCode !== '') {
            $hotelService = HotelService::where('code', $serviceCode)->first();
            if ($hotelService) {
                $serviceProfile = [
                    'service_charge' => (float) ($hotelService->service_charge ?? 0),
                    'special_tax' => (float) ($hotelService->special_tax ?? 0),
                    'tax' => (float) ($hotelService->tax ?? 0),
                ];
                if ($serviceProfile['service_charge'] > 0 || $serviceProfile['special_tax'] > 0 || $serviceProfile['tax'] > 0) {
                    return $serviceProfile;
                }
            }
        }

        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }
            $itemProfile = $this->housekeepingItemTaxProfile($item, $products->get($item['id'] ?? null));
            if ($itemProfile['service_charge'] > 0 || $itemProfile['special_tax'] > 0 || $itemProfile['tax'] > 0) {
                return $itemProfile;
            }
        }

        return $outletProfile;
    }

    private function housekeepingItemTaxProfile(array $item, ?Product $product, ?array $fallbackProfile = null): array
    {
        $profile = [
            'service_charge' => (float) ($product?->service_charge_percent ?? $item['service_charge'] ?? 0),
            'special_tax' => (float) ($product?->special_tax_percent ?? $item['special_tax'] ?? 0),
            'tax' => (float) ($product?->tax_percent ?? $item['tax'] ?? 0),
        ];

        // Khi điều chỉnh hóa đơn từ Checkout hoặc dòng không gắn Product (id dạng 'adjustment-...') bị gửi 0/0/0,
        // fallback về thuế/phí header của hóa đơn để không xóa mất ServiceChargeAmount / TaxAmount chi tiết.
        if (
            $product === null
            && $fallbackProfile !== null
            && $profile['service_charge'] <= 0
            && $profile['special_tax'] <= 0
            && $profile['tax'] <= 0
        ) {
            return $fallbackProfile;
        }

        return $profile;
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

    protected function canOperateOldDay(): bool
    {
        return app(\App\Services\HistoricalDateOperationPermissionService::class)->allows(
            Auth::user(),
            request()->attributes->get('_branch_id')
        );
    }

    /** Ngày đến ban đầu của phòng: late check-in dời ngày đến nhưng vẫn cho post lại các đêm từ ngày đến cũ. */
    private function originalArrivalDate(BookingRoom $room): Carbon
    {
        $arrival = Carbon::parse($room->arrival_date)->startOfDay();
        $lateCheckinFrom = $room->lateCheckins()->min('late_checkin_date');
        if (!$lateCheckinFrom) {
            return $arrival;
        }
        $originalArrival = Carbon::parse($lateCheckinFrom)->startOfDay();

        return $originalArrival->lt($arrival) ? $originalArrival : $arrival;
    }

    /** Post đúng một ngày là ngày hệ thống: luôn hợp lệ để bổ sung bill/tiền phòng ngoài giai đoạn ở. */
    private function isSystemDatePosting(Carbon $dateFrom, Carbon $dateTo, $systemDate): bool
    {
        $systemDay = Carbon::parse($systemDate)->startOfDay();

        return $dateFrom->copy()->startOfDay()->eq($systemDay) && $dateTo->copy()->startOfDay()->eq($systemDay);
    }

    /**
     * Thông số RoleUserPostBillCheckedOutRoom (note 27/11): chỉ role trong thông số được post bill cho
     * Master booking và phòng đã check out ở Đăng ký cũ. Master ở Đăng ký cũ gồm booking đã check out
     * và booking còn chờ check out Master nhưng mọi phòng lưu trú đã check out.
     */
    private function ensureCheckedOutPostingAllowed(?BookingRoom $room, ?Booking $booking): void
    {
        $isCheckedOutTarget = (int) ($room?->status ?? -1) === BookingRoom::STATUS_CHECKED_OUT
            || ((int) ($booking?->status ?? -1) === Booking::STATUS_CHECKOUT)
            || (!$room && $booking && $this->allStayRoomsCheckedOut($booking));

        if (!$isCheckedOutTarget) {
            return;
        }

        if (!app(\App\Services\CheckoutRoleConfigService::class)->canPostToCheckedOutTarget(Auth::user(), request()->attributes->get('_branch_id'))) {
            // Note 30/10: câu thông báo không kèm tên thông số.
            abort(403, 'Tài khoản không có quyền post bill cho Booking/ Phòng đã check out');
        }
    }

    /** Master chờ check out: booking còn phòng lưu trú (bỏ phòng hủy/đã chuyển, phòng ảo) và tất cả đã check out. */
    private function allStayRoomsCheckedOut(Booking $booking): bool
    {
        $stayRooms = $booking->bookingRooms()
            ->whereNotIn('status', [BookingRoom::STATUS_CANCELLED, BookingRoom::STATUS_MOVED])
            ->get()
            ->reject(fn (BookingRoom $stayRoom) => $stayRoom->isVirtual());

        return $stayRooms->isNotEmpty()
            && $stayRooms->every(fn (BookingRoom $stayRoom) => (int) $stayRoom->status === BookingRoom::STATUS_CHECKED_OUT);
    }
    /**
     * Charge noshow cho 1 phòng noshow
     * POST /bookings/{bookingId}/rooms/{roomId}/charge-noshow
     */
    public function chargeNoshow(Request $request, $bookingId, $roomId)
    {
        $request->validate([
            'date_from'     => 'required|date',
            'date_to'       => 'required|date|after_or_equal:date_from',
            'rate'          => 'required|numeric|min:0',
            'auto_rate'     => 'required|boolean',
            'is_room_night' => 'nullable|integer|in:0,1',
            'description'   => 'required|string|max:400',
            'reason'        => 'nullable|string|max:400',
        ]);

        $room = BookingRoom::where('booking_id', $bookingId)->find($roomId);
        if (!$room) {
            return response()->json(['success' => false, 'message' => 'Không tìm thấy phòng thuê!'], 404);
        }

        $booking = $room->booking;
        if ($booking?->no_post || $room->no_post) {
            return response()->json([
                'success' => false,
                'message' => 'Phòng đang ở trạng thái No Post. Vui lòng kiểm tra lại thông tin.',
            ], 422);
        }

        // Dòng 532: phòng late check-in (noshow one day) chưa tới vẫn ở trạng thái Đặt trước,
        // chỉ được charge bù các ngày vắng đã ghi nhận trong late_checkins.
        $lateCheckinDates = $room->lateCheckins()->where('status', 1)->get()
            ->map(fn ($late) => Carbon::parse($late->late_checkin_date)->toDateString())
            ->unique()->values()->all();
        $isLateCheckinRoom = intval($room->status) === BookingRoom::STATUS_BOOKED && $lateCheckinDates !== [];

        if (intval($room->status) !== BookingRoom::STATUS_NOSHOW && !$isLateCheckinRoom) {
            return response()->json([
                'success' => false,
                'message' => 'Phòng thuê không ở trạng thái Noshow, không thể thực hiện charge tiền.',
            ], 422);
        }

        $user = Auth::user()?->username ?? 'system';

        $dateFrom = Carbon::parse($request->date_from)->startOfDay();
        $dateTo = Carbon::parse($request->date_to)->startOfDay();

        // Dòng 652: charge cho ngày trước ngày hệ thống phải có quyền thao tác ngày cũ
        // (dùng chung cho màn Đăng ký và tab Phòng noshow ở màn Sang ngày).
        if ($dateFrom->lt(Carbon::parse($this->avService->getSystemDate())->startOfDay()) && !$this->canOperateOldDay()) {
            return response()->json([
                'success' => false,
                'message' => 'Tài khoản không có quyền charge noshow cho ngày cũ (RuleUserCorrectOrPostBillPaymentOldDay).',
            ], 403);
        }

        if ($isLateCheckinRoom) {
            for ($night = $dateFrom->copy(); $night->lte($dateTo); $night->addDay()) {
                $nightStr = $night->toDateString();
                if (!in_array($nightStr, $lateCheckinDates, true)) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Ngày ' . $night->format('d/m/Y') . ' không phải ngày vắng (noshow one day) của phòng này nên không thể charge.',
                    ], 422);
                }
                $alreadyCharged = ServiceBill::where('RentalRoomId1', $room->id)
                    ->where('ServiceId', 'RM')
                    ->where('Status', 1)
                    ->whereDate('Date', $nightStr)
                    ->exists();
                if ($alreadyCharged) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Ngày ' . $night->format('d/m/Y') . ' đã có tiền phòng, không thể charge trùng.',
                    ], 422);
                }
            }
        }

        // Dòng 508 (note 22/11): từ ngày đến ngày là các ngày dịch vụ được charge, tính cả hai đầu;
        // mỗi ngày là 1 bill tiền phòng riêng, không gộp thành 1 bill tổng.
        $nights = [];
        for ($night = $dateFrom->copy(); $night->lte($dateTo); $night->addDay()) {
            $nights[] = $night->copy();
        }

        // Tiền từng đêm: tự động = giá phòng đã thiết lập cho đêm đó; tự nhập = chia đều tổng nhập, đêm cuối nhận phần lẻ.
        $nightAmounts = [];
        if ($request->auto_rate) {
            foreach ($nights as $night) {
                $nightAmounts[] = $this->noshowNightRate($room, $night);
            }
        } else {
            $totalManual = (float) $request->rate;
            $each = floor($totalManual / count($nights));
            foreach ($nights as $i => $night) {
                $nightAmounts[] = $i === count($nights) - 1 ? $totalManual - $each * (count($nights) - 1) : $each;
            }
        }

        // Lấy khách chính của phòng
        $primaryGuest = $room->guests()->where('is_primary', 1)->first();
        if (!$primaryGuest) {
            $primaryGuest = $room->guests()->first();
        }
        $roomTaxProfile = HotelService::taxProfile(HotelService::where('code', 'RM')->first());

        $bills = DB::transaction(function () use ($booking, $room, $nights, $nightAmounts, $primaryGuest, $user, $request, $roomTaxProfile) {
            $created = [];
            foreach ($nights as $index => $night) {
                $totalAmount = $nightAmounts[$index];

                // 1. Tạo ServiceBill (SP3000)
                $bill = ServiceBill::create([
                    'Date'               => $night->toDateString(),
                    'OpenTime'           => now()->format('H:i'),
                    'Guest'              => $primaryGuest?->guest?->full_name ?: $booking->booking_name,
                    'DepartmentId'       => 'FO',
                    'ServiceId'          => 'RM',
                    'DescriptionServive' => $request->description,
                    'Quantity'           => 1,
                    'Amount'             => $totalAmount,
                    'ServiceCharge'      => $roomTaxProfile['service_charge'],
                    'SpecialTax'         => $roomTaxProfile['special_tax'],
                    'Tax'                => $roomTaxProfile['tax'],
                    'Currency'           => 'VND',
                    'Exchange'           => 1,
                    'Edit'               => 0,
                    'Folio'              => '1',

                    // Quan hệ theo yêu cầu:
                    // sp3000.RegisterId1=NULL , RentalRoomId1, CustomerId1= mã phòng, khách của phòng thao tác
                    // RegisterID2= mã bk , RentalRoomId2, CustomerId2=NULL
                    'RegisterId1'        => null,
                    'RentalRoomId1'      => $room->id,
                    'CustomerId1'        => $primaryGuest?->guest_id,
                    'CompanyId1'         => $booking->company_id,

                    'RegisterID2'        => $booking->id,
                    'RentalRoomId2'      => null,
                    'CustomerId2'        => null,
                    'CompanyId2'         => null,

                    'Username'           => $user,
                    'Status'             => 1, // Active
                    'Outlet'             => 'FO',
                    'Year'               => $night->year,
                    'Month'              => $night->month,
                    'Day'                => $night->day,
                    'CreatedUser'        => $user,
                    'CreatedDate'        => now(),
                    'CreatedHour'        => now()->format('H:i'),
                ]);

                // 2. Tạo ServiceBillDetail (SP3001) - 1 dòng RM, không tách ăn sáng
                $singleBreakdown = TaxBreakdownService::breakdown($totalAmount, $roomTaxProfile['service_charge'], $roomTaxProfile['special_tax'], $roomTaxProfile['tax']);
                ServiceBillDetail::create([
                    'BillServiceId'            => $bill->Ma,
                    'Ma'                       => 1,
                    'DepartmentId'             => 'FO',
                    'ServiceId'                => 'RM',
                    'DescriptionServive'       => $request->description,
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
                    'DiscountAmount'           => 0,
                    'IncreaseAmount'           => 0,
                ]);

                // 3. Tạo RoomNightBill (SP3004)
                RoomNightBill::create([
                    'bill_id'          => $bill->Ma,
                    'adult'            => max(1, (int)$room->adults),
                    'child'            => (int)$room->children_qty,
                    'is_room_night'    => $request->has('is_room_night') ? (int)$request->is_room_night : 0,
                    'breakfast_amount' => 0,
                    'extrabed_amount'  => 0,
                    'date'             => $night->toDateString(),
                    'room'             => $room->room_number,
                    'room_type_id'     => $room->room_class_id,
                    'breakfast'        => 0,
                    'extra_bed'        => 0,
                    'rate_code'        => $room->rate_code,
                    'rate'             => $totalAmount,
                ]);

                $created[] = $bill;
            }

            // 4. Nếu booking đang ở trạng thái 4 (Noshow), cập nhật status = 0 để hiện ở Checkout Hóa đơn
            if (intval($booking->status) === Booking::STATUS_NO_SHOW) {
                $booking->update([
                    'status' => Booking::STATUS_RESERVATION, // 0
                    'updated_by' => $user,
                ]);
            }

            return $created;
        });

        event(new \App\Events\ReservationUpdated($bookingId, 'charge_noshow', "Charge noshow cho phòng {$room->room_number} thành công"));

        return response()->json([
            'success' => true,
            'message' => 'Charge tiền phòng noshow thành công!',
            'data'    => $bills,
        ]);
    }

    /**
     * Giá phòng của một đêm để charge noshow: mã giá FOC%/HU% luôn giữ 0đ;
     * ưu tiên giá RM đã thiết lập cho đêm đó (kể cả 0đ), sau đó booking_rooms.rate (kể cả 0đ),
     * chỉ fallback base_price khi rate là NULL. Đồng bộ với post tiền phòng khi sang ngày.
     */
    private function noshowNightRate(BookingRoom $room, Carbon $night): float
    {
        $rateCodeUpper = strtoupper(trim((string) ($room->rate_code ?? '')));
        if (str_starts_with($rateCodeUpper, 'FOC') || str_starts_with($rateCodeUpper, 'HU')) {
            return 0.0;
        }

        $rmService = BookingRoomService::where('booking_room_id', $room->id)
            ->where('service_code', 'RM')
            ->whereDate('service_date', $night->toDateString())
            ->first();
        if ($rmService && $rmService->rate !== null) {
            return (float) $rmService->rate;
        }

        if ($room->rate !== null) {
            return (float) $room->rate;
        }

        return (float) ($room->base_price ?? 0);
    }

    /**
     * Day-use contributes revenue by default but contributes an occupancy
     * room-night only when the legacy setting explicitly enables it.
     * Keep aligned with NightAuditController::roomNightFlag(): equal dates
     * alone (e.g. shifted Late Check-in / early checkout) must not flip this flag.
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
