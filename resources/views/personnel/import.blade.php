@extends('layout')
@section('title', 'Import personnel')
@section('content')
<h1>Import personnel from CSV</h1>

@if (session('rowErrors'))
    <div class="errors" role="alert">
        <ul>@foreach (session('rowErrors') as $error)<li>{{ $error }}</li>@endforeach</ul>
    </div>
@endif

<div class="card">
    <ol>
        <li><a href="{{ route('personnel.import.template') }}">Download the CSV template</a> and fill it in with Excel. Keep the first row (column names).</li>
        <li>Required columns: <code>service_number</code>, <code>rank</code>, <code>last_name</code>, <code>first_name</code>, <code>unit</code>.</li>
        <li>In Excel, choose <b>File › Save As › CSV UTF-8</b>.</li>
        <li>Upload the file. If any row has an error, nothing is imported and the errors are listed by row.</li>
    </ol>
    <p class="muted">Photos and signatures are not imported. Add them on each person's Edit page.</p>

    <form method="post" action="{{ route('personnel.import.store') }}" enctype="multipart/form-data" class="form">
        @csrf
        <label>CSV file <input type="file" name="file" accept=".csv,text/csv" required></label>
        <div class="actions">
            <button class="btn">Import</button>
            <a href="{{ route('personnel.index') }}">Cancel</a>
        </div>
    </form>
</div>
<p class="muted">All columns: {{ implode(', ', $columns) }}</p>
@endsection
