<?php

namespace App\Http\Controllers;

use App\Models\AttendanceLog;
use App\Models\Card;
use App\Models\CardPrint;
use App\Models\Personnel;
use App\Models\Scan;
use App\Models\Station;
use App\Models\StockMovement;

/**
 * Admin / ID Officer overview. Every figure is a count of real rows; nothing is estimated.
 * Card checks (scans) and attendance taps are shown separately: a check is not attendance.
 */
class DashboardController extends Controller
{
    /** Cards expiring within this many days are flagged. */
    const EXPIRING_DAYS = 30;

    public function __invoke()
    {
        $today = today();
        $tomorrow = $today->copy()->addDay();

        $activePersonnel = Personnel::where('status', 'active');
        $activeCards = Card::where('status', 'active');

        $stations = Station::where('is_active', true)->orderBy('name')->get();
        $hasStock = StockMovement::exists();
        $onHand = $hasStock ? StockMovement::onHand() : null;

        $taps = AttendanceLog::whereBetween('logged_at', [$today, $tomorrow]);
        $checks = Scan::whereBetween('created_at', [$today, $tomorrow]);

        return view('dashboard', [
            'personnel' => [
                'active' => (clone $activePersonnel)->count(),
                'inactive' => Personnel::where('status', '!=', 'active')->count(),
                'withoutCard' => (clone $activePersonnel)->whereDoesntHave('cards', fn ($q) => $q->where('status', 'active'))->count(),
            ],
            'cards' => [
                'valid' => (clone $activeCards)->where(fn ($q) => $q->whereNull('valid_until')->orWhere('valid_until', '>=', $today))->count(),
                'expired' => (clone $activeCards)->where('valid_until', '<', $today)->count(),
                'expiring' => (clone $activeCards)->whereBetween('valid_until', [$today, $today->copy()->addDays(self::EXPIRING_DAYS)])->count(),
                'notReleased' => (clone $activeCards)->whereNull('released_at')->count(),
                'revoked' => Card::where('status', '!=', 'active')->count(),
            ],
            'today' => [
                'present' => (clone $taps)->counted()->where('type', 'in')->distinct()->count('personnel_id'),
                'taps' => (clone $taps)->where('status', 'ok')->count(),
                'refused' => (clone $taps)->where('status', 'rejected')->count(),
                'checks' => (clone $checks)->count(),
                'failedChecks' => (clone $checks)->where('result', '!=', 'valid')->count(),
            ],
            'pendingCorrections' => AttendanceLog::where('status', 'pending')->count(),
            'stations' => $stations,
            'stationsOnline' => $stations->filter->isOnline()->count(),
            'readersDown' => $stations->filter(fn ($s) => $s->isOnline() && $s->reader_ok === false)->count(),
            'stock' => $hasStock ? ['onHand' => $onHand, 'low' => StockMovement::isLow($onHand)] : null,
            'printsToday' => CardPrint::whereBetween('created_at', [$today, $tomorrow])->count(),
            'attempts' => $this->recentAttempts(),
            'recentTaps' => AttendanceLog::with('personnel')->where('status', 'ok')->latest('logged_at')->latest('id')->limit(8)->get(),
            'expiringDays' => self::EXPIRING_DAYS,
        ]);
    }

    /** Latest refused taps and failed card checks, newest first. */
    private function recentAttempts()
    {
        $checks = Scan::with(['personnel', 'station'])->where('result', '!=', 'valid')->latest('id')->limit(8)->get()
            ->map(fn (Scan $s) => [
                'at' => $s->created_at, 'kind' => 'Card check', 'result' => $s->result, 'label' => $s->label(),
                'person' => $s->personnel, 'uid' => $s->uid, 'station' => $s->station?->name,
            ]);

        $taps = AttendanceLog::with('personnel')->where('status', 'rejected')->latest('logged_at')->latest('id')->limit(8)->get()
            ->map(fn (AttendanceLog $l) => [
                'at' => $l->logged_at, 'kind' => 'Attendance tap', 'result' => $l->rejected_reason,
                'label' => Scan::RESULTS[$l->rejected_reason] ?? strtoupper((string) $l->rejected_reason),
                'person' => $l->personnel, 'uid' => $l->uid, 'station' => $l->station,
            ]);

        return $checks->concat($taps)->sortByDesc('at')->take(8)->values();
    }
}
