<?php

namespace App\Support;

use App\Models\AttendanceLog;
use App\Models\Holiday;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Works out each person's day from the logs: first IN, last OUT, minutes late, undertime, status.
 * Nothing is stored; reports always reflect the current logs and approved corrections.
 *
 * Status: present | absent | not_in_yet | on_duty | no_out | holiday | rest | no_schedule | upcoming
 */
class DailyAttendance
{
    const LABELS = [
        'present' => 'Present', 'absent' => 'Absent', 'not_in_yet' => 'Not in yet', 'on_duty' => 'On duty',
        'no_out' => 'No OUT', 'holiday' => 'Holiday', 'rest' => 'Rest day', 'no_schedule' => 'No schedule', 'upcoming' => '',
    ];

    /**
     * @param  Collection  $people  Personnel with schedule loaded
     * @return array<int, array<string, array>> [personnel_id][Y-m-d] => row
     */
    public static function compute(Collection $people, Carbon $from, Carbon $to): array
    {
        $logs = AttendanceLog::counted()
            ->whereIn('personnel_id', $people->pluck('id'))
            // whereDate, not whereBetween: SQLite stores date casts as "Y-m-d 00:00:00".
            ->whereDate('duty_date', '>=', $from)->whereDate('duty_date', '<=', $to)
            ->orderBy('logged_at')
            ->get()
            ->groupBy(fn ($l) => $l->personnel_id.'|'.$l->duty_date->toDateString());

        $holidays = Holiday::whereDate('date', '>=', $from)->whereDate('date', '<=', $to)
            ->get()->keyBy(fn ($h) => $h->date->toDateString());

        $rows = [];
        foreach ($people as $person) {
            for ($d = $from->copy()->startOfDay(); $d->lte($to); $d->addDay()) {
                $key = $d->toDateString();
                $dayLogs = $logs->get($person->id.'|'.$key, collect());
                $row = self::row($person->schedule, $d->copy(), $dayLogs, $holidays->get($key)?->name);
                // Days before the person was added to the system are blank, not "absent".
                if ($row['status'] === 'absent' && $person->created_at && $d->lt($person->created_at->copy()->startOfDay())) {
                    $row['status'] = 'upcoming';
                }
                $rows[$person->id][$key] = $row;
            }
        }

        return $rows;
    }

    public static function row($schedule, Carbon $date, Collection $logs, ?string $holiday, ?Carbon $now = null): array
    {
        $now ??= now();
        $in = $logs->firstWhere('type', 'in')?->logged_at;
        $out = $logs->where('type', 'out')->last()?->logged_at;
        $row = ['in' => $in, 'out' => $out, 'late' => 0, 'undertime' => 0, 'holiday' => $holiday, 'status' => 'present'];

        $working = $schedule && ! $holiday && $schedule->worksOn($date);
        [$start, $end] = $schedule ? $schedule->window($date) : [null, null];

        if (! $in) {
            $future = $date->gt($now->copy()->startOfDay());
            $row['status'] = match (true) {
                $future => 'upcoming',
                ! $schedule => 'no_schedule',
                (bool) $holiday => 'holiday',
                ! $working => 'rest',
                $now->lt($end) => 'not_in_yet',
                default => 'absent',
            };

            return $row;
        }

        if (! $out) {
            // Same limit the kiosk uses: after it, the next tap starts a new duty.
            $row['status'] = $now->lt($in->copy()->addHours(AttendanceLog::MAX_SHIFT_HOURS)) ? 'on_duty' : 'no_out';
        }

        if ($working) {
            if ($in->gt($start->copy()->addMinutes($schedule->grace_minutes))) {
                $row['late'] = (int) $start->diffInMinutes($in);
            }
            if ($out && $out->lt($end)) {
                $row['undertime'] = (int) $out->diffInMinutes($end);
            }
        }

        return $row;
    }

    public static function minutes(int $m): string
    {
        return $m ? sprintf('%d:%02d', intdiv($m, 60), $m % 60) : '';
    }
}
