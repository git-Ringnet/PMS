<?php

namespace App\Services;

use App\Models\Payment;
use App\Models\PaymentSequence;

/**
 * Cấp mã thanh toán (payments.payment_id) lũy tiến theo bảng payment_sequences (sequence_key = 'settlement').
 * Gọi trong transaction: dòng sequence được khóa (lockForUpdate) nên hai thao tác đồng thời không nhận trùng mã.
 */
class PaymentSettlementCodeService
{
    public function next(): string
    {
        $sequence = PaymentSequence::where('sequence_key', 'settlement')->lockForUpdate()->first();
        if (!$sequence) {
            PaymentSequence::firstOrCreate(['sequence_key' => 'settlement'], ['current_value' => 0]);
            $sequence = PaymentSequence::where('sequence_key', 'settlement')->lockForUpdate()->firstOrFail();
        }

        // Dữ liệu cũ đã có mã thanh toán: tiếp tục sau mã số lớn nhất, không sửa lịch sử.
        if ((int) $sequence->current_value === 0) {
            $sequence->current_value = (int) (Payment::max('payment_id') ?? 0);
        }

        $sequence->current_value++;
        $sequence->save();

        return (string) $sequence->current_value;
    }
}
