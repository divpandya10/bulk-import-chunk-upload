<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Product;
use App\Models\Upload;
use App\Models\Image;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class MockDataSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $this->command->info('Creating mock products...');
        $this->createMockProducts();
        
        $this->command->info('Creating mock uploads and images...');
        $this->createMockImages();
    }

    private function createMockProducts(): void
    {
        $products = [];
        
        for ($i = 1; $i <= 10000; $i++) {
            $products[] = [
                'sku' => 'SKU-' . str_pad($i, 6, '0', STR_PAD_LEFT),
                'name' => 'Product ' . $i,
                'price' => round(rand(100, 10000) / 100, 2),
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }

        // Insert in chunks to avoid memory issues
        $chunks = array_chunk($products, 1000);
        foreach ($chunks as $chunk) {
            Product::insert($chunk);
        }
    }

    private function createMockImages(): void
    {
        // Create some mock uploads and images
        for ($i = 1; $i <= 100; $i++) {
            $upload = Upload::create([
                'identifier' => 'mock_upload_' . $i,
                'filename' => 'mock_image_' . $i . '.jpg',
                'original_name' => 'mock_image_' . $i . '.jpg',
                'total_size' => rand(100000, 5000000), // 100KB to 5MB
                'total_chunks' => rand(1, 10),
                'uploaded_chunks' => json_encode(range(1, rand(1, 10))),
                'checksum' => Str::random(64),
                'status' => 'completed',
                'path' => 'uploads/mock_image_' . $i . '.jpg'
            ]);

            // Create a mock image file
            $this->createMockImageFile($upload->path);

            // Create image variants
            $this->createImageVariants($upload, $i);
        }
    }

    private function createMockImageFile(string $path): void
    {
        $fullPath = Storage::path($path);
        $directory = dirname($fullPath);
        
        if (!file_exists($directory)) {
            mkdir($directory, 0755, true);
        }

        // Create a simple 1x1 pixel JPEG
        $image = imagecreate(100, 100);
        $bg = imagecolorallocate($image, rand(0, 255), rand(0, 255), rand(0, 255));
        imagefill($image, 0, 0, $bg);
        imagejpeg($image, $fullPath, 90);
        imagedestroy($image);
    }

    private function createImageVariants(Upload $upload, int $index): void
    {
        $sizes = ['original', '256px', '512px', '1024px'];
        
        foreach ($sizes as $variant) {
            Image::create([
                'upload_id' => $upload->id,
                'imageable_id' => rand(1, 1000), // Random product ID
                'imageable_type' => Product::class,
                'variant' => $variant,
                'path' => 'images/variants/mock_image_' . $index . '_' . $variant . '.jpg',
                'filename' => 'mock_image_' . $index . '_' . $variant . '.jpg',
                'mime_type' => 'image/jpeg',
                'file_size' => rand(50000, 2000000),
                'width' => $variant === 'original' ? 1000 : (int)str_replace('px', '', $variant)),
                'height' => $variant === 'original' ? 1000 : (int)str_replace('px', '', $variant)),
                'is_primary' => $variant === 'original'
            ]);
        }
    }
}

