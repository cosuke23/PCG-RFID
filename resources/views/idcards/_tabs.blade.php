<nav class="tabs">
    <a href="{{ route('idcards.expiring') }}" @class(['active' => request()->routeIs('idcards.expiring')])>Expiring IDs</a>
    <a href="{{ route('idcards.index') }}" @class(['active' => request()->routeIs('idcards.index')])>Print log</a>
    <a href="{{ route('stock.index') }}" @class(['active' => request()->routeIs('stock.*')])>Card stock @if (\App\Models\StockMovement::exists() && \App\Models\StockMovement::isLow())<span class="tag status-absent">Low</span>@endif</a>
</nav>
