<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Hold extends Model
{
    use HasFactory;

    protected $fillable = [
        'product_id',
        'quantity',
        'status',
        'expires_at',
    ];

    protected $casts = [
        'quantity' => 'integer',
        'expires_at' => 'datetime',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function order(): HasOne
    {
        return $this->hasOne(Order::class);
    }

    /**
     * Check if the hold is expired
     */
    public function isExpired(): bool
    {
        return $this->expires_at->isPast();
    }

    /**
     * Check if the hold is valid for checkout
     */
    public function isValid(): bool
    {
        return $this->status === 'active' && !$this->isExpired();
    }

    /**
     * Mark the hold as consumed (used in an order)
     */
    public function markAsConsumed(): void
    {
        $this->update(['status' => 'consumed']);
    }

    /**
     * Mark the hold as expired
     */
    public function markAsExpired(): void
    {
        $this->update(['status' => 'expired']);
    }

    /**
     * Release the hold (cancelled by user or payment failed)
     */
    public function release(): void
    {
        $this->update(['status' => 'released']);
    }

    /**
     * Scope to get only active holds
     */
    public function scopeActive($query)
    {
        return $query->where('status', 'active')
            ->where('expires_at', '>', now());
    }

    /**
     * Scope to get expired holds that are still marked as active
     */
    public function scopeExpiredButActive($query)
    {
        return $query->where('status', 'active')
            ->where('expires_at', '<=', now());
    }
}
