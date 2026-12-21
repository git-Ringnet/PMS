<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\BookingRoom;
use App\Models\BookingRoomGuest;
use App\Models\BankAccount;
use App\Models\Payment;
use App\Models\PaymentSequence;
use App\Models\PaymentDebtSettlement;
use App\Models\PaymentMethod;
use App\Models\SalesInvoice;
use App\Models\Shift;
use App\Models\ServiceBill;
use App\Services\RoomAvailabilityService;
use App\Services\TaxBreakdownService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * PaymentController — Quản lý đặt cọc (Deposit) & Advance Payment
 * Theo nghiệp vụ mục 4.9 — PLAN_NGHIEP_VU_DAT_PHONG.md
 *
 * Endpoints:
 *   GET    /bookings/{bookingId}/payments          — Danh sách cọc của booking
 *   POST   /bookings/{bookingId}/payments          — Tạo cọc mới
 *   PUT    /payments/{id}                          — Cập nhật cọc
 *   DELETE /payments/{id}                          — Xóa cọc (tạo dòng âm đối trừ)
 *   POST   /payments/{id}/split                    — Tách cọc
 *   POST   /payments/{id}/transfer                 — Chuyển cọc sang booking khác
 *   GET    /payment-methods                        — Lấy danh sách phương thức thanh toán
 */
class PaymentController extends Controller
{
    public function __construct(protected RoomAvailabilityService $avService) {}

    protected function getSystemDate(): string
    {
        $latest = \App\Models\SystemDateRoll::latest('id')->first();
        return $latest
            ? Carbon::parse($latest->system_date)->toDateString()
            : now()->timezone('Asia/Ho_Chi_Minh')->toDateString();
    }

    protected function canOperateOldDay(): bool
    {
        return app(\App\Services\HistoricalDateOperationPermissionService::class)->allows(
            Auth::user(),
            request()->attributes->get('_branch_id')
        );
    }

    private function normalizePaymentTime(?string $time): string
    {
        $time = trim((string) $time);
        if ($time === '') {
            return now()->format('H:i');
        }

        foreach (['H:i', 'H:i:s'] as $format) {
            try {
                $parsed = Carbon::createFromFormat('!' . $format, $time);
                if ($parsed !== false) {
                    return $parsed->format('H:i');
                }
            } catch (\Throwable) {
                // Try the next accepted legacy-compatible format.
            }
        }

        throw \Illuminate\Validation\ValidationException::withMessages([
            'open_time' => ['Giờ thanh toán không hợp lệ.'],
        ]);
    }

    private function shiftContainsTime(Shift $shift, string $time): bool
    {
        if (!$shift->start_time || !$shift->end_time) {
            return false;
        }

        $minuteOfDay = static fn (string $value): int => ((int) substr($value, 0, 2) * 60) + (int) substr($value, 3, 2);
        $minute = $minuteOfDay($time);
        $start = $minuteOfDay((string) $shift->start_time);
        $end = $minuteOfDay((string) $shift->end_time);

        if ($start === $end) {
            return true;
        }

        // Use half-open ranges so adjacent shifts have one unambiguous owner.
        return $start < $end
            ? $minute >= $start && $minute < $end
            : $minute >= $start || $minute < $end;
    }

    /** Mã ca lưu vào payments.shift: tên ca (kể cả ca "0"), không có tên mới dùng id. */
    private function shiftCode(Shift $shift): string
    {
        $name = trim((string) $shift->name);

        return $name !== '' ? $name : (string) $shift->id;
    }

    private function resolvePaymentShift(?string $requestedShift, string $time): string
    {
        $shifts = Shift::query()->orderBy('id')->get();
        if ($shifts->isEmpty()) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'shift_id' => ['Chưa cấu hình ca làm việc. Không thể lưu thanh toán khi chưa có cấu hình ca hợp lệ.'],
            ]);
        }

        $requestedShift = trim((string) $requestedShift);
        if ($requestedShift !== '') {
            $selectedShift = $shifts->first(fn (Shift $shift) =>
                (string) $shift->id === $requestedShift || (string) $shift->name === $requestedShift
            );

            if (!$selectedShift || !$this->shiftContainsTime($selectedShift, $time)) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'shift_id' => ['Ca làm việc không khớp với giờ thanh toán. Vui lòng chọn lại ca và giờ trong ca đó.'],
                ]);
            }

            // Task 228: giao diện gửi id của ca (vd ca tên "1" có id 2) nhưng cột payments.shift phải lưu TÊN ca.
            return $this->shiftCode($selectedShift);
        }

        $matchingShift = $shifts->first(fn (Shift $shift) => $this->shiftContainsTime($shift, $time));
        if (!$matchingShift) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'shift_id' => ['Không tìm thấy ca làm việc phù hợp với giờ thanh toán.'],
            ]);
        }

        return $this->shiftCode($matchingShift);
    }

    private function companyAllowsCityLedger(Booking $booking): bool
    {
        $booking->loadMissing('company');

        return (bool) $booking->company?->sync_acc;
    }

    private function validateCityLedgerEligibility(?Booking $booking, array $payments): void
    {
        // Folio phòng ảo không có booking/công ty nên không được thanh toán công nợ (AC).
        if ($booking && $this->companyAllowsCityLedger($booking)) {
            return;
        }

        foreach ($payments as $payment) {
            $methodCode = $this->resolvePaymentMethodCode($payment['payment_method_id'] ?? 'CA');
            $method = PaymentMethod::where('code', $methodCode)->first();
            if (strtoupper((string) $methodCode) === 'AC' || (int) ($method?->payment_group ?? 0) === 4) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'payments' => ['Công ty của đăng ký chưa được phép thanh toán công nợ.'],
                ]);
            }
        }
    }

    /**
     * Dòng 146 / task 449: HTTT dùng cho đặt cọc / thanh toán trước.
     * Luôn loại HTTT đã ẩn (is_inactive) và nhóm công nợ/miễn phí (4, 5).
     * Riêng đặt cọc còn loại HTTT miễn phí (is_free, kể cả khi chưa gán nhóm) và công nợ AC.
     */
    private function depositMethodRejection(PaymentMethod $method, bool $isAdvance): ?string
    {
        if ($method->is_inactive) {
            return 'Hình thức "' . $method->name . '" đã ngừng sử dụng.';
        }
        if (in_array((int) $method->payment_group, [4, 5], true)
            || (!$isAdvance && ($method->is_free || strtoupper((string) $method->code) === 'AC'))) {
            return 'Hình thức "' . $method->name . '" không được dùng cho đặt cọc / thanh toán trước. Chỉ chấp nhận Tiền mặt, Thẻ/CK hoặc Voucher.';
        }

        return null;
    }

    /** Ca của thời điểm thao tác hiện tại (dùng cho dòng âm khi xóa/chuyển cọc); null nếu chưa cấu hình ca. */
    private function currentOperationShift(): ?string
    {
        try {
            return $this->resolvePaymentShift(null, now()->format('H:i'));
        } catch (\Illuminate\Validation\ValidationException) {
            return null;
        }
    }

    /** Nối ghi chú thao tác vào mô tả cọc, cắt theo độ dài cột description (255). */
    private function withOperationNote(string $description, string $note): string
    {
        return mb_substr(rtrim($description) . $note, 0, 255);
    }

    private function resolvePaymentMethodCode($input)
    {
        if (empty($input)) return null;
        if (is_numeric($input)) {
            $pm = PaymentMethod::find($input);
            return $pm ? $pm->code : (string) $input;
        }

        return (string) $input;
    }

    private function assertActiveDebtPayment(Payment $payment): void
    {
        if (strtoupper((string) $payment->payment_method_id) !== 'AC') {
            abort(422, 'Chỉ có thể giải trừ dòng thanh toán công nợ.');
        }

        if ((int) $payment->edit_flag !== 0 || (int) $payment->status === Payment::STATUS_DELETED) {
            abort(422, 'Dòng thanh toán công nợ đã bị xóa hoặc không còn hiệu lực.');
        }
    }

    private function resolveDebtSettlementMethod($input): PaymentMethod
    {
        $code = $this->resolvePaymentMethodCode($input);
        $method = PaymentMethod::where('code', $code)->first();

        if (!$method || $method->is_inactive || $method->is_free || in_array((int) $method->payment_group, [4, 5], true)) {
            abort(422, 'Hình thức giải trừ công nợ không hợp lệ.');
        }

        return $method;
    }

    /**
     * Allocate one settlement number per confirmed payment operation.
     * The sequence row is locked by the surrounding transaction so two
     * concurrent checkouts cannot receive the same payment_id.
     */
    private function nextSettlementCode(): string
    {
        $sequence = PaymentSequence::where('sequence_key', 'settlement')
            ->lockForUpdate()
            ->firstOrFail();

        // Existing installations may already contain random settlement
        // codes. Continue after the highest numeric code without rewriting
        // any historical data.
        if ((int) $sequence->current_value === 0) {
            // payment_id is an unsigned numeric column, so let the database
            // calculate the high-water mark instead of loading every legacy
            // code into PHP on the first settlement after deployment.
            $sequence->current_value = (int) (Payment::max('payment_id') ?? 0);
        }

        $sequence->current_value++;
        $sequence->save();

        return (string) $sequence->current_value;
    }

    /**
     * Allocate one sequential 8-digit bill ID for sales invoice.
     */
    private function nextInvoiceBillId(): string
    {
        $sequence = PaymentSequence::firstOrCreate(
            ['sequence_key' => 'sales_invoice'],
            ['current_value' => 0]
        );

        $sequence = PaymentSequence::where('sequence_key', 'sales_invoice')
            ->lockForUpdate()
            ->first();

        if ((int) $sequence->current_value === 0) {
            $maxId = (int) (SalesInvoice::max('id') ?? 0);
            $maxBill = (int) (SalesInvoice::max('bill_id') ?? 0);
            $sequence->current_value = max($maxId, $maxBill);
        }

        $sequence->current_value++;
        $sequence->save();

        return str_pad((string) $sequence->current_value, 8, '0', STR_PAD_LEFT);
    }

    private function getDepartmentId(Request $request)
    {
        return $request->input('department_id') 
            ?? $request->header('X-Department-ID') 
            ?? 'MR';
    }

    private function resolveDepositDepartment(Request $request): string
    {
        $department = $request->input('department_id');
        if ($department === null || trim((string) $department) === '' || strtolower((string) $department) === 'null') {
            $department = $request->header('X-Department-ID');
        }
        if ($department === null || trim((string) $department) === '' || strtolower((string) $department) === 'null') {
            return 'MR';
        }

        $department = strtoupper(trim((string) $department));
        if (in_array($department, ['FO', 'FRONTDESK', 'RECEPTION'], true)) {
            return 'FO';
        }
        if (in_array($department, ['MR', 'SALE', 'RESERVATION', 'BOOKING'], true)) {
            return 'MR';
        }

        abort(422, 'Bộ phận tạo cọc không hợp lệ. Chỉ chấp nhận MR hoặc FO.');
    }

    private function resolveDepositBankAccount(Request $request): ?BankAccount
    {
        return $this->resolveActiveBankAccount($request->input('bank_account_id'));
    }

    private function resolveActiveBankAccount($bankAccountId): ?BankAccount
    {
        if ($bankAccountId === null || $bankAccountId === '' || strtolower((string) $bankAccountId) === 'null') {
            return null;
        }

        $bankAccount = BankAccount::query()
            ->whereKey($bankAccountId)
            ->where('is_active', true)
            ->where('is_intermediary', false)
            ->first();
        if (!$bankAccount) {
            abort(422, 'Tài khoản ngân hàng không tồn tại hoặc đã ngừng sử dụng.');
        }

        return $bankAccount;
    }

    private function isTransferableDepositOrAdvance(Payment $payment): bool
    {
        $pack2 = strtoupper(trim((string) $payment->pack2));
        $pack4 = strtoupper(trim((string) $payment->pack4));

        return $pack4 === Payment::PACK4_ADVANCE
            || ($pack2 === Payment::PACK2_DEPOSIT && $pack4 !== 'PY');
    }

    private function bookingDepositAndAdvanceTotal($bookingId): float
    {
        return (float) Payment::where('booking_id', $bookingId)
            ->where(function ($query) {
                $query->where(function ($deposit) {
                    $deposit->where('pack2', Payment::PACK2_DEPOSIT)
                        ->where(function ($pack4) {
                            $pack4->whereNull('pack4')->orWhere('pack4', '!=', 'PY');
                        });
                })->orWhere('pack4', Payment::PACK4_ADVANCE);
            })
            ->where('edit_flag', 0)
            ->whereNull('deleted_at')
            ->sum('amount');
    }

    // =========================================
    // GET: Danh sách cọc của booking
    // =========================================
    public function index($bookingId)
    {
        $booking = Booking::findOrFail($bookingId);

        $payments = Payment::withTrashed()
            ->where('booking_id', $bookingId)
            ->with(['paymentMethod', 'bookingRoom.room', 'user', 'bankAccount'])
            ->orderBy('date')
            ->orderBy('id')
            ->get();

        $totalDeposit = $payments
            ->filter(fn (Payment $payment) => $payment->pack2 === Payment::PACK2_DEPOSIT && strtoupper((string) $payment->pack4) !== 'PY')
            ->where('edit_flag', 0)
            ->whereNull('deleted_at')
            ->sum('amount');

        return response()->json([
            'success'       => true,
            'data'          => $payments,
            'total_deposit' => $totalDeposit,
        ]);
    }

    /** GET /payments/{id}/debt-settlements */
    public function debtSettlements($id)
    {
        $payment = Payment::with(['booking.company'])->findOrFail($id);
        $this->assertActiveDebtPayment($payment);

        $settlements = PaymentDebtSettlement::with('paymentMethod')
            ->where('payment_id', $payment->id)
            ->orderBy('payment_date')
            ->orderBy('id')
            ->get();
        $settledAmount = $settlements->where('edit_flag', 0)->sum('amount');

        return response()->json([
            'success' => true,
            'data' => [
                'payment' => [
                    'id' => $payment->id,
                    'payment_code' => $payment->payment_id,
                    'company_name' => $payment->booking?->company?->name ?? 'KHÁCH LẺ',
                    'amount' => (float) $payment->amount,
                    'settled_amount' => (float) $settledAmount,
                    'remaining_amount' => max(0, (float) $payment->amount - (float) $settledAmount),
                    'currency' => $payment->currency ?? 'VND',
                ],
                'settlements' => $settlements,
            ],
        ]);
    }

    /** POST /payments/{id}/debt-settlements */
    public function storeDebtSettlement(Request $request, $id)
    {
        $validated = $request->validate([
            'payment_date' => ['required', 'date'],
            'payment_time' => ['nullable', 'date_format:H:i'],
            'payment_method_id' => ['required', 'string', 'max:50'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'description' => ['nullable', 'string', 'max:500'],
        ]);

        $systemDate = $this->getSystemDate();
        if (Carbon::parse($validated['payment_date'])->toDateString() > $systemDate) {
            return response()->json([
                'success' => false,
                'message' => 'Ngày giải trừ không được lớn hơn ngày hệ thống.',
            ], 422);
        }
        if (Carbon::parse($validated['payment_date'])->toDateString() < $systemDate && !$this->canOperateOldDay()) {
            return response()->json([
                'success' => false,
                'message' => 'Tài khoản không được phân quyền giải trừ công nợ cho ngày cũ (RuleUserCorrectOrPostBillPaymentOldDay).',
            ], 403);
        }

        $settlement = DB::transaction(function () use ($validated, $id) {
            $payment = Payment::whereKey($id)->lockForUpdate()->firstOrFail();
            $this->assertActiveDebtPayment($payment);
            $paymentMethod = $this->resolveDebtSettlementMethod($validated['payment_method_id']);

            $settledAmount = (float) PaymentDebtSettlement::where('payment_id', $payment->id)
                ->where('edit_flag', 0)
                ->sum('amount');
            $remainingAmount = max(0, (float) $payment->amount - $settledAmount);
            if ((float) $validated['amount'] > $remainingAmount + 0.00001) {
                abort(422, 'Số tiền giải trừ không được lớn hơn công nợ còn lại.');
            }

            return PaymentDebtSettlement::create([
                'payment_id' => $payment->id,
                'payment_date' => $validated['payment_date'],
                'payment_time' => $validated['payment_time'] ?? now()->format('H:i'),
                'payment_method_id' => $paymentMethod->code,
                'amount' => $validated['amount'],
                'currency' => $payment->currency ?? 'VND',
                'description' => $validated['description'] ?? null,
                'edit_flag' => 0,
                'created_by' => Auth::user()?->username ?? 'system',
            ]);
        });

        return response()->json(['success' => true, 'message' => 'Đã thêm giải trừ công nợ.', 'data' => $settlement], 201);
    }

    /** DELETE /payments/{id}/debt-settlements/{settlementId} */
    public function destroyDebtSettlement($id, $settlementId)
    {
        $payment = Payment::findOrFail($id);
        $this->assertActiveDebtPayment($payment);

        $settlement = PaymentDebtSettlement::where('payment_id', $payment->id)->findOrFail($settlementId);
        if ((int) $settlement->edit_flag === 1) {
            return response()->json(['success' => false, 'message' => 'Dòng giải trừ đã bị xóa.'], 422);
        }

        $systemDate = $this->getSystemDate();
        if (Carbon::parse($settlement->payment_date)->toDateString() < $systemDate && !$this->canOperateOldDay()) {
            return response()->json([
                'success' => false,
                'message' => 'Tài khoản không được phân quyền xóa giải trừ công nợ ngày cũ (RuleUserCorrectOrPostBillPaymentOldDay).',
            ], 403);
        }

        $settlement->update([
            'edit_flag' => 1,
            'deleted_by' => Auth::user()?->username ?? 'system',
            'deleted_at' => now(),
            'updated_by' => Auth::user()?->username ?? 'system',
        ]);

        return response()->json(['success' => true, 'message' => 'Đã xóa giải trừ công nợ.']);
    }

    /**
     * Task 473: đặt cọc phải có quyền fo.deposit.create/edit/delete (không dùng chung fo.payment.create).
     * Thanh toán trước (pack4 = ADVANCE, thao tác ở màn trả phòng) vẫn dùng quyền thanh toán fo.payment.create.
     */
    private function authorizeDepositAction(Request $request, bool $isAdvance, string $depositPermission): void
    {
        $user = $request->user();
        if (!$user || $user->isSuperAdmin()) {
            return;
        }
        // Thao tác từ màn Hóa đơn đã được xét theo quyền chức năng của màn (EnforceScreenFeatures).
        if ($request->attributes->get(\App\Http\Middleware\EnforceScreenFeatures::GRANTED)) {
            return;
        }

        $required = $isAdvance ? 'fo.payment.create' : $depositPermission;
        $branchId = $request->attributes->get('_branch_id');
        if (!$user->hasPermission($required, $branchId)) {
            abort(403, $isAdvance
                ? 'Bạn không có quyền thực hiện thao tác thanh toán trước.'
                : 'Bạn không có quyền thực hiện thao tác đặt cọc.');
        }
    }

    // =========================================
    // POST: Tạo cọc mới cho booking
    // POST /bookings/{bookingId}/payments
    // =========================================
    public function store(Request $request, $bookingId)
    {
        $this->authorizeDepositAction($request, $request->input('pack4') === Payment::PACK4_ADVANCE, 'fo.deposit.create');
        $booking = Booking::findOrFail($bookingId);

        // Không cho cọc booking đã checkout / đã xóa
        if (in_array($booking->status, [Booking::STATUS_CHECKOUT, Booking::STATUS_DELETED])) {
            return response()->json([
                'success' => false,
                'message' => 'Không thể thêm cọc cho booking đã checkout hoặc đã hủy!',
            ], 422);
        }

        $systemDate = $this->getSystemDate();
        if (!$request->has('date') || empty($request->date)) {
            $request->merge(['date' => $systemDate]);
        }

        $bookingRoomId = $request->booking_room_id;
        if ($bookingRoomId !== null && $bookingRoomId !== '' && $bookingRoomId !== 'null' && $bookingRoomId !== 'undefined') {
            $bookingRoomId = (string)$bookingRoomId;
            $exists = BookingRoom::where('booking_id', $bookingId)
                ->where(function($q) use ($bookingRoomId) {
                    $q->where('id', $bookingRoomId)
                      ->orWhere('room_number', $bookingRoomId);
                })
                ->first();
            if ($exists) {
                $bookingRoomId = $exists->id;
            } else {
                $bookingRoomId = null;
            }
        } else {
            $bookingRoomId = null;
        }
        $request->merge(['booking_room_id' => $bookingRoomId]);

        $request->validate([
            'date'              => 'required|date',
            'amount'            => 'required|numeric|min:0.01',
            'payment_method_id' => 'required',
            'description'       => 'nullable|string|max:255',
            'debit_account'     => 'nullable|string|max:100',
            'bank_account_id'   => 'nullable|integer|exists:bank_accounts,id',
            'booking_room_id'   => 'nullable',
            'image'             => 'nullable|file|image|max:4096',
            'guest_id'          => 'nullable|string|max:50',
            'folio_id'          => 'nullable|integer|between:1,3',
            'pack4'             => 'nullable|string|max:20',
            'open_time'         => 'nullable|date_format:H:i,H:i:s',
            'currency'          => 'nullable|string|max:10',
            'shift_id'          => 'nullable|string|max:20',
            'department_id'     => 'nullable|string|max:20',
        ]);

        $paymentTime = $this->normalizePaymentTime($request->input('open_time'));
        $paymentShift = $this->resolvePaymentShift($request->input('shift_id'), $paymentTime);
        $request->merge([
            'open_time' => $paymentTime,
            'shift_id' => $paymentShift,
        ]);

        // Kiểm tra quyền tạo cọc ngày cũ
        if (Carbon::parse($request->date)->toDateString() < $systemDate && !$this->canOperateOldDay()) {
            return response()->json([
                'success' => false,
                'message' => 'Tài khoản không được phân quyền thêm mới đặt cọc cho ngày cũ (RuleUserCorrectOrPostBillPaymentOldDay).',
            ], 403);
        }

        // Upload ảnh chứng từ cọc nếu có
        $imagePath = null;
        if ($request->hasFile('image')) {
            $imagePath = $request->file('image')->store('payments', 'public');
        }

        // Resolve payment_method code
        $pmCode = $this->resolvePaymentMethodCode($request->payment_method_id);
        $departmentId = $this->resolveDepositDepartment($request);
        $bankAccount = $this->resolveDepositBankAccount($request);
        $bankAccountId = $bankAccount?->id;
        $debitAccount = trim((string) $request->input('debit_account', ''));
        if ($debitAccount === '' || $debitAccount === 'Tài khoản ngân hàng') {
            $debitAccount = $bankAccount?->accounting_account;
        }

        $method = PaymentMethod::where('code', $pmCode)->orWhere('id', $request->payment_method_id)->first();
        if (!$method) {
            return response()->json([
                'success' => false,
                'message' => 'Hình thức thanh toán không hợp lệ.',
            ], 422);
        }

        if ($message = $this->depositMethodRejection($method, $request->pack4 === Payment::PACK4_ADVANCE)) {
            return response()->json(['success' => false, 'message' => $message], 422);
        }

        // Tạo mô tả mặc định nếu chưa có
        $description = $request->description
            ?? ($request->pack4 === 'AP' ? 'Advance Payment - ' . $method->name : 'Đặt cọc - ' . $method->name . ' - ' . $booking->booking_code);

        // Tạo hiển thị guest: mã booking + tên
        $guestDisplay = $booking->booking_code . ' - ' . $booking->booking_name;

        $payment = DB::transaction(function () use ($request, $bookingId, $booking, $description, $guestDisplay, $imagePath, $pmCode, $departmentId, $bankAccountId, $debitAccount) {
            $payment = Payment::create([
                'booking_id'        => $bookingId,
                'booking_room_id'   => $request->booking_room_id,
                'guest_id'          => $request->guest_id,
                'customer_id'       => $request->guest_id,
                'company_id'        => $booking->company_id,
                'date'              => $request->date,
                'open_time'         => $request->open_time ?: now()->format('H:i:s'),
                'guest_display'     => $guestDisplay,
                'description'       => $description,
                'amount'            => $request->amount,
                'currency'          => $request->currency ?: 'VND',
                'bank_account_id'   => $bankAccountId,
                'pack2'             => $request->pack4 === 'AP' ? null : Payment::PACK2_DEPOSIT,
                'pack4'             => $request->pack4 ?: null,
                'folio_id'          => $request->folio_id ?? 1,
                'payment_method_id' => $pmCode,
                'debit_account'     => $debitAccount,
                'department_id'     => $departmentId,
                // Advance Payment is an existing payment flow; keep its
                // outlet semantics unchanged while PMS deposits use RC.
                'outlet'            => $request->pack4 === Payment::PACK4_ADVANCE ? null : 'RC',
                'status'            => Payment::STATUS_PENDING,
                'edit_flag'         => 0,
                'shift'             => (string) $request->input('shift_id'),
                'created_by'        => Auth::user()?->username ?? 'system',
                'image_path'        => $imagePath,
            ]);

            // Cập nhật payment_value trên booking header = tổng cọc & tạm ứng
            $totalDeposit = $this->bookingDepositAndAdvanceTotal($bookingId);

            $booking->update(['payment_value' => $totalDeposit]);

            return $payment;
        });

        try {
            // Dòng 19, 59: "* Thêm Đặt Cọc Cho Đăng Ký: GAL22 - Tên Booking - PaymentMethod: BT - Số Tiền - Mô tả"
            $code = \App\Services\ActivityLogService::bookingCode($bookingId);
            $isAdvance = $request->pack4 === Payment::PACK4_ADVANCE;
            $roomPart = $payment->booking_room_id ? " - Mã phòng thuê: {$payment->booking_room_id}" : '';
            $desc = ($isAdvance ? "* Thêm Advance Cho Đăng Ký {$code}" : "* Thêm Đặt Cọc Cho Đăng Ký: {$code}")
                . $roomPart
                . " - Tên Booking: {$booking->booking_name} - PaymentMethod: {$payment->payment_method_id}"
                . ' - Số Tiền: ' . \App\Services\ActivityLogService::money($payment->amount)
                . " - Mô tả: {$payment->description}";
            \App\Services\ActivityLogService::record('Payment', $desc, [
                'screen' => $isAdvance ? \App\Support\ActivityScreen::CHECKOUT : \App\Support\ActivityScreen::REGISTRATION,
                'booking_code' => $code,
                'room_code' => $payment->booking_room_id,
                'target_type' => 'Payment',
                'target_id' => $payment->id,
                'target_label' => $code,
            ], $request);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Log deposit error: ' . $e->getMessage());
        }

        return response()->json([
            'success' => true,
            'data'    => $payment->load(['paymentMethod', 'bankAccount']),
            'message' => $request->pack4 === Payment::PACK4_ADVANCE
                ? 'Thanh toán trước thành công!'
                : 'Tạo cọc thành công!',
        ], 201);
    }

    // =========================================
    // PUT: Cập nhật cọc (Không cho phép sửa ngày và số tiền)
    // PUT /payments/{id}
    // =========================================
    public function update(Request $request, $id)
    {
        $payment = Payment::findOrFail($id);
        $this->authorizeDepositAction($request, $payment->pack4 === Payment::PACK4_ADVANCE, 'fo.deposit.edit');

        $descriptionOnly = $request->has('description') && !$request->has('payment_method_id');
        if ($payment->edit_flag !== 0 || $payment->status === Payment::STATUS_DELETED || (!$descriptionOnly && $payment->status !== Payment::STATUS_PENDING)) {
            return response()->json([
                'success' => false,
                'message' => 'Không thể sửa thanh toán đã hủy hoặc trường dữ liệu bị khóa.',
            ], 422);
        }

        $request->validate([
            'payment_method_id' => 'sometimes',
            'description'       => 'nullable|string|max:255',
        ]);

        // The UI only exposes active cash/card/bank/voucher methods, but the
        // API must enforce the same rule for quick edits and legacy clients.
        // Otherwise a deposit could be changed to debt/free-of-charge (group
        // 4/5) or to an unknown code while still remaining an active deposit.
        $paymentMethodCode = null;
        $paymentMethod = null;
        if ($request->has('payment_method_id')) {
            $paymentMethodCode = $this->resolvePaymentMethodCode($request->payment_method_id);
            $paymentMethod = PaymentMethod::where('code', $paymentMethodCode)->first();
            if (!$paymentMethod || $this->depositMethodRejection($paymentMethod, $payment->pack4 === Payment::PACK4_ADVANCE)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Hình thức thanh toán không hợp lệ cho đặt cọc.',
                ], 422);
            }
        }

        $logOldMethod = (string) $payment->payment_method_id;
        $logOldDescription = (string) $payment->description;

        DB::transaction(function () use ($request, $payment, $paymentMethodCode, $paymentMethod) {
            // Không cho sửa date và amount
            // A deposit correction may only change its payment method and note.
            // Date, amount, room, account, and receipt stay immutable.
            $data = $request->only(['description']);
            if ($request->has('payment_method_id')) {
                $data['payment_method_id'] = $paymentMethodCode;

                // The legacy edit flow keeps the deposit description in sync
                // with the selected payment method. If the method changes,
                // regenerate the description so it cannot advertise the old
                // method (including when an old client submitted a custom
                // description alongside the method).
                $oldMethodCode = strtoupper(trim((string) $payment->payment_method_id));
                $newMethodCode = strtoupper(trim((string) $paymentMethodCode));

                if ($oldMethodCode !== $newMethodCode && $paymentMethod) {
                    // Dòng 150: đổi HTTT thì mô tả theo HTTT mới nhưng KHÔNG làm mất ghi chú người dùng nhập thêm.
                    // Mô tả gửi lên vẫn dạng "Deposit (...)" (giao diện điền sẵn rồi người dùng gõ thêm) -> giữ nội dung,
                    // chỉ thay tên HTTT cũ bằng HTTT mới. Mô tả tự do không có dạng đó, hoặc không gửi -> tự sinh theo HTTT mới.
                    $sent = trim((string) $request->input('description', ''));
                    if ($sent !== '' && str_starts_with($sent, 'Deposit (')) {
                        $oldName = PaymentMethod::where('code', $payment->payment_method_id)->value('name');
                        $data['description'] = $oldName
                            ? str_replace('Deposit (' . $oldName . ')', 'Deposit (' . $paymentMethod->name . ')', $sent)
                            : $sent;
                    } else {
                        $roomNumber = $payment->bookingRoom?->room_number;
                        $data['description'] = 'Deposit (' . $paymentMethod->name . ')'
                            . ($roomNumber ? ' - Phòng ' . $roomNumber : '');
                    }
                }
            }
            $payment->update(array_merge(
                $data,
                ['updated_by' => Auth::user()?->username ?? 'system']
            ));

            // Sync payment_value trên booking header
            $totalDeposit = $this->bookingDepositAndAdvanceTotal($payment->booking_id);

            Booking::where('id', $payment->booking_id)->update(['payment_value' => $totalDeposit]);
        });

        // Dòng 22: "Sửa Đặt Cọc Cho Đăng Ký: GAL22  PaymentMethod:BT->CA - Mô tả:A -> B" (chỉ trường thay đổi)
        $fresh = $payment->fresh();
        $parts = [];
        if ($logOldMethod !== (string) $fresh->payment_method_id) {
            $parts[] = "PaymentMethod:{$logOldMethod}->{$fresh->payment_method_id}";
        }
        if ($logOldDescription !== (string) $fresh->description) {
            $parts[] = "Mô tả:{$logOldDescription} -> {$fresh->description}";
        }
        if ($parts) {
            $code = \App\Services\ActivityLogService::bookingCode($fresh->booking_id);
            $label = $fresh->pack4 === Payment::PACK4_ADVANCE ? 'Sửa Advance Cho Đăng Ký' : 'Sửa Đặt Cọc Cho Đăng Ký';
            $this->logPayment('Modify', "{$label}: {$code}  " . implode(' - ', $parts), $fresh, $request);
        }

        return response()->json([
            'success' => true,
            'data'    => $payment->fresh()->load(['paymentMethod', 'bankAccount']),
            'message' => 'Cập nhật cọc thành công!',
        ]);
    }

    /** Chuyển Folio cho cọc chưa được dùng để thanh toán. */
    public function transferFolio(Request $request, $id)
    {
        $validated = $request->validate([
            'folio_id' => 'required|integer|between:1,3',
            'payment_ids' => 'nullable|array|min:1',
            'payment_ids.*' => 'integer',
        ]);
        $paymentIds = array_unique(array_merge([(int) $id], array_map('intval', $validated['payment_ids'] ?? [])));

        DB::transaction(function () use ($paymentIds, $validated, $request) {
            $payments = Payment::whereIn('id', $paymentIds)->lockForUpdate()->get();
            if ($payments->count() !== count($paymentIds)) {
                abort(404, 'Không tìm thấy cọc.');
            }
            // Cọc/thanh toán trước chưa dùng vẫn theo quyền cọc; dòng thanh toán đã chốt dùng quyền route (fo.payment.create...).
            $payments->filter(fn (Payment $payment) => $this->isTransferableDepositOrAdvance($payment) && empty($payment->payment_id))
                ->each(fn (Payment $payment) => $this->authorizeDepositAction($request, $payment->pack4 === Payment::PACK4_ADVANCE, 'fo.deposit.edit'));
            // Dòng 476 (note 28/11): cả dòng đã thanh toán/đã chốt vẫn đổi folio được (chia folio để in bill);
            // chỉ chặn dòng đã xóa / đã chuyển đi.
            if ($payments->contains(fn (Payment $payment) => (int) $payment->edit_flag !== 0
                || in_array((int) $payment->status, [Payment::STATUS_DELETED, Payment::STATUS_TRANSFERRED], true))) {
                abort(422, 'Không thể chuyển Folio cho thanh toán đã xóa hoặc đã chuyển đi.');
            }

            $payments->each(function (Payment $payment) use ($validated) {
                $payment->update([
                    'folio_id' => $validated['folio_id'],
                    'updated_by' => Auth::user()?->username ?? 'system',
                ]);
            });
        });

        return response()->json([
            'success' => true,
            'message' => count($paymentIds) > 1 ? 'Đã chuyển các dòng thanh toán sang Folio mới.' : 'Đã chuyển thanh toán sang Folio mới.',
        ]);
    }

    // =========================================
    // DELETE: Xóa cọc — tạo dòng âm đối trừ (reversal)
    // DELETE /payments/{id}
    // =========================================
    public function destroy(Request $request, $id)
    {
        $validated = $request->validate([
            'reason' => 'required|string|min:1|max:1000',
        ]);
        $validated['reason'] = trim($validated['reason']);
        if ($validated['reason'] === '') {
            return response()->json([
                'success' => false,
                'message' => 'Vui lòng nhập lý do xóa cọc.',
                'errors' => ['reason' => ['Vui lòng nhập lý do xóa cọc.']],
            ], 422);
        }
        $payment = Payment::findOrFail($id);
        $this->authorizeDepositAction($request, $payment->pack4 === Payment::PACK4_ADVANCE, 'fo.deposit.delete');

        if ($payment->edit_flag !== 0) {
            return response()->json([
                'success' => false,
                'message' => 'Cọc / thanh toán này đã bị hủy hoặc đã được xử lý trước đó.',
            ], 422);
        }

        $systemDate = $this->getSystemDate();
        $isSettlementPayment = filled($payment->payment_id) || filled($payment->invoice_id);
        $hasPastSettlementLine = $isSettlementPayment
            ? $this->settlementPaymentRowsQuery($payment)->whereDate('date', '<', $systemDate)->exists()
            : Carbon::parse($payment->date)->toDateString() < $systemDate;
        if ($hasPastSettlementLine && !$this->canOperateOldDay()) {
            return response()->json([
                'success' => false,
                'message' => 'Tài khoản không được phân quyền xóa cọc / thanh toán cho ngày cũ (RuleUserCorrectOrPostBillPaymentOldDay). Chỉ được xóa cọc có ngày = ngày hệ thống.',
            ], 403);
        }

        $paymentId = (int) $payment->id;
        DB::transaction(function () use ($paymentId, $systemDate, $validated) {
            // Re-read and lock the source row inside the transaction. This
            // prevents two concurrent requests from both creating a reversal
            // for the same deposit after they passed the initial check.
            $payment = Payment::withTrashed()->whereKey($paymentId)->lockForUpdate()->first();
            if (!$payment || $payment->trashed() || (int) $payment->edit_flag !== 0) {
                abort(422, 'Cọc / thanh toán này đã bị hủy hoặc đã được xử lý trước đó.');
            }

            if (filled($payment->payment_id) || filled($payment->invoice_id)) {
                $this->cancelSettlementPaymentGroup($payment, $systemDate, $validated['reason']);
                return;
            }

            if (Carbon::parse($payment->date)->toDateString() < $systemDate && !$this->canOperateOldDay()) {
                abort(403, 'Tài khoản không được phân quyền xóa cọc / thanh toán cho ngày cũ (RuleUserCorrectOrPostBillPaymentOldDay).');
            }

            // Task 228: 2 dòng cọc cũ (dòng gốc + dòng âm) đều edit_flag=1, status=3 (đã xóa) và cùng mô tả
            // "nội dung cọc trước + Correct: lý do xóa" thay vì "[REVERSAL] + nội dung".
            $deletedDescription = $this->withOperationNote((string) $payment->description, ' Correct: ' . $validated['reason']);

            // Tạo dòng âm đối trừ với ngày hệ thống hiện tại
            $reversal = Payment::create([
                'booking_id'        => $payment->booking_id,
                'booking_room_id'   => $payment->booking_room_id,
                'company_id'        => $payment->company_id,
                'date'              => $systemDate,
                'open_time'         => now()->format('H:i:s'),
                'shift'             => $this->currentOperationShift(),
                'guest_display'     => $payment->guest_display,
                'description'       => $deletedDescription,
                'reason'            => $validated['reason'],
                'amount'            => -abs($payment->amount), // Số âm
                'guest_id'          => $payment->guest_id,
                'pack2'             => $payment->pack2,
                'pack4'             => $payment->pack4,
                'payment_method_id' => $payment->payment_method_id,
                'currency'          => $payment->currency,
                'bank_account_id'   => $payment->bank_account_id,
                'department_id'     => $payment->department_id,
                'outlet'            => $payment->outlet,
                'image_path'        => $payment->image_path,
                'reversal_ref'      => $payment->id,
                'status'            => Payment::STATUS_DELETED,
                'edit_flag'         => 1,
                'created_by'        => Auth::user()?->username ?? 'system',
            ]);

            // Đánh dấu dòng gốc đã hủy, lưu ref sang dòng âm
            $payment->update([
                'edit_flag'    => 1,
                'status'       => Payment::STATUS_DELETED,
                'description'  => $deletedDescription,
                'reversal_ref' => $reversal->id,
                'updated_by'   => Auth::user()?->username ?? 'system',
            ]);

            $payment->delete(); // Soft delete để cập nhật deleted_at

            // Sync payment_value
            $totalDeposit = $this->bookingDepositAndAdvanceTotal($payment->booking_id);
            Booking::where('id', $payment->booking_id)->update(['payment_value' => $totalDeposit]);
        });

        // Dòng 23, 60: "* Correct Đặt Cọc Cho Đăng Ký GAL9 - mã phòng thuê: G.. - Số tiền - PaymentMethod - Lý Do"
        $code = \App\Services\ActivityLogService::bookingCode($payment->booking_id);
        $methodName = PaymentMethod::where('code', $payment->payment_method_id)->value('name') ?? $payment->payment_method_id;
        $label = $isSettlementPayment ? 'Hủy Thanh Toán Cho Đăng Ký'
            : ($payment->pack4 === Payment::PACK4_ADVANCE ? 'Correct Advance Cho Đăng Ký' : 'Correct Đặt Cọc Cho Đăng Ký');
        $this->logPayment('Cancel', "* {$label} {$code}"
            . ($payment->booking_room_id ? " - mã phòng thuê: {$payment->booking_room_id}" : '')
            . ' - Số tiền: ' . \App\Services\ActivityLogService::money($payment->amount)
            . " - PaymentMethod: {$methodName} - Lý Do: {$validated['reason']}", $payment, $request);

        return response()->json([
            'success' => true,
            'message' => $isSettlementPayment
                ? 'Đã hủy toàn bộ lần thanh toán; cọc và thanh toán trước đã được trả về trạng thái chưa sử dụng.'
                : 'Đã xóa cọc / thanh toán thành công (tạo dòng đối trừ).',
        ]);
    }

    private function settlementPaymentRowsQuery(Payment $payment)
    {
        return Payment::query()
            ->where('booking_id', $payment->booking_id)
            ->where('edit_flag', 0)
            ->whereNull('deleted_at')
            ->where(function ($query) use ($payment) {
                if (filled($payment->payment_id)) {
                    $query->where('payment_id', $payment->payment_id);
                }
                if (filled($payment->invoice_id)) {
                    $method = filled($payment->payment_id) ? 'orWhere' : 'where';
                    $query->{$method}('invoice_id', $payment->invoice_id);
                }
            });
    }

    private function cancelSettlementPaymentGroup(Payment $selectedPayment, string $systemDate, string $reason): void
    {
        $payments = $this->settlementPaymentRowsQuery($selectedPayment)
            ->lockForUpdate()
            ->get();

        if (!$payments->contains(fn (Payment $payment) => (int) $payment->id === (int) $selectedPayment->id)) {
            abort(422, 'Không tìm thấy đầy đủ các dòng thuộc lần thanh toán cần hủy.');
        }

        if ($payments->contains(fn (Payment $payment) => Carbon::parse($payment->date)->toDateString() < $systemDate)
            && !$this->canOperateOldDay()) {
            abort(403, 'Tài khoản không được phân quyền hủy lần thanh toán có dòng thuộc ngày cũ.');
        }

        $paymentCodes = $payments->pluck('payment_id')->filter()->unique()->values();
        $invoiceIds = $payments->pluck('invoice_id')->filter()->unique()->values();
        $bookingId = $selectedPayment->booking_id;
        $username = Auth::user()?->username ?? 'system';

        // Reuse of a DPR/AP row must make that same deposit or advance available again.
        foreach ($payments->filter(fn (Payment $payment) => $this->isTransferableDepositOrAdvance($payment)) as $deposit) {
            $deposit->update([
                'payment_id' => null,
                'invoice_id' => null,
                'status' => Payment::STATUS_PENDING,
                'edit_flag' => 0,
                'updated_by' => $username,
            ]);
        }

        // Cancel every settlement-generated tender line and create a matching audit reversal.
        foreach ($payments->reject(fn (Payment $payment) => $this->isTransferableDepositOrAdvance($payment)) as $line) {
            $reversalId = null;
            $amount = round((float) $line->amount, 2);
            // Task 228: mô tả dòng gốc và dòng âm cùng dạng "nội dung cũ + Correct: lý do", không dùng [REVERSAL].
            $cancelledDescription = $this->withOperationNote((string) $line->description, ' Correct: ' . $reason);
            if (abs($amount) >= 0.01) {
                $reversal = Payment::create([
                    'booking_id' => $line->booking_id,
                    'booking_room_id' => $line->booking_room_id,
                    'company_id' => $line->company_id,
                    'date' => $systemDate,
                    'open_time' => now()->format('H:i:s'),
                    'shift' => $this->currentOperationShift(),
                    'guest_display' => $line->guest_display,
                    'description' => $cancelledDescription,
                    'reason' => $reason,
                    'amount' => -$amount,
                    'total_amount_before_split' => $line->total_amount_before_split,
                    'guest_id' => $line->guest_id,
                    'pack2' => $line->pack2,
                    'pack4' => $line->pack4,
                    'payment_method_id' => $line->payment_method_id,
                    'debit_account' => $line->debit_account,
                    'currency' => $line->currency,
                    'bank_account_id' => $line->bank_account_id,
                    'department_id' => $line->department_id,
                    'outlet' => $line->outlet,
                    'image_path' => $line->image_path,
                    'reversal_ref' => $line->id,
                    'status' => Payment::STATUS_DELETED,
                    'edit_flag' => 1,
                    'created_by' => $username,
                ]);
                $reversalId = $reversal->id;
            }

            // Task 228: dòng thanh toán đã xóa không còn giữ mã thanh toán (payment_id = NULL).
            $line->update([
                'status' => Payment::STATUS_DELETED,
                'edit_flag' => 1,
                'description' => $cancelledDescription,
                'payment_id' => null,
                'reversal_ref' => $reversalId,
                'updated_by' => $username,
            ]);
            $line->delete();
        }

        $invoicePaymentIdColumn = \Illuminate\Support\Facades\Schema::hasColumn('sales_invoices', 'payment_id');
        if ($invoiceIds->isNotEmpty() || $paymentCodes->isNotEmpty()) {
            SalesInvoice::query()
                ->where(function ($query) use ($invoiceIds, $paymentCodes) {
                    if ($invoiceIds->isNotEmpty()) {
                        $query->whereIn('id', $invoiceIds);
                    }
                    if ($paymentCodes->isNotEmpty()) {
                        $method = $invoiceIds->isNotEmpty() ? 'orWhereIn' : 'whereIn';
                        $query->{$method}('payment_code', $paymentCodes);
                    }
                })
                ->lockForUpdate()
                ->get()
                // Task 228: hóa đơn bị hủy bỏ liên kết thanh toán và số tiền (payment_id/payment_code/amount = NULL).
                ->each(function (SalesInvoice $invoice) use ($invoicePaymentIdColumn): void {
                    $attributes = ['status' => 3, 'payment_code' => null, 'amount' => null];
                    if ($invoicePaymentIdColumn) {
                        $attributes['payment_id'] = null;
                    }
                    $invoice->forceFill($attributes)->save();
                });
        }

        $serviceBills = ServiceBill::query()
            ->where('Edit', 0)
            ->where(function ($query) use ($invoiceIds, $paymentCodes) {
                if ($invoiceIds->isNotEmpty()) {
                    $query->whereIn('InvoiceId', $invoiceIds);
                }
                if ($paymentCodes->isNotEmpty()) {
                    $method = $invoiceIds->isNotEmpty() ? 'orWhereIn' : 'whereIn';
                    $query->{$method}('PaymentID', $paymentCodes);
                }
            })
            ->lockForUpdate()
            ->get();
        $serviceBillIds = $serviceBills->pluck('Ma');
        $serviceBills->each(function (ServiceBill $bill): void {
            // ServiceBill's mass-assignable model attribute is `PaymentId`.
            // Using `PaymentID` is silently discarded by Eloquent, leaving the
            // stale settlement code visible and making Checkout treat it paid.
            $bill->update(['PaymentId' => null, 'Status' => 1, 'InvoiceId' => null]);
        });

        $hasMirrorPaymentId = \Illuminate\Support\Facades\Schema::hasColumn('booking_room_services', 'payment_id');
        if ($serviceBillIds->isNotEmpty() || ($hasMirrorPaymentId && $paymentCodes->isNotEmpty())) {
            $roomServices = \App\Models\BookingRoomService::query()
                ->where(function ($query) use ($serviceBillIds, $paymentCodes, $hasMirrorPaymentId) {
                    if ($serviceBillIds->isNotEmpty()) {
                        $query->whereIn('service_bill_id', $serviceBillIds);
                    }
                    if ($hasMirrorPaymentId && $paymentCodes->isNotEmpty()) {
                        $method = $serviceBillIds->isNotEmpty() ? 'orWhereIn' : 'whereIn';
                        $query->{$method}('payment_id', $paymentCodes);
                    }
                });
            $roomServiceUpdates = [];
            if ($hasMirrorPaymentId) {
                $roomServiceUpdates['payment_id'] = null;
            }
            if (\Illuminate\Support\Facades\Schema::hasColumn('booking_room_services', 'invoice_code')) {
                $roomServiceUpdates['invoice_code'] = null;
            }
            if (\Illuminate\Support\Facades\Schema::hasColumn('booking_room_services', 'status')) {
                $roomServiceUpdates['status'] = 1;
            }
            if ($roomServiceUpdates) {
                $roomServices->update($roomServiceUpdates);
            }

            if ($serviceBillIds->isNotEmpty()) {
                \App\Models\HousekeepingServiceBill::whereIn('BillServiceId', $serviceBillIds)
                    ->update(['Status' => 1, 'BillEdit' => 0]);
            }
        }

        Booking::where('id', $bookingId)->update([
            'payment_value' => $this->bookingDepositAndAdvanceTotal($bookingId),
        ]);
    }

    // =========================================
    // POST: Tách cọc thành nhiều phần
    // POST /payments/{id}/split
    // Body: amounts[] = danh sách số tiền sau khi tách (tổng phải = amount gốc)
    // =========================================
    // =========================================
    // POST: Tách cọc thành nhiều phần
    // POST /payments/{id}/split
    // Body: amounts[] = danh sách số tiền sau khi tách (tổng phải = amount gốc)
    // =========================================
    public function split(Request $request, $id)
    {
        $payment = Payment::findOrFail($id);
        $this->authorizeDepositAction($request, $payment->pack4 === Payment::PACK4_ADVANCE, 'fo.deposit.edit');

        if (!$this->isTransferableDepositOrAdvance($payment) || $payment->edit_flag !== 0 || $payment->status !== Payment::STATUS_PENDING) {
            return response()->json([
                'success' => false,
                'message' => 'Chỉ có thể tách đặt cọc/thanh toán trước đang chờ sử dụng.',
            ], 422);
        }

        if (!empty($payment->payment_id)) {
            return response()->json([
                'success' => false,
                'message' => 'Không thể tách cọc đã được dùng để thanh toán.',
            ], 422);
        }

        $request->validate([
            'amounts'   => 'required|array|min:2',
            'amounts.*' => 'required|numeric|min:0.01',
            'folio_id'  => 'nullable|integer|between:1,3',
        ]);

        $sumNew = array_sum($request->amounts);
        if (abs($sumNew - $payment->amount) > 0.01) {
            return response()->json([
                'success' => false,
                'message' => 'Tổng số tiền sau khi tách (' . number_format($sumNew, 2) . ') phải bằng số tiền gốc (' . number_format($payment->amount, 2) . ').',
            ], 422);
        }

        $paymentId = (int) $payment->id;
        DB::transaction(function () use ($request, $paymentId) {
            // Serialize split operations on the source row. A second request
            // must validate against the amount left by the first split.
            $payment = Payment::whereKey($paymentId)->lockForUpdate()->first();
            if (!$payment || !$this->isTransferableDepositOrAdvance($payment) || (int) $payment->edit_flag !== 0 || (int) $payment->status !== Payment::STATUS_PENDING || !empty($payment->payment_id)) {
                abort(422, 'Chỉ có thể tách đặt cọc/thanh toán trước đang chờ sử dụng.');
            }
            $currentAmount = (float) $payment->amount;
            if (abs(array_sum($request->amounts) - $currentAmount) > 0.01) {
                abort(422, 'Tổng số tiền sau khi tách phải bằng số tiền cọc hiện tại.');
            }

            $originalAmount = $payment->total_amount_before_split ?? $payment->amount;

            // 1. Cập nhật dòng gốc: đổi amount thành số tiền phần 1, lưu total_amount_before_split
            // Giữ nguyên edit_flag = 0, status = PENDING, KHÔNG xóa dòng gốc (SP3002 spec)
            $payment->update([
                'amount'                    => $request->amounts[0],
                'total_amount_before_split' => $originalAmount,
                'updated_by'                => Auth::user()?->username ?? 'system',
                'updated_at'                => now(),
            ]);

            // 2. Tạo các dòng cọc mới tách (phần 2, phần 3...)
            // SP3002 Spec: Date và CreateDate/created_by lấy giống dòng gốc
            $count = count($request->amounts);
            for ($i = 1; $i < $count; $i++) {
                $amt = $request->amounts[$i];
                Payment::create([
                    'booking_id'                => $payment->booking_id,
                    'booking_room_id'           => $payment->booking_room_id,
                    'guest_id'                  => $payment->guest_id,
                    'company_id'                => $payment->company_id,
                    'date'                      => $payment->date, // Ngày dòng gốc
                    'open_time'                 => $payment->open_time ?? now()->format('H:i:s'),
                    'shift'                     => $payment->shift,
                    'guest_display'             => $payment->guest_display,
                    'description'               => $payment->description,
                    'amount'                    => $amt,
                    'total_amount_before_split' => $originalAmount,
                    'pack2'                     => $payment->pack2,
                    'pack4'                     => $payment->pack4,
                    // Checkout may place the new split line in another Folio.
                    // Legacy callers without folio_id keep the source Folio.
                    'folio_id'                  => $request->input('folio_id', $payment->folio_id),
                    'payment_method_id'         => $payment->payment_method_id,
                    'debit_account'             => $payment->debit_account,
                    // Tách cọc giữ nguyên bộ phận của dòng gốc; chỉ dấu vết cập nhật là thời điểm thao tác.
                    'department_id'             => $payment->department_id,
                    'currency'                  => $payment->currency,
                    'bank_account_id'           => $payment->bank_account_id,
                    'outlet'                    => $payment->outlet,
                    'image_path'                => $payment->image_path,
                    'reversal_ref'              => $payment->id,
                    'status'                    => Payment::STATUS_PENDING,
                    'edit_flag'                 => 0,
                    'created_by'                => $payment->created_by ?? Auth::user()?->username ?? 'system',
                    'created_at'                => $payment->created_at ?? now(),
                    'updated_at'                => now(),
                ]);
            }

            // Sync payment_value trên booking header
            $totalDeposit = $this->bookingDepositAndAdvanceTotal($payment->booking_id);

            Booking::where('id', $payment->booking_id)->update(['payment_value' => max(0, $totalDeposit)]);
        });

        $activePayments = Payment::where('booking_id', $payment->booking_id)
            ->where(function ($query) {
                $query->where(function ($deposit) {
                    $deposit->where('pack2', Payment::PACK2_DEPOSIT)
                        ->where(function ($pack4) {
                            $pack4->whereNull('pack4')->orWhere('pack4', '!=', 'PY');
                        });
                })->orWhere('pack4', Payment::PACK4_ADVANCE);
            })
            ->where('edit_flag', 0)
            ->whereNull('deleted_at')
            ->get();

        // Dòng 20: "* Deposit (Bank transfer) số tiền: 5,000,000, tách làm hai, số tiền 1: 2,500,000, folio 1, số tiền 2: ..."
        $amounts = array_values($request->amounts);
        $countText = [2 => 'hai', 3 => 'ba', 4 => 'bốn', 5 => 'năm'][count($amounts)] ?? (string) count($amounts);
        $parts = [];
        foreach ($amounts as $i => $amt) {
            $folio = $i === 0 ? $payment->folio_id : $request->input('folio_id', $payment->folio_id);
            $parts[] = 'số tiền ' . ($i + 1) . ': ' . \App\Services\ActivityLogService::money($amt) . ', folio ' . ($folio ?: 1);
        }
        $this->logPayment('Modify', "* {$payment->description} số tiền: " . \App\Services\ActivityLogService::money(array_sum($amounts))
            . ", tách làm {$countText}, " . implode(', ', $parts), $payment, $request);

        return response()->json([
            'success' => true,
            'data'    => $activePayments,
            'message' => 'Tách cọc thành công! Đã tách thành ' . count($request->amounts) . ' phần.',
        ], 200);
    }

    // =========================================
    // POST: Chuyển cọc sang Master/phòng của booking đích
    // POST /payments/{id}/transfer
    // Body: target_booking_id (required), target_room_id/target_guest_id (optional)
    // =========================================
    public function transferMany(Request $request)
    {
        $request->validate([
            'payment_ids'        => 'required|array|min:1',
            'payment_ids.*'      => 'integer|distinct|exists:payments,id',
            'target_booking_id'  => 'required|exists:bookings,id',
            'target_room_id'     => 'nullable|exists:booking_rooms,id',
            'target_guest_id'    => 'nullable|exists:guests,id',
        ]);

        $targetBooking = Booking::findOrFail($request->target_booking_id);
        if ($targetBooking->is_service_only) {
            abort(422, 'Không thể chuyển cọc vào folio chỉ dùng cho dịch vụ.');
        }
        if (!in_array((int) $targetBooking->status, [0, 1], true)) {
            abort(422, 'Chỉ có thể chuyển cọc sang Booking ở trạng thái Đăng ký (0) hoặc Đang ở (1).');
        }

        $targetRoom = $request->target_room_id
            ? BookingRoom::where('booking_id', $targetBooking->id)->findOrFail($request->target_room_id)
            : null;
        if ($targetRoom?->isVirtual()) {
            abort(422, 'Không thể chuyển cọc vào phòng ảo.');
        }
        if ($targetRoom && !in_array((int) $targetRoom->status, [BookingRoom::STATUS_BOOKED, BookingRoom::STATUS_CHECKED_IN], true)) {
            abort(422, 'Phòng nhận cọc phải ở trạng thái Reservation hoặc Inhouse.');
        }
        $targetGuest = null;
        if ($targetRoom) {
            $targetGuest = $request->target_guest_id
                ? $targetRoom->guests()->with('guest')->where('guest_id', $request->target_guest_id)->firstOrFail()
                : $targetRoom->guests()->with('guest')->where('is_primary', 1)->first();
        }

        DB::transaction(function () use ($request, $targetBooking, $targetRoom, $targetGuest) {
            $payments = Payment::whereIn('id', $request->payment_ids)->lockForUpdate()->get();
            if ($payments->count() !== count($request->payment_ids)) abort(422, 'Không tìm thấy đủ các dòng cọc cần chuyển.');

            foreach ($payments as $payment) {
                $this->authorizeDepositAction($request, $payment->pack4 === Payment::PACK4_ADVANCE, 'fo.deposit.edit');
                if (!$this->isTransferableDepositOrAdvance($payment) || $payment->edit_flag !== 0 || $payment->status !== Payment::STATUS_PENDING || !empty($payment->payment_id)) {
                    abort(422, 'Chỉ có thể chuyển đặt cọc/thanh toán trước chưa sử dụng.');
                }

                $sourceGuestId = $payment->guest_id;
                if (!$sourceGuestId && $payment->booking_room_id) {
                    $sourceRoom = $payment->bookingRoom;
                    $sourcePrimaryGuest = $sourceRoom?->guests()->where('is_primary', 1)->first();
                    $sourceGuestId = $sourcePrimaryGuest?->guest_id;
                }
                $targetGuestId = $targetGuest?->guest_id;

                $isSameLocation = (int) $payment->booking_id === (int) $targetBooking->id
                    && (string) ($payment->booking_room_id ?? '') === (string) ($targetRoom?->id ?? '')
                    && (string) ($sourceGuestId ?? '') === (string) ($targetGuestId ?? '');
                if ($isSameLocation) abort(422, 'Nơi nhận phải khác vị trí cọc hiện tại.');
            }

            foreach ($payments as $payment) {
                $response = $this->transfer($request, $payment->id);
                if ($response->getStatusCode() >= 400) {
                    abort($response->getStatusCode(), $response->getData(true)['message'] ?? 'Không thể chuyển cọc.');
                }
            }
        });

        return response()->json([
            'success' => true,
            'message' => 'Chuyển ' . count($request->payment_ids) . ' dòng cọc thành công!',
        ]);
    }

    public function transfer(Request $request, $id)
    {
        $payment = Payment::findOrFail($id);
        $this->authorizeDepositAction($request, $payment->pack4 === Payment::PACK4_ADVANCE, 'fo.deposit.edit');

        if ($payment->edit_flag !== 0 || $payment->status !== Payment::STATUS_PENDING) {
            return response()->json([
                'success' => false,
                'message' => 'Chỉ có thể chuyển cọc đang chờ thanh toán.',
            ], 422);
        }

        // Không cho chuyển cọc đã được dùng để thanh toán (payment_id có giá trị)
        if (!empty($payment->payment_id)) {
            return response()->json([
                'success' => false,
                'message' => 'Không thể chuyển cọc đã được dùng để thanh toán.',
            ], 422);
        }

        $request->validate([
            'target_booking_id' => 'required|exists:bookings,id',
            'target_room_id'    => 'nullable|exists:booking_rooms,id',
            'target_guest_id'   => 'nullable|exists:guests,id',
        ]);

        $targetBooking = Booking::findOrFail($request->target_booking_id);

        if ($targetBooking->is_service_only) {
            return response()->json([
                'success' => false,
                'code' => 'service_only_folio',
                'message' => 'Không thể chuyển cọc vào folio chỉ dùng cho dịch vụ.',
            ], 422);
        }

        if (!in_array((int)$targetBooking->status, [0, 1])) {
            return response()->json([
                'success' => false,
                'message' => 'Chỉ có thể chuyển cọc sang Booking ở trạng thái Đăng ký (0) hoặc Đang ở (1).',
            ], 422);
        }

        $targetRoom = $request->target_room_id
            ? BookingRoom::where('booking_id', $targetBooking->id)->findOrFail($request->target_room_id)
            : null;
        if ($targetRoom?->isVirtual()) {
            return response()->json([
                'success' => false,
                'code' => 'virtual_room',
                'message' => 'Không thể chuyển cọc vào phòng ảo.',
            ], 422);
        }
        if ($targetRoom && !in_array((int) $targetRoom->status, [BookingRoom::STATUS_BOOKED, BookingRoom::STATUS_CHECKED_IN], true)) {
            return response()->json([
                'success' => false,
                'message' => 'Phòng nhận cọc phải ở trạng thái Reservation hoặc Inhouse.',
            ], 422);
        }

        $targetGuest = null;
        if ($targetRoom) {
            $targetGuest = $request->target_guest_id
                ? $targetRoom->guests()->with('guest')->where('guest_id', $request->target_guest_id)->firstOrFail()
                : $targetRoom->guests()->with('guest')->where('is_primary', 1)->first();
        } elseif ($request->target_guest_id) {
            return response()->json([
                'success' => false,
                'message' => 'Chỉ được chọn khách khi nơi nhận là một phòng cụ thể.',
            ], 422);
        }

        $sourceGuestId = $payment->guest_id;
        if (!$sourceGuestId && $payment->booking_room_id) {
            $sourceRoom = $payment->bookingRoom;
            $sourcePrimaryGuest = $sourceRoom?->guests()->where('is_primary', 1)->first();
            $sourceGuestId = $sourcePrimaryGuest?->guest_id;
        }
        $targetGuestId = $targetGuest?->guest_id;

        $isSameLocation = (int) $payment->booking_id === (int) $targetBooking->id
            && (string) ($payment->booking_room_id ?? '') === (string) ($targetRoom?->id ?? '')
            && (string) ($sourceGuestId ?? '') === (string) ($targetGuestId ?? '');
        if ($isSameLocation) {
            return response()->json([
                'success' => false,
                'message' => 'Nơi nhận phải khác vị trí cọc hiện tại.',
            ], 422);
        }

        $systemDate = $this->getSystemDate();

        $paymentId = (int) $payment->id;
        DB::transaction(function () use ($request, $paymentId, $targetBooking, $targetRoom, $targetGuest, $systemDate) {
            // Lock the source payment before producing transfer-out and
            // transfer-in rows so concurrent transfer/delete requests cannot
            // consume the same deposit twice.
            $payment = Payment::whereKey($paymentId)->lockForUpdate()->first();
            if (!$payment || !$this->isTransferableDepositOrAdvance($payment) || (int) $payment->edit_flag !== 0 || (int) $payment->status !== Payment::STATUS_PENDING || !empty($payment->payment_id)) {
                abort(422, 'Chỉ có thể chuyển đặt cọc/thanh toán trước chưa sử dụng.');
            }

            $sourceBookingId = $payment->booking_id;
            $sourceBooking = Booking::findOrFail($sourceBookingId);
            $paymentDate = Carbon::parse($payment->date)->toDateString();
            if ((int) $sourceBooking->id !== (int) $targetBooking->id
                && $paymentDate < $systemDate
                && !app(\App\Services\CheckoutRoleConfigService::class)->canTransferPastDateToAnotherBooking(
                    Auth::user(),
                    request()->attributes->get('_branch_id')
                )) {
                abort(403, 'Không có quyền chuyển cọc/thanh toán trước ngày cũ sang Booking khác.');
            }

            $sourceLocation = $payment->booking_room_id ? 'R_' . ($payment->bookingRoom?->room_number ?: $payment->booking_room_id) : 'BK_' . $sourceBookingId;
            $targetLocation = $targetRoom ? 'R_' . ($targetRoom->room_number ?: $targetRoom->id) : 'BK_' . $targetBooking->id;

            // Task 228: 2 dòng cọc cũ (dòng gốc + dòng âm) đều edit_flag=1, status=4 (đã chuyển) và cùng mô tả
            // "nội dung cọc cũ (nơi đi=>nơi đến)", vd: Deposit (Cash) (BK_11=>R_105).
            $originalDescription = (string) $payment->description;
            $movedDescription = $this->withOperationNote((string) $payment->description, ' (' . $sourceLocation . '=>' . $targetLocation . ')');

            // 1. Tạo dòng âm trên booking nguồn (ngày hệ thống, user thao tác, edit_flag=1) - SP3002 Spec
            $reversal = Payment::create([
                'booking_id'        => $sourceBookingId,
                'booking_room_id'   => $payment->booking_room_id,
                'guest_id'          => $payment->guest_id,
                'company_id'        => $payment->company_id,
                'date'              => $systemDate,
                'open_time'         => now()->format('H:i:s'),
                'shift'             => $this->currentOperationShift(),
                'guest_display'     => $payment->guest_display,
                'description'       => $movedDescription,
                'amount'            => -abs($payment->amount),
                'total_amount_before_split' => $payment->total_amount_before_split,
                'pack2'             => $payment->pack2,
                'pack4'             => $payment->pack4,
                'folio_id'          => $payment->folio_id,
                'payment_method_id' => $payment->payment_method_id,
                'debit_account'     => $payment->debit_account,
                'currency'          => $payment->currency,
                'bank_account_id'   => $payment->bank_account_id,
                'department_id'     => $payment->department_id,
                'outlet'            => $payment->outlet,
                'image_path'        => $payment->image_path,
                'reversal_ref'      => $payment->id,
                'status'            => Payment::STATUS_TRANSFERRED,
                'edit_flag'         => 1,
                'created_by'        => Auth::user()?->username ?? 'system',
            ]);

            // Đánh dấu dòng gốc đã chuyển (edit_flag=1, reversal_ref trỏ sang dòng âm)
            $payment->update([
                'edit_flag'    => 1,
                'status'       => Payment::STATUS_TRANSFERRED,
                'description'  => $movedDescription,
                'reversal_ref' => $reversal->id,
                'updated_by'   => Auth::user()?->username ?? 'system',
            ]);
            $payment->delete(); // Soft delete cọc gốc đã chuyển

            // 2. Tạo dòng dương mới trên booking đích (edit_flag=0)
            // SP3002 Spec: Date và CreateUser/created_at GIỐNG VỚI DÒNG GỐC BAN ĐẦU
            $newPayment = Payment::create([
                'booking_id'        => $request->target_booking_id,
                'booking_room_id'   => $targetRoom?->id,
                'guest_id'          => $targetGuest?->guest_id,
                'company_id'        => $targetBooking->company_id,
                'date'              => $payment->date, // Ngày dòng gốc ban đầu
                'open_time'         => $payment->open_time ?? now()->format('H:i:s'),
                'shift'             => $payment->shift,
                'guest_display'     => $targetRoom
                    ? $targetBooking->booking_code . ' - ' . ($targetGuest?->guest?->full_name ?: $targetRoom->room_number)
                    : $targetBooking->booking_code . ' - ' . $targetBooking->booking_name,
                // Task 228: dòng nhận cọc cùng dạng mô tả với 2 dòng cũ: "nội dung cọc (nơi đi=>nơi đến)".
                'description'       => $movedDescription,
                'amount'            => abs($payment->amount),
                'total_amount_before_split' => $payment->total_amount_before_split,
                'pack2'             => $payment->pack2,
                'pack4'             => $payment->pack4,
                'folio_id'          => 1,
                'payment_method_id' => $payment->payment_method_id,
                'debit_account'     => $payment->debit_account,
                'currency'          => $payment->currency,
                'bank_account_id'   => $payment->bank_account_id,
                'department_id'     => $payment->department_id,
                'outlet'            => $payment->outlet,
                'image_path'        => $payment->image_path,
                'reversal_ref'      => $payment->id,
                'status'            => Payment::STATUS_PENDING,
                'edit_flag'         => 0,
                'created_by'        => $payment->created_by ?? Auth::user()?->username ?? 'system',
                'created_at'        => $payment->created_at ?? now(),
                'updated_at'        => now(),
            ]);

            // Sync payment_value cả 2 booking
            foreach ([$sourceBookingId, $request->target_booking_id] as $bkId) {
                $total = $this->bookingDepositAndAdvanceTotal($bkId);
                Booking::where('id', $bkId)->update(['payment_value' => max(0, $total)]);
            }
        });

        // Dòng 21: "Chuyển đặt cọc (Deposit (Bank transfer) - 2,500,000) từ mã đăng ký: GAL22 đến mã đăng ký: GAL20"
        $fromCode = \App\Services\ActivityLogService::bookingCode($payment->booking_id);
        $toCode = \App\Services\ActivityLogService::bookingCode($targetBooking->id);
        $sourceRoomNo = $payment->booking_room_id ? ($payment->bookingRoom?->room_number ?: $payment->booking_room_id) : null;
        $label = $payment->pack4 === Payment::PACK4_ADVANCE ? 'Chuyển thanh toán trước' : 'Chuyển đặt cọc';
        $this->logPayment('Modify', "{$label} ({$payment->description} - " . \App\Services\ActivityLogService::money($payment->amount) . ") từ mã đăng ký: {$fromCode}"
            . ($sourceRoomNo ? " - phòng: {$sourceRoomNo}" : '')
            . " đến mã đăng ký: {$toCode}"
            . ($targetRoom ? ' - phòng: ' . ($targetRoom->room_number ?: $targetRoom->id) : ''), $payment, $request, [$payment->booking_room_id, $targetRoom?->id]);

        return response()->json([
            'success' => true,
            'message' => 'Chuyển đặt cọc/thanh toán trước thành công!',
        ]);
    }

    /**
     * "* Thanh Toán cho đăng ký GAL27, - Mã phòng thuê: G.. - PaymentMethod: - BT: 10,000,000 , - CA: 900,000 ,
     *  - Ca: 1. - Giờ: 08:56. - Thanh toán : 04-09-2026. - Công ty (CTY0001): Công ty TNHH Du lịch HKT"
     */
    private function logSettlement(?Booking $booking, array $paymentIds, $paymentDate, $paymentTime, $paymentShift, Request $request): void
    {
        try {
            $payments = Payment::whereIn('id', array_filter($paymentIds))->get();
            if ($payments->isEmpty()) {
                return;
            }
            $first = $payments->first();
            $code = \App\Services\ActivityLogService::bookingCode($first->booking_id);
            $methods = $payments->groupBy('payment_method_id')
                ->map(fn ($rows, $method) => "- {$method}: " . \App\Services\ActivityLogService::money($rows->sum('amount')) . ' ,')
                ->implode(' ');
            $company = $booking?->company;
            $desc = ($code ? "* Thanh Toán cho đăng ký {$code}" : '* Thanh Toán folio phòng ' . ($first->booking_room_id ?? ''))
                . ($first->booking_room_id ? ", - Mã phòng thuê: {$first->booking_room_id}" : '')
                . " - PaymentMethod: {$methods}"
                . ' - Ca: ' . ($paymentShift ?: $first->shift) . '.'
                . ' - Giờ: ' . substr((string) ($paymentTime ?: $first->open_time), 0, 5) . '.'
                . ' - Thanh toán : ' . \App\Services\ActivityLogService::d($paymentDate ?: $first->date) . '.'
                . ($company ? " - Công ty ({$company->code}): {$company->name}" : '');
            $this->logPayment('Payment', $desc, $first, $request);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Log settlement error: ' . $e->getMessage());
        }
    }

    /** Ghi lịch sử thao tác thanh toán/đặt cọc (log chuẩn sheet GHI LOG). */
    private function logPayment(string $action, string $description, Payment $payment, ?Request $request = null, ?array $roomCodes = null): void
    {
        try {
            $code = \App\Services\ActivityLogService::bookingCode($payment->booking_id);
            \App\Services\ActivityLogService::record($action, $description, [
                'screen' => \App\Support\ActivityScreen::CHECKOUT,
                'booking_code' => $code,
                'room_code' => $roomCodes !== null ? array_filter($roomCodes) : $payment->booking_room_id,
                'target_type' => 'Payment',
                'target_id' => $payment->id,
                'target_label' => $code,
            ], $request);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Log payment error: ' . $e->getMessage());
        }
    }

    /**
     * POST /bookings/{bookingId}/settle-payment
     * Xử lý lưu thanh toán Folio (Settlement)
     */
    public function settlePayment(Request $request, $bookingId)
    {
        return $this->settle($request, Booking::findOrFail($bookingId), null);
    }

    /** Thanh toán folio phòng ảo: phòng không có booking (booking_id NULL), thanh toán theo phòng. */
    public function settleVirtualRoomPayment(Request $request, $roomId)
    {
        $virtualRoom = BookingRoom::whereNull('booking_id')->findOrFail($roomId);
        $request->merge(['booking_room_id' => (string) $virtualRoom->id]);

        return $this->settle($request, null, $virtualRoom);
    }

    /**
     * Thanh toán theo Folio. $booking = null chỉ dùng cho folio phòng ảo ($virtualRoom);
     * luồng booking thường giữ nguyên hành vi.
     */
    private function settle(Request $request, ?Booking $booking, ?BookingRoom $virtualRoom)
    {
        $bookingId = $booking?->id;
        $systemDate = $this->getSystemDate();
        if (!$request->filled('date')) {
            $request->merge(['date' => $systemDate]);
        }
        $request->validate([
            'payments' => 'required|array|min:1',
            'payments.*.amount' => 'required|numeric',
            'payments.*.bank_account_id' => 'nullable|integer|exists:bank_accounts,id',
            'payments.*.debit_account' => 'nullable|string|max:100',
            'date' => 'required|date',
            'open_time' => 'nullable|date_format:H:i,H:i:s',
            'shift_id' => 'nullable|string|max:20',
            'service_bill_ids' => 'nullable|array',
            'service_bill_ids.*' => 'integer',
            'zero_balance_close' => 'sometimes|boolean',
        ]);

        $paymentDate = Carbon::parse($request->input('date'))->startOfDay();
        $systemDateCarbon = Carbon::parse($systemDate)->startOfDay();
        if ($paymentDate->gt($systemDateCarbon)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'date' => ['Không thể thanh toán cho ngày tương lai.'],
            ]);
        }
        if ($paymentDate->lt($systemDateCarbon) && !$this->canOperateOldDay()) {
            return response()->json([
                'success' => false,
                'message' => 'Tài khoản không được phân quyền thanh toán cho ngày cũ (RuleUserCorrectOrPostBillPaymentOldDay).',
            ], 403);
        }

        // Ngày thanh toán không ràng theo giai đoạn ở: khách có thể checkout rồi thanh toán sau.
        // Chỉ chặn ngày tương lai và kiểm tra quyền ngày cũ ở trên.
        $paymentDate = $paymentDate->toDateString();
        $paymentTime = $this->normalizePaymentTime($request->input('open_time'));
        $paymentShift = $this->resolvePaymentShift($request->input('shift_id'), $paymentTime);
        $request->merge([
            'date' => $paymentDate,
            'open_time' => $paymentTime,
            'shift_id' => $paymentShift,
        ]);
        $this->validateCityLedgerEligibility($booking, $request->input('payments', []));

        $folioId = $request->input('folio_id', '1');
        $departmentId = $this->getDepartmentId($request);
        $salesInvoice = null;

        // Id các dòng thanh toán vừa tạo; Hóa đơn tự in hóa đơn folio khi bật DisablePrintBillAfterPayment (note 28/11).
        $createdPaymentIds = [];
        DB::transaction(function () use ($request, $booking, $bookingId, $virtualRoom, $folioId, $systemDate, $departmentId, $paymentDate, $paymentTime, $paymentShift, &$salesInvoice, &$createdPaymentIds) {
            // One sequential code is shared by all payment rows in this
            // settlement (for example cash + transfer entered together).
            $settlementCode = $this->nextSettlementCode();

            $isFolioA = strtoupper((string) $folioId) === 'A';
            $targetFolio = $isFolioA ? 3 : (is_numeric($folioId) ? (int)$folioId : 1);

            $reqRoomId = $request->input('booking_room_id') ?? $request->input('bookingRoomId') ?? $request->input('room_id') ?? $request->input('roomId');
            $reqGuestId = $request->input('guest_id') ?? $request->input('guestId');

            // Resolve the canonical room id and verify the guest belongs to
            // that room/booking before any payment or bill is updated.
            if ($reqRoomId !== null && $reqRoomId !== '') {
                $room = $virtualRoom ?: BookingRoom::where('booking_id', $bookingId)
                    ->where(function ($query) use ($reqRoomId) {
                        $query->where('id', (string) $reqRoomId)
                            ->orWhere('room_number', (string) $reqRoomId);
                    })
                    ->first();
                if (!$room) {
                    abort(422, 'Phòng thanh toán không thuộc booking đã chọn.');
                }
                $reqRoomId = (string) $room->id;

                if ($reqGuestId !== null && $reqGuestId !== '') {
                    $guestExists = $room->guests()
                        ->whereNotIn('status', [BookingRoomGuest::STATUS_CANCELLED, BookingRoomGuest::STATUS_NOSHOW, 100])
                        ->where('guest_id', (string) $reqGuestId)
                        ->exists();
                    if (!$guestExists) {
                        abort(422, 'Khách thanh toán không thuộc phòng đã chọn.');
                    }
                    $reqGuestId = (string) $reqGuestId;
                } else {
                    $reqGuestId = null;
                }
            } elseif ($reqGuestId !== null && $reqGuestId !== '') {
                abort(422, 'Thanh toán tại booking không được gắn khách hoặc phòng.');
            } else {
                $reqRoomId = null;
                $reqGuestId = null;
            }
            $selectedBillIds = collect($request->input('service_bill_ids', []))
                ->map(fn ($id) => (int) $id)
                ->filter(fn ($id) => $id > 0)
                ->unique()
                ->values()
                ->all();
            $unpaidDepositQuery = Payment::where('booking_id', $bookingId)
                ->where('edit_flag', 0)
                ->whereNull('deleted_at')
                ->where(function ($q) {
                    $q->whereNull('payment_id')->orWhere('payment_id', '');
                })
                ->where(function ($q) {
                    $q->where(function ($deposit) {
                        $deposit->where('pack2', Payment::PACK2_DEPOSIT)
                            ->where(function ($pack4) {
                                $pack4->whereNull('pack4')->orWhere('pack4', '!=', 'PY');
                            });
                    })->orWhere('pack4', Payment::PACK4_ADVANCE);
                });
            if ($reqRoomId) {
                $unpaidDepositQuery->where('booking_room_id', $reqRoomId);
            } else {
                $unpaidDepositQuery->whereNull('booking_room_id');
            }
            if (!$isFolioA) {
                $unpaidDepositQuery->where('folio_id', $folioId);
            }
            if ($reqGuestId) {
                $unpaidDepositQuery->where(function ($q) use ($reqGuestId) {
                    $q->where('guest_id', $reqGuestId)
                      ->orWhereNull('guest_id')
                      ->orWhere('guest_id', '');
                });
            }

            $unpaidServiceQuery = ServiceBill::query();
            if ($selectedBillIds) {
                $unpaidServiceQuery->whereIn('Ma', $selectedBillIds);
            } else {
                $unpaidServiceQuery->where(function ($q) use ($booking, $bookingId, $reqRoomId) {
                if ($reqRoomId) {
                    $q->where(function ($q2) use ($reqRoomId) {
                        $q2->whereRaw('CAST(RentalRoomId1 AS CHAR) = ?', [(string) $reqRoomId])
                           ->orWhereRaw('CAST(RentalRoomId2 AS CHAR) = ?', [(string) $reqRoomId]);
                    });
                    return;
                }

                $q->where(function ($q2) use ($bookingId) {
                    $q2->where(function ($q3) use ($bookingId) {
                        $q3->whereRaw('CAST(RegisterID2 AS CHAR) = ?', [(string) $bookingId])
                           ->where(function ($q4) {
                               $q4->whereNull('RentalRoomId2')->orWhere('RentalRoomId2', '')->orWhere('RentalRoomId2', '0');
                           });
                    })->orWhere(function ($q3) use ($bookingId) {
                        $q3->whereRaw('CAST(RegisterId1 AS CHAR) = ?', [(string) $bookingId])
                           ->whereNull('RentalRoomId1')
                           ->where(function ($q4) {
                               $q4->whereNull('RentalRoomId2')->orWhere('RentalRoomId2', '')->orWhere('RentalRoomId2', '0');
                           });
                    });
                });
                });
            }
            if ($reqRoomId) {
                $unpaidServiceQuery->where(function ($q) use ($reqRoomId) {
                    $q->whereRaw('CAST(RentalRoomId2 AS CHAR) = ?', [(string) $reqRoomId])
                      ->orWhere(function ($fallback) use ($reqRoomId) {
                          $fallback->where(function ($owner) {
                              $owner->whereNull('RegisterID2')->orWhere('RegisterID2', '');
                          })->where(function ($room) {
                              $room->whereNull('RentalRoomId2')->orWhere('RentalRoomId2', '')->orWhere('RentalRoomId2', '0');
                          })->whereRaw('CAST(RentalRoomId1 AS CHAR) = ?', [(string) $reqRoomId]);
                      });
                });
            }
            if (!$isFolioA) {
                $unpaidServiceQuery->where(function ($q) use ($folioId) {
                    $q->where('Folio', (string) $folioId)
                      ->orWhere('Folio', (int) $folioId)
                      ->orWhereNull('Folio')
                      ->orWhere('Folio', '0')
                      ->orWhere('Folio', '');
                });
            }
            $unpaidServiceQuery
                ->where(function ($q) {
                    $q->whereNull('PaymentId')->orWhere('PaymentId', '')->orWhereNull('PaymentID')->orWhere('PaymentID', '');
                })
                ->where('Edit', 0);
            if ($reqGuestId) {
                $unpaidServiceQuery->where(function ($q) use ($reqGuestId) {
                    $q->whereRaw('CAST(CustomerId2 AS CHAR) = ?', [(string) $reqGuestId])
                      ->orWhere(function ($fallback) use ($reqGuestId) {
                          $fallback->where(function ($guest) {
                              $guest->whereNull('CustomerId2')->orWhere('CustomerId2', '');
                          })->whereRaw('CAST(CustomerId1 AS CHAR) = ?', [(string) $reqGuestId]);
                      });
                });
            }

            $outstandingAmount = round(
                (float) $unpaidServiceQuery->sum('Amount') - (float) $unpaidDepositQuery->sum('amount'),
                2
            );
            $settlementAmount = round(collect($request->input('payments', []))->sum(fn ($payment) => (float) ($payment['amount'] ?? 0)), 2);
            $difference = round($outstandingAmount - $settlementAmount, 2);
            if (abs($difference) > 0.01) {
                $message = $difference > 0
                    ? 'Còn thiếu ' . number_format($difference, 0, ',', '.') . ' VND. Vui lòng thanh toán đủ trước khi lưu.'
                    : 'Số tiền thanh toán vượt ' . number_format(abs($difference), 0, ',', '.') . ' VND. Vui lòng nhập đúng số tiền cần thanh toán.';

                throw \Illuminate\Validation\ValidationException::withMessages([
                    'payments' => [$message],
                ]);
            }

            // Tính toán bóc tách thuế phí chi tiết từ các dịch vụ được thanh toán (theo chuẩn vw_018 & Luật thuế)
            $settledBills = (clone $unpaidServiceQuery)->get();
            $submittedPayments = collect($request->input('payments', []));

            // A zero payment is only a bill-closing row when a real unpaid service
            // bill is fully covered by an eligible deposit/advance in this scope,
            // or when the unpaid bills themselves total 0 (e.g. a 0đ minibar bill without deposit).
            // This explicit flag keeps every existing caller's settlement behavior unchanged.
            if ($request->boolean('zero_balance_close')) {
                $serviceAmountForZeroSettlement = round((float) (clone $unpaidServiceQuery)->sum('Amount'), 2);
                $depositAmountForZeroSettlement = round((float) (clone $unpaidDepositQuery)->sum('amount'), 2);
                $hasEligibleDeposit = (clone $unpaidDepositQuery)->exists();

                if (
                    $submittedPayments->count() !== 1
                    || round((float) ($submittedPayments->first()['amount'] ?? 0), 2) != 0.0
                    || $settledBills->isEmpty()
                    || $serviceAmountForZeroSettlement < 0
                    || $depositAmountForZeroSettlement < 0
                    || ($depositAmountForZeroSettlement > 0 && !$hasEligibleDeposit)
                    || abs($serviceAmountForZeroSettlement - $depositAmountForZeroSettlement) > 0.01
                ) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'payments' => ['Chỉ chốt thanh toán 0đ khi có bill dịch vụ chưa thanh toán và số tiền còn phải trả bằng 0.'],
                    ]);
                }
            }

            $totalBillAmount = 0.0;
            $totalOriginalRate = 0.0;
            $totalServiceCharge = 0.0;
            $totalSpecialTax = 0.0;
            $totalTax = 0.0;

            foreach ($settledBills as $sb) {
                $exchange = (float) ($sb->Exchange ?: 1);
                $amt = (float) $sb->Amount * $exchange;
                $sc = (float) ($sb->ServiceCharge ?? 0);
                $st = (float) ($sb->SpecialTax ?? 0);
                $tax = (float) ($sb->Tax ?? 0);

                $bd = TaxBreakdownService::breakdown($amt, $sc, $st, $tax);

                $totalBillAmount += $bd['amount'];
                $totalOriginalRate += $bd['net_total'];
                $totalServiceCharge += $bd['service_charge_amount'];
                $totalSpecialTax += $bd['special_tax_amount'];
                $totalTax += $bd['tax_amount'];
            }

            if ($settledBills->isEmpty()) {
                $totalAmount = (float) $settlementAmount;
                $totalOriginalRate = $totalAmount;
                $totalTax = 0.0;
                $totalSpecialTax = 0.0;
                $totalServiceCharge = 0.0;
            } else {
                $totalAmount = round($totalBillAmount, 2);
                $totalOriginalRate = round($totalOriginalRate, 2);
                $totalServiceCharge = round($totalServiceCharge, 2);
                $totalSpecialTax = round($totalSpecialTax, 2);
                $totalTax = round($totalAmount - ($totalOriginalRate + $totalServiceCharge + $totalSpecialTax), 2);
            }

            if ($reqRoomId && isset($room)) {
                $spRoom = 'R:' . $room->room_number;
                $spGuestRoomId = (string) $room->id . ($reqGuestId ? (string) $reqGuestId : '');
                $guestRecord = $reqGuestId ? \App\Models\Guest::find($reqGuestId) : null;
                $spGuestName = $guestRecord?->name ?? ($booking->booking_name ?? '');
            } else {
                $spRoom = 'C:' . $bookingId;
                $spGuestRoomId = (string) $bookingId;
                $spGuestName = $booking->booking_name ?? '';
            }

            $billId = $this->nextInvoiceBillId();
            $openTime = $paymentTime;
            $pack1Methods = collect($request->input('payments', []))
                ->filter(fn ($pItem) => abs((float) ($pItem['amount'] ?? 0)) > 0.0001)
                ->map(fn ($pItem) => strtoupper(trim((string) $this->resolvePaymentMethodCode($pItem['payment_method_id'] ?? 'CA'))))
                ->filter(fn ($code) => $code !== '')
                ->unique()
                ->values()
                ->all();
            if ($pack1Methods === [] && $request->boolean('zero_balance_close')) {
                $pack1Methods = collect($request->input('payments', []))
                    ->map(fn ($pItem) => strtoupper(trim((string) $this->resolvePaymentMethodCode($pItem['payment_method_id'] ?? 'CA'))))
                    ->filter(fn ($code) => $code !== '')
                    ->unique()
                    ->values()
                    ->all();
            }
            $pack1 = $pack1Methods !== [] ? substr(implode(',', $pack1Methods), 0, 50) : null;

            // Tạo hóa đơn bán hàng SalesInvoice
            $salesInvoice = SalesInvoice::create([
                'bill_id'               => $billId,
                'invoice_date'          => $paymentDate,
                'payment_date'          => $paymentDate,
                'open_time'             => $openTime,
                'room'                  => $spRoom,
                'guest_room_id'         => $spGuestRoomId,
                'currency'              => 'VND',
                'original_rate'         => $totalOriginalRate,
                'service_charge_amount' => $totalServiceCharge,
                'special_tax'           => $totalSpecialTax,
                'tax'                   => $totalTax,
                'discount'              => 0,
                'amount'                => $totalAmount,
                'exchange_rate'         => 1,
                'username'              => Auth::user()?->username ?? 'system',
                'ca'                    => $paymentShift,
                'outlet'                => in_array(strtoupper(trim((string) $departmentId)), ['FO', 'FRONTDESK', 'RECEPTION'], true) ? 'RC' : 'RC',
                'department'            => $departmentId ?: 'FO',
                'pack1'                 => $pack1,
                'status'                => 1,
                'booking_id'            => $bookingId,
                'booking_room_id'       => $reqRoomId ? (string) $reqRoomId : null,
                'guest_id'              => $reqGuestId ? (string) $reqGuestId : null,
                'company_id'            => $booking?->company_id,
                'payment_code'          => (string) $settlementCode,
                'guest_name'            => $spGuestName,
                'legacy_booking_id'     => $bookingId,
                'legacy_rental_room_id' => $reqRoomId ? (string) $reqRoomId : null,
                'legacy_payment_id'     => is_numeric($settlementCode) ? (int) $settlementCode : null,
            ]);

            $invoiceCode = (string) $salesInvoice->id;

            // 1. Tạo các bản ghi Payment thanh toán từ danh sách payments trong modal
            foreach ($request->input('payments', []) as $pItem) {
                $amt = (float)($pItem['amount'] ?? 0);
                $pmId = $this->resolvePaymentMethodCode($pItem['payment_method_id'] ?? 'CA');
                $note = $pItem['note'] ?? ('Thanh toán - ' . $pmId);
                $bankAccount = $this->resolveActiveBankAccount($pItem['bank_account_id'] ?? null);
                $debitAccount = trim((string) ($pItem['debit_account'] ?? ''));
                if ($debitAccount === '' || $debitAccount === 'Tài khoản ngân hàng') {
                    $debitAccount = $bankAccount?->accounting_account ?: trim((string) ($pItem['bank_account'] ?? ''));
                }

                $createdPaymentIds[] = Payment::create([
                    'booking_id'        => $bookingId,
                    'booking_room_id'   => $reqRoomId,
                    'guest_id'          => $reqGuestId,
                    'company_id'        => $booking?->company_id,
                    'date'              => $request->input('date', $systemDate),
                    'open_time'         => $request->input('open_time', now()->format('H:i:s')),
                    'guest_display'     => $booking
                        ? $booking->booking_code . ' - ' . $booking->booking_name
                        : 'PHÒNG ẢO ' . ($virtualRoom?->room_number ?? ''),
                    'description'       => $note,
                    'amount'            => $amt,
                    'total_amount_before_split' => $amt,
                    // Normal settlement is not a deposit or advance payment.
                    'pack2'             => null,
                    'pack4'             => null,
                    'folio_id'          => $targetFolio,
                    'payment_method_id' => $pmId,
                    'debit_account'     => $debitAccount !== '' ? $debitAccount : null,
                    'bank_account_id'   => $bankAccount?->id,
                    'department_id'     => $departmentId,
                    // Invoice settlement from the Front Desk is still a PMS
                    // payment row, so retain the FO/RC context.
                    // Dòng 448: module Quản lý cho chọn bộ phận AC (kế toán hoàn tiền), vẫn là thanh toán PMS -> outlet RC.
                    'outlet'            => in_array(strtoupper(trim((string) $departmentId)), ['FO', 'FRONTDESK', 'RECEPTION', 'AC'], true) ? 'RC' : null,
                    'payment_id'        => $settlementCode,
                    'invoice_id'        => $salesInvoice->id,
                    'shift'             => $paymentShift,
                    'status'            => Payment::STATUS_PAID, // 2
                    'edit_flag'         => 0,
                    'created_by'        => Auth::user()?->username ?? 'system',
                ])->id;
            }

            // 2. Cập nhật mã thanh toán payment_id & invoice_id trên các bản ghi cọc/tạm ứng hiện có thuộc Folio này
            $targetRoomIds = $reqRoomId ? [(string)$reqRoomId] : $booking->bookingRooms->pluck('id')->map(fn($id) => (string)$id)->toArray();
            // Một số dữ liệu legacy dùng mã phòng dạng Gxxxx, không thể so sánh
            // trực tiếp với các cột RentalRoomId kiểu số trong ServiceBill.

            $paymentQuery = Payment::where('booking_id', $bookingId)
                ->where('edit_flag', 0)
                ->whereNull('deleted_at')
                ->where(function ($q) {
                    $q->whereNull('payment_id')->orWhere('payment_id', '');
                })
                ->where(function ($q) {
                    $q->where(function ($deposit) {
                        $deposit->where('pack2', Payment::PACK2_DEPOSIT)
                            ->where(function ($pack4) {
                                $pack4->whereNull('pack4')->orWhere('pack4', '!=', 'PY');
                            });
                    })->orWhere('pack4', Payment::PACK4_ADVANCE);
                });
            if ($reqRoomId) {
                $paymentQuery->where('booking_room_id', $reqRoomId);
            } else {
                // Thanh toán Master chỉ gán cho khoản cọc/thanh toán của Master.
                // Không được kéo các khoản đã gắn booking_room_id của phòng khác.
                $paymentQuery->whereNull('booking_room_id');
            }
            if (!$isFolioA) {
                $paymentQuery->where('folio_id', $folioId);
            }
            if ($reqGuestId) {
                $paymentQuery->where(function ($q) use ($reqGuestId) {
                    $q->where('guest_id', $reqGuestId)
                      ->orWhereNull('guest_id')
                      ->orWhere('guest_id', '');
                });
            }
            $updatePaymentData = [
                'payment_id' => $settlementCode,
                'invoice_id' => $salesInvoice->id,
                'status'     => Payment::STATUS_PAID,
            ];
            if ($isFolioA) {
                $updatePaymentData['folio_id'] = 3;
            }
            $paymentQuery->update($updatePaymentData);

            // 3. Cập nhật dịch vụ ServiceBill thuộc Folio này thành Đã thanh toán (status = 2) và gán PaymentId & InvoiceId
            $serviceBillQuery = ServiceBill::query();
            if ($selectedBillIds) {
                $serviceBillQuery->whereIn('Ma', $selectedBillIds);
            } else {
                $serviceBillQuery->where(function ($q) use ($booking, $bookingId, $targetRoomIds, $reqRoomId) {
                if ($reqRoomId) {
                    $q->where(function ($q2) use ($reqRoomId) {
                        $q2->whereRaw('CAST(RentalRoomId1 AS CHAR) = ?', [(string) $reqRoomId])
                           ->orWhereRaw('CAST(RentalRoomId2 AS CHAR) = ?', [(string) $reqRoomId]);
                    });
                } else {
                    $q->where(function ($q2) use ($bookingId) {
                        $q2->where(function ($q3) use ($bookingId) {
                            $q3->whereRaw('CAST(RegisterID2 AS CHAR) = ?', [(string) $bookingId])
                               ->where(function ($q4) {
                                   $q4->whereNull('RentalRoomId2')->orWhere('RentalRoomId2', '')->orWhere('RentalRoomId2', '0');
                               });
                        })->orWhere(function ($q3) use ($bookingId) {
                            $q3->whereRaw('CAST(RegisterId1 AS CHAR) = ?', [(string) $bookingId])
                               ->whereNull('RentalRoomId1')
                               ->where(function ($q4) {
                                   $q4->whereNull('RentalRoomId2')->orWhere('RentalRoomId2', '')->orWhere('RentalRoomId2', '0');
                               });
                        });
                    });
                }
                });
            }
            if ($reqRoomId) {
                $serviceBillQuery->where(function ($q) use ($reqRoomId) {
                    $q->whereRaw('CAST(RentalRoomId2 AS CHAR) = ?', [(string) $reqRoomId])
                      ->orWhere(function ($fallback) use ($reqRoomId) {
                          $fallback->where(function ($owner) {
                              $owner->whereNull('RegisterID2')->orWhere('RegisterID2', '');
                          })->where(function ($room) {
                              $room->whereNull('RentalRoomId2')->orWhere('RentalRoomId2', '')->orWhere('RentalRoomId2', '0');
                          })->whereRaw('CAST(RentalRoomId1 AS CHAR) = ?', [(string) $reqRoomId]);
                      });
                });
            }
            if (!$isFolioA) {
                $serviceBillQuery->where(function ($q) use ($folioId) {
                    $q->where('Folio', (string) $folioId)
                      ->orWhere('Folio', (int) $folioId)
                      ->orWhereNull('Folio')
                      ->orWhere('Folio', '0')
                      ->orWhere('Folio', '');
                });
            }
            $serviceBillQuery->where(function ($q) {
                $q->whereNull('PaymentId')->orWhere('PaymentId', '')->orWhereNull('PaymentID')->orWhere('PaymentID', '');
            })
            ->where('Edit', 0);

            if ($reqGuestId) {
                $serviceBillQuery->where(function ($q) use ($reqGuestId) {
                    $q->whereRaw('CAST(CustomerId2 AS CHAR) = ?', [(string) $reqGuestId])
                      ->orWhere(function ($fallback) use ($reqGuestId) {
                          $fallback->where(function ($guest) {
                              $guest->whereNull('CustomerId2')->orWhere('CustomerId2', '');
                          })->whereRaw('CAST(CustomerId1 AS CHAR) = ?', [(string) $reqGuestId]);
                      });
                });
            }

            $updateServiceBillData = [
                'PaymentId' => $settlementCode,
                'InvoiceId' => $invoiceCode,
                'Status'    => 2,
            ];
            if ($isFolioA) {
                $updateServiceBillData['Folio'] = 3;
            }
            // Task 566: chỉ bill buồng phòng gắn với các bill vừa thanh toán mới được đóng (không theo số phòng/khách).
            $paidServiceBillIds = (clone $serviceBillQuery)->pluck('Ma')->all();
            $serviceBillQuery->update($updateServiceBillData);

            // 3b. Cập nhật các bill Buồng phòng (HousekeepingServiceBill) liên quan thành Đã thanh toán (Status = 2)
            $housekeepingQuery = \App\Models\HousekeepingServiceBill::query();
            if ($reqRoomId) {
                $roomNos = \App\Models\BookingRoom::where('id', $reqRoomId)->pluck('room_number')->filter()->toArray();
                if (!empty($roomNos)) {
                    $housekeepingQuery->whereIn('RoomNo', $roomNos);
                } else {
                    $housekeepingQuery->where('BookingId', $bookingId);
                }
            } else {
                // Master settlement không thanh toán bill housekeeping thuộc từng phòng.
                $housekeepingQuery->whereRaw('1 = 0');
            }
            if ($reqGuestId) {
                $housekeepingQuery->where('GuestId', $reqGuestId);
            }
            $housekeepingQuery->where(function ($q) use ($paidServiceBillIds) {
                $q->whereIn('BillServiceId', $paidServiceBillIds)->orWhereNull('BillServiceId');
            });
            $housekeepingQuery->where('BillEdit', 0)->update(['Status' => 2]);

            // 4. Cập nhật dịch vụ BookingRoomService thuộc Folio này thành Đã thanh toán và chuyển về Folio 3 nếu là Folio A
            if ($reqRoomId && !empty($targetRoomIds)) {
                $roomServiceQuery = \App\Models\BookingRoomService::whereIn('booking_room_id', $targetRoomIds);
                if ($selectedBillIds && \Illuminate\Support\Facades\Schema::hasColumn('booking_room_services', 'service_bill_id')) {
                    $roomServiceQuery->whereIn('service_bill_id', $selectedBillIds);
                }
                if (!$isFolioA) {
                    $roomServiceQuery->where('folio', $folioId);
                }
                if ($reqGuestId) {
                    $roomServiceQuery->where('guest_id', $reqGuestId);
                }
                if (\Illuminate\Support\Facades\Schema::hasColumn('booking_room_services', 'payment_id')) {
                    $roomServiceQuery->where(function ($q) {
                        $q->whereNull('payment_id')->orWhere('payment_id', '');
                    });
                } elseif (\Illuminate\Support\Facades\Schema::hasColumn('booking_room_services', 'status')) {
                    $roomServiceQuery->where('status', '!=', 2);
                }

                $updateData = [];
                if (\Illuminate\Support\Facades\Schema::hasColumn('booking_room_services', 'payment_id')) {
                    $updateData['payment_id'] = $settlementCode;
                }
                if (\Illuminate\Support\Facades\Schema::hasColumn('booking_room_services', 'invoice_code')) {
                    $updateData['invoice_code'] = $invoiceCode;
                }
                if (\Illuminate\Support\Facades\Schema::hasColumn('booking_room_services', 'status')) {
                    $updateData['status'] = 2;
                }
                if ($isFolioA) {
                    $updateData['folio'] = 3;
                }
                if (!empty($updateData)) {
                    $roomServiceQuery->update($updateData);
                }
            }

            // Sync payment_value trên booking (folio phòng ảo không có booking nên bỏ qua)
            if ($booking) {
                $totalDeposit = Payment::where('booking_id', $bookingId)
                    ->where('edit_flag', 0)
                    ->whereNull('deleted_at')
                    ->sum('amount');
                Booking::where('id', $bookingId)->update(['payment_value' => $totalDeposit]);
                // Thanh toán không tự checkout Master: Master chỉ checkout khi người dùng bấm Checkout Master.
            }
        });

        // Dòng 61: một dòng cho cả lần thanh toán (nhiều hình thức gom chung)
        $this->logSettlement($booking, $createdPaymentIds, $paymentDate, $paymentTime, $paymentShift, $request);

        return response()->json([
            'success' => true,
            'message' => 'Thanh toán Folio ' . $folioId . ' thành công!',
            'invoice' => $salesInvoice ?? null,
            'data'    => [
                'invoice' => $salesInvoice ?? null,
                'payment_ids' => $createdPaymentIds,
            ],
        ]);
    }
}
