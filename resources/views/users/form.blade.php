@extends('layout')
@section('title', $user->exists ? 'Edit user' : 'Add user')
@section('content')
<h1>{{ $user->exists ? 'Edit user' : 'Add user' }}</h1>
<form method="post" action="{{ $user->exists ? route('users.update', $user) : route('users.store') }}" class="card form">
    @csrf
    @if ($user->exists) @method('put') @endif
    @php($self = $user->is(auth()->user()))

    <label>Full name
        <input name="name" value="{{ old('name', $user->name) }}" required maxlength="100">
    </label>
    <label>Email (used to log in)
        <input type="email" name="email" value="{{ old('email', $user->email) }}" required maxlength="150">
    </label>
    <label>Role
        <select name="role" @disabled($self)>
            @foreach (\App\Models\User::ROLES as $value => $label)
                <option value="{{ $value }}" @selected(old('role', $user->role) === $value)>{{ $label }}</option>
            @endforeach
        </select>
        @if ($self)<input type="hidden" name="role" value="admin"><small>You cannot change your own role.</small>@endif
    </label>
    <label class="check">
        <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $user->is_active)) @disabled($self)>
        Account active
        @if ($self)<input type="hidden" name="is_active" value="1">@endif
    </label>
    <fieldset>
        <legend>{{ $user->exists ? 'New password (leave blank to keep the current one)' : 'Password' }}</legend>
        <label>Password <input type="password" name="password" minlength="8" autocomplete="new-password" @required(! $user->exists)></label>
        <label>Confirm password <input type="password" name="password_confirmation" autocomplete="new-password"></label>
    </fieldset>
    <div class="actions">
        <button class="btn">Save</button>
        <a href="{{ route('users.index') }}">Cancel</a>
    </div>
</form>
<p class="muted">Roles: <b>Admin</b> manages users, deletes records and reads the audit log. <b>ID Officer</b> adds and edits personnel. <b>Verifier</b> and <b>Viewer</b> can only view.</p>
@endsection
