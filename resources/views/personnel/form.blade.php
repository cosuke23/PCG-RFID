@extends('layout')
@section('title', $person->exists ? 'Edit personnel' : 'Add personnel')
@section('content')
<h1>{{ $person->exists ? 'Edit personnel' : 'Add personnel' }}</h1>
<form method="post" enctype="multipart/form-data" class="card form"
      action="{{ $person->exists ? route('personnel.update', $person) : route('personnel.store') }}">
    @csrf
    @if ($person->exists) @method('put') @endif

    <fieldset class="grid">
        <legend>Identity</legend>
        <label>Service number *
            <input name="service_number" value="{{ old('service_number', $person->service_number) }}" required maxlength="30">
        </label>
        <label>Rank *
            <input name="rank" list="ranks" value="{{ old('rank', $person->rank) }}" required maxlength="50">
            <datalist id="ranks">@foreach (\App\Models\Personnel::RANKS as $rank)<option value="{{ $rank }}">@endforeach</datalist>
        </label>
        <label>Last name *
            <input name="last_name" value="{{ old('last_name', $person->last_name) }}" required maxlength="100">
        </label>
        <label>First name *
            <input name="first_name" value="{{ old('first_name', $person->first_name) }}" required maxlength="100">
        </label>
        <label>Middle name
            <input name="middle_name" value="{{ old('middle_name', $person->middle_name) }}" maxlength="100">
        </label>
        <label>Suffix
            <input name="suffix" value="{{ old('suffix', $person->suffix) }}" maxlength="10" placeholder="Jr., III">
        </label>
    </fieldset>

    <fieldset class="grid">
        <legend>Assignment</legend>
        <label>Unit *
            <input name="unit" list="units" value="{{ old('unit', $person->unit) }}" required maxlength="150">
            <datalist id="units">@foreach ($units as $unit)<option value="{{ $unit }}">@endforeach</datalist>
        </label>
        <label>District
            <input name="district" value="{{ old('district', $person->district) }}" maxlength="150">
        </label>
        <label>Station
            <input name="station" value="{{ old('station', $person->station) }}" maxlength="150">
        </label>
        <label>Designation
            <input name="designation" value="{{ old('designation', $person->designation) }}" maxlength="150">
        </label>
        <label>Status *
            <select name="status">
                @foreach (\App\Models\Personnel::STATUSES as $value => $label)
                    <option value="{{ $value }}" @selected(old('status', $person->status) === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <label>Duty schedule
            <select name="schedule_id">
                <option value="">None</option>
                @foreach (\App\Models\Schedule::orderBy('name')->get() as $schedule)
                    <option value="{{ $schedule->id }}" @selected((string) old('schedule_id', $person->schedule_id) === (string) $schedule->id)>{{ $schedule->label() }}</option>
                @endforeach
            </select>
        </label>
    </fieldset>

    <fieldset class="grid">
        <legend>ID card details</legend>
        <label>Blood type
            <select name="blood_type">
                <option value="">—</option>
                @foreach (\App\Models\Personnel::BLOOD_TYPES as $type)
                    <option @selected(old('blood_type', $person->blood_type) === $type)>{{ $type }}</option>
                @endforeach
            </select>
        </label>
        <label>Emergency contact name
            <input name="emergency_contact_name" value="{{ old('emergency_contact_name', $person->emergency_contact_name) }}" maxlength="150">
        </label>
        <label>Emergency contact number
            <input name="emergency_contact_phone" type="tel" value="{{ old('emergency_contact_phone', $person->emergency_contact_phone) }}" maxlength="30">
        </label>
    </fieldset>

    <fieldset class="grid">
        <legend>Photo and signature</legend>
        <label>ID photo (JPG or PNG, up to 5 MB)
            <input type="file" name="photo" accept="image/jpeg,image/png">
            <small>Cropped to a square from the center. Use a front-facing photo with the face centered.</small>
        </label>
        <label>Signature (JPG or PNG, up to 2 MB)
            <input type="file" name="signature" accept="image/jpeg,image/png">
        </label>
        @if ($person->photo_path || $person->signature_path)
            <div class="current-files">
                @if ($person->photo_path)<img src="{{ route('personnel.file', [$person, 'photo']) }}" alt="Current photo" class="photo-sm">@endif
                @if ($person->signature_path)<img src="{{ route('personnel.file', [$person, 'signature']) }}" alt="Current signature" class="sig-sm">@endif
            </div>
        @endif
    </fieldset>

    <label class="check">
        <input type="checkbox" name="consent" value="1" @checked(old('consent', (bool) $person->consent_at))>
        Signed Data Privacy Act (RA 10173) consent form is on file
    </label>

    <div class="actions">
        <button class="btn">Save</button>
        <a href="{{ $person->exists ? route('personnel.show', $person) : route('personnel.index') }}">Cancel</a>
    </div>
</form>
@endsection
