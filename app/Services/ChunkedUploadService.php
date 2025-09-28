<?php

namespace App\Services;

use App\Models\Upload;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ChunkedUploadService
{
    private const CHUNK_STORAGE_PATH = 'chunks';
    private const FINAL_STORAGE_PATH = 'uploads';

    public function handleChunkUpload(
        string $identifier,
        int $chunkNumber,
        int $totalChunks,
        UploadedFile $chunk,
        string $filename,
        int $totalSize,
        ?string $checksum = null
    ): array {
        try {
            // Create or get upload record
            $upload = Upload::firstOrCreate(
                ['identifier' => $identifier],
                [
                    'filename' => $this->sanitizeFilename($filename),
                    'original_name' => $filename,
                    'total_size' => $totalSize,
                    'total_chunks' => $totalChunks,
                    'checksum' => $checksum,
                    'status' => 'uploading'
                ]
            );

            // Check if chunk already uploaded (resume support)
            if ($upload->isChunkUploaded($chunkNumber)) {
                return [
                    'success' => true,
                    'message' => 'Chunk already uploaded',
                    'progress' => $upload->getUploadProgress(),
                    'completed' => $upload->allChunksUploaded()
                ];
            }

            // Store chunk
            $chunkPath = $this->storeChunk($identifier, $chunkNumber, $chunk);
            $upload->addUploadedChunk($chunkNumber);

            // Check if all chunks are uploaded
            if ($upload->allChunksUploaded()) {
                $finalPath = $this->assembleChunks($upload);
                
                // Validate checksum if provided
                if ($checksum && !$this->validateChecksum($finalPath, $checksum)) {
                    $this->cleanup($upload);
                    $upload->update(['status' => 'failed']);
                    throw new \Exception('Checksum validation failed');
                }

                $upload->update([
                    'status' => 'completed',
                    'path' => $finalPath
                ]);

                return [
                    'success' => true,
                    'message' => 'Upload completed',
                    'progress' => 100,
                    'completed' => true,
                    'upload' => $upload
                ];
            }

            return [
                'success' => true,
                'message' => 'Chunk uploaded successfully',
                'progress' => $upload->getUploadProgress(),
                'completed' => false
            ];

        } catch (\Exception $e) {
            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }

    private function storeChunk(string $identifier, int $chunkNumber, UploadedFile $chunk): string
    {
        $chunkFilename = "{$identifier}.part.{$chunkNumber}";
        $chunkPath = self::CHUNK_STORAGE_PATH . '/' . $chunkFilename;
        
        Storage::putFileAs(
            self::CHUNK_STORAGE_PATH,
            $chunk,
            $chunkFilename
        );
        
        return $chunkPath;
    }

    private function assembleChunks(Upload $upload): string
    {
        $finalPath = self::FINAL_STORAGE_PATH . '/' . $upload->filename;
        $finalFullPath = Storage::path($finalPath);
        
        // Create directory if not exists
        $directory = dirname($finalFullPath);
        if (!file_exists($directory)) {
            mkdir($directory, 0755, true);
        }

        // Assemble chunks in order
        $outputFile = fopen($finalFullPath, 'wb');
        
        for ($i = 1; $i <= $upload->total_chunks; $i++) {
            $chunkPath = self::CHUNK_STORAGE_PATH . "/{$upload->identifier}.part.{$i}";
            $chunkFullPath = Storage::path($chunkPath);
            
            if (!file_exists($chunkFullPath)) {
                fclose($outputFile);
                throw new \Exception("Chunk {$i} is missing");
            }
            
            $chunkFile = fopen($chunkFullPath, 'rb');
            stream_copy_to_stream($chunkFile, $outputFile);
            fclose($chunkFile);
            
            // Clean up chunk
            unlink($chunkFullPath);
        }
        
        fclose($outputFile);
        
        return $finalPath;
    }

    private function validateChecksum(string $filePath, string $expectedChecksum): bool
    {
        $actualChecksum = hash_file('sha256', Storage::path($filePath));
        return hash_equals($expectedChecksum, $actualChecksum);
    }

    private function cleanup(Upload $upload): void
    {
        // Remove chunks
        for ($i = 1; $i <= $upload->total_chunks; $i++) {
            $chunkPath = self::CHUNK_STORAGE_PATH . "/{$upload->identifier}.part.{$i}";
            if (Storage::exists($chunkPath)) {
                Storage::delete($chunkPath);
            }
        }
        
        // Remove final file if exists
        if ($upload->path && Storage::exists($upload->path)) {
            Storage::delete($upload->path);
        }
    }

    private function sanitizeFilename(string $filename): string
    {
        $pathInfo = pathinfo($filename);
        $extension = $pathInfo['extension'] ?? '';
        $basename = $pathInfo['filename'] ?? 'file';
        
        // Generate unique filename
        $uniqueId = Str::uuid();
        return $basename . '_' . $uniqueId . '.' . $extension;
    }

    public function getUploadStatus(string $identifier): ?Upload
    {
        return Upload::where('identifier', $identifier)->first();
    }

    public function cancelUpload(string $identifier): bool
    {
        $upload = Upload::where('identifier', $identifier)->first();
        
        if (!$upload) {
            return false;
        }
        
        $this->cleanup($upload);
        $upload->delete();
        
        return true;
    }
}
