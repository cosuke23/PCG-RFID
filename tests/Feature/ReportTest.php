<?php

namespace Tests\Feature;

use App\Models\AttendanceLog;
use App\Models\Card;
use App\Models\CardPrint;
use App\Models\Personnel;
use App\Models\Scan;
use App\Models\Schedule;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportTest extends TestCase
{
    use RefreshDatabase;

    private User $officer;

    private Personnel $a;

    private Personnel $b;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-09 18:00'); // Wednesday
        $this->officer = User::factory()->create(['role' => 'id_officer']);
        $office = Schedule::create(['name' => 'Office', 'start_time' => '08:00', 'end_time' => '17:00', 'grace_minutes' => 15, 'work_days' => '12345']);
        $this->travelTo('2026-12-01 07:00');
        $this->a = Personnel::create(['service_number' => 'O-1', 'rank' => 'LT', 'last_name' => 'Cruz', 'first_name' => 'Juan', 'unit' => 'CGS Manila', 'status' => 'active', 'schedule_id' => $office->id]);
        $this->b = Personnel::create(['service_number' => 'O-2', 'rank' => 'PO2', 'last_name' => 'Santos', 'first_name' => 'Maria', 'unit' => 'CGS Batangas', 'status' => 'active', 'schedule_id' => $office->id]);
        $this->travelTo('2026-12-09 18:00');
    }

    private function report(array $q)
    {
        return $this->actingAs($this->officer)->get(route('reports.show', $q))->assertOk();
    }

    private function csv(array $q): string
    {
        return $this->actingAs($this->officer)->get(route('reports.export', $q))->assertOk()->getContent();
    }

    public function test_card_reports_issued_expiring_revoked(): void
    {
        $this->travelTo('2026-12-03 09:00');
        Card::create(['uid' => '04000001', 'personnel_id' => $this->a->id, 'status' => 'revoked', 'issue_no' => 1, 'valid_until' => '2029-12-01', 'revoked_at' => '2026-12-05 10:00', 'revoke_reason' => 'Lost during deployment']);
        Card::create(['uid' => '04000002', 'personnel_id' => $this->a->id, 'status' => 'active', 'issue_no' => 2, 'valid_until' => '2026-12-20', 'released_at' => now()]);
        Card::create(['uid' => '04000003', 'personnel_id' => $this->b->id, 'status' => 'active', 'issue_no' => 1, 'valid_until' => '2026-11-30']);
        $this->travelTo('2026-12-09 18:00');

        $this->report(['type' => 'issued', 'from' => '2026-12-01', 'to' => '2026-12-09'])
            ->assertSee('Cards registered: <b>3</b>', false)->assertSee('Replacements (issue no. 2+): <b>1</b>', false)->assertSee('04 00 00 02');
        $this->report(['type' => 'issued', 'from' => '2026-12-01', 'to' => '2026-12-09', 'unit' => 'CGS Batangas'])
            ->assertSee('Cards registered: <b>1</b>', false)->assertDontSee('04 00 00 02');

        $this->report(['type' => 'expiring', 'to' => '2026-12-31'])
            ->assertSee('Already expired: <b>1</b>', false)->assertSee('Expiring by 31 Dec 2026: <b>1</b>', false)->assertDontSee('04 00 00 01');

        $csv = $this->csv(['type' => 'revoked', 'from' => '2026-12-01', 'to' => '2026-12-09']);
        $this->assertStringContainsString('"2026-12-05 10:00",O-1,LT,"Juan Cruz","CGS Manila",1,"04 00 00 01","Lost during deployment"', $csv);
        $this->report(['type' => 'revoked', 'from' => '2026-12-01', 'to' => '2026-12-09'])->assertSee('Reason mentions &quot;lost&quot;: <b>1</b>', false);
    }

    public function test_stock_ledger_with_opening_and_running_balance(): void
    {
        StockMovement::create(['type' => 'delivery', 'quantity' => 100, 'moved_on' => '2026-11-20', 'reference' => 'DR-1']);
        $this->travelTo('2026-11-25 10:00');
        CardPrint::create(['personnel_id' => $this->a->id, 'issued_on' => today(), 'valid_until' => '2029-11-25']);
        $this->travelTo('2026-12-04 10:00');
        CardPrint::create(['personnel_id' => $this->a->id, 'issued_on' => today(), 'valid_until' => '2029-12-04', 'spoiled_at' => now(), 'spoil_reason' => 'Smudge']);
        CardPrint::create(['personnel_id' => $this->b->id, 'issued_on' => today(), 'valid_until' => '2029-12-04']);
        StockMovement::create(['type' => 'adjustment', 'quantity' => -2, 'moved_on' => '2026-12-06', 'note' => 'Count']);
        $this->travelTo('2026-12-09 18:00');

        $this->report(['type' => 'stock', 'from' => '2026-12-01', 'to' => '2026-12-09'])
            ->assertSee('Opening balance: <b>99</b>', false)->assertSee('Cards printed: <b>2</b>', false)->assertSee('Closing balance: <b>95</b>', false);
        $csv = $this->csv(['type' => 'stock', 'from' => '2026-12-01', 'to' => '2026-12-09']);
        $this->assertStringContainsString('2026-12-04,Printed,-2,97,"1 good, 1 later marked spoiled"', $csv);
        $this->assertStringContainsString('2026-12-06,Adjustment,-2,95,Count', $csv);
        $this->assertSame(95, StockMovement::onHand());
    }

    public function test_scans_report_counts_results(): void
    {
        Scan::create(['uid' => '04000002', 'personnel_id' => $this->a->id, 'result' => 'valid', 'user_id' => $this->officer->id]);
        Scan::create(['uid' => '04FFFFFF', 'result' => 'unknown', 'user_id' => $this->officer->id]);

        $this->report(['type' => 'scans', 'from' => '2026-12-09', 'to' => '2026-12-09'])
            ->assertSee('Scans: <b>2</b>', false)->assertSee('VALID: <b>1</b>', false)->assertSee('UNKNOWN CARD: <b>1</b>', false);
        $this->report(['type' => 'scans', 'from' => '2026-12-09', 'to' => '2026-12-09', 'unit' => 'CGS Manila'])->assertSee('Scans: <b>1</b>', false);
    }

    public function test_attendance_summaries_by_unit_and_person(): void
    {
        $log = fn ($p, $type, $at) => AttendanceLog::create(['personnel_id' => $p->id, 'type' => $type, 'duty_date' => substr($at, 0, 10), 'logged_at' => $at, 'status' => 'ok']);
        $log($this->a, 'in', '2026-12-07 08:30');   // Mon, 30 min late
        $log($this->a, 'out', '2026-12-07 17:00');
        $log($this->a, 'in', '2026-12-08 08:00');   // Tue, left 16:00 = 60 min undertime
        $log($this->a, 'out', '2026-12-08 16:00');
        AttendanceLog::create(['personnel_id' => $this->a->id, 'type' => 'in', 'duty_date' => '2026-12-09', 'logged_at' => '2026-12-09 08:00', 'status' => 'rejected', 'rejected_reason' => 'expired']);

        // Mon-Wed: A present 2, absent 1 (Wed, refused tap); B absent 3.
        $csv = $this->csv(['type' => 'attendance_person', 'from' => '2026-12-07', 'to' => '2026-12-09']);
        $this->assertStringContainsString('O-1,LT,"Juan Cruz","CGS Manila",Office,2,1,1,0:30,1:00,0,1', $csv);
        $this->assertStringContainsString('O-2,PO2,"Maria Santos","CGS Batangas",Office,0,3,0,,,0,0', $csv);

        $csv = $this->csv(['type' => 'attendance_unit', 'from' => '2026-12-07', 'to' => '2026-12-09']);
        $this->assertStringContainsString('"CGS Manila",1,0,2,1,1,0:30,1:00,0,1', $csv);

        $this->report(['type' => 'attendance_unit', 'from' => '2026-12-07', 'to' => '2026-12-09'])->assertSee('Days absent: <b>4</b>', false);
        $this->report(['type' => 'attendance_unit', 'from' => '2026-01-01', 'to' => '2026-12-09'])->assertSee('The range was shortened');
    }

    public function test_defaults_and_access(): void
    {
        $this->report([])->assertSee('Cards issued')->assertSee('01 Dec 2026 to 09 Dec 2026');
        $this->actingAs($this->officer)->get(route('reports.show', ['type' => 'nope']))->assertSessionHasErrors('type');

        foreach (['viewer', 'verifier'] as $role) {
            $user = User::factory()->create(['role' => $role]);
            $this->actingAs($user)->get(route('reports.show'))->assertForbidden();
            $this->actingAs($user)->get(route('reports.export'))->assertForbidden();
        }
    }
}
