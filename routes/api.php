<?php

use App\Http\Controllers\BulkImportController;
use App\Http\Controllers\ChunkedUploadController;
use Illuminate\Support\Facades\Route;

// Bulk import routes
Route::prefix('bulk-import')->group(function () {
    Route::post('/import-csv', [BulkImportController::class, 'importProducts']);
    Route::get('/stats', [BulkImportController::class, 'getStats']);
    Route::post('/link-image', [BulkImportController::class, 'linkImageToProduct']);
    Route::post('/generate-variants', [BulkImportController::class, 'generateVariants']);
    Route::post('/cleanup-orphaned', [BulkImportController::class, 'cleanupOrphanedImages']);
});

// Chunked upload routes
Route::prefix('upload')->group(function () {
    Route::post('/chunk', [ChunkedUploadController::class, 'uploadChunk']);
    Route::get('/status/{identifier}', [ChunkedUploadController::class, 'getUploadStatus']);
    Route::delete('/cancel/{identifier}', [ChunkedUploadController::class, 'cancelUpload']);
    Route::post('/process', [ChunkedUploadController::class, 'processUpload']);
});
