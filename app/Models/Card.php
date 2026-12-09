<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'uid', 'personnel_id', 'status', 'registered_by', 'revoked_at', 'revoke_reason',
    'issue_no', 'valid_until', 'card_print_id', 'released_at', 'released_by',
])]
class Card extends Model
{
    use Auditable;

    protected function casts(): array
    {
        return ['revoked_at' => 'datetime', 'released_at' => 'datetime', 'valid_until' => 'date'];
    }

    /** Active but past its last valid day. */
    public function isExpired(): bool
    {
        return $this->valid_until !== null && $this->valid_until->lt(today());
    }

    /** Days until expiry; negative when already expired. */
    public function daysLeft(): ?int
    {
        return $this->valid_until ? (int) today()->diffInDays($this->valid_until, false) : null;
    }

    public function releasedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'released_by');
    }

    /**
     * Every reader's UID goes through here, so the same card always gives the same string:
     * uppercase hex, no separators. 4-, 7- or 10-byte UIDs. Returns null if it is not a UID.
     *
     * Keyboard-type readers often type a 4-byte UID as a 10-digit decimal number; that is converted.
     * ponytail: some keyboard readers also reverse the byte order. If a second reader model gives a
     * different UID for the same card, add a per-reader "reverse bytes" option here.
     */
    public static function normalizeUid(?string $raw): ?string
    {
        $raw = trim((string) $raw);

        if (preg_match('/^\d{10}$/', $raw)) {
            $n = (int) $raw;

            return $n <= 0xFFFFFFFF ? str_pad(strtoupper(dechex($n)), 8, '0', STR_PAD_LEFT) : null;
        }

        $hex = strtoupper(preg_replace('/[\s:\-]/', '', $raw));

        return preg_match('/^(?:[0-9A-F]{8}|[0-9A-F]{14}|[0-9A-F]{20})$/', $hex) ? $hex : null;
    }

    public function personnel(): BelongsTo
    {
        return $this->belongsTo(Personnel::class)->withTrashed();
    }

    public function registeredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registered_by');
    }

    /** UID shown with spaces between bytes, easier to read aloud: "04 A1 B2 C3". */
    public function displayUid(): string
    {
        return implode(' ', str_split($this->uid, 2));
    }
}
