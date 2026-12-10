@extends('layout')
@section('title', 'Log in')
@section('content')
<div class="login">
    @php($seal = file_exists(public_path('img/pcg-seal.png')) ? asset('img/pcg-seal.png') : null)
    <div class="login-brand">
        @if ($seal)<img src="{{ $seal }}" alt="">@endif
        <p class="org">Philippine Coast Guard</p>
        <h1>RFID ID System</h1>
    </div>
    <form method="post" action="{{ url('login') }}" class="card">
        @csrf
        <label>Email
            <input type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username">
        </label>
        <label>Password
            <input type="password" name="password" required autocomplete="current-password">
        </label>
        <button class="btn">Log in</button>
    </form>
    <p class="muted small" style="text-align:center">Authorized users only. Every login and change is recorded.</p>
</div>
@endsection
