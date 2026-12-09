<?php

namespace Tests\Feature;

use App\Models\Card;
use App\Models\CardPrint;
use App\Models\Personnel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LifeCycleTest extends TestCase
{
    use RefreshDatabase;

    private User $officer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-09 08:00');
        $this->officer = User::factory()->create(['role' => 'id_officer']);
    }

    private function person(string $sn = 'O-1'): Personnel
    {
        return Personnel::create([
            'service_number' => $sn, 'rank' => 'LT', 'last_name' => 'Dela Cruz',
            'first_name' => 'Juan', 'unit' => 'CGS Manila', 'status' => 'active',
        ]);
    }

    private function print(Personnel $p, string $validUntil, bool $spoiled = false): CardPrint
    {
        return CardPrint::create([
            'personnel_id' => $p->id, 'issued_on' => '2026-12-09', 'valid_until' => $validUntil,
            'spoiled_at' => $spoiled ? now() : null,
        ]);
    }

    private function register(Personnel $p, array $data)
    {
        return $this->actingAs($this->officer)->post(route('cards.store', $p), $data);
    }

    public function test_registration_links_latest_good_print_and_takes_its_expiry(): void
    {
        $p = $this->person();
        $good = $this->print($p, '2029-12-09');
        $this->print($p, '2030-01-01', spoiled: true);

        $this->actingAs($this->officer)->get(route('cards.create', $p))->assertSee('2029-12-09');
        $this->register($p, ['uid' => '04A1B2C3'])->assertRedirect();

        $card = Card::sole();
        $this->assertSame([$good->id, '2029-12-09', 1], [$card->card_print_id, $card->valid_until->toDateString(), $card->issue_no]);
    }

    public function test_without_print_expiry_defaults_to_three_years_or_form_value(): void
    {
        $a = $this->person('O-1');
        $b = $this->person('O-2');

        $this->register($a, ['uid' => '04A1B2C3']);
        $this->register($b, ['uid' => '04A1B2C4', 'valid_until' => '2027-06-30']);

        $this->assertSame('2029-12-09', Card::where('uid', '04A1B2C3')->first()->valid_until->toDateString());
        $this->assertSame('2027-06-30', Card::where('uid', '04A1B2C4')->first()->valid_until->toDateString());
        $this->assertNull(Card::where('uid', '04A1B2C3')->first()->card_print_id);
    }

    public function test_past_expiry_is_rejected(): void
    {
        $this->register($this->person(), ['uid' => '04A1B2C3', 'valid_until' => '2026-12-08'])->assertSessionHasErrors('valid_until');
        $this->assertSame(0, Card::count());
    }

    public function test_replacement_gets_next_issue_number_and_its_own_print(): void
    {
        $p = $this->person();
        $this->print($p, '2027-01-31');
        $this->register($p, ['uid' => '04A1B2C3']);

        $renewal = $this->print($p, '2029-12-09');
        $this->register($p, ['uid' => '04A1B2C4', 'replace' => '1'])->assertRedirect();

        $new = Card::where('uid', '04A1B2C4')->first();
        $this->assertSame([2, $renewal->id, '2029-12-09'], [$new->issue_no, $new->card_print_id, $new->valid_until->toDateString()]);
        $this->assertSame('revoked', Card::where('uid', '04A1B2C3')->value('status'));
    }

    public function test_release_once_and_only_active_cards(): void
    {
        $p = $this->person();
        $this->register($p, ['uid' => '04A1B2C3']);
        $card = Card::sole();

        $this->actingAs($this->officer)->post(route('cards.release', $card))->assertRedirect();
        $card->refresh();
        $this->assertSame($this->officer->id, $card->released_by);
        $this->assertNotNull($card->released_at);
        $this->assertDatabaseHas('audit_logs', ['action' => 'updated', 'subject_type' => Card::class, 'subject_id' => $card->id]);

        $this->actingAs($this->officer)->post(route('cards.release', $card))->assertStatus(422);

        $revoked = Card::create(['uid' => '04FFFFFF', 'personnel_id' => $p->id, 'status' => 'revoked']);
        $this->actingAs($this->officer)->post(route('cards.release', $revoked))->assertStatus(422);
    }

    public function test_expiring_list_window(): void
    {
        $make = fn ($sn, $uid, $until, $status = 'active') => Card::create([
            'uid' => $uid, 'personnel_id' => $this->person($sn)->id, 'status' => $status, 'valid_until' => $until,
        ]);
        $make('E-EXPIRED', '04000001', '2026-11-30');
        $make('E-SOON', '04000002', '2027-01-05');      // 27 days
        $make('E-LATER', '04000003', '2027-02-20');     // 73 days
        $make('E-REVOKED', '04000004', '2026-12-20', 'revoked');

        $this->actingAs($this->officer)->get(route('idcards.expiring'))->assertOk()
            ->assertSee('E-EXPIRED')->assertSee('Expired 9 day(s) ago')
            ->assertSee('E-SOON')->assertSee('27 day(s)')
            ->assertDontSee('E-LATER')->assertDontSee('E-REVOKED');

        $this->actingAs($this->officer)->get(route('idcards.expiring', ['days' => 90]))->assertSee('E-LATER');
    }

    public function test_viewer_cannot_release_or_see_expiring(): void
    {
        $viewer = User::factory()->create(['role' => 'viewer']);
        $card = Card::create(['uid' => '04A1B2C3', 'personnel_id' => $this->person()->id, 'status' => 'active']);

        $this->actingAs($viewer)->post(route('cards.release', $card))->assertForbidden();
        $this->actingAs($viewer)->get(route('idcards.expiring'))->assertForbidden();
    }
}
