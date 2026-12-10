<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

#[Fillable(['uid', 'card_id', 'personnel_id', 'result', 'user_id', 'station_id'])]
class Scan extends Model
{
    const UPDATED_AT = null;

    const RESULTS = [
        'valid' => 'VALID',
        'expired' => 'EXPIRED',
        'revoked' => 'REVOKED',
        'inactive' => 'NOT ACTIVE',
        'unknown' => 'UNKNOWN CARD',
    ];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    /**
     * Decide what a tapped card means. Order matters: the most serious problem wins.
     *
     * @return array{0: string, 1: ?string, 2: ?Carbon} [result, note for the guard, valid until]
     */
    public static function evaluate(?Card $card): array
    {
        if (! $card) {
            return ['unknown', 'This card is not registered in the system. Do not allow entry; check identity manually.', null];
        }

        $person = $card->personnel;
        $validUntil = $card->valid_until;

        if ($card->status !== 'active') {
            return ['revoked', 'Card revoked'.($card->revoke_reason ? " ({$card->revoke_reason})" : '').'. Keep the card and report it.', $validUntil];
        }
        if ($person->trashed() || $person->status !== 'active') {
            return ['inactive', 'This person is not active in the personnel registry.', $validUntil];
        }
        if ($card->isExpired()) {
            return ['expired', 'ID expired on '.$validUntil->format('d M Y').'.', $validUntil];
        }

        $notes = array_filter([
            $validUntil ? null : 'No expiry date on record.',
            $card->released_at ? null : 'This card is not recorded as released to its holder. Check that the holder matches the photo.',
        ]);

        return ['valid', $notes ? implode(' ', $notes) : null, $validUntil];
    }

    public function personnel(): BelongsTo
    {
        return $this->belongsTo(Personnel::class)->withTrashed();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function station(): BelongsTo
    {
        return $this->belongsTo(Station::class);
    }

    public function label(): string
    {
        return self::RESULTS[$this->result] ?? strtoupper($this->result);
    }
}
