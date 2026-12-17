<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\BookingRoom;
use App\Models\Payment;
use App\Models\ServiceBill;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Dòng 410: "Tổng DV" và "Đã TT" giống màn hình Hóa đơn (CheckoutPage.vue).
 * Chỉ tính tiền đã post (bill / dịch vụ đã post), không tính giá dự kiến của BK.
 */
class InvoiceFolioAmountService
{
    /**
     * Tổng DV của folio phòng: mọi bill phòng đang sở hữu (tiền phòng, minibar, đền bù...)
     * và dịch vụ đã post chưa nằm trong các bill đó.
     */
    public function roomServiceTotal(BookingRoom $room): float
    {
        $bills = $this->roomBills($room)->keyBy(fn (ServiceBill $bill) => (string) $bill->Ma);
        $posted = collect($room->services ?? [])->filter(fn ($svc) => $this->roomFlag($svc) === 1 && $this->isPosted($svc));
        $movedOff = $this->billsMovedOff($room, $posted, $bills);
        $posted = $posted->reject(fn ($svc) => $svc->service_bill_id && isset($movedOff[(string) $svc->service_bill_id]));

        $extras = $posted->reject(fn ($svc) => $this->isRoomCharge($svc->service_code, $svc->service_name));
        $total = (float) $extras->sum(fn ($svc) => $this->serviceAmount($svc));
        // Bill đã được tính qua dịch vụ liên kết thì không cộng lần nữa.
        $countedBillIds = $extras->pluck('service_bill_id')->filter()->mapWithKeys(fn ($id) => [(string) $id => true])->all();

        $roomChargeBillIds = [];
        foreach ($bills as $id => $bill) {
            if ((int) $bill->Edit === 1 || isset($countedBillIds[$id])) continue;
            if ((string) $this->currentRoomId($bill) !== (string) $room->id) continue;
            if ($this->isRoomCharge($bill->ServiceId, $bill->DescriptionServive)) $roomChargeBillIds[$id] = true;
            $total += (float) $bill->Amount;
        }

        // Tiền phòng chỉ còn liên kết ở booking_room_services (bill cũ).
        foreach ($posted as $svc) {
            if (!$this->isRoomCharge($svc->service_code, $svc->service_name)) continue;
            if ($svc->service_bill_id && isset($roomChargeBillIds[(string) $svc->service_bill_id])) continue;
            if (!$svc->service_bill_id && $roomChargeBillIds !== []) continue;
            $total += $this->serviceAmount($svc);
        }

        return $total;
    }

    /** Mã bill của dịch vụ đã post nhưng bill đó nay thuộc phòng khác / Phiếu Tổng. */
    private function billsMovedOff(BookingRoom $room, Collection $services, Collection $roomBills): array
    {
        $linkedIds = $services->pluck('service_bill_id')->filter()->map(fn ($id) => (string) $id)->unique();
        $missing = $linkedIds->reject(fn ($id) => $roomBills->has($id));
        $others = $missing->isEmpty() ? collect() : ServiceBill::query()->whereIn('Ma', $missing->values())->get();

        return $roomBills->only($linkedIds->all())->values()->concat($others)
            ->filter(fn (ServiceBill $bill) => (string) $this->currentRoomId($bill) !== (string) $room->id)
            ->mapWithKeys(fn (ServiceBill $bill) => [(string) $bill->Ma => true])->all();
    }

    /** Đã TT của folio phòng: mọi khoản thanh toán/cọc còn hiệu lực gắn với phòng. */
    public function roomPaidTotal(BookingRoom $room, ?Collection $payments = null): float
    {
        return (float) ($payments ?? Payment::where('booking_room_id', $room->id)->get())
            ->filter(fn (Payment $payment) => (string) $payment->booking_room_id === (string) $room->id && !$payment->edit_flag)
            ->sum('amount');
    }

    /** Tổng DV của Phiếu Tổng (Master) của booking. */
    public function masterServiceTotal(Booking $booking): float
    {
        $allBills = ServiceBill::query()
            ->where(fn ($q) => $q->where('RegisterID2', $booking->id)->orWhere('RegisterId1', $booking->id))
            ->get()->unique('Ma')->values();
        $masterBills = $allBills->filter(fn (ServiceBill $bill) => (int) $bill->Edit !== 1
            && !in_array((int) $bill->Status, [3, 4], true) && $this->isMasterBill($bill, $booking));

        $counted = $masterBills->mapWithKeys(fn (ServiceBill $bill) => [(string) $bill->Ma => true])->all();
        $total = (float) $masterBills->sum('Amount');
        $billsById = $allBills->keyBy(fn (ServiceBill $bill) => (string) $bill->Ma);
        foreach ($booking->bookingRooms as $room) {
            foreach ($room->services ?? [] as $svc) {
                if (!$this->isRoomCharge($svc->service_code, $svc->service_name) || $this->roomFlag($svc) !== 0) continue;
                // Dòng tiền phòng kế hoạch chưa post không có trên màn hình Hóa đơn nên không cộng (mã giá: bill RM đã post ở Phiếu Tổng).
                if (!$this->isPosted($svc)) continue;
                $linkedId = $svc->service_bill_id ? (string) $svc->service_bill_id : null;
                if ($linkedId && isset($counted[$linkedId])) continue;
                if ($linkedId && $billsById->has($linkedId)) {
                    $linked = $billsById->get($linkedId);
                    if ((int) $linked->Edit !== 1 && !in_array((int) $linked->Status, [3, 4], true) && $this->isMasterBill($linked, $booking)) {
                        $total += (float) $linked->Amount;
                        $counted[$linkedId] = true;
                    }
                    continue;
                }
                $total += $this->serviceAmount($svc);
            }
        }

        return $total;
    }

    /** Đã TT của Phiếu Tổng: thanh toán/cọc chung không gắn phòng. */
    public function masterPaidTotal(Booking $booking, ?Collection $payments = null): float
    {
        return (float) ($payments ?? Payment::where('booking_id', $booking->id)->get())
            ->filter(fn (Payment $payment) => (string) $payment->booking_id === (string) $booking->id && !$payment->booking_room_id && !$payment->edit_flag)
            ->sum('amount');
    }

    private function roomBills(BookingRoom $room): Collection
    {
        $bills = $room->relationLoaded('serviceBills') && $room->relationLoaded('currentServiceBills')
            ? $room->serviceBills->concat($room->currentServiceBills)
            : ServiceBill::query()->where(fn ($q) => $q->where('RentalRoomId1', $room->id)->orWhere('RentalRoomId2', $room->id))->get();

        return $bills->unique('Ma')->values();
    }

    /** Bill đã chuyển giữ ID gốc để truy vết; chỉ chủ sở hữu hiện tại quyết định bill thuộc phòng nào. */
    private function currentRoomId(ServiceBill $bill)
    {
        if ($this->hasValue($bill->RentalRoomId2)) return $bill->RentalRoomId2;
        if ($this->hasValue($bill->RegisterID2)) return null;
        return $bill->RentalRoomId1;
    }

    private function isMasterBill(ServiceBill $bill, Booking $booking): bool
    {
        if ($this->hasValue($bill->RentalRoomId2) || $this->hasValue($bill->CustomerId2)) return false;
        if ((string) $bill->RegisterID2 === (string) $booking->id) return true;
        return !$this->hasValue($bill->RegisterID2) && (string) $bill->RegisterId1 === (string) $booking->id && !$this->hasValue($bill->RentalRoomId1);
    }

    private function isRoomCharge($code, $name): bool
    {
        return in_array(Str::upper(trim((string) $code)), ['RM', 'ER'], true) || Str::contains((string) $name, 'Tiền phòng');
    }

    private function isPosted($svc): bool
    {
        return (int) $svc->is_posted === 1 || (bool) $svc->service_bill_id;
    }

    private function roomFlag($svc): int
    {
        return $svc->is_room === null || $svc->is_room === '' ? 1 : ((int) $svc->is_room === 1 ? 1 : 0);
    }

    private function serviceAmount($svc): float
    {
        return (float) $svc->total_amount ?: ((float) $svc->quantity ?: 1) * (float) $svc->rate;
    }

    private function hasValue($value): bool
    {
        return $value !== null && (string) $value !== '' && (string) $value !== '0';
    }
}
