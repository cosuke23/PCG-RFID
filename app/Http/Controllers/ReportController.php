<?php

namespace App\Http\Controllers;

use App\Models\AttendanceLog;
use App\Models\Card;
use App\Models\CardPrint;
use App\Models\Personnel;
use App\Models\Scan;
use App\Models\StockMovement;
use App\Support\DailyAttendance;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Module 7: one page for every report. Each report returns columns, rows and summary figures,
 * so the screen, the printout and the CSV always show the same data.
 */
class ReportController extends Controller
{
    const REPORTS = [
        'issued' => 'Cards issued',
        'expiring' => 'Expired and expiring cards',
        'revoked' => 'Revoked and lost cards',
        'stock' => 'Blank card stock',
        'scans' => 'Verification scans',
        'attendance_unit' => 'Attendance summary by unit',
        'attendance_person' => 'Attendance summary by person',
    ];

    /** Attendance is worked out day by day, so keep the range to about two months. */
    const MAX_ATTENDANCE_DAYS = 62;

    public function show(Request $request)
    {
        [$type, $from, $to, $unit] = $this->filters($request);
        $report = $this->{$this->method($type)}($from, $to, $unit);

        return view('reports.show', $report + [
            'type' => $type, 'from' => $from, 'to' => $to, 'unit' => $unit,
            'title' => self::REPORTS[$type], 'units' => Personnel::units(),
        ]);
    }

    public function export(Request $request)
    {
        [$type, $from, $to, $unit] = $this->filters($request);
        $report = $this->{$this->method($type)}($from, $to, $unit);

        $out = fopen('php://temp', 'r+');
        fwrite($out, "\u{FEFF}"); // so Excel reads names with ñ correctly
        fputcsv($out, [self::REPORTS[$type], $report['period'], $unit ?: 'All units'], ',', '"', '');
        fputcsv($out, $report['columns'], ',', '"', '');
        foreach ($report['rows'] as $row) {
            fputcsv($out, $row, ',', '"', '');
        }
        rewind($out);
        $name = "{$type}_{$from->toDateString()}_{$to->toDateString()}.csv";

        return response(stream_get_contents($out), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$name}\"",
        ]);
    }

    private function filters(Request $request): array
    {
        $data = $request->validate([
            'type' => ['nullable', 'in:'.implode(',', array_keys(self::REPORTS))],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'unit' => ['nullable', 'string', 'max:150'],
        ]);
        $from = Carbon::parse($data['from'] ?? today()->startOfMonth())->startOfDay();
        $to = Carbon::parse($data['to'] ?? today())->startOfDay();
        if ($to->lt($from)) {
            [$from, $to] = [$to, $from];
        }

        return [$data['type'] ?? 'issued', $from, $to, $data['unit'] ?? null];
    }

    private function method(string $type): string
    {
        return 'report'.str_replace('_', '', ucwords($type, '_'));
    }

    private function inUnit(?string $unit): \Closure
    {
        return fn (Builder $q) => $unit ? $q->whereHas('personnel', fn ($p) => $p->withTrashed()->where('unit', $unit)) : $q;
    }

    private static function person(?Personnel $p): array
    {
        return $p ? [$p->service_number, $p->rank, $p->fullName(), $p->unit] : ['', '', '(deleted)', ''];
    }

    private static function period(Carbon $from, Carbon $to): string
    {
        return $from->format('d M Y').' to '.$to->format('d M Y');
    }

    private function reportIssued(Carbon $from, Carbon $to, ?string $unit): array
    {
        $cards = Card::with('personnel')->where($this->inUnit($unit))
            ->whereBetween('created_at', [$from, $to->copy()->endOfDay()])->orderBy('created_at')->get();

        return [
            'period' => 'Registered '.self::period($from, $to),
            'columns' => ['Registered', 'Service no.', 'Rank', 'Name', 'Unit', 'Issue no.', 'Card UID', 'Released', 'Valid until', 'Status'],
            'rows' => $cards->map(fn (Card $c) => [
                $c->created_at->format('Y-m-d'), ...self::person($c->personnel), $c->issue_no, $c->displayUid(),
                $c->released_at?->format('Y-m-d') ?? 'Not yet', $c->valid_until?->format('Y-m-d'),
                $c->status === 'active' && $c->isExpired() ? 'Expired' : ucfirst($c->status),
            ])->all(),
            'summary' => [
                'Cards registered' => $cards->count(),
                'Released to holder' => $cards->whereNotNull('released_at')->count(),
                'Not yet released' => $cards->whereNull('released_at')->count(),
                'Replacements (issue no. 2+)' => $cards->where('issue_no', '>', 1)->count(),
            ],
        ];
    }

    private function reportExpiring(Carbon $from, Carbon $to, ?string $unit): array
    {
        $cards = Card::with('personnel')->where($this->inUnit($unit))->where('status', 'active')
            ->whereNotNull('valid_until')->whereDate('valid_until', '<=', $to)->orderBy('valid_until')->get();

        return [
            'period' => 'Active cards valid only until '.$to->format('d M Y').' or earlier',
            'columns' => ['Valid until', 'Days left', 'Service no.', 'Rank', 'Name', 'Unit', 'Issue no.', 'Card UID'],
            'rows' => $cards->map(fn (Card $c) => [
                $c->valid_until->format('Y-m-d'), $c->daysLeft(), ...self::person($c->personnel), $c->issue_no, $c->displayUid(),
            ])->all(),
            'summary' => [
                'Already expired' => $cards->filter->isExpired()->count(),
                'Expiring by '.$to->format('d M Y') => $cards->reject->isExpired()->count(),
            ],
            'note' => 'The From date is not used: this list shows every active card that has expired or will expire by the To date.',
        ];
    }

    private function reportRevoked(Carbon $from, Carbon $to, ?string $unit): array
    {
        $cards = Card::with('personnel')->where($this->inUnit($unit))->where('status', 'revoked')
            ->whereBetween('revoked_at', [$from, $to->copy()->endOfDay()])->orderBy('revoked_at')->get();
        $lost = $cards->filter(fn ($c) => str_contains(strtolower((string) $c->revoke_reason), 'lost'));

        return [
            'period' => 'Revoked '.self::period($from, $to),
            'columns' => ['Revoked', 'Service no.', 'Rank', 'Name', 'Unit', 'Issue no.', 'Card UID', 'Reason'],
            'rows' => $cards->map(fn (Card $c) => [
                $c->revoked_at->format('Y-m-d H:i'), ...self::person($c->personnel), $c->issue_no, $c->displayUid(), $c->revoke_reason,
            ])->all(),
            'summary' => [
                'Cards revoked' => $cards->count(),
                'Reason mentions "lost"' => $lost->count(),
                'Other reasons' => $cards->count() - $lost->count(),
            ],
        ];
    }

    /** Stock ledger: deliveries and adjustments as entered, plus one line per day that cards were printed. */
    private function reportStock(Carbon $from, Carbon $to, ?string $unit): array
    {
        $end = $to->copy()->endOfDay();
        $opening = (int) StockMovement::whereDate('moved_on', '<', $from)->sum('quantity') - CardPrint::where('created_at', '<', $from)->count();

        $lines = StockMovement::whereDate('moved_on', '>=', $from)->whereDate('moved_on', '<=', $to)->get()
            ->map(fn ($m) => [$m->moved_on->toDateString(), ucfirst($m->type), $m->quantity,
                trim(implode(' · ', array_filter([$m->supplier, $m->reference, $m->unit_cost !== null ? 'PHP '.number_format($m->unit_cost, 2).' each' : null, $m->note])))]);
        $prints = CardPrint::whereBetween('created_at', [$from, $end])->get()->groupBy(fn ($p) => $p->created_at->toDateString());
        foreach ($prints as $day => $group) {
            $spoiled = $group->whereNotNull('spoiled_at')->count();
            $lines->push([$day, 'Printed', -$group->count(), ($group->count() - $spoiled).' good, '.$spoiled.' later marked spoiled']);
        }
        $lines = $lines->sortBy(fn ($l) => $l[0].($l[1] === 'Printed' ? '1' : '0'))->values();

        $balance = $opening;
        $rows = $lines->map(function ($l) use (&$balance) {
            $balance += $l[2];

            return [$l[0], $l[1], $l[2] > 0 ? '+'.$l[2] : $l[2], $balance, $l[3]];
        })->all();

        return [
            'period' => self::period($from, $to),
            'columns' => ['Date', 'Entry', 'Quantity', 'Balance', 'Details'],
            'rows' => $rows,
            'summary' => [
                'Opening balance' => $opening,
                'Received' => (int) StockMovement::where('type', 'delivery')->whereDate('moved_on', '>=', $from)->whereDate('moved_on', '<=', $to)->sum('quantity'),
                'Adjustments' => (int) StockMovement::where('type', 'adjustment')->whereDate('moved_on', '>=', $from)->whereDate('moved_on', '<=', $to)->sum('quantity'),
                'Cards printed' => $prints->flatten()->count(),
                'Closing balance' => $balance,
            ],
            'note' => $unit ? 'Card stock is not kept per unit; the unit filter does not apply.' : null,
        ];
    }

    private function reportScans(Carbon $from, Carbon $to, ?string $unit): array
    {
        // ponytail: no row cap; fine for one office's scan volume, paginate if a year of scans gets slow.
        $scans = Scan::with(['personnel' => fn ($q) => $q->withTrashed(), 'user'])->where($this->inUnit($unit))
            ->whereBetween('created_at', [$from, $to->copy()->endOfDay()])->orderBy('created_at')->get();

        return [
            'period' => self::period($from, $to),
            'columns' => ['Time', 'Result', 'Card UID', 'Service no.', 'Rank', 'Name', 'Unit', 'Checked by'],
            'rows' => $scans->map(fn (Scan $s) => [
                $s->created_at->format('Y-m-d H:i:s'), Scan::RESULTS[$s->result] ?? $s->result, implode(' ', str_split((string) $s->uid, 2)),
                ...($s->personnel ? self::person($s->personnel) : ['', '', '', '']), $s->user?->name,
            ])->all(),
            'summary' => ['Scans' => $scans->count()] + collect(Scan::RESULTS)
                ->mapWithKeys(fn ($label, $key) => [$label => $scans->where('result', $key)->count()])->filter()->all(),
            'note' => $unit ? 'Unknown cards have no unit and are left out when a unit is chosen.' : null,
        ];
    }

    private function reportAttendanceUnit(Carbon $from, Carbon $to, ?string $unit): array
    {
        return $this->attendance($from, $to, $unit, byUnit: true);
    }

    private function reportAttendancePerson(Carbon $from, Carbon $to, ?string $unit): array
    {
        return $this->attendance($from, $to, $unit, byUnit: false);
    }

    private function attendance(Carbon $from, Carbon $to, ?string $unit, bool $byUnit): array
    {
        $note = null;
        if ($from->diffInDays($to) >= self::MAX_ATTENDANCE_DAYS) {
            $to = $from->copy()->addDays(self::MAX_ATTENDANCE_DAYS - 1);
            $note = 'Attendance reports cover at most '.self::MAX_ATTENDANCE_DAYS.' days. The range was shortened to end on '.$to->format('d M Y').'.';
        }
        $people = Personnel::with('schedule')->where('status', 'active')
            ->when($unit, fn ($q) => $q->where('unit', $unit))->orderBy('unit')->orderBy('last_name')->orderBy('first_name')->get();
        $days = DailyAttendance::compute($people, $from, $to);
        $refused = AttendanceLog::where('status', 'rejected')->whereNotNull('personnel_id')
            ->whereBetween('logged_at', [$from, $to->copy()->endOfDay()])->selectRaw('personnel_id, count(*) n')->groupBy('personnel_id')->pluck('n', 'personnel_id');

        $tally = fn (array $rows) => [
            'present' => count(array_filter($rows, fn ($r) => in_array($r['status'], ['present', 'on_duty', 'no_out'], true))),
            'absent' => count(array_filter($rows, fn ($r) => $r['status'] === 'absent')),
            'late' => count(array_filter($rows, fn ($r) => $r['late'] > 0)),
            'late_min' => array_sum(array_column($rows, 'late')),
            'under_min' => array_sum(array_column($rows, 'undertime')),
            'no_out' => count(array_filter($rows, fn ($r) => $r['status'] === 'no_out')),
        ];
        $m = fn (int $min) => DailyAttendance::minutes($min);

        if ($byUnit) {
            $rows = $people->groupBy('unit')->map(function ($group, $unitName) use ($days, $tally, $m, $refused) {
                $t = $tally(array_merge(...$group->map(fn ($p) => array_values($days[$p->id]))->all()));

                return [$unitName, $group->count(), $group->whereNull('schedule_id')->count(), $t['present'], $t['absent'], $t['late'], $m($t['late_min']), $m($t['under_min']), $t['no_out'],
                    $group->sum(fn ($p) => $refused[$p->id] ?? 0)];
            })->values()->all();
            $columns = ['Unit', 'Personnel', 'No schedule', 'Days present', 'Days absent', 'Times late', 'Late (h:mm)', 'Undertime (h:mm)', 'No OUT', 'Refused taps'];
        } else {
            $rows = $people->map(function ($p) use ($days, $tally, $m, $refused) {
                $t = $tally(array_values($days[$p->id]));

                return [...self::person($p), $p->schedule?->name ?? 'None', $t['present'], $t['absent'], $t['late'], $m($t['late_min']), $m($t['under_min']), $t['no_out'], $refused[$p->id] ?? 0];
            })->all();
            $columns = ['Service no.', 'Rank', 'Name', 'Unit', 'Schedule', 'Days present', 'Days absent', 'Times late', 'Late (h:mm)', 'Undertime (h:mm)', 'No OUT', 'Refused taps'];
        }

        $all = $tally(array_merge([], ...array_map('array_values', array_values($days))));

        return [
            'period' => self::period($from, $to),
            'columns' => $columns,
            'rows' => $rows,
            'summary' => [
                'Personnel' => $people->count(),
                'Days present' => $all['present'],
                'Days absent' => $all['absent'],
                'Times late' => $all['late'],
            ],
            'note' => $note ?? 'Present includes days still on duty and days with no OUT. Only approved corrections count. Personnel with no schedule show no absences.',
        ];
    }
}
