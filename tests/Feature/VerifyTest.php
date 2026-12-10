<?php

namespace Tests\Feature;

use App\Models\Card;
use App\Models\Personnel;
use App\Models\Scan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VerifyTest extends TestCase
{
    use RefreshDatabase;

    private User $guard;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-09 08:00');
        $this->guard = User::factory()->create(['role' => 'verifier']);
    }

    private function cardFor(array $person = [], array $card = []): Card
    {
        $p = Personnel::create(array_merge([
            'service_number' => 'O-1', 'rank' => 'LT', 'last_name' => 'Dela Cruz',
            'first_name' => 'Juan', 'unit' => 'CGS Manila', 'status' => 'active',
        ], $person));

        return Card::create(array_merge([
            'uid' => '04A1B2C3', 'personnel_id' => $p->id, 'status' => 'active',
            'valid_until' => '2029-12-09', 'released_at' => now(),
        ], $card));
    }

    private function check(string $uid)
    {
        return $this->actingAs($this->guard)->postJson(route('verify.check'), ['uid' => $uid]);
    }

    public function test_valid_card_shows_person_and_is_logged(): void
    {
        $card = $this->cardFor();

        $this->check('04:a1:b2:c3')->assertOk()->assertJson([
            'result' => 'valid',
            'label' => 'VALID',
            'note' => null,
            'uid' => '04 A1 B2 C3',
            'valid_until' => '09 Dec 2029',
            'person' => ['name' => 'Juan Dela Cruz', 'rank' => 'LT', 'service_number' => 'O-1', 'photo' => null],
        ]);

        $scan = Scan::sole();
        $this->assertSame(['valid', $card->id, $card->personnel_id, $this->guard->id], [$scan->result, $scan->card_id, $scan->personnel_id, $this->guard->id]);
    }

    public function test_unknown_card(): void
    {
        $this->check('04FFFFFF')->assertOk()->assertJson(['result' => 'unknown', 'person' => null]);
        $this->assertSame('unknown', Scan::sole()->result);
    }

    public function test_revoked_card_wins_over_everything_and_shows_owner(): void
    {
        $this->cardFor(['status' => 'inactive'], ['status' => 'revoked', 'revoke_reason' => 'Lost', 'valid_until' => '2020-01-01']);

        $this->check('04A1B2C3')->assertJson(['result' => 'revoked', 'person' => ['service_number' => 'O-1']])
            ->assertJsonPath('note', 'Card revoked (Lost). Keep the card and report it.');
    }

    public function test_inactive_or_deleted_person(): void
    {
        $card = $this->cardFor(['status' => 'inactive']);
        $this->check('04A1B2C3')->assertJson(['result' => 'inactive']);

        $card->personnel->update(['status' => 'active']);
        $card->personnel->delete();
        $this->check('04A1B2C3')->assertJson(['result' => 'inactive']);
    }

    public function test_expired_and_last_valid_day(): void
    {
        $card = $this->cardFor(card: ['valid_until' => '2026-12-08']);
        $this->check('04A1B2C3')->assertJson(['result' => 'expired', 'note' => 'ID expired on 08 Dec 2026.']);

        $card->update(['valid_until' => '2026-12-09']);
        $this->check('04A1B2C3')->assertJson(['result' => 'valid']);
    }

    public function test_valid_with_notes_for_missing_expiry_and_not_released(): void
    {
        $this->cardFor(card: ['valid_until' => null, 'released_at' => null]);

        $this->check('04A1B2C3')->assertJson(['result' => 'valid', 'valid_until' => null])
            ->assertJsonPath('note', 'No expiry date on record. This card is not recorded as released to its holder. Check that the holder matches the photo.');
    }

    public function test_bad_uid_is_rejected_and_not_logged(): void
    {
        $this->check('hello')->assertStatus(422);
        $this->assertSame(0, Scan::count());
    }

    public function test_access_rules(): void
    {
        $viewer = User::factory()->create(['role' => 'viewer']);
        $this->actingAs($viewer)->get(route('verify'))->assertForbidden();
        $this->actingAs($viewer)->postJson(route('verify.check'), ['uid' => '04A1B2C3'])->assertForbidden();

        $this->actingAs($this->guard)->get(route('verify'))->assertOk()->assertSee('127.0.0.1:47800');
        $this->actingAs($this->guard)->get(route('scans.index'))->assertForbidden();

        $officer = User::factory()->create(['role' => 'id_officer']);
        $this->check('04FFFFFF');
        $this->actingAs($officer)->get(route('scans.index'))->assertOk()->assertSee('UNKNOWN CARD');
    }

    public function test_verifier_lands_on_verify_after_login(): void
    {
        User::factory()->create(['email' => 'guard@pcg.local', 'role' => 'verifier']);

        $this->post('/login', ['email' => 'guard@pcg.local', 'password' => 'password'])->assertRedirect(route('verify'));
    }

    public function test_card_checks_are_rate_limited_per_account(): void
    {
        $this->cardFor();
        for ($i = 0; $i < \App\Providers\AppServiceProvider::CARD_SCANS_PER_MINUTE; $i++) {
            $this->check('04A1B2C3')->assertOk();
        }

        $this->check('04A1B2C3')->assertStatus(429)->assertJson(['message' => 'Too many card taps. Wait a minute, then tap again.']);

        // Another account is not affected, and the limit resets after a minute.
        $other = User::factory()->create(['role' => 'verifier']);
        $this->actingAs($other)->postJson(route('attendance.tap'), ['uid' => '04A1B2C3', 'mode' => 'auto'])->assertOk();
        $this->travel(61)->seconds();
        $this->check('04A1B2C3')->assertOk();
    }
}
