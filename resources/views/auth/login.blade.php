@extends('layout')
@section('title', 'Log in')
@section('content')
<div class="login">
    <h1>PCG RFID ID System</h1>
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
</div>
@endsection
