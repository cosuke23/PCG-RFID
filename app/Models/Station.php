<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * A PC with a card reader. Enrolling gives that PC's browser a secret token (cookie);
 * card checks and taps from it are then recorded against this station.
 */
#[Fillable(['name', 'location', 'mode', 'is_active'])]
#[Hidden(['token_hash'])]
class Station extends Model
{
    use Auditable;

    const COOKIE = 'pcg_station';

    const MODES = ['auto' => 'Automatic (IN, then OUT)', 'in' => 'IN only', 'out' => 'OUT only'];

    /** A station whose page has not checked in for this long is shown as offline. */
    const ONLINE_MINUTES = 3;

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'reader_ok' => 'boolean',
            'enrolled_at' => 'datetime',
            'last_seen_at' => 'datetime',
        ];
    }

    /**
     * The station this browser is enrolled as, or null. Includes deactivated stations,
     * so callers can refuse them. A token that no longer matches (PC re-enrolled elsewhere) gives null.
     */
    public static function fromRequest(Request $request): ?self
    {
        [$id, $token] = array_pad(explode('|', (string) $request->cookie(self::COOKIE), 2), 2, '');
        if (! ctype_digit($id) || $token === '') {
            return null;
        }

        $station = self::find((int) $id);

        return $station?->token_hash && hash_equals($station->token_hash, hash('sha256', $token)) ? $station : null;
    }

    /**
     * The station for a card check or tap. Refuses (403) a turned-off station, and a PC that is
     * not enrolled when REQUIRE_STATION=true. Also records that the station was seen.
     */
    public static function forScan(Request $request): ?self
    {
        $station = self::fromRequest($request);

        if ($station && ! $station->is_active) {
            abort(403, "Reader station \"{$station->name}\" is turned off. Ask an administrator.");
        }
        abort_if(! $station && config('services.stations.required'), 403,
            'This PC is not an enrolled reader station. Ask an administrator to enrol it on the Stations page.');

        $station?->touchSeen($request);

        return $station;
    }

    /** Gives this PC a new secret. Any PC enrolled before as this station stops being recognised. */
    public function enrol(User $by): Cookie
    {
        $token = Str::random(48);
        $this->forceFill([
            'token_hash' => hash('sha256', $token),
            'enrolled_at' => now(),
            'enrolled_by' => $by->id,
        ])->save();

        return cookie()->forever(self::COOKIE, $this->id.'|'.$token, httpOnly: true, sameSite: 'lax');
    }

    public function unenrol(): void
    {
        $this->forceFill(['token_hash' => null, 'enrolled_at' => null, 'enrolled_by' => null])->save();
    }

    /** Last-seen update. A plain query, so the minute-by-minute check-ins do not fill the audit log. */
    public function touchSeen(Request $request, array $reader = []): void
    {
        self::whereKey($this->id)->update([
            'last_seen_at' => now(),
            'last_ip' => $request->ip(),
            ...$reader,
        ]);
    }

    public function isEnrolled(): bool
    {
        return $this->token_hash !== null;
    }

    public function isOnline(): bool
    {
        return $this->last_seen_at !== null && $this->last_seen_at->gt(now()->subMinutes(self::ONLINE_MINUTES));
    }

    public function enrolledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'enrolled_by');
    }
}
