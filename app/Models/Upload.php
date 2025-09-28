<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class Upload extends Model
{
    protected $fillable = [
        'identifier',
        'filename',
        'original_name',
        'total_size',
        'total_chunks',
        'uploaded_chunks',
        'checksum',
        'status',
        'path'
    ];

    protected $casts = [
        'uploaded_chunks' => 'array',
        'total_size' => 'integer',
        'total_chunks' => 'integer'
    ];

    public function addUploadedChunk(int $chunkNumber): void
    {
        $chunks = $this->uploaded_chunks ?? [];
        if (!in_array($chunkNumber, $chunks)) {
            $chunks[] = $chunkNumber;
            $this->update(['uploaded_chunks' => $chunks]);
        }
    }

    public function isChunkUploaded(int $chunkNumber): bool
    {
        return in_array($chunkNumber, $this->uploaded_chunks ?? []);
    }

    public function allChunksUploaded(): bool
    {
        return count($this->uploaded_chunks ?? []) === $this->total_chunks;
    }

    public function getUploadProgress(): float
    {
        if ($this->total_chunks === 0) {
            return 0;
        }
        return (count($this->uploaded_chunks ?? []) / $this->total_chunks) * 100;
    }

    /**
     * Get all images created from this upload
     */
    public function images()
    {
        return $this->hasMany(Image::class);
    }

    /**
     * Check if upload is ready for processing
     */
    public function isReadyForProcessing(): bool
    {
        return $this->status === 'completed' && $this->path && Storage::exists($this->path);
    }
}
