<?php

namespace Tests\Feature;

use App\Models\CardPrint;
use App\Models\Personnel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class IdCardTest extends TestCase
{
    use RefreshDatabase;

    private function person(array $overrides = []): Personnel
    {
        return Personnel::create(array_merge([
            'service_number' => 'O-12345',
            'rank' => 'LT',
            'last_name' => 'Dela Cruz',
            'first_name' => 'Juan',
            'middle_name' => 'Santos',
            'unit' => 'CG District NCR-CL',
            'status' => 'active',
        ], $overrides));
    }

    public function test_print_page_shows_cards_with_default_three_year_validity(): void
    {
        $this->travelTo('2026-12-09');
        $officer = User::factory()->create(['role' => 'id_officer']);
        $a = $this->person();
        $b = $this->person(['service_number' => 'E-1', 'last_name' => 'Santos', 'first_name' => 'Maria']);

        $this->actingAs($officer)->get(route('idcards.print', ['ids' => [$a->id, $b->id]]))
            ->assertOk()
            ->assertSee('JUAN S. DELA CRUZ')
            ->assertSee('MARIA S. SANTOS')
            ->assertSee('VALID UNTIL 09 DEC 2029')
            ->assertSee('Juan S. Dela Cruz: no photo');
    }

    public function test_print_rejects_bad_dates_and_empty_selection(): void
    {
        $officer = User::factory()->create(['role' => 'id_officer']);
        $p = $this->person();

        $this->actingAs($officer)->get(route('idcards.print', ['ids' => [$p->id], 'issued_on' => '2026-12-09', 'valid_until' => '2026-01-01']))
            ->assertSessionHasErrors('valid_until');
        $this->actingAs($officer)->get(route('idcards.print'))->assertSessionHasErrors('ids');
    }

    public function test_log_records_one_card_per_person_and_audits(): void
    {
        $officer = User::factory()->create(['role' => 'id_officer']);
        $p = $this->person();

        $this->actingAs($officer)->postJson(route('idcards.log'), [
            'ids' => [$p->id, $p->id],
            'issued_on' => '2026-12-09',
            'valid_until' => '2029-12-09',
        ])->assertOk()->assertJson(['logged' => 1]);

        $print = CardPrint::sole();
        $this->assertSame($officer->id, $print->user_id);
        $this->assertSame('2029-12-09', $print->valid_until->toDateString());
        $this->assertDatabaseHas('audit_logs', ['action' => 'created', 'subject_type' => CardPrint::class, 'subject_id' => $print->id]);
    }

    public function test_log_rejects_unknown_personnel(): void
    {
        $officer = User::factory()->create(['role' => 'id_officer']);

        $this->actingAs($officer)->postJson(route('idcards.log'), [
            'ids' => [999], 'issued_on' => '2026-12-09', 'valid_until' => '2029-12-09',
        ])->assertUnprocessable();

        $this->assertSame(0, CardPrint::count());
    }

    public function test_mark_spoiled_once(): void
    {
        $officer = User::factory()->create(['role' => 'id_officer']);
        $print = CardPrint::create(['personnel_id' => $this->person()->id, 'issued_on' => '2026-12-09', 'valid_until' => '2029-12-09']);

        $this->actingAs($officer)->post(route('idcards.spoil', $print), ['spoil_reason' => 'Ink smear'])->assertRedirect();
        $this->assertNotNull($print->fresh()->spoiled_at);

        $this->actingAs($officer)->post(route('idcards.spoil', $print), ['spoil_reason' => 'Again'])->assertStatus(422);
        $this->assertSame('Ink smear', $print->fresh()->spoil_reason);

        $this->actingAs($officer)->get(route('idcards.index'))->assertOk()->assertSee('1 spoiled');
    }

    public function test_viewer_and_verifier_cannot_print(): void
    {
        $p = $this->person();
        foreach (['viewer', 'verifier'] as $role) {
            $user = User::factory()->create(['role' => $role]);
            $this->actingAs($user)->get(route('idcards.print', ['ids' => [$p->id]]))->assertForbidden();
            $this->actingAs($user)->postJson(route('idcards.log'), ['ids' => [$p->id]])->assertForbidden();
            $this->actingAs($user)->get(route('idcards.index'))->assertForbidden();
        }
    }
}
