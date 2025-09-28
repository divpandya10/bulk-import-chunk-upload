<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\ImageManager;
use Intervention\Image\Drivers\Gd\Driver;

class Image extends Model
{
    protected $fillable = [
        'upload_id',
        'imageable_id',
        'imageable_type',
        'variant',
        'path',
        'filename',
        'mime_type',
        'file_size',
        'width',
        'height',
        'is_primary'
    ];

    protected $casts = [
        'file_size' => 'integer',
        'width' => 'integer',
        'height' => 'integer',
        'is_primary' => 'boolean'
    ];

    /**
     * Get the upload that this image belongs to
     */
    public function upload(): BelongsTo
    {
        return $this->belongsTo(Upload::class);
    }

    /**
     * Get the parent imageable model (Product, User, etc.)
     */
    public function imageable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * Generate image variants from an uploaded file
     */
    public static function createVariantsFromUpload(Upload $upload, $imageable): array
    {
        $variants = [];
        $originalPath = Storage::path($upload->path);
        
        if (!file_exists($originalPath)) {
            throw new \Exception('Original file not found: ' . $originalPath);
        }

        // Get original image info
        $imageInfo = getimagesize($originalPath);
        $originalWidth = $imageInfo[0];
        $originalHeight = $imageInfo[1];
        $mimeType = $imageInfo['mime'];

        // Create original variant
        $originalImage = static::create([
            'upload_id' => $upload->id,
            'imageable_id' => $imageable->id,
            'imageable_type' => get_class($imageable),
            'variant' => 'original',
            'path' => $upload->path,
            'filename' => $upload->filename,
            'mime_type' => $mimeType,
            'file_size' => filesize($originalPath),
            'width' => $originalWidth,
            'height' => $originalHeight,
            'is_primary' => true
        ]);
        $variants[] = $originalImage;
        
        // Set as primary image for the imageable
        if (method_exists($imageable, 'setPrimaryImage')) {
            $imageable->setPrimaryImage($originalImage);
        }

        // Generate resized variants
        $sizes = [256, 512, 1024];
        
        foreach ($sizes as $size) {
            $variantPath = self::generateVariant($originalPath, $size, $upload->filename);
            $variantInfo = getimagesize($variantPath);
            
            $variantImage = static::create([
                'upload_id' => $upload->id,
                'imageable_id' => $imageable->id,
                'imageable_type' => get_class($imageable),
                'variant' => $size . 'px',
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
    private static function generateVariant(string $originalPath, int $maxSize, string $originalFilename): string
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
     * Get the full URL for this image
     */
    public function getUrlAttribute(): string
    {
        return Storage::url($this->path);
    }

    /**
     * Delete the image file and its variants
     */
    public function deleteWithFiles(): bool
    {
        // Delete file from storage
        if (Storage::exists($this->path)) {
            Storage::delete($this->path);
        }
        
        return $this->delete();
    }
}
