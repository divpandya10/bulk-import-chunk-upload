<?php

namespace App\Services;

use App\Models\Product;
use App\Models\Image;
use App\Models\Upload;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class CsvImportService
{
    /**
     * Import products from a CSV file, upsert by SKU, and return a summary.
     *
     * @param string $csvPath
     * @return array
     */
    public function importProducts(string $csvPath): array
    {
        $handle = fopen($csvPath, 'r');
        if (!$handle) {
            throw new \Exception('Unable to open CSV file.');
        }

        $header = fgetcsv($handle);
        $required = ['sku', 'name', 'price'];
        $missingCols = array_diff($required, $header);
        if ($missingCols) {
            throw new \Exception('Missing required columns: ' . implode(', ', $missingCols));
        }

        $skuIndex = array_search('sku', $header);
        $nameIndex = array_search('name', $header);
        $priceIndex = array_search('price', $header);
        $imageIndex = array_search('image', $header);

        $summary = [
            'total' => 0,
            'imported' => 0,
            'updated' => 0,
            'invalid' => 0,
            'duplicates' => 0,
            'errors' => [],
        ];
        
        $skuCounts = [];
        $processedSkus = [];

        DB::beginTransaction();
        try {
            while (($row = fgetcsv($handle)) !== false) {
                $summary['total']++;
                $sku = trim($row[$skuIndex] ?? '');
                $name = trim($row[$nameIndex] ?? '');
                $price = trim($row[$priceIndex] ?? '');
                $image = $imageIndex !== false ? trim($row[$imageIndex] ?? '') : null;

                // Validate required fields
                if (empty($sku) || empty($name) || empty($price)) {
                    $summary['invalid']++;
                    $summary['errors'][] = [
                        'row' => $summary['total'], 
                        'reason' => 'Missing required fields',
                        'data' => ['sku' => $sku, 'name' => $name, 'price' => $price]
                    ];
                    continue;
                }

                // Validate price is numeric
                if (!is_numeric($price)) {
                    $summary['invalid']++;
                    $summary['errors'][] = [
                        'row' => $summary['total'], 
                        'reason' => 'Invalid price format',
                        'data' => ['sku' => $sku, 'price' => $price]
                    ];
                    continue;
                }

                $skuCounts[$sku] = ($skuCounts[$sku] ?? 0) + 1;

                // Process only the first occurrence of each SKU
                if ($skuCounts[$sku] === 1) {
                    $product = Product::findBySku($sku);
                    
                    if ($product) {
                        // Update existing product
                        $product->update([
                            'name' => $name,
                            'price' => $price,
                        ]);
                        $summary['updated']++;
                    } else {
                        // Create new product
                        $product = Product::create([
                            'sku' => $sku,
                            'name' => $name,
                            'price' => $price,
                        ]);
                        $summary['imported']++;
                    }

                    // Link image if provided
                    if ($image) {
                        $this->linkImageToProduct($product, $image);
                    }
                    
                    $processedSkus[] = $sku;
                } else {
                    // Count as duplicate
                    $summary['duplicates']++;
                }
            }
            
            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('CSV import failed', ['error' => $e->getMessage()]);
            throw $e;
        } finally {
            fclose($handle);
        }
        
        return $summary;
    }

    /**
     * Link an image to a product by filename
     */
    private function linkImageToProduct(Product $product, string $imageFilename): void
    {
        // Find image by filename (case-insensitive)
        $image = Image::whereRaw('LOWER(filename) = ?', [strtolower($imageFilename)])
            ->where('is_primary', true)
            ->first();
            
        if ($image) {
            // Check if this image is already linked to this product
            $existingLink = Image::where('imageable_id', $product->id)
                ->where('imageable_type', Product::class)
                ->where('upload_id', $image->upload_id)
                ->first();
                
            if (!$existingLink) {
                // Create new image record for this product
                $productImage = Image::create([
                    'upload_id' => $image->upload_id,
                    'imageable_id' => $product->id,
                    'imageable_type' => Product::class,
                    'variant' => $image->variant,
                    'path' => $image->path,
                    'filename' => $image->filename,
                    'mime_type' => $image->mime_type,
                    'file_size' => $image->file_size,
                    'width' => $image->width,
                    'height' => $image->height,
                    'is_primary' => true
                ]);
                
                // Set as primary image
                $product->setPrimaryImage($productImage);
            } else {
                // Image already linked, just set as primary if not already
                if (!$product->primary_image_id) {
                    $product->setPrimaryImage($existingLink);
                }
            }
        }
    }

    /**
     * Get import statistics
     */
    public function getImportStats(): array
    {
        return [
            'total_products' => Product::count(),
            'products_with_images' => Product::whereNotNull('primary_image_id')->count(),
            'total_images' => Image::count(),
            'total_uploads' => Upload::count(),
        ];
    }
}
