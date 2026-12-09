<?php

namespace Tests\Feature;

use App\Models\Card;
use App\Models\Personnel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CardTest extends TestCase
{
    use RefreshDatabase;

    private function person(string $sn = 'O-1'): Personnel
    {
        return Personnel::create([
            'service_number' => $sn, 'rank' => 'LT', 'last_name' => 'Dela Cruz',
            'first_name' => 'Juan', 'unit' => 'CGS Manila', 'status' => 'active',
        ]);
    }

    public function test_uid_normalizing(): void
    {
        $this->assertSame('04A1B2C3', Card::normalizeUid('04a1b2c3'));
        $this->assertSame('04A1B2C3', Card::normalizeUid(' 04:A1:B2:C3 '));
        $this->assertSame('04A1B2C3D4E5F6', Card::normalizeUid('04 a1 b2 c3 d4 e5 f6'));
        $this->assertSame('04A1B2C3', Card::normalizeUid('0077705923')); // 10-digit decimal from keyboard readers
        $this->assertSame('00000001', Card::normalizeUid('0000000001'));
        $this->assertNull(Card::normalizeUid('9999999999')); // above 4 bytes
        $this->assertNull(Card::normalizeUid('04A1B2'));     // too short
        $this->assertNull(Card::normalizeUid('04A1B2C3D4')); // 5 bytes: not a real UID size
        $this->assertNull(Card::normalizeUid('hello'));
        $this->assertNull(Card::normalizeUid(null));
    }

    public function test_officer_registers_card_and_it_is_audited(): void
    {
        $officer = User::factory()->create(['role' => 'id_officer']);
        $p = $this->person();

        $this->actingAs($officer)->get(route('cards.create', $p))->assertOk()->assertSee('127.0.0.1:47800');
        $this->actingAs($officer)->post(route('cards.store', $p), ['uid' => '04:a1:b2:c3'])
            ->assertRedirect(route('personnel.show', $p));

        $card = Card::sole();
        $this->assertSame(['04A1B2C3', 'active', $officer->id], [$card->uid, $card->status, $card->registered_by]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'created', 'subject_type' => Card::class, 'subject_id' => $card->id]);
        $this->actingAs($officer)->get(route('personnel.show', $p))->assertSee('04 A1 B2 C3');
    }

    public function test_same_card_cannot_go_to_two_people(): void
    {
        $officer = User::factory()->create(['role' => 'id_officer']);
        $a = $this->person('O-1');
        $b = $this->person('O-2');
        $this->actingAs($officer)->post(route('cards.store', $a), ['uid' => '04A1B2C3']);

        // Same card typed as decimal by a keyboard reader is still caught.
        $this->actingAs($officer)->post(route('cards.store', $b), ['uid' => '0077705923'])
            ->assertSessionHasErrors('uid');
        $this->assertSame(1, Card::count());
    }

    public function test_second_card_needs_replace_and_revokes_the_first(): void
    {
        $officer = User::factory()->create(['role' => 'id_officer']);
        $p = $this->person();
        $this->actingAs($officer)->post(route('cards.store', $p), ['uid' => '04A1B2C3']);

        $this->actingAs($officer)->post(route('cards.store', $p), ['uid' => '04FFFFFF'])->assertSessionHasErrors('replace');
        $this->assertSame(1, Card::count());

        $this->actingAs($officer)->post(route('cards.store', $p), ['uid' => '04FFFFFF', 'replace' => '1'])->assertRedirect();

        $this->assertSame('revoked', Card::where('uid', '04A1B2C3')->value('status'));
        $this->assertSame('04FFFFFF', $p->activeCard()->value('uid'));
    }

    public function test_revoked_card_cannot_be_registered_again(): void
    {
        $officer = User::factory()->create(['role' => 'id_officer']);
        $p = $this->person();
        $this->actingAs($officer)->post(route('cards.store', $p), ['uid' => '04A1B2C3']);
        $card = Card::sole();

        $this->actingAs($officer)->post(route('cards.revoke', $card), ['revoke_reason' => 'Lost'])->assertRedirect();
        $this->assertSame(['revoked', 'Lost'], [$card->fresh()->status, $card->fresh()->revoke_reason]);
        $this->actingAs($officer)->post(route('cards.revoke', $card), ['revoke_reason' => 'Lost'])->assertStatus(422);

        $this->actingAs($officer)->post(route('cards.store', $p), ['uid' => '04A1B2C3'])->assertSessionHasErrors('uid');
        $this->assertNull($p->activeCard()->first());
    }

    public function test_invalid_uid_is_rejected(): void
    {
        $officer = User::factory()->create(['role' => 'id_officer']);

        $this->actingAs($officer)->post(route('cards.store', $this->person()), ['uid' => 'not-a-card'])
            ->assertSessionHasErrors('uid');
        $this->assertSame(0, Card::count());
    }

    public function test_viewer_and_verifier_cannot_register_or_revoke(): void
    {
        $p = $this->person();
        $card = Card::create(['uid' => '04A1B2C3', 'personnel_id' => $p->id, 'status' => 'active']);

        foreach (['viewer', 'verifier'] as $role) {
            $user = User::factory()->create(['role' => $role]);
            $this->actingAs($user)->get(route('cards.create', $p))->assertForbidden();
            $this->actingAs($user)->post(route('cards.store', $p), ['uid' => '04FFFFFF'])->assertForbidden();
            $this->actingAs($user)->post(route('cards.revoke', $card), ['revoke_reason' => 'Lost'])->assertForbidden();
        }
    }
}
