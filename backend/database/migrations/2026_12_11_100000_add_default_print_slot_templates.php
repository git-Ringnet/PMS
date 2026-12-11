<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Note 11/12: thêm mẫu in mặc định và chọn sẵn cho vị trí đang bỏ trống; vị trí khách sạn đã chọn mẫu thì giữ nguyên. */
return new class extends Migration
{
    private function defaults(): array
    {
        return require database_path('report_templates/print_slot_defaults.php');
    }

    public function up(): void
    {
        if (! Schema::hasTable('templates') || ! Schema::hasTable('print_template_slots')) {
            return;
        }

        foreach ($this->defaults() as $default) {
            $attributes = $default['attributes'];
            $id = DB::table('templates')->where('report', $attributes['report'])->value('id');
            if (! $id) {
                $attributes['content_json'] = json_encode($attributes['content_json'], JSON_UNESCAPED_UNICODE);
                $id = DB::table('templates')->insertGetId($attributes + [
                    'is_default' => ! DB::table('templates')->where('group', $attributes['group'])->where('is_default', true)->exists(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
            $this->selectWhenEmpty($default['slot'], (int) $id);
        }

        // Phiếu thu: chọn sẵn đúng mẫu hệ thống đang tự dùng khi vị trí bỏ trống.
        $receiptId = DB::table('templates')->where('group', 'Receipt')->where('is_default', true)
            ->whereNotNull('content_html')->value('id');
        if ($receiptId) {
            $this->selectWhenEmpty('PAYMENT_RECEIPT', (int) $receiptId);
        }
    }

    private function selectWhenEmpty(string $slotCode, int $templateId): void
    {
        DB::table('print_template_slots')->where('code', $slotCode)->whereNull('template_id')
            ->update(['template_id' => $templateId, 'updated_at' => now()]);
    }

    public function down(): void
    {
        // Khóa ngoại của print_template_slots tự bỏ chọn khi xóa mẫu.
        DB::table('templates')->whereIn('report', array_column(array_column($this->defaults(), 'attributes'), 'report'))->delete();
    }
};
