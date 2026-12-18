<?php

namespace App\Models;

use App\Models\Concerns\UsesSystemConnection;
use Illuminate\Database\Eloquent\Model;

class TranslationValue extends Model
{
    use UsesSystemConnection;

    /** Bản dịch chung toàn hệ thống. */
    public const GLOBAL_SCOPE = '';

    protected $table = 'translation_values';

    protected $fillable = ['entry_id', 'lang_code', 'scope', 'scope_label', 'default_value', 'value', 'updated_by'];

    protected $attributes = ['scope' => self::GLOBAL_SCOPE];
}
