<?php

namespace App\Http\Controllers;

use App\Models\Card;
use App\Models\CardPrint;
use App\Models\Personnel;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class IdCardController extends Controller
{
    // ponytail: assumed 3-year validity. Confirm the PCG rule; officers can still change dates per batch.
    const VALIDITY_YEARS = 3;

    const MAX_BATCH = 50;

    /** Print preview: one card face per page at true CR80 size. */
    public function print(Request $request)
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'max:'.self::MAX_BATCH],
            'ids.*' => ['integer'],
            'issued_on' => ['nullable', 'date'],
            'valid_until' => ['nullable', 'date'],
        ], ['ids.required' => 'Select at least one person to print.']);

        $issuedOn = Carbon::parse($data['issued_on'] ?? today());
        $validUntil = Carbon::parse($data['valid_until'] ?? $issuedOn->copy()->addYears(self::VALIDITY_YEARS));
        if ($validUntil->lte($issuedOn)) {
            return back()->withErrors(['valid_until' => 'Valid until must be after the issue date.']);
        }

        return view('idcards.print', [
            'people' => Personnel::whereIn('id', $data['ids'])->orderBy('last_name')->orderBy('first_name')->get(),
            'issuedOn' => $issuedOn,
            'validUntil' => $validUntil,
            'stock' => \App\Models\StockMovement::exists() ? \App\Models\StockMovement::onHand() : null,
            'seal' => file_exists(public_path('img/pcg-seal.png')) ? asset('img/pcg-seal.png') : null,
        ]);
    }

    /** Called by the print page after the officer confirms the fronts printed correctly. */
    public function log(Request $request)
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'max:'.self::MAX_BATCH],
            'ids.*' => ['integer', 'exists:personnel,id'],
            'issued_on' => ['required', 'date'],
            'valid_until' => ['required', 'date', 'after:issued_on'],
        ]);

        DB::transaction(function () use ($data, $request) {
            foreach (array_unique($data['ids']) as $id) {
                CardPrint::create([
                    'personnel_id' => $id,
                    'user_id' => $request->user()->id,
                    'issued_on' => $data['issued_on'],
                    'valid_until' => $data['valid_until'],
                ]);
            }
        });

        return response()->json(['logged' => count(array_unique($data['ids']))]);
    }

    /** Active cards that expire within the chosen window, or already expired. For planning renewals. */
    public function expiring(Request $request)
    {
        $days = in_array((int) $request->query('days'), [30, 60, 90], true) ? (int) $request->query('days') : 30;

        return view('idcards.expiring', [
            'days' => $days,
            'cards' => Card::with('personnel')
                ->where('status', 'active')
                ->whereNotNull('valid_until')
                ->whereDate('valid_until', '<=', today()->addDays($days))
                ->orderBy('valid_until')
                ->get(),
        ]);
    }

    public function index()
    {
        return view('idcards.index', [
            'prints' => CardPrint::with(['personnel', 'user'])->latest('id')->paginate(50),
            'spoiledCount' => CardPrint::whereNotNull('spoiled_at')->count(),
            'goodCount' => CardPrint::whereNull('spoiled_at')->count(),
        ]);
    }

    public function spoil(Request $request, CardPrint $print)
    {
        $data = $request->validate(['spoil_reason' => ['required', 'string', 'max:200']]);
        abort_if($print->spoiled_at, 422, 'This card is already marked spoiled.');

        $print->update(['spoiled_at' => now(), 'spoil_reason' => $data['spoil_reason']]);

        return back()->with('status', 'Card marked as spoiled.');
    }
}
