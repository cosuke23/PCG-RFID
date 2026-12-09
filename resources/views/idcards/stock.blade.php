@extends('layout')
@section('title', 'Card stock')
@section('content')
@include('idcards._tabs')
<h1>Blank card stock</h1>

<div class="stock-figures">
    <div @class(['stock-big', 'low' => $isLow])>
        <span>{{ $onHand }}</span>
        blank cards on hand
        @if ($isLow)<strong>Reorder: at or below {{ $reorderLevel }}</strong>@endif
    </div>
    <table class="stock-sum">
        <tr><td>Received (deliveries)</td><td>{{ $received }}</td></tr>
        <tr><td>Adjustments</td><td>{{ $adjusted > 0 ? '+'.$adjusted : $adjusted }}</td></tr>
        <tr><td>Printed, good</td><td>{{ $printed ? "−$printed" : 0 }}</td></tr>
        <tr><td>Printed, spoiled</td><td>{{ $spoiled ? "−$spoiled" : 0 }}</td></tr>
        <tr class="total"><td>On hand</td><td>{{ $onHand }}</td></tr>
    </table>
    <p class="muted">This month: {{ $usedThisMonth }} card(s) used, {{ $spoiledThisMonth }} spoiled.<br>
        Cards used are counted from the print log. Each printed front uses one blank card, including spoiled ones.<br>
        Reorder level is set by <code>CARD_REORDER_LEVEL</code> in <code>.env</code>.</p>
</div>
@if ($onHand < 0)
    <p class="error">More cards were printed than were recorded as received. Record the deliveries, or do a physical count and enter an adjustment.</p>
@endif

<form method="post" action="{{ route('stock.store') }}" class="card form">
    @csrf
    <fieldset class="grid">
        <legend>Record stock</legend>
        <label>Type
            <select name="type">
                <option value="delivery" @selected(old('type') === 'delivery')>Delivery (cards received)</option>
                <option value="adjustment" @selected(old('type') === 'adjustment')>Adjustment (count correction, damaged, lost)</option>
            </select>
        </label>
        <label>Quantity <input type="number" name="quantity" value="{{ old('quantity') }}" required>
            <small>Adjustments: negative to remove cards, e.g. −3.</small>
        </label>
        <label>Date <input type="date" name="moved_on" value="{{ old('moved_on', today()->toDateString()) }}" max="{{ today()->toDateString() }}" required></label>
        <label>Supplier <input name="supplier" value="{{ old('supplier') }}" maxlength="150"></label>
        <label>Delivery receipt / PO no. <input name="reference" value="{{ old('reference') }}" maxlength="100"></label>
        <label>Unit cost (₱) <input type="number" name="unit_cost" value="{{ old('unit_cost') }}" min="0" step="0.01"></label>
        <label>Note <input name="note" value="{{ old('note') }}" maxlength="200" placeholder="Required for adjustments"></label>
    </fieldset>
    <div class="actions"><button class="btn">Save</button></div>
</form>

<h2>Stock history</h2>
<table>
    <thead><tr><th>Date</th><th>Type</th><th>Quantity</th><th>Supplier</th><th>Reference</th><th>Unit cost</th><th>Note</th><th>By</th></tr></thead>
    <tbody>
    @forelse ($movements as $m)
        <tr>
            <td class="nowrap">{{ $m->moved_on->format('Y-m-d') }}</td>
            <td>{{ ucfirst($m->type) }}</td>
            <td>{{ $m->quantity > 0 ? '+'.$m->quantity : $m->quantity }}</td>
            <td>{{ $m->supplier }}</td>
            <td>{{ $m->reference }}</td>
            <td>{{ $m->unit_cost !== null ? '₱'.number_format($m->unit_cost, 2) : '' }}</td>
            <td>{{ $m->note }}</td>
            <td>{{ $m->user?->name }}</td>
        </tr>
    @empty
        <tr><td colspan="8" class="muted">No stock recorded yet. Enter the first delivery above.</td></tr>
    @endforelse
    </tbody>
</table>
{{ $movements->links('pagination') }}
@endsection
