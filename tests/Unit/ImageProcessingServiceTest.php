<?php

namespace Tests\Unit;

use Tests\TestCase;
use App\Services\ImageProcessingService;
use App\Models\Product;
use App\Models\Upload;
use App\Models\Image;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

class ImageProcessingServiceTest extends TestCase
{
    use RefreshDatabase;

    private ImageProcessingService $imageProcessingService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->imageProcessingService = new ImageProcessingService();
    }

    public function test_process_upload_creates_image_variants(): void
    {
        // Create a product
        $product = Product::create([
            'sku' => 'TEST-SKU-001',
            'name' => 'Test Product',
            'price' => 19.99
        ]);

        // Create a completed upload
        $upload = Upload::create([
            'identifier' => 'test_upload_123',
            'filename' => 'test_image.jpg',
            'original_name' => 'test_image.jpg',
            'total_size' => 100000,
            'total_chunks' => 1,
            'uploaded_chunks' => [1],
            'status' => 'completed',
            'path' => 'uploads/test_image.jpg'
        ]);

        // Create a mock image file
        $this->createMockImageFile($upload->path);

        $variants = $this->imageProcessingService->processUpload($upload, $product);

        // Should create 4 variants: original, 256px, 512px, 1024px
        $this->assertCount(4, $variants);

        // Verify all variants were created in database
        $this->assertEquals(4, Image::where('upload_id', $upload->id)->count());
        
        // Verify original variant is marked as primary
        $originalImage = Image::where('upload_id', $upload->id)
            ->where('variant', 'original')
            ->first();
        $this->assertTrue($originalImage->is_primary);

        // Verify product has primary image set
        $product->refresh();
        $this->assertNotNull($product->primary_image_id);
    }

    public function test_link_image_to_product_creates_new_links(): void
    {
        // Create a product
        $product = Product::create([
            'sku' => 'TEST-SKU-002',
            'name' => 'Test Product 2',
            'price' => 29.99
        ]);

        // Create upload and image
        $upload = Upload::create([
            'identifier' => 'test_upload_456',
            'filename' => 'test_image_2.jpg',
            'original_name' => 'test_image_2.jpg',
            'total_size' => 200000,
            'total_chunks' => 1,
            'uploaded_chunks' => [1],
            'status' => 'completed',
            'path' => 'uploads/test_image_2.jpg'
        ]);

        $originalImage = Image::create([
            'upload_id' => $upload->id,
            'imageable_id' => 999, // Different product
            'imageable_type' => Product::class,
            'variant' => 'original',
            'path' => 'uploads/test_image_2.jpg',
            'filename' => 'test_image_2.jpg',
            'mime_type' => 'image/jpeg',
            'file_size' => 200000,
            'width' => 200,
            'height' => 200,
            'is_primary' => true
        ]);

        $result = $this->imageProcessingService->linkImageToProduct($product, 'test_image_2.jpg');

        $this->assertNotNull($result);
        $this->assertEquals($product->id, $result->imageable_id);
        $this->assertEquals(Product::class, $result->imageable_type);

        // Verify product has primary image set
        $product->refresh();
        $this->assertNotNull($product->primary_image_id);
    }

    public function test_link_image_to_product_returns_existing_link(): void
    {
        // Create a product
        $product = Product::create([
            'sku' => 'TEST-SKU-003',
            'name' => 'Test Product 3',
            'price' => 39.99
        ]);

        // Create upload and image already linked to this product
        $upload = Upload::create([
            'identifier' => 'test_upload_789',
            'filename' => 'test_image_3.jpg',
            'original_name' => 'test_image_3.jpg',
            'total_size' => 300000,
            'total_chunks' => 1,
            'uploaded_chunks' => [1],
            'status' => 'completed',
            'path' => 'uploads/test_image_3.jpg'
        ]);

        $existingImage = Image::create([
            'upload_id' => $upload->id,
            'imageable_id' => $product->id,
            'imageable_type' => Product::class,
            'variant' => 'original',
            'path' => 'uploads/test_image_3.jpg',
            'filename' => 'test_image_3.jpg',
            'mime_type' => 'image/jpeg',
            'file_size' => 300000,
            'width' => 300,
            'height' => 300,
            'is_primary' => true
        ]);

        $result = $this->imageProcessingService->linkImageToProduct($product, 'test_image_3.jpg');

        $this->assertEquals($existingImage->id, $result->id);
        
        // Verify no duplicate images were created
        $this->assertEquals(1, Image::where('upload_id', $upload->id)
            ->where('imageable_id', $product->id)
            ->count());
    }

    public function test_link_image_to_product_returns_null_for_nonexistent_image(): void
    {
        $product = Product::create([
            'sku' => 'TEST-SKU-004',
            'name' => 'Test Product 4',
            'price' => 49.99
        ]);

        $result = $this->imageProcessingService->linkImageToProduct($product, 'nonexistent_image.jpg');

        $this->assertNull($result);
    }

    public function test_generate_missing_variants_creates_missing_sizes(): void
    {
        // Create a product
        $product = Product::create([
            'sku' => 'TEST-SKU-005',
            'name' => 'Test Product 5',
            'price' => 59.99
        ]);

        // Create upload
        $upload = Upload::create([
            'identifier' => 'test_upload_variants',
            'filename' => 'test_variants.jpg',
            'original_name' => 'test_variants.jpg',
            'total_size' => 500000,
            'total_chunks' => 1,
            'uploaded_chunks' => [1],
            'status' => 'completed',
            'path' => 'uploads/test_variants.jpg'
        ]);

        // Create only original variant
        $originalImage = Image::create([
            'upload_id' => $upload->id,
            'imageable_id' => $product->id,
            'imageable_type' => Product::class,
            'variant' => 'original',
            'path' => 'uploads/test_variants.jpg',
            'filename' => 'test_variants.jpg',
            'mime_type' => 'image/jpeg',
            'file_size' => 500000,
            'width' => 1000,
            'height' => 1000,
            'is_primary' => true
        ]);

        // Create mock image file
        $this->createMockImageFile($upload->path);

        $variants = $this->imageProcessingService->generateMissingVariants($originalImage);

        // Should create 3 new variants (256px, 512px, 1024px)
        $this->assertCount(3, $variants);

        // Verify all variants exist in database
        $this->assertEquals(4, Image::where('upload_id', $upload->id)->count());
        
        // Verify specific variants exist
        $this->assertNotNull(Image::where('upload_id', $upload->id)->where('variant', '256px')->first());
        $this->assertNotNull(Image::where('upload_id', $upload->id)->where('variant', '512px')->first());
        $this->assertNotNull(Image::where('upload_id', $upload->id)->where('variant', '1024px')->first());
    }

    public function test_cleanup_orphaned_images_removes_orphaned_records(): void
    {
        // Create orphaned image (no valid imageable relationship)
        $upload = Upload::create([
            'identifier' => 'orphaned_upload',
            'filename' => 'orphaned.jpg',
            'original_name' => 'orphaned.jpg',
            'total_size' => 100000,
            'total_chunks' => 1,
            'uploaded_chunks' => [1],
            'status' => 'completed',
            'path' => 'uploads/orphaned.jpg'
        ]);

        $orphanedImage = Image::create([
            'upload_id' => $upload->id,
            'imageable_id' => 999, // Non-existent product
            'imageable_type' => Product::class,
            'variant' => 'original',
            'path' => 'uploads/orphaned.jpg',
            'filename' => 'orphaned.jpg',
            'mime_type' => 'image/jpeg',
            'file_size' => 100000,
            'width' => 100,
            'height' => 100,
            'is_primary' => true
        ]);

        $deletedCount = $this->imageProcessingService->cleanupOrphanedImages();

        $this->assertEquals(1, $deletedCount);
        $this->assertDatabaseMissing('images', ['id' => $orphanedImage->id]);
    }

    public function test_get_processing_stats_returns_correct_statistics(): void
    {
        // Create some test data
        $product = Product::create(['sku' => 'STATS-001', 'name' => 'Stats Product', 'price' => 19.99]);
        
        $upload = Upload::create([
            'identifier' => 'stats_upload',
            'filename' => 'stats.jpg',
            'original_name' => 'stats.jpg',
            'total_size' => 100000,
            'total_chunks' => 1,
            'uploaded_chunks' => [1],
            'status' => 'completed',
            'path' => 'uploads/stats.jpg'
        ]);

        Image::create([
            'upload_id' => $upload->id,
            'imageable_id' => $product->id,
            'imageable_type' => Product::class,
            'variant' => 'original',
            'path' => 'uploads/stats.jpg',
            'filename' => 'stats.jpg',
            'mime_type' => 'image/jpeg',
            'file_size' => 100000,
            'width' => 100,
            'height' => 100,
            'is_primary' => true
        ]);

        $stats = $this->imageProcessingService->getProcessingStats();

        $this->assertArrayHasKey('total_images', $stats);
        $this->assertArrayHasKey('total_uploads', $stats);
        $this->assertArrayHasKey('completed_uploads', $stats);
        $this->assertArrayHasKey('images_by_variant', $stats);
        
        $this->assertEquals(1, $stats['total_images']);
        $this->assertEquals(1, $stats['total_uploads']);
        $this->assertEquals(1, $stats['completed_uploads']);
    }

    private function createMockImageFile(string $path): void
    {
        $fullPath = Storage::path($path);
        $directory = dirname($fullPath);
        
        if (!file_exists($directory)) {
            mkdir($directory, 0755, true);
        }

        // Create a simple 100x100 pixel JPEG
        $image = imagecreate(100, 100);
        $bg = imagecolorallocate($image, 255, 255, 255);
        imagefill($image, 0, 0, $bg);
        imagejpeg($image, $fullPath, 90);
        imagedestroy($image);
    }
}

