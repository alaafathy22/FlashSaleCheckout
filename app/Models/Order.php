<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Order extends Model
{
    use HasFactory;

    protected $fillable = [
        'product_id',
        'hold_id',
        'quantity',
        'unit_price',
        'total_price',
        'status',
    ];

    protected $casts = [
        'quantity' => 'integer',
        'unit_price' => 'decimal:2',
        'total_price' => 'decimal:2',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function hold(): BelongsTo
    {
        return $this->belongsTo(Hold::class);
    }

    public function paymentWebhooks(): HasMany
    {
        return $this->hasMany(PaymentWebhook::class);
    }

    /**
     * Mark the order as paid and reduce product stock
     */
    public function markAsPaid(): void
    {
        \DB::transaction(function () {
            $this->update(['status' => 'paid']);
            
            // Reduce the actual product stock
            $this->product()->decrement('stock', $this->quantity);
        });
    }

    /**
     * Cancel the order and release the hold
     */
    public function cancel(): void
    {
        \DB::transaction(function () {
            $this->update(['status' => 'cancelled']);
            
            // Release the hold if it exists
            if ($this->hold) {
                $this->hold->release();
            }
        });
    }

    /**
     * Check if the order is pending payment
     */
    public function isPending(): bool
    {
        return $this->status === 'pending';
    }

    /**
     * Check if the order is already paid
     */
    public function isPaid(): bool
    {
        return $this->status === 'paid';
    }

    /**
     * Check if the order is cancelled
     */
    public function isCancelled(): bool
    {
        return $this->status === 'cancelled';
    }
}
