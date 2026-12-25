<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('products') || !Schema::hasTable('units_of_measure')) {
            return;
        }

        $availableCodes = DB::table('units_of_measure')
            ->pluck('code')
            ->map(fn ($code) => trim((string) $code))
            ->filter()
            ->values()
            ->all();

        if (empty($availableCodes)) {
            return;
        }

        $fallbackCode = in_array('003', $availableCodes, true) ? '003' : $availableCodes[0];
        $hasCategories = Schema::hasTable('product_categories');

        $rows = DB::table('products')
            ->select(['id', 'name', 'product_category_id', 'currency'])
            ->get();

        $categoryNames = $hasCategories
            ? DB::table('product_categories')->pluck('name', 'id')->all()
            : [];

        foreach ($rows as $row) {
            $raw = mb_strtoupper(trim((string) ($row->currency ?? '')));
            if ($raw !== '' && !in_array($raw, ['VNĐ', 'VND'], true)) {
                continue;
            }

            $categoryName = (string) ($categoryNames[$row->product_category_id] ?? '');
            $resolved = $this->resolveUnitCode($categoryName, (string) ($row->name ?? ''), $availableCodes, $fallbackCode);

            DB::table('products')
                ->where('id', $row->id)
                ->update(['currency' => $resolved]);
        }
    }

    public function down(): void
    {
        // Không rollback ngược về VNĐ vì đó là dữ liệu lỗi trước khi backfill mã đơn vị tính.
    }

    private function resolveUnitCode(string $categoryName, string $productName, array $availableCodes, string $fallbackCode): string
    {
        $cat = mb_strtolower($categoryName);
        $name = mb_strtolower($productName);

        $preferred = '003';
        if (str_contains($cat, 'dép')) {
            $preferred = '008';
        } elseif (str_contains($cat, 'giặt & ủi') || str_contains($name, 'bộ suit')) {
            $preferred = '002';
        } elseif (str_contains($cat, 'nước ngọt') || str_contains($cat, 'bia') || str_contains($cat, 'nước suối') || str_contains($cat, 'rượu')) {
            $preferred = '005';
        } elseif (str_contains($cat, 'sữa tắm') && !str_contains($name, 'xà phòng')) {
            $preferred = '005';
        } elseif (str_contains($cat, 'bánh') || str_contains($cat, 'trái cây') || str_contains($cat, 'trà')) {
            $preferred = '001';
        } elseif (str_contains($name, 'bàn chải') || str_contains($name, 'bút bi')) {
            $preferred = '004';
        } elseif (str_contains($cat, 'giặt khô') || str_contains($cat, 'giặt ướt') || str_contains($cat, 'ủi đồ')) {
            $preferred = '006';
        }

        return in_array($preferred, $availableCodes, true) ? $preferred : $fallbackCode;
    }
};
