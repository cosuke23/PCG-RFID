<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['personnel_id', 'user_id', 'issued_on', 'valid_until', 'spoiled_at', 'spoil_reason'])]
class CardPrint extends Model
{
    use Auditable;

    protected function casts(): array
    {
        return ['issued_on' => 'date', 'valid_until' => 'date', 'spoiled_at' => 'datetime'];
    }

    public function personnel(): BelongsTo
    {
        return $this->belongsTo(Personnel::class)->withTrashed();
    }

    /** The registered card made from this print, if any. */
    public function card(): HasOne
    {
        return $this->hasOne(Card::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
