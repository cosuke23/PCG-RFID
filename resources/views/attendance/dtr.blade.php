<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>DTR {{ $person->fullName() }} {{ $month->format('F Y') }}</title>
    <link rel="stylesheet" href="{{ \App\Support\Asset::url('css/dtr.css') }}">
</head>
<body>
@php($M = fn ($m) => [$m ? intdiv($m, 60) : '', $m ? $m % 60 : ''])
<div class="toolbar no-print">
    <a href="{{ route('attendance.daily') }}">‹ Attendance</a>
    <form method="get">
        <input type="month" name="month" value="{{ $month->format('Y-m') }}" aria-label="Month">
        <button>Show</button>
    </form>
    <button onclick="window.print()">Print</button>
    <span class="muted">Prints on A4 or long bond paper. Times come from card taps and approved corrections.</span>
</div>

<div class="dtr">
    <div class="form-no">Civil Service Form No. 48</div>
    <h1>DAILY TIME RECORD</h1>
    <div class="name">{{ mb_strtoupper($person->rank.' '.$person->fullName()) }}</div>
    <div class="caption">(Name)</div>
    <p class="meta">
        For the month of <b>{{ $month->format('F Y') }}</b><br>
        Official hours: {{ $person->schedule ? $person->schedule->start_time.'–'.$person->schedule->end_time.' ('.$person->schedule->name.')' : 'No schedule assigned' }}<br>
        Service no. {{ $person->service_number }} · {{ $person->unit }}
    </p>

    <table>
        <thead>
            <tr><th rowspan="2">Day</th><th colspan="2">A.M.</th><th colspan="2">P.M.</th><th colspan="2">Undertime</th></tr>
            <tr><th>Arrival</th><th>Departure</th><th>Arrival</th><th>Departure</th><th>Hours</th><th>Min.</th></tr>
        </thead>
        <tbody>
        @foreach ($rows as $date => $r)
            @php([$h, $m] = $M($r['late'] + $r['undertime']))
            @php($remark = in_array($r['status'], ['absent', 'holiday', 'rest', 'no_out'], true) ? \App\Support\DailyAttendance::LABELS[$r['status']] : null)
            <tr @class(['weekend' => \Illuminate\Support\Carbon::parse($date)->isWeekend()])>
                <td>{{ (int) substr($date, 8) }}</td>
                @if ($remark && ! $r['in'])
                    <td colspan="4" class="remark">{{ $r['holiday'] ?: $remark }}</td>
                @else
                    <td>{{ $r['in'] && $r['in']->hour < 12 ? $r['in']->format('H:i') : '' }}</td>
                    <td></td>
                    <td>{{ $r['in'] && $r['in']->hour >= 12 ? $r['in']->format('H:i') : '' }}</td>
                    <td>{{ $r['out']?->format('H:i') }}{{ $r['status'] === 'no_out' ? 'No OUT' : '' }}</td>
                @endif
                <td>{{ $h }}</td>
                <td>{{ $m }}</td>
            </tr>
        @endforeach
        @php([$th, $tm] = $M($totalLate + $totalUndertime))
        <tr class="total"><td colspan="5">TOTAL</td><td>{{ $th }}</td><td>{{ $tm }}</td></tr>
        </tbody>
    </table>

    <p class="certify">
        I certify on my honor that the above is a true and correct report of the hours of work performed,
        record of which was made daily at the time of arrival and departure from office.
    </p>
    <div class="sign">{{ mb_strtoupper($person->fullName()) }}</div>
    <p class="verified">Verified as to the prescribed office hours:</p>
    <div class="sign">In Charge</div>
</div>
</body>
</html>
