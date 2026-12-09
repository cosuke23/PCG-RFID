<?php

namespace App\Http\Controllers;

use App\Models\AttendanceLog;
use App\Models\Personnel;
use App\Support\DailyAttendance;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/** Module 9 reports: daily list, CSV export, monthly Daily Time Record, manual corrections. */
class AttendanceController extends Controller
{
    public function daily(Request $request)
    {
        [$date, $people, $rows] = $this->dailyData($request);

        $counts = collect($rows)->map(fn ($r) => $r[$date->toDateString()])
            ->reduce(function ($c, $row) {
                $c[$row['status']] = ($c[$row['status']] ?? 0) + 1;
                $c['late'] += $row['late'] > 0 ? 1 : 0;

                return $c;
            }, ['late' => 0]);

        return view('attendance.daily', [
            'date' => $date, 'people' => $people, 'rows' => $rows, 'counts' => $counts,
            'units' => Personnel::units(),
            'rejected' => AttendanceLog::with('personnel')->where('status', 'rejected')->whereDate('logged_at', $date)->latest('logged_at')->get(),
        ]);
    }

    public function export(Request $request)
    {
        [$date, $people, $rows] = $this->dailyData($request);
        $key = $date->toDateString();

        $out = fopen('php://temp', 'r+');
        fwrite($out, "\u{FEFF}"); // so Excel reads names with ñ correctly
        fputcsv($out, ['Date', 'Service number', 'Rank', 'Name', 'Unit', 'Schedule', 'IN', 'OUT', 'Late (min)', 'Undertime (min)', 'Status'], ',', '"', '');
        foreach ($people as $p) {
            $r = $rows[$p->id][$key];
            fputcsv($out, [
                $key, $p->service_number, $p->rank, $p->fullName(), $p->unit, $p->schedule?->name,
                $r['in']?->format('H:i'), $r['out']?->format('Y-m-d') === $key ? $r['out']?->format('H:i') : $r['out']?->format('Y-m-d H:i'),
                $r['late'] ?: '', $r['undertime'] ?: '', DailyAttendance::LABELS[$r['status']],
            ], ',', '"', '');
        }
        rewind($out);

        return response(stream_get_contents($out), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"attendance_{$key}.csv\"",
        ]);
    }

    /** Monthly Daily Time Record for one person, laid out like CS Form No. 48. */
    public function dtr(Request $request, Personnel $personnel)
    {
        $month = Carbon::createFromFormat('Y-m', $request->query('month', now()->format('Y-m')))->startOfMonth();
        $personnel->load('schedule');
        $rows = DailyAttendance::compute(collect([$personnel]), $month, $month->copy()->endOfMonth())[$personnel->id];

        return view('attendance.dtr', [
            'person' => $personnel, 'month' => $month, 'rows' => $rows,
            'totalLate' => array_sum(array_column($rows, 'late')),
            'totalUndertime' => array_sum(array_column($rows, 'undertime')),
        ]);
    }

    public function corrections(Request $request)
    {
        return view('attendance.corrections', [
            'pending' => AttendanceLog::with(['personnel', 'recordedBy'])->where('status', 'pending')->oldest('id')->get(),
            'decided' => AttendanceLog::with(['personnel', 'recordedBy', 'decidedBy'])->where('source', 'manual')
                ->whereIn('status', ['approved', 'denied'])->latest('decided_at')->limit(50)->get(),
        ]);
    }

    /** Manual IN/OUT for a missed tap. Counts only after an admin other than the person who entered it approves. */
    public function storeCorrection(Request $request)
    {
        $data = $request->validate([
            'service_number' => ['required', 'string', Rule::exists('personnel', 'service_number')->whereNull('deleted_at')],
            'duty_date' => ['required', 'date', 'before_or_equal:today'],
            'type' => ['required', Rule::in(['in', 'out'])],
            'logged_at' => ['required', 'date', 'before_or_equal:now'],
            'reason' => ['required', 'string', 'max:200'],
        ], ['service_number.exists' => 'No personnel with that service number.']);

        // The time must fall on the duty date or the morning after (night shift).
        $dutyStart = Carbon::parse($data['duty_date'])->startOfDay();
        if (! Carbon::parse($data['logged_at'])->betweenIncluded($dutyStart, $dutyStart->copy()->addDays(2)->subSecond())) {
            return back()->withInput()->withErrors(['logged_at' => 'The time must be on the duty date or the next day.']);
        }

        AttendanceLog::create([
            'personnel_id' => Personnel::where('service_number', $data['service_number'])->value('id'),
            'type' => $data['type'],
            'duty_date' => $data['duty_date'],
            'logged_at' => $data['logged_at'],
            'status' => 'pending',
            'source' => 'manual',
            'reason' => $data['reason'],
            'recorded_by' => $request->user()->id,
        ]);

        return back()->with('status', 'Correction saved. It counts after an administrator approves it.');
    }

    public function decide(Request $request, AttendanceLog $log)
    {
        $data = $request->validate(['decision' => ['required', Rule::in(['approved', 'denied'])]]);
        abort_if($log->status !== 'pending', 422, 'This correction was already decided.');
        abort_if($log->recorded_by === $request->user()->id, 403, 'Another administrator must approve a correction you entered.');

        $log->update(['status' => $data['decision'], 'decided_by' => $request->user()->id, 'decided_at' => now()]);

        return back()->with('status', 'Correction '.$data['decision'].'.');
    }

    private function dailyData(Request $request): array
    {
        $date = Carbon::parse($request->query('date', today()->toDateString()))->startOfDay();
        $people = Personnel::with('schedule')
            ->where('status', 'active')
            ->when($request->filled('unit'), fn ($q) => $q->where('unit', $request->query('unit')))
            ->orderBy('unit')->orderBy('last_name')->orderBy('first_name')
            ->get();

        return [$date, $people, DailyAttendance::compute($people, $date, $date->copy())];
    }
}
