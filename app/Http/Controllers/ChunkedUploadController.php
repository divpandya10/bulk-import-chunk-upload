<?php

namespace App\Http\Controllers;

use App\Services\ChunkedUploadService;
use App\Services\ImageProcessingService;
use App\Models\Upload;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Validator;

class ChunkedUploadController extends Controller
{
    public function __construct(
        private ChunkedUploadService $chunkedUploadService,
        private ImageProcessingService $imageProcessingService
    ) {}

    /**
     * Handle chunked file upload
     */
    public function uploadChunk(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'identifier' => 'required|string|max:255',
            'chunk_number' => 'required|integer|min:1',
            'total_chunks' => 'required|integer|min:1',
            'chunk' => 'required|file',
            'filename' => 'required|string|max:255',
            'total_size' => 'required|integer|min:1',
            'checksum' => 'nullable|string|max:64'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'error' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            $result = $this->chunkedUploadService->handleChunkUpload(
                $request->input('identifier'),
                $request->input('chunk_number'),
                $request->input('total_chunks'),
                $request->file('chunk'),
                $request->input('filename'),
                $request->input('total_size'),
                $request->input('checksum')
            );

            return response()->json($result);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get upload status
     */
    public function getUploadStatus(string $identifier): JsonResponse
    {
        $upload = $this->chunkedUploadService->getUploadStatus($identifier);
        
        if (!$upload) {
            return response()->json([
                'success' => false,
                'error' => 'Upload not found'
            ], 404);
        }

        return response()->json([
            'success' => true,
            'upload' => [
                'id' => $upload->id,
                'identifier' => $upload->identifier,
                'filename' => $upload->filename,
                'original_name' => $upload->original_name,
                'total_size' => $upload->total_size,
                'total_chunks' => $upload->total_chunks,
                'uploaded_chunks' => $upload->uploaded_chunks,
                'progress' => $upload->getUploadProgress(),
                'status' => $upload->status,
                'path' => $upload->path,
                'created_at' => $upload->created_at,
                'updated_at' => $upload->updated_at
            ]
        ]);
    }

    /**
     * Cancel upload
     */
    public function cancelUpload(string $identifier): JsonResponse
    {
        $success = $this->chunkedUploadService->cancelUpload($identifier);
        
        if (!$success) {
            return response()->json([
                'success' => false,
                'error' => 'Upload not found or already cancelled'
            ], 404);
        }

        return response()->json([
            'success' => true,
            'message' => 'Upload cancelled successfully'
        ]);
    }

    /**
     * Process completed upload and create image variants
     */
    public function processUpload(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'identifier' => 'required|string|max:255',
            'imageable_type' => 'required|string',
            'imageable_id' => 'required|integer'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'error' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            $upload = Upload::where('identifier', $request->input('identifier'))->first();
            
            if (!$upload) {
                return response()->json([
                    'success' => false,
                    'error' => 'Upload not found'
                ], 404);
            }

            if (!$upload->isReadyForProcessing()) {
                return response()->json([
                    'success' => false,
                    'error' => 'Upload is not ready for processing'
                ], 400);
            }

            // Find the imageable model
            $imageableType = $request->input('imageable_type');
            $imageableId = $request->input('imageable_id');
            
            $imageable = $imageableType::find($imageableId);
            if (!$imageable) {
                return response()->json([
                    'success' => false,
                    'error' => 'Target model not found'
                ], 404);
            }

            // Process the upload and create image variants
            $variants = $this->imageProcessingService->processUpload($upload, $imageable);

            return response()->json([
                'success' => true,
                'message' => 'Upload processed successfully',
                'variants' => $variants->map(function ($variant) {
                    return [
                        'id' => $variant->id,
                        'variant' => $variant->variant,
                        'path' => $variant->path,
                        'filename' => $variant->filename,
                        'width' => $variant->width,
                        'height' => $variant->height,
                        'file_size' => $variant->file_size,
                        'is_primary' => $variant->is_primary,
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
}

