<?php

namespace Tests\Feature;

use App\Models\AttendanceLog;
use App\Models\AuditLog;
use App\Models\Card;
use App\Models\Personnel;
use App\Models\Scan;
use App\Models\Station;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $guard;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-09 08:00');
        $this->admin = User::factory()->create(['role' => 'admin']);
        $this->guard = User::factory()->create(['role' => 'verifier']);

        $p = Personnel::create([
            'service_number' => 'O-1', 'rank' => 'LT', 'last_name' => 'Dela Cruz',
            'first_name' => 'Juan', 'unit' => 'CGS Manila', 'status' => 'active',
        ]);
        Card::create(['uid' => '04A1B2C3', 'personnel_id' => $p->id, 'status' => 'active', 'valid_until' => '2029-12-09', 'released_at' => now()]);
    }

    /** Enrols a station through the admin page and returns the cookie value the PC received. */
    private function enrol(Station $station): string
    {
        $response = $this->actingAs($this->admin)->post(route('stations.enrol', $station))->assertRedirect(route('stations.index'));
        $cookie = $response->getCookie(Station::COOKIE);
        $this->assertNotNull($cookie);

        return $cookie->getValue();
    }

    private function station(array $attrs = []): Station
    {
        return Station::create(array_merge(['name' => 'Main gate', 'mode' => 'auto', 'is_active' => true], $attrs));
    }

    public function test_only_admin_manages_stations(): void
    {
        $officer = User::factory()->create(['role' => 'id_officer']);
        $this->actingAs($officer)->get(route('stations.index'))->assertForbidden();
        $this->actingAs($this->guard)->post(route('stations.store'), ['name' => 'X', 'mode' => 'auto'])->assertForbidden();

        $this->actingAs($this->admin)->post(route('stations.store'), ['name' => 'Main gate', 'mode' => 'in', 'is_active' => '1'])
            ->assertRedirect(route('stations.index'));
        $this->assertDatabaseHas('stations', ['name' => 'Main gate', 'mode' => 'in', 'is_active' => true]);
        $this->actingAs($this->admin)->get(route('stations.index'))->assertOk()->assertSee('Main gate')->assertSee('not enrolled');
    }

    public function test_enrolment_stores_only_a_hash_and_is_audited(): void
    {
        $station = $this->station();
        $this->enrol($station);

        $station->refresh();
        $this->assertTrue($station->isEnrolled());
        $this->assertSame(64, strlen($station->token_hash));
        $this->assertDatabaseHas('audit_logs', ['action' => 'station_enrolled', 'subject_id' => $station->id, 'user_id' => $this->admin->id]);
        $this->assertStringNotContainsString($station->token_hash, AuditLog::pluck('changes')->toJson());
    }

    public function test_tap_from_enrolled_station_uses_its_name_and_mode(): void
    {
        $station = $this->station(['name' => 'Exit gate', 'mode' => 'out']);
        $cookie = $this->enrol($station);

        // The browser asks for "in" at "Fake station"; the enrolled station's settings win.
        $this->actingAs($this->guard)->withCredentials()->withCookie(Station::COOKIE, $cookie)
            ->postJson(route('attendance.tap'), ['uid' => '04A1B2C3', 'mode' => 'in', 'station' => 'Fake station'])
            ->assertOk()->assertJson(['outcome' => 'ok', 'type' => 'out']);

        $log = AttendanceLog::sole();
        $this->assertSame([$station->id, 'Exit gate', 'out'], [$log->station_id, $log->station, $log->type]);
        $this->assertNotNull($station->fresh()->last_seen_at);
    }

    public function test_card_check_records_station(): void
    {
        $station = $this->station();
        $cookie = $this->enrol($station);

        $this->actingAs($this->guard)->withCredentials()->withCookie(Station::COOKIE, $cookie)
            ->postJson(route('verify.check'), ['uid' => '04A1B2C3'])->assertOk();

        $this->assertSame($station->id, Scan::sole()->station_id);
        $this->actingAs($this->admin)->get(route('scans.index', ['station' => $station->id]))->assertOk()->assertSee('Main gate');
    }

    public function test_re_enrolling_elsewhere_or_unenrolling_invalidates_the_old_pc(): void
    {
        $station = $this->station();
        $oldPc = $this->enrol($station);
        $this->enrol($station); // enrolled again on another PC

        $this->actingAs($this->guard)->withCredentials()->withCookie(Station::COOKIE, $oldPc)
            ->postJson(route('verify.check'), ['uid' => '04A1B2C3'])->assertOk();
        $this->assertNull(Scan::sole()->station_id);

        $newPc = $this->enrol($station);
        $this->actingAs($this->admin)->post(route('stations.unenrol', $station))->assertRedirect();
        $this->actingAs($this->guard)->withCredentials()->withCookie(Station::COOKIE, $newPc)
            ->postJson(route('verify.check'), ['uid' => '04A1B2C3'])->assertOk();
        $this->assertSame(0, Scan::whereNotNull('station_id')->count());
    }

    public function test_forged_cookie_is_not_accepted(): void
    {
        $station = $this->station();
        $this->enrol($station);
        config(['services.stations.required' => true]);

        $this->actingAs($this->guard)->withCredentials()->withCookie(Station::COOKIE, $station->id.'|guessed-token')
            ->postJson(route('verify.check'), ['uid' => '04A1B2C3'])->assertForbidden();
        $this->assertSame(0, Scan::count());
    }

    public function test_turned_off_station_is_refused(): void
    {
        $station = $this->station();
        $cookie = $this->enrol($station);
        $station->update(['is_active' => false]);

        $this->actingAs($this->guard)->withCredentials()->withCookie(Station::COOKIE, $cookie)
            ->postJson(route('attendance.tap'), ['uid' => '04A1B2C3', 'mode' => 'auto'])
            ->assertForbidden()->assertJson(['message' => 'Reader station "Main gate" is turned off. Ask an administrator.']);
        $this->assertSame(0, AttendanceLog::count());
    }

    public function test_required_setting_refuses_pcs_that_are_not_enrolled(): void
    {
        $this->actingAs($this->guard)->postJson(route('verify.check'), ['uid' => '04A1B2C3'])->assertOk();

        config(['services.stations.required' => true]);
        $this->actingAs($this->guard)->postJson(route('verify.check'), ['uid' => '04A1B2C3'])->assertForbidden();
        $this->actingAs($this->guard)->postJson(route('attendance.tap'), ['uid' => '04A1B2C3', 'mode' => 'auto'])->assertForbidden();
        $this->assertSame([1, 0], [Scan::count(), AttendanceLog::count()]);
    }

    public function test_heartbeat_updates_reader_state_without_filling_the_audit_log(): void
    {
        $station = $this->station();
        $cookie = $this->enrol($station);
        $auditRows = AuditLog::count();

        $this->actingAs($this->guard)->withCredentials()->withCookie(Station::COOKIE, $cookie)
            ->postJson(route('stations.heartbeat'), ['reader_ok' => true, 'reader_name' => 'ACS ACR122 0'])->assertNoContent();

        $station->refresh();
        $this->assertTrue($station->reader_ok);
        $this->assertSame('ACS ACR122 0', $station->reader_name);
        $this->assertTrue($station->isOnline());
        $this->assertSame($auditRows, AuditLog::count());

        $this->travel(Station::ONLINE_MINUTES + 1)->minutes();
        $this->assertFalse($station->fresh()->isOnline());
    }

    public function test_kiosk_and_verify_pages_show_the_enrolled_station(): void
    {
        $cookie = $this->enrol($this->station(['name' => 'North gate', 'mode' => 'in']));

        $this->actingAs($this->guard)->withCredentials()->withCookie(Station::COOKIE, $cookie)
            ->get(route('attendance.kiosk'))->assertOk()->assertSee('Enrolled station: <b>North gate</b>', false);
        $this->actingAs($this->guard)->withCredentials()->withCookie(Station::COOKIE, $cookie)
            ->get(route('verify'))->assertOk()->assertSee('North gate');
    }
}
