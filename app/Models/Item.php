<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Item extends Model
{
    protected $fillable = [
        'item_name_id',
        'vol',
        'brand',
        'sec',
        'lot',
        'exp',
        'fund',
        'order_qty',
        'beginning_balance',
        'unit',
        'unit_cost',
        'quarter_delivered',
        'notes',
        'archived',
        'archived_date',
        'archived_reason',
        'date_received',
        'current_stock',
    ];

    protected $casts = [
        'exp' => 'date',
        'archived_date' => 'date',
        'unit_cost' => 'decimal:2',
        'archived' => 'boolean',
        'order_qty' => 'integer',
        'beginning_balance' => 'integer',
        'current_stock' => 'integer',
        'date_received' => 'date',
    ];

    public function itemName(): BelongsTo
    {
        return $this->belongsTo(ItemName::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    public function latestTransaction(): HasOne
    {
        return $this->hasOne(Transaction::class)->latestOfMany();
    }

    public function transfers(): HasMany
    {
        return $this->hasMany(Transfer::class);
    }

    /**
     * Recalculate current_stock:
     * beginning balance + "in" + "adj" - "out".
     */
    public function refreshCurrentStock(): void
    {
        $in = (int) $this->transactions()->whereIn('type', ['in', 'adj'])->sum('qty');
        $out = (int) $this->transactions()->where('type', 'out')->sum('qty');

        $this->forceFill([
            'current_stock' => (int) $this->beginning_balance + $in - $out,
        ])->save();
    }
}