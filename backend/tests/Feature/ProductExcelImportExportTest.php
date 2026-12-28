<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\ProductController;
use App\Models\HousekeepingOutlet;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\UnitOfMeasure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class ProductExcelImportExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_export_contains_product_and_reference_sheets(): void
    {
        $outlet = HousekeepingOutlet::create(['code' => 'HKX', 'name' => 'Outlet HK']);
        $category = ProductCategory::create(['name' => 'Đồ uống', 'outlet' => $outlet->code]);
        UnitOfMeasure::create(['code' => 'CHAI', 'name' => 'Chai']);
        Product::create([
            'name' => 'Nước suối',
            'product_category_id' => $category->id,
            'product_code' => 'HKX-001',
            'currency' => 'CHAI',
            'price' => 20000,
        ]);

        $response = app(ProductController::class)->exportExcel();
        $spreadsheet = IOFactory::load($response->getFile()->getPathname());

        $this->assertSame(['Sản phẩm', 'Đơn vị tính', 'Nhóm sản phẩm'], $spreadsheet->getSheetNames());
        $this->assertSame('Mã Đơn Vị Tính', $spreadsheet->getSheetByName('Sản phẩm')->getCell('E1')->getValue());
        $this->assertSame('CHAI', $spreadsheet->getSheetByName('Đơn vị tính')->getCell('A2')->getValue());
        $this->assertSame($category->id, $spreadsheet->getSheetByName('Nhóm sản phẩm')->getCell('A2')->getValue());
        $this->assertSame('HKX', $spreadsheet->getSheetByName('Nhóm sản phẩm')->getCell('C2')->getValue());
    }

    public function test_new_template_import_validates_references_before_writing(): void
    {
        $outlet = HousekeepingOutlet::create(['code' => 'HKX', 'name' => 'Outlet HK']);
        $category = ProductCategory::create(['name' => 'Đồ uống', 'outlet' => $outlet->code]);
        UnitOfMeasure::create(['code' => 'CHAI', 'name' => 'Chai']);
        $file = $this->newTemplateFile([
            [null, 'Nước suối', $category->id, 'HKX-001', 'CHAI', 20000, ''],
            [null, 'Nước ngọt', $category->id, 'HKX-002', 'SAI', 25000, ''],
        ]);

        $response = app(ProductController::class)->importExcel($this->importRequest($file));

        $this->assertSame(422, $response->getStatusCode());
        $this->assertSame(0, Product::count());
        $this->assertSame('Dữ liệu Excel không hợp lệ.', $response->getData(true)['message']);
    }

    public function test_new_template_import_uses_unit_code_and_category_id(): void
    {
        $outlet = HousekeepingOutlet::create(['code' => 'HKX', 'name' => 'Outlet HK']);
        $category = ProductCategory::create(['name' => 'Đồ uống', 'outlet' => $outlet->code]);
        UnitOfMeasure::create(['code' => 'CHAI', 'name' => 'Chai']);
        $file = $this->newTemplateFile([
            [null, 'Nước suối', $category->id, 'HKX-001', 'CHAI', 20000, 'Ghi chú'],
        ]);

        $response = app(ProductController::class)->importExcel($this->importRequest($file));

        $this->assertSame(200, $response->getStatusCode());
        $this->assertDatabaseHas('products', [
            'name' => 'Nước suối',
            'product_category_id' => $category->id,
            'currency' => 'CHAI',
            'price' => 20000,
        ]);
    }

    public function test_export_includes_attributes_outlet_names_and_generates_missing_code(): void
    {
        HousekeepingOutlet::firstOrCreate(['code' => 'MB'], ['name' => 'Minibar']);
        $category = ProductCategory::create(['name' => 'Đồ uống', 'outlet' => 'Minibar']);
        UnitOfMeasure::firstOrCreate(['code' => '005'], ['name' => 'Chai']);
        $product = Product::create([
            'name' => 'Nước ngọt',
            'product_category_id' => $category->id,
            'product_code' => null,
            'currency' => 'VNĐ',
            'original_amount' => 17316,
            'service_charge_percent' => 5,
            'special_tax_percent' => 0,
            'tax_percent' => 10,
            'price' => 20000,
            'is_active' => true,
            'open_key' => true,
            'track_stock' => true,
            'flexible_price' => true,
        ]);

        $response = app(ProductController::class)->exportExcel();
        $spreadsheet = IOFactory::load($response->getFile()->getPathname());

        $productSheet = $spreadsheet->getSheetByName('Sản phẩm');
        $this->assertSame('', (string) $productSheet->getCell('E2')->getValue());
        $this->assertSame('Tiền Tệ', $productSheet->getCell('G1')->getValue());
        $this->assertSame('VND', $productSheet->getCell('G2')->getValue());
        $this->assertSame('Ghi Chú', $productSheet->getCell('H1')->getValue());
        $this->assertSame('Đang Sử Dụng (1/0)', $productSheet->getCell('K1')->getValue());
        $this->assertSame('MB-00' . $product->id, $productSheet->getCell('D2')->getValue());
        $this->assertSame(1, $productSheet->getCell('K2')->getValue());
        $this->assertSame(1, $productSheet->getCell('L2')->getValue());
        $this->assertSame(1, $productSheet->getCell('M2')->getValue());
        $this->assertSame(1, $productSheet->getCell('N2')->getValue());
        $this->assertSame('% Phí Phục Vụ', $productSheet->getCell('O1')->getValue());
        $this->assertEquals(5, $productSheet->getCell('O2')->getValue());
        $this->assertNotNull($productSheet->getCell('P2')->getValue());
        $this->assertEquals(0, $productSheet->getCell('P2')->getValue());
        $this->assertEquals(10, $productSheet->getCell('Q2')->getValue());

        $categorySheet = $spreadsheet->getSheetByName('Nhóm sản phẩm');
        $this->assertSame('MB', $categorySheet->getCell('C2')->getValue());
        $this->assertSame('Minibar', $categorySheet->getCell('D2')->getValue());
    }

    public function test_round_trip_export_and_import_preserves_legacy_currency_and_attributes(): void
    {
        HousekeepingOutlet::firstOrCreate(['code' => 'MB'], ['name' => 'Minibar']);
        $category = ProductCategory::create(['name' => 'Đồ uống', 'outlet' => 'Minibar']);
        UnitOfMeasure::firstOrCreate(['code' => '005'], ['name' => 'Chai']);
        $product = Product::create([
            'name' => 'Coca Cola',
            'product_category_id' => $category->id,
            'product_code' => 'MB-001',
            'currency' => 'VNĐ',
            'price' => 20000,
            'original_amount' => 17316,
            'service_charge_percent' => 5,
            'tax_percent' => 10,
            'is_active' => false,
            'open_key' => true,
            'track_stock' => true,
            'flexible_price' => true,
        ]);

        $exportResponse = app(ProductController::class)->exportExcel();
        $exportedPath = $exportResponse->getFile()->getPathname();
        $spreadsheet = IOFactory::load($exportedPath);
        $sheet = $spreadsheet->getSheetByName('Sản phẩm');
        $sheet->setCellValue('B2', 'Coca Cola Updated');
        $sheet->setCellValue('F2', '25,000');

        $roundTripPath = tempnam(sys_get_temp_dir(), 'pms-roundtrip-');
        (new Xlsx($spreadsheet))->save($roundTripPath);

        $importResponse = app(ProductController::class)->importExcel($this->importRequest($roundTripPath));

        $this->assertSame(200, $importResponse->getStatusCode());
        $product->refresh();
        $this->assertSame('Coca Cola Updated', $product->name);
        $this->assertSame('VNĐ', $product->currency);
        $this->assertEquals(25000.0, (float) $product->price);
        $this->assertFalse($product->is_active);
        $this->assertTrue($product->open_key);
        $this->assertTrue($product->track_stock);
        $this->assertTrue($product->flexible_price);
        $this->assertEquals(5.0, (float) $product->service_charge_percent);
        $this->assertEquals(10.0, (float) $product->tax_percent);
    }

    public function test_import_validates_structure_duplicate_codes_and_negative_price(): void
    {
        HousekeepingOutlet::firstOrCreate(['code' => 'MB'], ['name' => 'Minibar']);
        $category = ProductCategory::create(['name' => 'Đồ uống', 'outlet' => 'Minibar']);
        UnitOfMeasure::firstOrCreate(['code' => '005'], ['name' => 'Chai']);
        Product::create([
            'name' => 'Existing',
            'product_category_id' => $category->id,
            'product_code' => 'MB-001',
            'currency' => '005',
            'price' => 15000,
        ]);

        // 1. Invalid header structure
        $wrongSpreadsheet = new Spreadsheet();
        $wrongSpreadsheet->getActiveSheet()->fromArray(['Họ Tên', 'SĐT', 'Email'], null, 'A1');
        $wrongSpreadsheet->getActiveSheet()->fromArray(['Nguyễn Văn A', '0900', 'a@test.com'], null, 'A2');
        $wrongPath = tempnam(sys_get_temp_dir(), 'pms-wrong-');
        (new Xlsx($wrongSpreadsheet))->save($wrongPath);
        $wrongResponse = app(ProductController::class)->importExcel($this->importRequest($wrongPath));
        $this->assertSame(422, $wrongResponse->getStatusCode());

        // 2. Duplicate code (existing in DB + duplicate within file) and negative price
        $dupFile = $this->newTemplateFile([
            [null, 'SP Trùng DB', $category->id, 'MB-001', '005', 10000, ''],
            [null, 'SP Trùng File 1', $category->id, 'MB-010', '005', 12000, ''],
            [null, 'SP Trùng File 2', $category->id, 'mb-010', '005', -5000, ''],
        ]);
        $dupResponse = app(ProductController::class)->importExcel($this->importRequest($dupFile));
        $this->assertSame(422, $dupResponse->getStatusCode());
        $this->assertSame(1, Product::count());
        $messages = collect($dupResponse->getData(true)['errors'])->pluck('message')->implode(' | ');
        $this->assertStringContainsString('đã tồn tại', $messages);
        $this->assertStringContainsString('bị trùng', $messages);
        $this->assertStringContainsString('Giá phải là số không âm', $messages);
    }

    public function test_import_matches_unit_name_and_generates_code_for_new_rows(): void
    {
        HousekeepingOutlet::firstOrCreate(['code' => 'MB'], ['name' => 'Minibar']);
        $category = ProductCategory::create(['name' => 'Đồ uống', 'outlet' => 'Minibar']);
        UnitOfMeasure::firstOrCreate(['code' => '005'], ['name' => 'Chai']);

        $file = $this->newTemplateFile([
            [null, 'Nước khoáng mới', $category->id, '', 'chai', '30,000', 'Nhập bằng tên ĐVT'],
        ]);

        $response = app(ProductController::class)->importExcel($this->importRequest($file));

        $this->assertSame(200, $response->getStatusCode());
        $created = Product::where('name', 'Nước khoáng mới')->firstOrFail();
        $this->assertSame('005', $created->currency);
        $this->assertEquals(30000.0, (float) $created->price);
        $this->assertTrue($created->open_key);
        $this->assertStringStartsWith('MB-', (string) $created->product_code);
    }

    public function test_import_allows_new_row_with_currency_column_and_legacy_vnd_unit(): void
    {
        HousekeepingOutlet::firstOrCreate(['code' => 'AM'], ['name' => 'Amenity']);
        $category = ProductCategory::create(['name' => 'Vật dụng phòng', 'outlet' => 'AM']);
        UnitOfMeasure::firstOrCreate(['code' => '001'], ['name' => 'Bịch']);
        \App\Models\Currency::create(['code' => 'VND', 'name' => 'Vietnamese Dong', 'country' => 'Vietnam', 'is_main' => true, 'is_active' => true]);

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Sản phẩm');
        $sheet->fromArray(['ID', 'Tên Sản Phẩm', 'Mã Nhóm', 'Mã Sản Phẩm', 'Mã Đơn Vị Tính', 'Giá', 'Tiền Tệ', 'Ghi Chú'], null, 'A1');
        $sheet->fromArray([null, 'Túi rác nhỏ', $category->id, 'AM-148', 'VNĐ', 25000, 'VND', 'Thêm từ file xuất'], null, 'A2');

        $path = tempnam(sys_get_temp_dir(), 'pms-products-currency-');
        (new Xlsx($spreadsheet))->save($path);

        $response = app(ProductController::class)->importExcel($this->importRequest($path));

        $this->assertSame(200, $response->getStatusCode());
        $this->assertDatabaseHas('products', [
            'name' => 'Túi rác nhỏ',
            'product_category_id' => $category->id,
            'product_code' => 'AM-148',
            'currency' => 'VNĐ',
            'price' => 25000,
            'note' => 'Thêm từ file xuất',
        ]);

        // Invalid currency code must be rejected when Currency table has data
        $badSpreadsheet = new Spreadsheet();
        $badSheet = $badSpreadsheet->getActiveSheet();
        $badSheet->setTitle('Sản phẩm');
        $badSheet->fromArray(['ID', 'Tên Sản Phẩm', 'Mã Nhóm', 'Mã Sản Phẩm', 'Mã Đơn Vị Tính', 'Giá', 'Tiền Tệ', 'Ghi Chú'], null, 'A1');
        $badSheet->fromArray([null, 'SP sai tiền tệ', $category->id, 'AM-149', '001', 15000, 'ZZZ', ''], null, 'A2');

        $badPath = tempnam(sys_get_temp_dir(), 'pms-products-bad-currency-');
        (new Xlsx($badSpreadsheet))->save($badPath);

        $badResponse = app(ProductController::class)->importExcel($this->importRequest($badPath));
        $this->assertSame(422, $badResponse->getStatusCode());
        $this->assertStringContainsString('Mã tiền tệ ZZZ không tồn tại', collect($badResponse->getData(true)['errors'])->pluck('message')->implode(' | '));
    }

    private function newTemplateFile(array $rows): string
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Sản phẩm');
        $sheet->fromArray(['ID', 'Tên Sản Phẩm', 'Mã Nhóm', 'Mã Sản Phẩm', 'Mã Đơn Vị Tính', 'Giá', 'Ghi Chú'], null, 'A1');
        foreach ($rows as $index => $row) {
            $sheet->fromArray($row, null, 'A' . ($index + 2));
        }

        $path = tempnam(sys_get_temp_dir(), 'pms-products-');
        (new Xlsx($spreadsheet))->save($path);

        return $path;
    }

    private function importRequest(string $path): Request
    {
        return Request::create('/', 'POST', [], [], [
            'file' => new UploadedFile($path, 'products.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
        ]);
    }
}
