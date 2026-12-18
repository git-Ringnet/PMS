<?php

namespace App\Models;

use App\Models\Concerns\UsesSystemConnection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TranslationEntry extends Model
{
    use UsesSystemConnection;

    protected $table = 'translation_entries';

    protected $fillable = ['source_hash', 'source', 'is_pattern', 'note'];

    protected $casts = [
        'is_pattern' => 'boolean',
    ];

    /** Bản dịch chung toàn hệ thống (mỗi ngôn ngữ một dòng). */
    public function values(): HasMany
    {
        return $this->hasMany(TranslationValue::class, 'entry_id')->where('scope', TranslationValue::GLOBAL_SCOPE);
    }

    /** Bản dịch riêng của từng màn hình / mẫu báo cáo (task 524). */
    public function scopedValues(): HasMany
    {
        return $this->hasMany(TranslationValue::class, 'entry_id')->where('scope', '!=', TranslationValue::GLOBAL_SCOPE);
    }

    public function locations(): HasMany
    {
        return $this->hasMany(TranslationLocation::class, 'entry_id');
    }
}
