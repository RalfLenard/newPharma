<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Transaction extends Model
{
    use HasFactory;

    protected $fillable = [
        'item_id',
        'type',
        'qty',
        'date',
        'performed_by',
        'note',
    ];

    protected $casts = [
        'date' => 'date:Y-m-d',
        'qty' => 'integer',
    ];

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function refreshCurrentStock(): void
    {
        $in  = (int) $this->transactions()->whereIn('type', ['in', 'adj'])->sum('qty');
        $out = (int) $this->transactions()->where('type', 'out')->sum('qty');

        $this->forceFill(['current_stock' => $in - $out])->save();
    }
}