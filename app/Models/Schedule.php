<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

#[Fillable(['name', 'start_time', 'end_time', 'grace_minutes', 'work_days'])]
class Schedule extends Model
{
    use Auditable;

    const DAY_NAMES = [1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'];

    public function personnel(): HasMany
    {
        return $this->hasMany(Personnel::class);
    }

    public function worksOn(Carbon $date): bool
    {
        return str_contains($this->work_days, (string) $date->isoWeekday());
    }

    /** Start and end of the shift that begins on $date. End rolls to the next day for night shifts. */
    public function window(Carbon $date): array
    {
        $start = $date->copy()->setTimeFromTimeString($this->start_time);
        $end = $date->copy()->setTimeFromTimeString($this->end_time);
        if ($end->lte($start)) {
            $end->addDay();
        }

        return [$start, $end];
    }

    public function label(): string
    {
        $days = implode(' ', array_map(fn ($d) => self::DAY_NAMES[$d], str_split($this->work_days)));

        return "{$this->name} ({$this->start_time}–{$this->end_time}, {$days})";
    }
}
