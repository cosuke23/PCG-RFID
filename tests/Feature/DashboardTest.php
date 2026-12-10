<?php

namespace Tests\Feature;

use App\Models\AttendanceLog;
use App\Models\Card;
use App\Models\Personnel;
use App\Models\Scan;
use App\Models\Station;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-09 10:00');
        $this->admin = User::factory()->create(['role' => 'admin']);
    }

    private int $n = 0;

    private function person(string $status = 'active'): Personnel
    {
        $this->n++;

        return Personnel::create([
            'service_number' => "O-{$this->n}", 'rank' => 'LT', 'last_name' => "Test{$this->n}",
            'first_name' => 'Juan', 'unit' => 'CGS Manila', 'status' => $status,
        ]);
    }

    private function card(Personnel $p, array $attrs = []): Card
    {
        return Card::create(array_merge([
            'uid' => sprintf('04A1B2%02X', $this->n), 'personnel_id' => $p->id, 'status' => 'active',
            'valid_until' => '2029-12-09', 'released_at' => now(),
        ], $attrs));
    }

    public function test_figures_match_the_records(): void
    {
        $valid = $this->person();
        $this->card($valid);
        $this->card($this->person(), ['valid_until' => '2026-12-01']);                    // expired
        $this->card($this->person(), ['valid_until' => '2026-12-20', 'released_at' => null]); // expiring, not released
        $this->card($this->person('inactive'), ['status' => 'revoked', 'revoked_at' => now()]);
        $this->person(); // active, no card

        // Today: one IN, a duplicate-free OUT, one refused tap. Yesterday's tap does not count.
        AttendanceLog::create(['personnel_id' => $valid->id, 'type' => 'in', 'duty_date' => '2026-12-09', 'logged_at' => '2026-12-09 07:50', 'status' => 'ok']);
        AttendanceLog::create(['personnel_id' => $valid->id, 'type' => 'out', 'duty_date' => '2026-12-09', 'logged_at' => '2026-12-09 09:00', 'status' => 'ok']);
        AttendanceLog::create(['uid' => 'DEADBEEF', 'logged_at' => '2026-12-09 08:00', 'status' => 'rejected', 'rejected_reason' => 'unknown', 'station' => 'Main gate']);
        AttendanceLog::create(['personnel_id' => $valid->id, 'type' => 'in', 'duty_date' => '2026-12-08', 'logged_at' => '2026-12-08 07:50', 'status' => 'ok']);
        AttendanceLog::create(['personnel_id' => $valid->id, 'type' => 'in', 'duty_date' => '2026-12-07', 'logged_at' => '2026-12-07 08:00', 'status' => 'pending', 'source' => 'manual']);

        Scan::create(['uid' => '04A1B201', 'result' => 'valid']);
        Scan::create(['uid' => 'CAFEBABE', 'result' => 'unknown']);

        $online = Station::create(['name' => 'Main gate', 'mode' => 'auto', 'is_active' => true]);
        DB::table('stations')->where('id', $online->id)->update(['last_seen_at' => now(), 'reader_ok' => false]);
        Station::create(['name' => 'Back gate', 'mode' => 'auto', 'is_active' => true]); // never seen
        Station::create(['name' => 'Old desk', 'mode' => 'auto', 'is_active' => false]); // turned off: not shown

        StockMovement::create(['type' => 'delivery', 'quantity' => 10, 'moved_on' => '2026-12-01']);

        $response = $this->actingAs($this->admin)->get(route('dashboard'))->assertOk();

        $response->assertViewHas('personnel', ['active' => 4, 'inactive' => 1, 'withoutCard' => 1]);
        $response->assertViewHas('cards', ['valid' => 2, 'expired' => 1, 'expiring' => 1, 'notReleased' => 1, 'revoked' => 1]);
        $response->assertViewHas('today', ['present' => 1, 'taps' => 2, 'refused' => 1, 'checks' => 2, 'failedChecks' => 1]);
        $response->assertViewHas('pendingCorrections', 1);
        $response->assertViewHas('stationsOnline', 1);
        $response->assertViewHas('readersDown', 1);
        $response->assertViewHas('stock', ['onHand' => 10, 'low' => true]);
        $response->assertViewHas('attempts', fn ($a) => $a->pluck('uid')->sort()->values()->all() === ['CAFEBABE', 'DEADBEEF']);

        $response->assertSee('1 attendance correction waiting for approval')
            ->assertSee('1 active card already expired')
            ->assertSee('Blank card stock is low: 10 on hand')
            ->assertSee('1 reader station offline')
            ->assertDontSee('Old desk');
    }

    public function test_empty_system_shows_zeroes_without_errors(): void
    {
        $this->actingAs($this->admin)->get(route('dashboard'))->assertOk()
            ->assertSee('Nothing needs attention right now.')
            ->assertSee('No reader stations registered.')
            ->assertViewHas('stock', null);
    }

    public function test_only_admin_and_id_officer_see_it_and_each_role_lands_on_its_home(): void
    {
        $officer = User::factory()->create(['role' => 'id_officer']);
        $guard = User::factory()->create(['role' => 'verifier']);
        $viewer = User::factory()->create(['role' => 'viewer']);

        $this->actingAs($officer)->get(route('dashboard'))->assertOk()->assertDontSee('correction waiting');
        $this->actingAs($guard)->get(route('dashboard'))->assertForbidden();
        $this->actingAs($viewer)->get(route('dashboard'))->assertForbidden();

        $this->actingAs($this->admin)->get('/')->assertRedirect(route('dashboard'));
        $this->actingAs($officer)->get('/')->assertRedirect(route('dashboard'));
        $this->actingAs($guard)->get('/')->assertRedirect(route('verify'));
        $this->actingAs($viewer)->get('/')->assertRedirect(route('personnel.index'));
    }

    public function test_admin_logs_in_to_the_dashboard(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'email' => 'boss@pcg.local']);
        $this->post('/login', ['email' => 'boss@pcg.local', 'password' => 'password'])->assertRedirect(route('dashboard'));
    }
}
