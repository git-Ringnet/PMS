<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TemplateVersion extends Model
{
    use HasFactory;

    protected $fillable = [
        'template_id',
        'report_data_source_id',
        'parameter_defaults',
        'page_size',
        'page_orientation',
        'margin_top',
        'margin_bottom',
        'margin_left',
        'margin_right',
        'version',
        'content_json',
        'content_html',
        'css',
        'note',
        'updated_by',
    ];

    protected $casts = [
        'content_json' => 'array',
        'parameter_defaults' => 'array',
        'margin_top' => 'integer',
        'margin_bottom' => 'integer',
        'margin_left' => 'integer',
        'margin_right' => 'integer',
    ];

    public function template()
    {
        return $this->belongsTo(Template::class);
    }

    public function updater()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
