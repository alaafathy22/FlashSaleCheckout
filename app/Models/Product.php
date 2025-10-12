<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Product extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'description',
        'price',
        'stock',
    ];

    protected $casts = [
        'price' => 'decimal:2',
        'stock' => 'integer',
    ];

    public function holds(): HasMany
    {
        return $this->hasMany(Hold::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function activeHolds(): HasMany
    {
        return $this->holds()
            ->where('status', 'active')
            ->where('expires_at', '>', now());
    }

    /**
     * Calculate available stock (physical stock - active holds)
     */
    public function getAvailableStockAttribute(): int
    {
        $heldQuantity = $this->activeHolds()->sum('quantity');
        return max(0, $this->stock - $heldQuantity);
    }

    /**
     * Check if sufficient stock is available for the given quantity
     */
    public function hasAvailableStock(int $quantity): bool
    {
        return $this->available_stock >= $quantity;
    }
}
