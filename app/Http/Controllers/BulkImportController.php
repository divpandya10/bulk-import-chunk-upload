<?php

namespace App\Http\Controllers;

use App\Services\CsvImportService;
use App\Services\ImageProcessingService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Storage;

class BulkImportController extends Controller
{
    public function __construct(
        private CsvImportService $csvImportService,
        private ImageProcessingService $imageProcessingService
    ) {}

    /**
     * Import products from CSV file
     */
    public function importProducts(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'csv_file' => 'required|file|mimes:csv,txt|max:10240' // 10MB max
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'error' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            $csvFile = $request->file('csv_file');
            $csvPath = $csvFile->store('temp');
            $fullPath = Storage::path($csvPath);

            $summary = $this->csvImportService->importProducts($fullPath);

            // Clean up temp file
            Storage::delete($csvPath);

            return response()->json([
                'success' => true,
                'message' => 'Import completed successfully',
                'summary' => $summary,
                'stats' => $this->csvImportService->getImportStats()
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get import statistics
     */
    public function getStats(): JsonResponse
    {
        try {
            $stats = $this->csvImportService->getImportStats();
            $imageStats = $this->imageProcessingService->getProcessingStats();

            return response()->json([
                'success' => true,
                'stats' => array_merge($stats, $imageStats)
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Link image to product
     */
    public function linkImageToProduct(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'product_id' => 'required|integer|exists:products,id',
            'image_filename' => 'required|string|max:255'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'error' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            $product = \App\Models\Product::find($request->input('product_id'));
            $imageFilename = $request->input('image_filename');

            $image = $this->imageProcessingService->linkImageToProduct($product, $imageFilename);

            if (!$image) {
                return response()->json([
                    'success' => false,
                    'error' => 'Image not found or could not be linked'
                ], 404);
            }

            return response()->json([
                'success' => true,
                'message' => 'Image linked successfully',
                'image' => [
                    'id' => $image->id,
                    'variant' => $image->variant,
                    'filename' => $image->filename,
                    'url' => $image->url,
                    'is_primary' => $image->is_primary
                ]
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Generate missing image variants
     */
    public function generateVariants(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'image_id' => 'required|integer|exists:images,id'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'error' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            $image = \App\Models\Image::find($request->input('image_id'));
            $variants = $this->imageProcessingService->generateMissingVariants($image);

            return response()->json([
                'success' => true,
                'message' => 'Variants generated successfully',
                'variants' => $variants->map(function ($variant) {
                    return [
                        'id' => $variant->id,
                        'variant' => $variant->variant,
                        'path' => $variant->path,
                        'filename' => $variant->filename,
                        'width' => $variant->width,
                        'height' => $variant->height,
                        'file_size' => $variant->file_size,
                        'url' => $variant->url
                    ];
                })
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Clean up orphaned images
     */
    public function cleanupOrphanedImages(): JsonResponse
    {
        try {
            $deletedCount = $this->imageProcessingService->cleanupOrphanedImages();

            return response()->json([
                'success' => true,
                'message' => 'Cleanup completed',
                'deleted_count' => $deletedCount
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'error' => $e->getMessage()
            ], 500);
        }
    }
}