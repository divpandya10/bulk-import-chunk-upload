<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Product extends Model
{
    protected $fillable = [
        'sku', 'name', 'price', 'primary_image_id'
    ];

    protected $casts = [
        'price' => 'decimal:2'
    ];

    /**
     * Get the primary image for this product
     */
    public function primaryImage(): BelongsTo
    {
        return $this->belongsTo(Image::class, 'primary_image_id');
    }

    /**
     * Get all images for this product
     */
    public function images(): HasMany
    {
        return $this->hasMany(Image::class, 'imageable_id')
            ->where('imageable_type', self::class);
    }

    /**
     * Set primary image for this product (idempotent)
     */
    public function setPrimaryImage(Image $image): void
    {
        // Only update if different from current primary image
        if ($this->primary_image_id !== $image->id) {
            $this->update(['primary_image_id' => $image->id]);
        }
    }

    /**
     * Get product by SKU (case-insensitive)
     */
    public static function findBySku(string $sku): ?self
    {
        return static::whereRaw('LOWER(sku) = ?', [strtolower($sku)])->first();
    }
}
