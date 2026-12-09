<?php

namespace App\Http\Controllers;

use App\Models\CardPrint;
use App\Models\StockMovement;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Module 2: blank PVC card stock. Usage comes from the print log, so officers only enter deliveries and counts. */
class StockController extends Controller
{
    public function index()
    {
        $onHand = StockMovement::onHand();
        $month = now()->startOfMonth();

        return view('idcards.stock', [
            'onHand' => $onHand,
            'isLow' => StockMovement::isLow($onHand),
            'reorderLevel' => config('app.card_reorder_level'),
            'received' => (int) StockMovement::where('type', 'delivery')->sum('quantity'),
            'adjusted' => (int) StockMovement::where('type', 'adjustment')->sum('quantity'),
            'printed' => CardPrint::whereNull('spoiled_at')->count(),
            'spoiled' => CardPrint::whereNotNull('spoiled_at')->count(),
            'usedThisMonth' => CardPrint::where('created_at', '>=', $month)->count(),
            'spoiledThisMonth' => CardPrint::where('spoiled_at', '>=', $month)->count(),
            'movements' => StockMovement::with('user')->latest('moved_on')->latest('id')->paginate(25),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(['delivery', 'adjustment'])],
            'quantity' => ['required', 'integer', 'not_in:0', 'between:-10000,10000'],
            'moved_on' => ['required', 'date', 'before_or_equal:today'],
            'supplier' => ['nullable', 'string', 'max:150'],
            'reference' => ['nullable', 'string', 'max:100'],
            'unit_cost' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'note' => ['nullable', 'string', 'max:200', 'required_if:type,adjustment'],
        ], ['note.required_if' => 'Give a reason for the adjustment (e.g. physical count, damaged in storage).']);

        if ($data['type'] === 'delivery' && $data['quantity'] < 0) {
            return back()->withInput()->withErrors(['quantity' => 'A delivery adds cards. Use an adjustment to remove cards.']);
        }

        StockMovement::create($data + ['user_id' => $request->user()->id]);

        return back()->with('status', $data['type'] === 'delivery' ? 'Delivery recorded.' : 'Adjustment recorded.');
    }
}
