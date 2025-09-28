<?php

namespace Tests\Unit;

use Tests\TestCase;
use App\Services\CsvImportService;
use App\Models\Product;
use App\Models\Image;
use App\Models\Upload;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

class CsvImportServiceTest extends TestCase
{
    use RefreshDatabase;

    private CsvImportService $csvImportService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->csvImportService = new CsvImportService();
    }

    public function test_import_products_creates_new_products(): void
    {
        // Create a temporary CSV file
        $csvContent = "sku,name,price\nSKU-001,Test Product 1,19.99\nSKU-002,Test Product 2,29.99";
        $csvPath = $this->createTempCsvFile($csvContent);

        $result = $this->csvImportService->importProducts($csvPath);

        $this->assertTrue($result['imported'] === 2);
        $this->assertTrue($result['updated'] === 0);
        $this->assertTrue($result['total'] === 2);
        $this->assertTrue($result['invalid'] === 0);
        $this->assertTrue($result['duplicates'] === 0);

        // Verify products were created
        $this->assertDatabaseHas('products', ['sku' => 'SKU-001', 'name' => 'Test Product 1', 'price' => 19.99]);
        $this->assertDatabaseHas('products', ['sku' => 'SKU-002', 'name' => 'Test Product 2', 'price' => 29.99]);
    }

    public function test_import_products_updates_existing_products(): void
    {
        // Create existing product
        Product::create(['sku' => 'SKU-001', 'name' => 'Old Name', 'price' => 10.00]);

        // Create CSV with updated data
        $csvContent = "sku,name,price\nSKU-001,Updated Name,25.99";
        $csvPath = $this->createTempCsvFile($csvContent);

        $result = $this->csvImportService->importProducts($csvPath);

        $this->assertTrue($result['imported'] === 0);
        $this->assertTrue($result['updated'] === 1);
        $this->assertTrue($result['total'] === 1);

        // Verify product was updated
        $product = Product::where('sku', 'SKU-001')->first();
        $this->assertEquals('Updated Name', $product->name);
        $this->assertEquals(25.99, $product->price);
    }

    public function test_import_products_handles_duplicates(): void
    {
        $csvContent = "sku,name,price\nSKU-001,Product 1,19.99\nSKU-001,Product 1 Duplicate,19.99\nSKU-002,Product 2,29.99";
        $csvPath = $this->createTempCsvFile($csvContent);

        $result = $this->csvImportService->importProducts($csvPath);

        $this->assertTrue($result['imported'] === 2); // SKU-001 and SKU-002
        $this->assertTrue($result['duplicates'] === 1); // Second SKU-001
        $this->assertTrue($result['total'] === 3);

        // Verify only one product with SKU-001 exists
        $this->assertEquals(1, Product::where('sku', 'SKU-001')->count());
    }

    public function test_import_products_handles_invalid_rows(): void
    {
        $csvContent = "sku,name,price\nSKU-001,Valid Product,19.99\n,Invalid Product,29.99\nSKU-003,,39.99";
        $csvPath = $this->createTempCsvFile($csvContent);

        $result = $this->csvImportService->importProducts($csvPath);

        $this->assertTrue($result['imported'] === 1); // Only SKU-001
        $this->assertTrue($result['invalid'] === 2); // Two invalid rows
        $this->assertTrue($result['total'] === 3);
        $this->assertCount(2, $result['errors']);
    }

    public function test_import_products_links_images(): void
    {
        // Create a mock upload and image
        $upload = Upload::create([
            'identifier' => 'test_upload',
            'filename' => 'test_image.jpg',
            'original_name' => 'test_image.jpg',
            'total_size' => 100000,
            'total_chunks' => 1,
            'uploaded_chunks' => [1],
            'status' => 'completed',
            'path' => 'uploads/test_image.jpg'
        ]);

        $image = Image::create([
            'upload_id' => $upload->id,
            'imageable_id' => 1,
            'imageable_type' => Product::class,
            'variant' => 'original',
            'path' => 'uploads/test_image.jpg',
            'filename' => 'test_image.jpg',
            'mime_type' => 'image/jpeg',
            'file_size' => 100000,
            'width' => 100,
            'height' => 100,
            'is_primary' => true
        ]);

        $csvContent = "sku,name,price,image\nSKU-001,Product with Image,19.99,test_image.jpg";
        $csvPath = $this->createTempCsvFile($csvContent);

        $result = $this->csvImportService->importProducts($csvPath);

        $this->assertTrue($result['imported'] === 1);
        
        // Verify product was created and linked to image
        $product = Product::where('sku', 'SKU-001')->first();
        $this->assertNotNull($product->primary_image_id);
    }

    public function test_import_products_case_insensitive_sku_lookup(): void
    {
        // Create product with lowercase SKU
        Product::create(['sku' => 'sku-001', 'name' => 'Original Name', 'price' => 10.00]);

        $csvContent = "sku,name,price\nSKU-001,Updated Name,25.99";
        $csvPath = $this->createTempCsvFile($csvContent);

        $result = $this->csvImportService->importProducts($csvPath);

        $this->assertTrue($result['updated'] === 1);
        
        // Verify the product was updated (case-insensitive match)
        $product = Product::where('sku', 'sku-001')->first();
        $this->assertEquals('Updated Name', $product->name);
    }

    public function test_import_products_handles_missing_columns(): void
    {
        $csvContent = "sku,name\nSKU-001,Product without price";
        $csvPath = $this->createTempCsvFile($csvContent);

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Missing required columns: price');
        
        $this->csvImportService->importProducts($csvPath);
    }

    public function test_import_products_handles_invalid_price(): void
    {
        $csvContent = "sku,name,price\nSKU-001,Product with invalid price,not_a_number";
        $csvPath = $this->createTempCsvFile($csvContent);

        $result = $this->csvImportService->importProducts($csvPath);

        $this->assertTrue($result['invalid'] === 1);
        $this->assertTrue($result['imported'] === 0);
        $this->assertCount(1, $result['errors']);
    }

    private function createTempCsvFile(string $content): string
    {
        $tempFile = tempnam(sys_get_temp_dir(), 'test_csv_');
        file_put_contents($tempFile, $content);
        return $tempFile;
    }
}