<?php

namespace Tests\Feature;

use App\Models\CardPrint;
use App\Models\Personnel;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StockTest extends TestCase
{
    use RefreshDatabase;

    private User $officer;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.card_reorder_level' => 20]);
        $this->officer = User::factory()->create(['role' => 'id_officer']);
    }

    private function prints(int $good, int $spoiled = 0): void
    {
        $p = Personnel::create(['service_number' => 'O-1', 'rank' => 'LT', 'last_name' => 'Cruz', 'first_name' => 'Juan', 'unit' => 'CGS Manila', 'status' => 'active']);
        for ($i = 0; $i < $good + $spoiled; $i++) {
            CardPrint::create(['personnel_id' => $p->id, 'user_id' => $this->officer->id, 'issued_on' => today(), 'valid_until' => today()->addYears(3),
                'spoiled_at' => $i < $spoiled ? now() : null, 'spoil_reason' => $i < $spoiled ? 'Smudged' : null]);
        }
    }

    public function test_on_hand_is_received_plus_adjustments_minus_every_print(): void
    {
        $this->actingAs($this->officer)->post(route('stock.store'), [
            'type' => 'delivery', 'quantity' => 100, 'moved_on' => today()->toDateString(), 'supplier' => 'Supplier', 'reference' => 'DR-001', 'unit_cost' => '25.50',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($this->officer)->post(route('stock.store'), [
            'type' => 'adjustment', 'quantity' => -2, 'moved_on' => today()->toDateString(), 'note' => 'Physical count',
        ])->assertSessionHasNoErrors();
        $this->prints(good: 5, spoiled: 3);

        $this->assertSame(90, StockMovement::onHand());
        $this->assertFalse(StockMovement::isLow());
        $this->actingAs($this->officer)->get(route('stock.index'))->assertOk()->assertSee('90')->assertSee('DR-001')->assertDontSee('Reorder:');
    }

    public function test_low_stock_warning_and_print_page_shortfall(): void
    {
        StockMovement::create(['type' => 'delivery', 'quantity' => 22, 'moved_on' => today()]);
        $this->prints(good: 3);

        $this->assertTrue(StockMovement::isLow());
        $this->actingAs($this->officer)->get(route('stock.index'))->assertSee('Reorder: at or below 20');
        $this->actingAs($this->officer)->get(route('idcards.index'))->assertSee('Low');

        StockMovement::create(['type' => 'adjustment', 'quantity' => -19, 'moved_on' => today(), 'note' => 'Lost']);
        $this->actingAs($this->officer)->get(route('idcards.print', ['ids' => [Personnel::value('id')]]))
            ->assertSee('Blank cards on hand: 0')->assertSee('not enough for this batch');
    }

    public function test_validation(): void
    {
        $post = fn (array $d) => $this->actingAs($this->officer)->post(route('stock.store'), $d + ['moved_on' => today()->toDateString()]);

        $post(['type' => 'delivery', 'quantity' => -5])->assertSessionHasErrors('quantity');
        $post(['type' => 'adjustment', 'quantity' => -5])->assertSessionHasErrors('note');
        $post(['type' => 'delivery', 'quantity' => 0])->assertSessionHasErrors('quantity');
        $this->actingAs($this->officer)->post(route('stock.store'), ['type' => 'delivery', 'quantity' => 5, 'moved_on' => today()->addDay()->toDateString()])
            ->assertSessionHasErrors('moved_on');
        $this->assertSame(0, StockMovement::count());
    }

    public function test_no_stock_line_before_first_delivery_and_access(): void
    {
        $this->prints(good: 1);
        $this->actingAs($this->officer)->get(route('idcards.print', ['ids' => [Personnel::value('id')]]))->assertDontSee('Blank cards on hand');
        $this->actingAs($this->officer)->get(route('idcards.index'))->assertDontSee('>Low<', false);

        $viewer = User::factory()->create(['role' => 'viewer']);
        $this->actingAs($viewer)->get(route('stock.index'))->assertForbidden();
        $this->actingAs($viewer)->post(route('stock.store'), ['type' => 'delivery', 'quantity' => 5, 'moved_on' => today()->toDateString()])->assertForbidden();
    }
}
