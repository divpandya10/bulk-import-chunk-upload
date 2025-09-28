<?php

namespace App\Services;

use App\Models\Upload;
use App\Models\Image;
use App\Models\Product;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Log;
use Intervention\Image\ImageManager;
use Intervention\Image\Drivers\Gd\Driver;

class ImageProcessingService
{
    /**
     * Process an uploaded file and create image variants
     */
    public function processUpload(Upload $upload, $imageable): array
    {
        if (!$upload->isReadyForProcessing()) {
            throw new \Exception('Upload is not ready for processing');
        }

        $originalPath = Storage::path($upload->path);
        
        if (!file_exists($originalPath)) {
            throw new \Exception('Original file not found: ' . $originalPath);
        }

        // Validate image file
        $imageInfo = getimagesize($originalPath);
        if (!$imageInfo) {
            throw new \Exception('Invalid image file');
        }

        $variants = Image::createVariantsFromUpload($upload, $imageable);
        
        Log::info('Image variants created', [
            'upload_id' => $upload->id,
            'imageable_id' => $imageable->id,
            'variants_count' => count($variants)
        ]);

        return $variants;
    }

    /**
     * Link an existing image to a product
     */
    public function linkImageToProduct(Product $product, string $imageFilename): ?Image
    {
        // Find the original image by filename
        $originalImage = Image::where('filename', $imageFilename)
            ->where('variant', 'original')
            ->first();

        if (!$originalImage) {
            return null;
        }

        // Check if already linked to this product
        $existingLink = Image::where('imageable_id', $product->id)
            ->where('imageable_type', Product::class)
            ->where('upload_id', $originalImage->upload_id)
            ->first();

        if ($existingLink) {
            return $existingLink; // Already linked, return existing
        }

        // Create new image records for this product with all variants
        $productImages = [];
        $originalUpload = $originalImage->upload;
        
        // Get all variants for this upload
        $allVariants = Image::where('upload_id', $originalUpload->id)
            ->where('imageable_id', $originalImage->imageable_id)
            ->where('imageable_type', $originalImage->imageable_type)
            ->get();

        foreach ($allVariants as $variant) {
            $productImage = Image::create([
                'upload_id' => $variant->upload_id,
                'imageable_id' => $product->id,
                'imageable_type' => Product::class,
                'variant' => $variant->variant,
                'path' => $variant->path,
                'filename' => $variant->filename,
                'mime_type' => $variant->mime_type,
                'file_size' => $variant->file_size,
                'width' => $variant->width,
                'height' => $variant->height,
                'is_primary' => $variant->is_primary
            ]);
            
            $productImages[] = $productImage;
            
            // Set primary image
            if ($variant->is_primary) {
                $product->setPrimaryImage($productImage);
            }
        }

        return $productImages[0] ?? null;
    }

    /**
     * Generate missing image variants for an existing image
     */
    public function generateMissingVariants(Image $originalImage): array
    {
        $variants = [];
        $upload = $originalImage->upload;
        
        if (!$upload->isReadyForProcessing()) {
            throw new \Exception('Upload is not ready for processing');
        }

        $originalPath = Storage::path($upload->path);
        $sizes = [256, 512, 1024];
        
        foreach ($sizes as $size) {
            $variantName = $size . 'px';
            
            // Check if variant already exists
            $existingVariant = Image::where('upload_id', $upload->id)
                ->where('imageable_id', $originalImage->imageable_id)
                ->where('imageable_type', $originalImage->imageable_type)
                ->where('variant', $variantName)
                ->first();
                
            if ($existingVariant) {
                continue; // Variant already exists
            }

            // Generate variant
            $variantPath = $this->generateVariant($originalPath, $size, $upload->filename);
            $variantInfo = getimagesize($variantPath);
            
            $variantImage = Image::create([
                'upload_id' => $upload->id,
                'imageable_id' => $originalImage->imageable_id,
                'imageable_type' => $originalImage->imageable_type,
                'variant' => $variantName,
                'path' => str_replace(Storage::path(''), '', $variantPath),
                'filename' => pathinfo($variantPath, PATHINFO_BASENAME),
                'mime_type' => $variantInfo['mime'],
                'file_size' => filesize($variantPath),
                'width' => $variantInfo[0],
                'height' => $variantInfo[1],
                'is_primary' => false
            ]);
            
            $variants[] = $variantImage;
        }

        return $variants;
    }

    /**
     * Generate a resized variant of an image
     */
    private function generateVariant(string $originalPath, int $maxSize, string $originalFilename): string
    {
        $pathInfo = pathinfo($originalFilename);
        $variantFilename = $pathInfo['filename'] . '_' . $maxSize . 'px.' . $pathInfo['extension'];
        $variantPath = Storage::path('images/variants/' . $variantFilename);
        
        // Create directory if not exists
        $directory = dirname($variantPath);
        if (!file_exists($directory)) {
            mkdir($directory, 0755, true);
        }

        // Load and resize image
        $manager = new ImageManager(new Driver());
        $image = $manager->read($originalPath);
        
        // Calculate dimensions maintaining aspect ratio
        $width = $image->width();
        $height = $image->height();
        
        if ($width > $height) {
            // Landscape
            $newWidth = min($maxSize, $width);
            $newHeight = ($height * $newWidth) / $width;
        } else {
            // Portrait or square
            $newHeight = min($maxSize, $height);
            $newWidth = ($width * $newHeight) / $height;
        }
        
        $image->resize($newWidth, $newHeight);
        $image->save($variantPath);
        
        return $variantPath;
    }

    /**
     * Clean up orphaned images and variants
     */
    public function cleanupOrphanedImages(): int
    {
        $deletedCount = 0;
        
        // Find images without valid imageable relationships
        $orphanedImages = Image::whereDoesntHave('imageable')->get();
        
        foreach ($orphanedImages as $image) {
            if (Storage::exists($image->path)) {
                Storage::delete($image->path);
            }
            $image->delete();
            $deletedCount++;
        }
        
        return $deletedCount;
    }

    /**
     * Get image processing statistics
     */
    public function getProcessingStats(): array
    {
        return [
            'total_images' => Image::count(),
            'images_by_variant' => Image::selectRaw('variant, COUNT(*) as count')
                ->groupBy('variant')
                ->pluck('count', 'variant')
                ->toArray(),
            'total_uploads' => Upload::count(),
            'completed_uploads' => Upload::where('status', 'completed')->count(),
            'failed_uploads' => Upload::where('status', 'failed')->count(),
        ];
    }
}
