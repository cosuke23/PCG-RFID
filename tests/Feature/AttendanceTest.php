<?php

namespace Tests\Feature;

use App\Models\AttendanceLog;
use App\Models\Card;
use App\Models\Holiday;
use App\Models\Personnel;
use App\Models\Schedule;
use App\Models\User;
use App\Support\DailyAttendance;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class AttendanceTest extends TestCase
{
    use RefreshDatabase;

    private User $guard;

    private Schedule $office;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-09 07:55'); // Wednesday
        $this->guard = User::factory()->create(['role' => 'verifier']);
        $this->office = Schedule::create(['name' => 'Office', 'start_time' => '08:00', 'end_time' => '17:00', 'grace_minutes' => 15, 'work_days' => '12345']);
    }

    private function person(string $sn = 'O-1', string $uid = '04A1B2C3', array $extra = []): Personnel
    {
        $p = Personnel::create(array_merge([
            'service_number' => $sn, 'rank' => 'LT', 'last_name' => 'Dela Cruz', 'first_name' => 'Juan',
            'unit' => 'CGS Manila', 'status' => 'active', 'schedule_id' => $this->office->id,
        ], $extra));
        Card::create(['uid' => $uid, 'personnel_id' => $p->id, 'status' => 'active', 'valid_until' => '2029-12-09', 'released_at' => now()]);

        return $p;
    }

    private function tap(string $uid = '04A1B2C3', string $mode = 'auto')
    {
        return $this->actingAs($this->guard)->postJson(route('attendance.tap'), ['uid' => $uid, 'mode' => $mode, 'station' => 'Gate 1']);
    }

    private function day(Personnel $p, string $date, ?Carbon $now = null): array
    {
        $p->load('schedule');
        $logs = AttendanceLog::counted()->where('personnel_id', $p->id)->whereDate('duty_date', $date)->orderBy('logged_at')->get();

        return DailyAttendance::row($p->schedule, Carbon::parse($date), $logs, Holiday::whereDate('date', $date)->value('name'), $now);
    }

    public function test_auto_mode_toggles_in_then_out(): void
    {
        $this->person();

        $this->tap()->assertOk()->assertJson(['outcome' => 'ok', 'type' => 'in', 'label' => 'IN', 'person' => ['service_number' => 'O-1']]);
        $this->travelTo('2026-12-09 17:05');
        $this->tap()->assertJson(['outcome' => 'ok', 'type' => 'out']);

        $logs = AttendanceLog::orderBy('id')->get();
        $this->assertSame(['in', 'out'], $logs->pluck('type')->all());
        $this->assertSame(['2026-12-09', '2026-12-09'], $logs->map(fn ($l) => $l->duty_date->toDateString())->all());
        $this->assertSame('Gate 1', $logs[0]->station);
    }

    public function test_second_tap_within_a_minute_is_ignored(): void
    {
        $this->person();
        $this->tap();
        $this->travel(30)->seconds();

        $this->tap()->assertJson(['outcome' => 'duplicate', 'type' => 'in'])->assertJsonPath('message', 'Already recorded IN at 07:55. Not recorded again.');
        $this->assertSame(1, AttendanceLog::count());
    }

    public function test_forced_station_mode(): void
    {
        $this->person();
        $this->tap(mode: 'out')->assertJson(['type' => 'out']);
        $this->travel(2)->minutes();
        $this->tap(mode: 'out')->assertJson(['type' => 'out']);
    }

    public function test_night_shift_out_after_midnight_stays_on_start_date(): void
    {
        $this->travelTo('2026-12-09 19:50');
        $this->person();
        $this->tap()->assertJson(['type' => 'in']);
        $this->travelTo('2026-12-10 06:10');
        $this->tap()->assertJson(['type' => 'out']);

        $this->assertSame('2026-12-09', AttendanceLog::where('type', 'out')->first()->duty_date->toDateString());
    }

    public function test_forgotten_out_starts_new_duty_after_16_hours(): void
    {
        $this->person();
        $this->tap(); // IN 07:55 Wed, no OUT
        $this->travelTo('2026-12-10 07:50');

        $this->tap()->assertJson(['type' => 'in']);
        $this->assertSame('2026-12-10', AttendanceLog::latest('id')->first()->duty_date->toDateString());
    }

    public function test_refused_cards_are_logged_but_do_not_count(): void
    {
        $p = $this->person();
        $p->activeCard->update(['valid_until' => '2026-12-01']);

        $this->tap()->assertJson(['outcome' => 'rejected', 'label' => 'EXPIRED', 'message' => 'ID expired on 01 Dec 2026.']);
        $this->tap('04FFFFFF')->assertJson(['outcome' => 'rejected', 'label' => 'UNKNOWN CARD', 'person' => null]);

        $this->assertSame(['rejected', 'rejected'], AttendanceLog::pluck('status')->all());
        $this->assertSame(0, AttendanceLog::counted()->count());
    }

    public function test_daily_row_late_undertime_and_statuses(): void
    {
        $p = $this->person();
        $log = fn ($type, $at, $date = '2026-12-09') => AttendanceLog::create([
            'personnel_id' => $p->id, 'type' => $type, 'duty_date' => $date, 'logged_at' => $at, 'status' => 'ok',
        ]);

        // Within grace: not late. Left 16:30: 30 min undertime.
        $log('in', '2026-12-09 08:14');
        $log('out', '2026-12-09 16:30');
        $row = $this->day($p, '2026-12-09');
        $this->assertSame(['present', 0, 30], [$row['status'], $row['late'], $row['undertime']]);

        // After grace: late counted from 08:00.
        $log('in', '2026-12-08 08:20', '2026-12-08');
        $this->assertSame(20, $this->day($p, '2026-12-08')['late']);
        $this->assertSame('no_out', $this->day($p, '2026-12-08')['status']);

        $this->assertSame('absent', $this->day($p, '2026-12-07')['status']);           // Monday, no taps
        $this->assertSame('rest', $this->day($p, '2026-12-06')['status']);             // Sunday
        Holiday::create(['date' => '2026-12-04', 'name' => 'Test Holiday']);
        $this->assertSame('holiday', $this->day($p, '2026-12-04')['status']);
        $this->assertSame('upcoming', $this->day($p, '2026-12-11')['status']);
        $this->assertSame('not_in_yet', $this->day($p, '2026-12-10', Carbon::parse('2026-12-10 09:00'))['status']);
        $this->assertSame('absent', $this->day($p, '2026-12-10', Carbon::parse('2026-12-10 17:01'))['status']);

        $p->update(['schedule_id' => null]);
        $this->assertSame('no_schedule', $this->day($p->fresh(), '2026-12-07')['status']);
    }

    public function test_days_before_person_was_added_are_blank_in_reports(): void
    {
        $p = $this->person(); // created 2026-12-09
        $rows = DailyAttendance::compute(collect([$p->load('schedule')]), Carbon::parse('2026-12-07'), Carbon::parse('2026-12-09'))[$p->id];

        $this->assertSame('upcoming', $rows['2026-12-07']['status']);
        $this->assertSame('upcoming', $rows['2026-12-08']['status']);
    }

    public function test_on_duty_while_in_without_out(): void
    {
        $p = $this->person();
        $this->tap();

        $this->assertSame('on_duty', $this->day($p, '2026-12-09', Carbon::parse('2026-12-09 12:00'))['status']);
    }

    public function test_correction_needs_another_admin_and_counts_only_when_approved(): void
    {
        $p = $this->person();
        $officer = User::factory()->create(['role' => 'id_officer']);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($officer)->post(route('attendance.corrections.store'), [
            'service_number' => 'O-1', 'duty_date' => '2026-12-08', 'type' => 'in',
            'logged_at' => '2026-12-08T08:05', 'reason' => 'Forgot ID, logbook signed',
        ])->assertRedirect();

        $log = AttendanceLog::sole();
        $this->assertSame(['pending', 'manual'], [$log->status, $log->source]);
        $this->assertSame('absent', $this->day($p, '2026-12-08')['status']);

        // The officer cannot approve; an admin can't approve their own entry.
        $this->actingAs($officer)->post(route('attendance.corrections.decide', $log), ['decision' => 'approved'])->assertForbidden();
        $own = AttendanceLog::create(['personnel_id' => $p->id, 'type' => 'out', 'duty_date' => '2026-12-08', 'logged_at' => '2026-12-08 17:00', 'status' => 'pending', 'source' => 'manual', 'recorded_by' => $admin->id]);
        $this->actingAs($admin)->post(route('attendance.corrections.decide', $own), ['decision' => 'approved'])->assertForbidden();

        $this->actingAs($admin)->post(route('attendance.corrections.decide', $log), ['decision' => 'approved'])->assertRedirect();
        $row = $this->day($p, '2026-12-08');
        $this->assertSame(['08:05', 'no_out', 0], [$row['in']?->format('H:i'), $row['status'], $row['late']]);
        $this->actingAs($admin)->post(route('attendance.corrections.decide', $log), ['decision' => 'denied'])->assertStatus(422);
    }

    public function test_correction_time_must_match_duty_date(): void
    {
        $this->person();
        $officer = User::factory()->create(['role' => 'id_officer']);

        $this->actingAs($officer)->post(route('attendance.corrections.store'), [
            'service_number' => 'O-1', 'duty_date' => '2026-12-01', 'type' => 'in',
            'logged_at' => '2026-12-08T08:05', 'reason' => 'x',
        ])->assertSessionHasErrors('logged_at');
        $this->assertSame(0, AttendanceLog::count());
    }

    public function test_daily_page_csv_and_dtr(): void
    {
        $p = $this->person();
        $this->travelTo('2026-12-09 08:30');
        $this->tap(); // 30 min late
        $officer = User::factory()->create(['role' => 'id_officer']);

        $this->actingAs($officer)->get(route('attendance.daily'))->assertOk()
            ->assertSee('Dela Cruz')->assertSee('08:30')->assertSee('0:30')->assertSee('On duty');

        $csv = $this->actingAs($officer)->get(route('attendance.export', ['date' => '2026-12-09']))->assertOk()->getContent();
        $this->assertStringContainsString('2026-12-09,O-1,LT,"Juan Dela Cruz","CGS Manila",Office,08:30,,30,,"On duty"', $csv);

        $this->actingAs($officer)->get(route('attendance.dtr', [$p, 'month' => '2026-12']))->assertOk()
            ->assertSee('DAILY TIME RECORD')->assertSee('December 2026')->assertSee('LT JUAN DELA CRUZ');
    }

    public function test_assign_schedule_to_unit_and_holidays(): void
    {
        $officer = User::factory()->create(['role' => 'id_officer']);
        $night = Schedule::create(['name' => 'Night', 'start_time' => '20:00', 'end_time' => '06:00', 'grace_minutes' => 10, 'work_days' => '1234567']);
        $a = $this->person('O-1', '04000001');
        $b = $this->person('O-2', '04000002', ['unit' => 'CGS Batangas']);

        $this->actingAs($officer)->post(route('attendance.schedules.assign', $night), ['unit' => 'CGS Manila'])->assertRedirect();
        $this->assertSame([$night->id, $this->office->id], [$a->fresh()->schedule_id, $b->fresh()->schedule_id]);

        [$start, $end] = $night->window(Carbon::parse('2026-12-09'));
        $this->assertSame(['2026-12-09 20:00', '2026-12-10 06:00'], [$start->format('Y-m-d H:i'), $end->format('Y-m-d H:i')]);

        $this->actingAs($officer)->post(route('attendance.holidays.store'), ['date' => '2026-12-25', 'name' => 'Christmas Day'])->assertRedirect();
        $this->actingAs($officer)->post(route('attendance.holidays.store'), ['date' => '2026-12-25', 'name' => 'Again'])->assertSessionHasErrors('date');

        $this->actingAs($officer)->post(route('attendance.schedules.store'), [
            'name' => 'Sat duty', 'start_time' => '07:00', 'end_time' => '15:00', 'grace_minutes' => 5, 'work_days' => ['6', '6'],
        ])->assertRedirect();
        $this->assertSame('6', Schedule::where('name', 'Sat duty')->value('work_days'));
    }

    public function test_access_rules(): void
    {
        $viewer = User::factory()->create(['role' => 'viewer']);
        $this->actingAs($viewer)->get(route('attendance.kiosk'))->assertForbidden();
        $this->actingAs($viewer)->postJson(route('attendance.tap'), ['uid' => '04A1B2C3', 'mode' => 'auto'])->assertForbidden();

        $this->actingAs($this->guard)->get(route('attendance.kiosk'))->assertOk();
        $this->actingAs($this->guard)->get(route('attendance.daily'))->assertForbidden();
        $this->actingAs($this->guard)->get(route('attendance.settings'))->assertForbidden();
    }
}
