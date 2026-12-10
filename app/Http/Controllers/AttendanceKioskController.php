<?php

namespace App\Http\Controllers;

use App\Models\AttendanceLog;
use App\Models\Card;
use App\Models\Scan;
use App\Models\Station;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Module 9: full-screen tap station. Time always comes from the server clock. */
class AttendanceKioskController extends Controller
{
    public function show(Request $request)
    {
        return view('attendance.kiosk', [
            'bridgeUrl' => config('services.reader_bridge.url'),
            'station' => Station::fromRequest($request),
        ]);
    }

    public function tap(Request $request)
    {
        $data = $request->validate([
            'uid' => ['required', 'string', 'max:64'],
            'mode' => ['required', Rule::in(['auto', 'in', 'out'])],
            'station' => ['nullable', 'string', 'max:50'],
        ]);
        // An enrolled station's name and mode come from the server, not from the browser.
        $station = Station::forScan($request);
        $uid = Card::normalizeUid($data['uid']);
        if (! $uid) {
            return response()->json(['message' => 'That is not a card UID. Tap the card again.'], 422);
        }

        [$outcome, $log, $card] = AttendanceLog::tap(
            $uid, $station?->mode ?? $data['mode'], $station?->name ?? $data['station'] ?? null,
            $request->user()->id, stationId: $station?->id,
        );
        $person = $card?->personnel;

        $message = match ($outcome) {
            'ok' => $log->type === 'in' ? 'Time IN recorded' : 'Time OUT recorded',
            'duplicate' => 'Already recorded '.strtoupper($log->type).' at '.$log->logged_at->format('H:i').'. Not recorded again.',
            'rejected' => Scan::evaluate($card)[1],
        };

        return response()->json([
            'outcome' => $outcome,
            'type' => $log->type,
            'label' => $outcome === 'rejected' ? Scan::RESULTS[$log->rejected_reason] : strtoupper($log->type),
            'message' => $message,
            'time' => $log->logged_at->format('H:i:s'),
            'person' => $person ? [
                'name' => $person->fullName(),
                'rank' => $person->rank,
                'service_number' => $person->service_number,
                'unit' => $person->unit,
                'photo' => $person->photo_path ? route('personnel.file', [$person, 'photo']) : null,
            ] : null,
        ]);
    }
}
