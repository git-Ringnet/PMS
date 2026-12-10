<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PaymentMethod extends Model
{
    use HasFactory;

    protected $fillable = [
        'code',
        'name',
        'order',
        'account',
        'account_name',
        'bank_name',
        'service_charge',
        'department',
        'payment_group',
        'is_free',
        'is_inactive',
    ];

    protected $casts = [
        'service_charge' => 'decimal:2',
        'payment_group' => 'integer',
        'order' => 'integer',
        'is_free' => 'boolean',
        'is_inactive' => 'boolean',
    ];

    /** Dòng 548: sắp theo cột order (chưa nhập thứ tự thì xếp sau), cùng thứ tự thì theo id như trước. */
    public function scopeOrdered($query)
    {
        $orderColumn = $query->getQuery()->getGrammar()->wrap('order');

        return $query->orderByRaw("CASE WHEN {$orderColumn} IS NULL THEN 1 ELSE 0 END")
            ->orderBy('order')
            ->orderBy('id');
    }
}
