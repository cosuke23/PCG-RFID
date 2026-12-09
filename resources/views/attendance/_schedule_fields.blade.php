<div class="schedule-fields">
    <label>Name <input name="name" value="{{ $s?->name }}" required maxlength="100" placeholder="Office hours"></label>
    <label>Start <input type="time" name="start_time" value="{{ $s?->start_time ?? '08:00' }}" required></label>
    <label>End <input type="time" name="end_time" value="{{ $s?->end_time ?? '17:00' }}" required></label>
    <label>Grace (min) <input type="number" name="grace_minutes" value="{{ $s?->grace_minutes ?? 15 }}" min="0" max="120" required></label>
    <div class="days">
        @foreach (\App\Models\Schedule::DAY_NAMES as $n => $day)
            <label class="check"><input type="checkbox" name="work_days[]" value="{{ $n }}" @checked(str_contains($s?->work_days ?? '12345', (string) $n))> {{ $day }}</label>
        @endforeach
    </div>
</div>
