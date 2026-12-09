@extends('layout')
@section('title', 'Users')
@section('content')
<div class="page-head">
    <h1>Users</h1>
    <a href="{{ route('users.create') }}" class="btn">Add user</a>
</div>
<table>
    <thead><tr><th>Name</th><th>Email</th><th>Role</th><th>Status</th><th></th></tr></thead>
    <tbody>
    @foreach ($users as $user)
        <tr>
            <td>{{ $user->name }}</td>
            <td>{{ $user->email }}</td>
            <td>{{ $user->roleLabel() }}</td>
            <td>{!! $user->is_active ? '<span class="tag ok">Active</span>' : '<span class="tag off">Disabled</span>' !!}</td>
            <td><a href="{{ route('users.edit', $user) }}">Edit</a></td>
        </tr>
    @endforeach
    </tbody>
</table>
@endsection
