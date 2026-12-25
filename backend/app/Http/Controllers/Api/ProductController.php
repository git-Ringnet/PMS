<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Currency;
use App\Models\HousekeepingOutlet;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\UnitOfMeasure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Illuminate\Support\Facades\Response;

class ProductController extends Controller
{
    public function index()
    {
        $products = Product::with(['category'])->get();
        // Ensure all products have real product_code if missing
        foreach ($products as $p) {
            if (empty($p->product_code)) {
                $this->ensureProductCode($p);
            }
        }
        return response()->json($products);
    }

    public function nextCode(Request $request)
    {
        $categoryId = $request->query('product_category_id');
        $category = $categoryId ? ProductCategory::find($categoryId) : null;
        $prefix = $this->resolveProductCodePrefix($category, $request->query('outlet', ''));

        $nextId = (Product::max('id') ?? 0) + 1;
        $code = $prefix . '-' . str_pad((string) $nextId, 3, '0', STR_PAD_LEFT);

        return response()->json(['code' => $code]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'product_category_id' => 'required|exists:product_categories,id',
            'name' => 'required|string|max:255',
            'currency' => 'nullable|string|max:20',
            'price' => 'numeric',
            'note' => 'nullable|string',
            'change_table' => 'boolean',
            'open_key' => 'boolean',
            'is_alcohol' => 'boolean',
            'goods' => 'nullable|string|max:50',
            'is_in_stock' => 'nullable|integer',
            'service_charge_percent' => 'numeric',
            'tax_percent' => 'numeric',
            'special_tax_percent' => 'numeric',
            'original_amount' => 'nullable|numeric',
            'service_charge_amount' => 'nullable|numeric',
            'tax_amount' => 'nullable|numeric',
            'special_tax_amount' => 'nullable|numeric',
            'inventory_id' => 'nullable|string|max:50',
            'flexible_price' => 'boolean',
            'misa_id' => 'nullable|uuid',
            'product_code' => 'nullable|string',
            'debit_account' => 'nullable|string|max:20',
            'credit_account' => 'nullable|string|max:20',
            'is_active' => 'boolean',
            'track_stock' => 'boolean',
        ]);

        if ($request->hasFile('image')) {
            $path = $request->file('image')->store('products', 'public');
            $validated['image'] = $path;
        }

        $product = Product::create($validated);

        // Auto generation of product code if not provided
        if (empty($validated['product_code'])) {
            $this->ensureProductCode($product);
        }

        return response()->json($product, 201);
    }

    public function update(Request $request, Product $product)
    {
        $validated = $request->validate([
            'product_category_id' => 'required|exists:product_categories,id',
            'name' => 'required|string|max:255',
            'currency' => 'nullable|string|max:20',
            'price' => 'numeric',
            'note' => 'nullable|string',
            'change_table' => 'boolean',
            'open_key' => 'boolean',
            'is_alcohol' => 'boolean',
            'goods' => 'nullable|string|max:50',
            'is_in_stock' => 'nullable|integer',
            'service_charge_percent' => 'numeric',
            'tax_percent' => 'numeric',
            'special_tax_percent' => 'numeric',
            'original_amount' => 'nullable|numeric',
            'service_charge_amount' => 'nullable|numeric',
            'tax_amount' => 'nullable|numeric',
            'special_tax_amount' => 'nullable|numeric',
            'inventory_id' => 'nullable|string|max:50',
            'flexible_price' => 'boolean',
            'misa_id' => 'nullable|uuid',
            'product_code' => 'nullable|string',
            'debit_account' => 'nullable|string|max:20',
            'credit_account' => 'nullable|string|max:20',
            'is_active' => 'boolean',
            'track_stock' => 'boolean',
        ]);

        if ($request->hasFile('image')) {
            if ($product->image) {
                Storage::disk('public')->delete($product->image);
            }
            $path = $request->file('image')->store('products', 'public');
            $validated['image'] = $path;
        } elseif ($request->input('remove_image') == '1') {
            if ($product->image) {
                Storage::disk('public')->delete($product->image);
            }
            $validated['image'] = null;
        }

        $product->update($validated);

        return response()->json($product);
    }

    public function destroy(Product $product)
    {
        app(\App\Services\ConfigurationReferenceGuard::class)->assertUnused($product);
        if ($product->image) {
            Storage::disk('public')->delete($product->image);
        }
        $product->delete();
        return response()->json(['message' => 'Deleted successfully']);
    }

    public function bulkToggleActive(Request $request)
    {
        $validated = $request->validate([
            'ids' => 'required|array',
            'ids.*' => 'integer'
        ]);

        $products = \App\Models\Product::whereIn('id', $validated['ids'])->get();
        foreach ($products as $product) {
            $product->update(['is_active' => !$product->is_active]);
        }

        return response()->json(['message' => 'Toggled successfully']);
    }

    public function exportExcel()
    {
        $products = Product::with('category')
            ->orderBy('product_category_id')
            ->orderBy('id')
            ->get();
        $units = UnitOfMeasure::query()
            ->where(function ($query) {
                $query->where('is_inactive', false)->orWhereNull('is_inactive');
            })
            ->orderBy('code')
            ->get(['code', 'name']);
        $categories = ProductCategory::query()->orderBy('outlet')->orderBy('id')->get(['id', 'name', 'outlet']);
        $outlets = HousekeepingOutlet::query()->orderBy('order_index')->orderBy('id')->get(['code', 'name']);
        $outletByKey = [];
        foreach ($outlets as $outlet) {
            if (!empty($outlet->code)) {
                $outletByKey[mb_strtolower(trim((string) $outlet->code))] = $outlet;
            }
            if (!empty($outlet->name)) {
                $outletByKey[mb_strtolower(trim((string) $outlet->name))] = $outlet;
            }
        }

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Sản phẩm');

        $defaultCurrency = Currency::query()
            ->where('is_main', true)
            ->value('code');
        $defaultCurrency = trim((string) ($defaultCurrency ?: 'VND'));

        $headers = [
            'ID',
            'Tên Sản Phẩm',
            'Mã Nhóm',
            'Mã Sản Phẩm',
            'Mã Đơn Vị Tính',
            'Giá',
            'Tiền Tệ',
            'Ghi Chú',
            'Tên Nhóm',
            'Outlet',
            'Đang Sử Dụng (1/0)',
            'Mở Bán (1/0)',
            'Theo Dõi Tồn (1/0)',
            'Giá Linh Động (1/0)',
            'Giá Gốc Chưa Thuế',
            '% Phí Phục Vụ',
            '% Thuế Đặc Biệt',
            '% VAT',
        ];
        $sheet->fromArray($headers, null, 'A1');
        $sheet->freezePane('A2');
        $sheet->setAutoFilter('A1:R1');

        $unitLookup = [];
        foreach (UnitOfMeasure::query()->get(['code', 'name']) as $unit) {
            $unitLookup[mb_strtolower(trim((string) $unit->code))] = $unit->code;
            $unitLookup[mb_strtolower(trim((string) $unit->name))] = $unit->code;
        }

        $row = 2;
        foreach ($products as $product) {
            $productCode = !empty($product->product_code)
                ? $product->product_code
                : $this->ensureProductCode($product);
            $category = $product->category;
            $outletKey = mb_strtolower(trim((string) ($category?->outlet ?? '')));
            $outlet = $outletKey !== '' ? ($outletByKey[$outletKey] ?? null) : null;

            $rawUnit = trim((string) ($product->currency ?? ''));
            $unitKey = mb_strtolower($rawUnit);
            $exportUnitCode = $unitKey !== '' && isset($unitLookup[$unitKey])
                ? $unitLookup[$unitKey]
                : (in_array(mb_strtoupper($rawUnit), ['VNĐ', 'VND'], true) ? '' : $rawUnit);

            $sheet->fromArray([
                $product->id,
                $product->name,
                $product->product_category_id,
                $productCode,
                $exportUnitCode,
                (float) ($product->price ?? 0),
                $defaultCurrency,
                $product->note,
                $category?->name ?? '',
                $outlet?->code ?? ($category?->outlet ?? ''),
                $product->is_active ? 1 : 0,
                $product->open_key ? 1 : 0,
                $product->track_stock ? 1 : 0,
                $product->flexible_price ? 1 : 0,
                (float) ($product->original_amount ?? $product->price ?? 0),
                (float) ($product->service_charge_percent ?? 0),
                (float) ($product->special_tax_percent ?? 0),
                (float) ($product->tax_percent ?? 0),
            ], null, 'A' . $row, true);
            $row++;
        }
        foreach (range('A', 'R') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        $unitSheet = $spreadsheet->createSheet();
        $unitSheet->setTitle('Đơn vị tính');
        $unitSheet->fromArray(['Mã', 'Tên'], null, 'A1');
        foreach ($units as $index => $unit) {
            $unitSheet->fromArray([$unit->code, $unit->name], null, 'A' . ($index + 2));
        }
        $unitSheet->freezePane('A2');
        $unitSheet->setAutoFilter('A1:B1');
        foreach (range('A', 'B') as $col) {
            $unitSheet->getColumnDimension($col)->setAutoSize(true);
        }

        $categorySheet = $spreadsheet->createSheet();
        $categorySheet->setTitle('Nhóm sản phẩm');
        $categorySheet->fromArray(['Mã Nhóm', 'Tên Nhóm', 'Mã Outlet', 'Tên Outlet'], null, 'A1');
        foreach ($categories as $index => $category) {
            $outletKey = mb_strtolower(trim((string) $category->outlet));
            $outlet = $outletKey !== '' ? ($outletByKey[$outletKey] ?? null) : null;
            $categorySheet->fromArray([
                $category->id,
                $category->name,
                $outlet?->code ?? $category->outlet,
                $outlet?->name ?? '',
            ], null, 'A' . ($index + 2));
        }
        $categorySheet->freezePane('A2');
        $categorySheet->setAutoFilter('A1:D1');
        foreach (range('A', 'D') as $col) {
            $categorySheet->getColumnDimension($col)->setAutoSize(true);
        }

        $writer = new Xlsx($spreadsheet);
        $fileName = 'products.xlsx';
        $tempFile = tempnam(sys_get_temp_dir(), $fileName);
        $writer->save($tempFile);

        return response()->download($tempFile, $fileName, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }

    public function importExcel(Request $request)
    {
        $request->validate([
            'file' => 'required|mimes:xlsx,xls,csv'
        ]);

        $file = $request->file('file');

        try {
            $spreadsheet = IOFactory::load($file->getPathname());
            $sheet = $spreadsheet->getSheetByName('Sản phẩm') ?? $spreadsheet->getActiveSheet();
            $rows = $sheet->toArray(null, true, true, false);

            $headers = array_shift($rows) ?? [];
            $normalizedHeaders = array_map(
                fn ($value) => mb_strtolower(trim((string) $value)),
                $headers
            );

            $isNewTemplate = ($normalizedHeaders[4] ?? '') === 'mã đơn vị tính';
            $isLegacyTemplate = in_array($normalizedHeaders[4] ?? '', ['tiền tệ', 'đơn vị tính', 'don vi tinh'], true);
            $hasCurrencyColumn = in_array($normalizedHeaders[6] ?? '', ['tiền tệ', 'tien te', 'currency'], true);
            $hasValidCoreHeaders = count($normalizedHeaders) >= 6
                && ($normalizedHeaders[1] ?? '') === 'tên sản phẩm'
                && in_array($normalizedHeaders[2] ?? '', ['mã nhóm', 'nhóm sản phẩm'], true)
                && ($normalizedHeaders[5] ?? '') === 'giá'
                && ($isNewTemplate || $isLegacyTemplate);

            if (!$hasValidCoreHeaders) {
                return response()->json([
                    'message' => 'Cấu trúc file Excel không đúng mẫu sản phẩm.',
                    'errors' => [[
                        'row' => 1,
                        'message' => 'Cần giữ nguyên dòng tiêu đề chuẩn (ID, Tên Sản Phẩm, Mã Nhóm, Mã Sản Phẩm, Mã Đơn Vị Tính, Giá, Tiền Tệ, Ghi Chú).',
                    ]],
                ], 422);
            }

            $optionalCols = $this->mapOptionalAttributeHeaders($normalizedHeaders);
            $records = [];
            $errors = [];

            foreach ($rows as $index => $row) {
                $rowNumber = $index + 2;
                $values = array_map(fn ($value) => trim((string) $value), $row);
                if (!array_filter($values, fn ($value) => $value !== '')) {
                    continue;
                }

                $productId = $this->excelId($row[0] ?? null);
                $name = trim((string) ($row[1] ?? ''));
                $categoryId = $this->excelId($row[2] ?? null);
                $productCode = trim((string) ($row[3] ?? '')) ?: null;
                $unitCode = trim((string) ($row[4] ?? ''));
                $parsedPrice = $this->parseExcelNumber($row[5] ?? null, allowBlankAsZero: true);
                $currencyCode = $hasCurrencyColumn ? trim((string) ($row[6] ?? '')) : '';
                $note = trim((string) ($row[$hasCurrencyColumn ? 7 : 6] ?? '')) ?: null;

                if ($name === '') {
                    $errors[] = ['row' => $rowNumber, 'message' => 'Tên sản phẩm là bắt buộc.'];
                }
                if (!$categoryId) {
                    $errors[] = ['row' => $rowNumber, 'message' => 'Mã nhóm là bắt buộc và phải là số nguyên.'];
                }
                if ($isNewTemplate && $unitCode === '' && !$productId) {
                    $errors[] = ['row' => $rowNumber, 'message' => 'Mã đơn vị tính là bắt buộc.'];
                }
                if ($isNewTemplate && ($parsedPrice === null || $parsedPrice < 0)) {
                    $errors[] = ['row' => $rowNumber, 'message' => 'Giá phải là số không âm.'];
                }

                $optional = [];
                foreach (['is_active', 'open_key', 'track_stock', 'flexible_price'] as $boolField) {
                    if (isset($optionalCols[$boolField])) {
                        $validBool = true;
                        $parsedBool = $this->parseExcelBool($row[$optionalCols[$boolField]] ?? null, $validBool);
                        if (!$validBool) {
                            $errors[] = ['row' => $rowNumber, 'message' => "Giá trị cột '{$headers[$optionalCols[$boolField]]}' chỉ nhận 1/0 hoặc Có/Không."];
                        } elseif ($parsedBool !== null) {
                            $optional[$boolField] = $parsedBool;
                        }
                    }
                }
                foreach (['original_amount', 'service_charge_percent', 'special_tax_percent', 'tax_percent'] as $numField) {
                    if (isset($optionalCols[$numField]) && trim((string) ($row[$optionalCols[$numField]] ?? '')) !== '') {
                        $parsedNum = $this->parseExcelNumber($row[$optionalCols[$numField]]);
                        $maxPercent = $numField === 'original_amount' ? null : 100.0;
                        if ($parsedNum === null || $parsedNum < 0 || ($maxPercent !== null && $parsedNum > $maxPercent)) {
                            $errors[] = ['row' => $rowNumber, 'message' => "Giá trị cột '{$headers[$optionalCols[$numField]]}' không hợp lệ."];
                        } else {
                            $optional[$numField] = $parsedNum;
                        }
                    }
                }

                $price = $parsedPrice ?? 0.0;
                $records[] = compact('rowNumber', 'productId', 'name', 'categoryId', 'productCode', 'unitCode', 'currencyCode', 'price', 'note', 'optional');
            }

            if (empty($records) && empty($errors)) {
                return response()->json([
                    'message' => 'File Excel không có dữ liệu sản phẩm để nhập.',
                    'errors' => [[
                        'row' => 2,
                        'message' => 'Vui lòng nhập ít nhất 1 dòng sản phẩm trước khi tải lên.',
                    ]],
                ], 422);
            }

            $existingProductsById = Product::query()
                ->whereIn('id', collect($records)->pluck('productId')->filter()->unique())
                ->get()
                ->keyBy('id');

            $knownCategoryIds = ProductCategory::query()
                ->whereIn('id', collect($records)->pluck('categoryId')->filter()->unique())
                ->pluck('id')
                ->flip();

            $unitLookup = [];
            foreach (UnitOfMeasure::query()->get(['code', 'name']) as $unit) {
                $unitLookup[mb_strtolower(trim((string) $unit->code))] = $unit->code;
                $unitLookup[mb_strtolower(trim((string) $unit->name))] = $unit->code;
            }

            $dbCodes = [];
            foreach (Product::query()->whereNotNull('product_code')->where('product_code', '!=', '')->get(['id', 'product_code']) as $existing) {
                $dbCodes[mb_strtolower(trim((string) $existing->product_code))] = (int) $existing->id;
            }

            $currencyLookup = [];
            if ($hasCurrencyColumn) {
                foreach (Currency::query()->get(['code', 'name']) as $currency) {
                    $currencyLookup[mb_strtoupper(trim((string) $currency->code))] = $currency->code;
                    if (!empty($currency->name)) {
                        $currencyLookup[mb_strtoupper(trim((string) $currency->name))] = $currency->code;
                    }
                }
            }

            $seenFileCodes = [];
            foreach ($records as &$record) {
                $existingProduct = $record['productId'] ? $existingProductsById->get($record['productId']) : null;

                if ($isNewTemplate && $record['unitCode'] === '' && !$existingProduct) {
                    $errors[] = ['row' => $record['rowNumber'], 'message' => 'Mã đơn vị tính là bắt buộc.'];
                }

                if ($isNewTemplate && $record['categoryId'] && !$knownCategoryIds->has($record['categoryId'])) {
                    $errors[] = ['row' => $record['rowNumber'], 'message' => "Mã nhóm {$record['categoryId']} không tồn tại."];
                }

                if ($record['unitCode'] !== '') {
                    $unitKey = mb_strtolower($record['unitCode']);
                    $upperUnit = mb_strtoupper($record['unitCode']);
                    if (isset($unitLookup[$unitKey])) {
                        $record['unitCode'] = $unitLookup[$unitKey];
                    } elseif (in_array($upperUnit, ['VNĐ', 'VND'], true)) {
                        // Cho phép giữ giá trị VNĐ/VND từ file xuất cũ/dữ liệu legacy khi cập nhật hoặc thêm mới theo mẫu đã xuất.
                        $record['unitCode'] = $existingProduct && in_array(mb_strtoupper(trim((string) $existingProduct->currency)), ['VNĐ', 'VND'], true)
                            ? $existingProduct->currency
                            : $record['unitCode'];
                    } elseif ($isNewTemplate) {
                        $errors[] = ['row' => $record['rowNumber'], 'message' => "Mã đơn vị tính {$record['unitCode']} không tồn tại."];
                    }
                }

                if ($hasCurrencyColumn && $record['currencyCode'] !== '' && !empty($currencyLookup)) {
                    $rawCurrency = mb_strtoupper($record['currencyCode']);
                    $normalizedCurrency = $rawCurrency === 'VNĐ' ? 'VND' : $rawCurrency;
                    if (!isset($currencyLookup[$rawCurrency]) && !isset($currencyLookup[$normalizedCurrency])) {
                        $errors[] = ['row' => $record['rowNumber'], 'message' => "Mã tiền tệ {$record['currencyCode']} không tồn tại."];
                    }
                }

                if ($record['productCode'] !== null) {
                    $codeKey = mb_strtolower($record['productCode']);
                    if (isset($seenFileCodes[$codeKey])) {
                        $errors[] = ['row' => $record['rowNumber'], 'message' => "Mã sản phẩm {$record['productCode']} bị trùng với dòng {$seenFileCodes[$codeKey]}."];
                    } else {
                        $seenFileCodes[$codeKey] = $record['rowNumber'];
                        $ownerId = $dbCodes[$codeKey] ?? null;
                        if ($ownerId !== null && $ownerId !== (int) $record['productId']) {
                            $errors[] = ['row' => $record['rowNumber'], 'message' => "Mã sản phẩm {$record['productCode']} đã tồn tại."];
                        }
                    }
                }
            }
            unset($record);

            if ($errors) {
                return response()->json([
                    'message' => 'Dữ liệu Excel không hợp lệ.',
                    'errors' => $errors,
                ], 422);
            }

            DB::transaction(function () use ($records, $existingProductsById) {
                foreach ($records as $record) {
                    $existing = $record['productId'] ? $existingProductsById->get($record['productId']) : null;
                    $optional = $record['optional'];

                    $svcPercent = $optional['service_charge_percent'] ?? (float) ($existing?->service_charge_percent ?? 0);
                    $spcPercent = $optional['special_tax_percent'] ?? (float) ($existing?->special_tax_percent ?? 0);
                    $vatPercent = $optional['tax_percent'] ?? (float) ($existing?->tax_percent ?? 0);
                    $explicitBase = $optional['original_amount'] ?? ($existing ? (float) $existing->original_amount : null);
                    $breakdown = $this->calculatePriceBreakdown((float) $record['price'], $svcPercent, $spcPercent, $vatPercent, $explicitBase);

                    $data = [
                        'name' => $record['name'],
                        'product_category_id' => $record['categoryId'],
                        'product_code' => $record['productCode'] ?? $existing?->product_code,
                        'currency' => $record['unitCode'] !== '' ? $record['unitCode'] : ($existing?->currency ?: 'VND'),
                        'price' => $breakdown['price'],
                        'original_amount' => $breakdown['original_amount'],
                        'service_charge_percent' => $svcPercent,
                        'service_charge_amount' => $breakdown['service_charge_amount'],
                        'special_tax_percent' => $spcPercent,
                        'special_tax_amount' => $breakdown['special_tax_amount'],
                        'tax_percent' => $vatPercent,
                        'tax_amount' => $breakdown['tax_amount'],
                        'note' => $record['note'],
                        'change_table' => (bool) ($existing?->change_table ?? false),
                        'open_key' => $optional['open_key'] ?? (bool) ($existing?->open_key ?? true),
                        'is_alcohol' => (bool) ($existing?->is_alcohol ?? false),
                        'track_stock' => $optional['track_stock'] ?? (bool) ($existing?->track_stock ?? false),
                        'is_active' => $optional['is_active'] ?? (bool) ($existing?->is_active ?? true),
                        'flexible_price' => $optional['flexible_price'] ?? (bool) ($existing?->flexible_price ?? false),
                    ];

                    if ($record['productId']) {
                        $saved = Product::updateOrCreate(['id' => $record['productId']], $data);
                    } else {
                        $saved = Product::create($data);
                    }

                    if (empty($saved->product_code)) {
                        $saved->load('category');
                        $this->ensureProductCode($saved);
                    }
                }
            });

            return response()->json([
                'message' => 'Imported successfully',
                'created' => collect($records)->filter(fn ($record) => !$record['productId'] || !$existingProductsById->has($record['productId']))->count(),
                'updated' => collect($records)->filter(fn ($record) => $record['productId'] && $existingProductsById->has($record['productId']))->count(),
            ]);
        } catch (\Exception $e) {
            return response()->json(['message' => 'Lỗi xử lý file: ' . $e->getMessage()], 500);
        }
    }

    private function resolveProductCodePrefix(?ProductCategory $category, ?string $fallbackOutlet = ''): string
    {
        $outletName = $category->outlet ?? $fallbackOutlet ?? '';
        if ($outletName === '') {
            return 'SP';
        }

        $outlet = HousekeepingOutlet::where('code', $outletName)
            ->orWhere('name', $outletName)
            ->first();
        if ($outlet) {
            return $outlet->code;
        }
        if (mb_stripos($outletName, 'minibar') !== false) {
            return 'MB';
        }
        if (mb_stripos($outletName, 'giặt') !== false || mb_stripos($outletName, 'laundry') !== false) {
            return 'LA';
        }
        if (mb_stripos($outletName, 'đền bù') !== false) {
            return 'BR';
        }
        if (mb_stripos($outletName, 'amenity') !== false) {
            return 'AM';
        }

        return 'SP';
    }

    private function ensureProductCode(Product $product): string
    {
        $prefix = $this->resolveProductCodePrefix($product->category);
        $product->product_code = $prefix . '-' . str_pad((string) $product->id, 3, '0', STR_PAD_LEFT);
        $product->saveQuietly();

        return $product->product_code;
    }

    private function mapOptionalAttributeHeaders(array $normalizedHeaders): array
    {
        $aliases = [
            'is_active' => ['đang sử dụng (1/0)', 'đang sử dụng', 'active'],
            'open_key' => ['mở bán (1/0)', 'mở bán', 'open key', 'openkey'],
            'track_stock' => ['theo dõi tồn (1/0)', 'theo dõi tồn', 'theo dõi tồn kho'],
            'flexible_price' => ['giá linh động (1/0)', 'giá linh động', 'giá bán linh động'],
            'original_amount' => ['giá gốc chưa thuế', 'giá gốc'],
            'service_charge_percent' => ['% phí phục vụ', 'phí phục vụ (%)'],
            'special_tax_percent' => ['% thuế đặc biệt', 'thuế đặc biệt (%)'],
            'tax_percent' => ['% vat', 'thuế vat (%)'],
        ];

        $map = [];
        foreach ($normalizedHeaders as $colIndex => $headerName) {
            foreach ($aliases as $field => $names) {
                if (!isset($map[$field]) && in_array($headerName, $names, true)) {
                    $map[$field] = $colIndex;
                }
            }
        }

        return $map;
    }

    private function parseExcelNumber(mixed $value, bool $allowBlankAsZero = false): ?float
    {
        if ($value === null) {
            return $allowBlankAsZero ? 0.0 : null;
        }
        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }

        $text = preg_replace('/[\s\x{00A0}]+/u', '', trim((string) $value));
        if ($text === '') {
            return $allowBlankAsZero ? 0.0 : null;
        }
        if (preg_match('/^-?\d{1,3}(,\d{3})+(\.\d+)?$/', $text)) {
            $text = str_replace(',', '', $text);
        } elseif (str_contains($text, ',') && !str_contains($text, '.')) {
            $text = str_replace(',', '.', $text);
        }

        return is_numeric($text) ? (float) $text : null;
    }

    private function parseExcelBool(mixed $value, bool &$valid): ?bool
    {
        $valid = true;
        if ($value === null) {
            return null;
        }
        if (is_bool($value)) {
            return $value;
        }
        $normalized = mb_strtolower(trim((string) $value));
        if ($normalized === '') {
            return null;
        }
        if (in_array($normalized, ['1', '1.0', 'true', 'yes', 'có', 'co', 'x', 'active', 'đang sử dụng'], true)) {
            return true;
        }
        if (in_array($normalized, ['0', '0.0', 'false', 'no', 'không', 'khong', 'inactive', 'ngưng sử dụng'], true)) {
            return false;
        }

        $valid = false;
        return null;
    }

    private function calculatePriceBreakdown(
        float $price,
        float $svcPercent,
        float $spcPercent,
        float $vatPercent,
        ?float $explicitBase = null
    ): array {
        $finalPrice = round($price);
        if ($finalPrice <= 0 && $explicitBase !== null && $explicitBase > 0 && ($svcPercent > 0 || $spcPercent > 0 || $vatPercent > 0)) {
            $base = round($explicitBase);
            $svc = round($base * $svcPercent / 100);
            $spc = round(($base + $svc) * $spcPercent / 100);
            $vat = round(($base + $svc + $spc) * $vatPercent / 100);
            return [
                'price' => $base + $svc + $spc + $vat,
                'original_amount' => $base,
                'service_charge_amount' => $svc,
                'special_tax_amount' => $spc,
                'tax_amount' => $vat,
            ];
        }

        $multiplier = (1 + $svcPercent / 100) * (1 + $spcPercent / 100) * (1 + $vatPercent / 100);
        $base = $multiplier > 0 ? round($finalPrice / $multiplier) : 0.0;
        $svc = round($base * $svcPercent / 100);
        $spc = round(($base + $svc) * $spcPercent / 100);
        $vat = round(($base + $svc + $spc) * $vatPercent / 100);

        if ($vatPercent > 0) {
            $vat = $finalPrice - $base - $svc - $spc;
        } elseif ($spcPercent > 0) {
            $spc = $finalPrice - $base - $svc;
        } elseif ($svcPercent > 0) {
            $svc = $finalPrice - $base;
        } else {
            $base = $finalPrice;
        }

        return [
            'price' => $finalPrice,
            'original_amount' => $base,
            'service_charge_amount' => $svc,
            'special_tax_amount' => $spc,
            'tax_amount' => $vat,
        ];
    }

    private function excelId(mixed $value): ?int
    {
        $value = trim((string) $value);

        return ctype_digit($value) && (int) $value > 0 ? (int) $value : null;
    }
}
