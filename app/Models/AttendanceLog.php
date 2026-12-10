<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Append-only. See the attendance migration for the meaning of status. */
#[Fillable([
    'personnel_id', 'card_id', 'uid', 'type', 'duty_date', 'logged_at', 'status', 'rejected_reason',
    'source', 'station', 'station_id', 'reason', 'recorded_by', 'decided_by', 'decided_at',
])]
class AttendanceLog extends Model
{
    const UPDATED_AT = null;

    /** Taps closer together than this for the same person are treated as one tap. */
    const DUPLICATE_SECONDS = 60;

    /** An IN older than this is treated as a forgotten OUT; the next tap starts a new duty. */
    const MAX_SHIFT_HOURS = 16;

    protected function casts(): array
    {
        return ['duty_date' => 'date', 'logged_at' => 'datetime', 'decided_at' => 'datetime', 'created_at' => 'datetime'];
    }

    /** Rows that count toward attendance. */
    public function scopeCounted(Builder $q): Builder
    {
        return $q->whereIn('status', ['ok', 'approved']);
    }

    /**
     * Records a card tap at a kiosk.
     *
     * @param  string  $mode  auto (toggle IN/OUT), in, or out — set per station
     * @param  ?int  $stationId  enrolled reader station, if the tap came from one
     * @return array{0: string, 1: ?self, 2: ?Card} [outcome: ok|duplicate|rejected, log, card]
     */
    public static function tap(string $uid, string $mode, ?string $station, ?int $userId, ?Carbon $now = null, ?int $stationId = null): array
    {
        $now ??= now();
        $card = Card::with('personnel')->where('uid', $uid)->first();
        [$result] = Scan::evaluate($card);

        if ($result !== 'valid') {
            return ['rejected', self::create([
                'personnel_id' => $card?->personnel_id, 'card_id' => $card?->id, 'uid' => $uid,
                'logged_at' => $now, 'status' => 'rejected', 'rejected_reason' => $result,
                'station' => $station, 'station_id' => $stationId, 'recorded_by' => $userId,
            ]), $card];
        }

        // Lock the person's row so two taps arriving together (two stations, a double request)
        // are handled one after the other: the second sees the first and is treated as a duplicate.
        return DB::transaction(function () use ($uid, $mode, $station, $userId, $now, $card, $stationId) {
            DB::table('personnel')->where('id', $card->personnel_id)->lockForUpdate()->first();

            $last = self::counted()->where('personnel_id', $card->personnel_id)->latest('logged_at')->latest('id')->first();

            if ($last && $last->logged_at->diffInSeconds($now) < self::DUPLICATE_SECONDS) {
                return ['duplicate', $last, $card];
            }

            $openIn = $last && $last->type === 'in' && $last->logged_at->diffInHours($now) < self::MAX_SHIFT_HOURS;
            $type = $mode === 'in' || $mode === 'out' ? $mode : ($openIn ? 'out' : 'in');

            return ['ok', self::create([
                'personnel_id' => $card->personnel_id, 'card_id' => $card->id, 'uid' => $uid, 'type' => $type,
                // An OUT belongs to the duty its IN started, so night shifts stay on one date.
                'duty_date' => $type === 'out' && $openIn ? $last->duty_date : $now->toDateString(),
                'logged_at' => $now, 'status' => 'ok', 'source' => 'tap',
                'station' => $station, 'station_id' => $stationId, 'recorded_by' => $userId,
            ]), $card];
        });
    }

    public function personnel(): BelongsTo
    {
        return $this->belongsTo(Personnel::class)->withTrashed();
    }

    /** The enrolled station. (The "station" column holds the name as it was at tap time.) */
    public function stationRecord(): BelongsTo
    {
        return $this->belongsTo(Station::class, 'station_id');
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }
}
