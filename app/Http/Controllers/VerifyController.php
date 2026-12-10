<?php

namespace App\Http\Controllers;

use App\Models\Card;
use App\Models\Scan;
use App\Models\Station;
use Illuminate\Http\Request;

/** Module 6: tap a card, see who it belongs to and whether the ID is good. Every check is logged. */
class VerifyController extends Controller
{
    public function show(Request $request)
    {
        return view('verify.index', [
            'bridgeUrl' => config('services.reader_bridge.url'),
            'station' => Station::fromRequest($request),
            'recent' => Scan::with('personnel')->where('user_id', $request->user()->id)->latest('id')->limit(10)->get(),
        ]);
    }

    public function check(Request $request)
    {
        $request->validate(['uid' => ['required', 'string', 'max:64']]);
        $station = Station::forScan($request);
        $uid = Card::normalizeUid($request->input('uid'));
        if (! $uid) {
            return response()->json(['message' => 'That is not a card UID. Tap the card again.'], 422);
        }

        $card = Card::with('personnel')->where('uid', $uid)->first();
        [$result, $note, $validUntil] = Scan::evaluate($card);
        $person = $card?->personnel;

        $scan = Scan::create([
            'uid' => $uid,
            'card_id' => $card?->id,
            'personnel_id' => $person?->id,
            'result' => $result,
            'user_id' => $request->user()->id,
            'station_id' => $station?->id,
        ]);

        return response()->json([
            'result' => $result,
            'label' => $scan->label(),
            'note' => $note,
            'uid' => implode(' ', str_split($uid, 2)),
            'time' => $scan->created_at->format('H:i:s'),
            'valid_until' => $validUntil?->format('d M Y'),
            'person' => $person ? [
                'name' => $person->fullName(),
                'rank' => $person->rank,
                'service_number' => $person->service_number,
                'unit' => $person->unit,
                'photo' => $person->photo_path ? route('personnel.file', [$person, 'photo']) : null,
            ] : null,
        ]);
    }

    public function log(Request $request)
    {
        $scans = Scan::with(['personnel', 'user', 'station'])
            ->when($request->filled('result'), fn ($q) => $q->where('result', $request->query('result')))
            ->when($request->filled('station'), fn ($q) => $q->where('station_id', $request->query('station')))
            ->when($request->filled('date'), fn ($q) => $q->whereDate('created_at', $request->query('date')))
            ->latest('id')
            ->paginate(50)
            ->withQueryString();

        return view('verify.log', ['scans' => $scans, 'stations' => Station::orderBy('name')->get(['id', 'name'])]);
    }
}
