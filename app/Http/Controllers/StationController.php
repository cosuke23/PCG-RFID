<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Station;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Reader stations: register PCs with card readers, enrol them, and see whether they are online. */
class StationController extends Controller
{
    public function index(Request $request)
    {
        return view('stations.index', [
            'stations' => Station::with('enrolledBy')->orderBy('name')->get(),
            'thisPc' => Station::fromRequest($request),
            'required' => config('services.stations.required'),
        ]);
    }

    public function create()
    {
        return view('stations.form', ['station' => new Station(['mode' => 'auto', 'is_active' => true])]);
    }

    public function store(Request $request)
    {
        $station = Station::create($this->validated($request, new Station));

        return redirect()->route('stations.index')->with('status', "Station \"{$station->name}\" added. Open this page on that PC and click Enrol this PC.");
    }

    public function edit(Station $station)
    {
        return view('stations.form', ['station' => $station]);
    }

    public function update(Request $request, Station $station)
    {
        $station->update($this->validated($request, $station));

        return redirect()->route('stations.index')->with('status', 'Station updated.');
    }

    /** Must be done in the browser of the station PC itself: the secret is stored in its cookie. */
    public function enrol(Request $request, Station $station)
    {
        abort_unless($station->is_active, 422, 'Turn the station on before enrolling a PC.');
        $cookie = $station->enrol($request->user());
        AuditLog::record('station_enrolled', $station, ['ip' => $request->ip()]);

        return redirect()->route('stations.index')->withCookie($cookie)
            ->with('status', "This PC is now enrolled as \"{$station->name}\". Any PC enrolled before as this station no longer works.");
    }

    public function unenrol(Station $station)
    {
        $station->unenrol();
        AuditLog::record('station_unenrolled', $station);

        return redirect()->route('stations.index')->with('status', "\"{$station->name}\" no longer has an enrolled PC.");
    }

    /** Called every minute by the Verify and kiosk pages with the card reader's state. */
    public function heartbeat(Request $request)
    {
        $data = $request->validate([
            'reader_ok' => ['required', 'boolean'],
            'reader_name' => ['nullable', 'string', 'max:100'],
        ]);

        $station = Station::fromRequest($request);
        $station?->touchSeen($request, ['reader_ok' => $data['reader_ok'], 'reader_name' => $data['reader_name'] ?? null]);

        return response()->noContent();
    }

    private function validated(Request $request, Station $station): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:50', Rule::unique('stations')->ignore($station->id)],
            'location' => ['nullable', 'string', 'max:150'],
            'mode' => ['required', Rule::in(array_keys(Station::MODES))],
        ]);
        $data['is_active'] = $request->boolean('is_active');

        return $data;
    }
}
