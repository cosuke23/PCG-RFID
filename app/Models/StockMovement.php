<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['type', 'quantity', 'moved_on', 'supplier', 'reference', 'unit_cost', 'note', 'user_id'])]
class StockMovement extends Model
{
    use Auditable;

    protected function casts(): array
    {
        return ['moved_on' => 'date', 'unit_cost' => 'decimal:2'];
    }

    /** Blank cards on hand: received and adjusted, minus every card printed (spoiled included). */
    public static function onHand(): int
    {
        return (int) self::sum('quantity') - CardPrint::count();
    }

    public static function isLow(?int $onHand = null): bool
    {
        return ($onHand ?? self::onHand()) <= config('app.card_reorder_level');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
