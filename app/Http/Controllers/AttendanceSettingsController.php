<?php

namespace App\Http\Controllers;

use App\Models\Holiday;
use App\Models\Personnel;
use App\Models\Schedule;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Duty schedules and holidays. Admin and ID Officer. */
class AttendanceSettingsController extends Controller
{
    public function show()
    {
        return view('attendance.settings', [
            'schedules' => Schedule::withCount('personnel')->orderBy('name')->get(),
            'holidays' => Holiday::whereYear('date', '>=', now()->year - 1)->orderBy('date')->get(),
            'units' => Personnel::units(),
            'unassigned' => Personnel::where('status', 'active')->whereNull('schedule_id')->count(),
        ]);
    }

    public function storeSchedule(Request $request)
    {
        Schedule::create($this->scheduleData($request));

        return back()->with('status', 'Schedule added.');
    }

    public function updateSchedule(Request $request, Schedule $schedule)
    {
        $schedule->update($this->scheduleData($request));

        return back()->with('status', 'Schedule updated.');
    }

    /** Gives every active person in a unit this schedule. Each change is audited per person. */
    public function assign(Request $request, Schedule $schedule)
    {
        $data = $request->validate(['unit' => ['required', 'string', Rule::exists('personnel', 'unit')]]);
        $people = Personnel::where('unit', $data['unit'])->where('status', 'active')->get();
        $people->each->update(['schedule_id' => $schedule->id]);

        return back()->with('status', "{$schedule->name} assigned to {$people->count()} personnel in {$data['unit']}.");
    }

    public function storeHoliday(Request $request)
    {
        $data = $request->validate([
            'date' => ['required', 'date'],
            'name' => ['required', 'string', 'max:150'],
        ]);
        if (Holiday::whereDate('date', $data['date'])->exists()) {
            return back()->withErrors(['date' => 'That date is already a holiday.']);
        }
        Holiday::create($data);

        return back()->with('status', 'Holiday added.');
    }

    public function destroyHoliday(Holiday $holiday)
    {
        $holiday->delete();

        return back()->with('status', 'Holiday removed.');
    }

    private function scheduleData(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'different:start_time'],
            'grace_minutes' => ['required', 'integer', 'min:0', 'max:120'],
            'work_days' => ['required', 'array', 'min:1'],
            'work_days.*' => ['integer', 'between:1,7'],
        ]);
        $days = array_unique($data['work_days']);
        sort($days);
        $data['work_days'] = implode('', $days);

        return $data;
    }
}
