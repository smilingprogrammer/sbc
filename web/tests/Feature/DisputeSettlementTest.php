<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\DirectOrder;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use App\Services\TestSettlement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DisputeSettlementTest extends TestCase
{
    use RefreshDatabase;

    public function test_dispute_holds_the_affected_amount_and_requires_independent_refund_approval(): void
    {
        [$order, $buyer, $supplier] = $this->order();
        $staff = $this->actor(Role::AccessAdministrator);
        $approver = $this->actor(Role::AccessAdministrator);
        $open = route('buyer.disputes.store', $order);
        $report = ['event' => 0, 'note' => 'Four damaged bags. Please adjust their value.'];
        $this->actingAs($this->actor(Role::Buyer))->post($open, $report)->assertNotFound();
        $this->actingAs($buyer)->post($open, $report)->assertSessionHasNoErrors();
        $case = $order->disputes()->sole();
        $this->post($open, $report)->assertRedirect(route('buyer.disputes.show', $case));
        $this->assertDatabaseCount('order_disputes', 1);
        $balance = app(TestSettlement::class)->balance($order);
        $this->assertSame(40000, $balance['held']);
        $this->assertSame(65000, $balance['available']);
        $this->get(route('buyer.disputes.show', $case))->assertOk()->assertSee('Four damaged bags');
        $this->actingAs($this->actor(Role::Supplier))->get(route('supplier.disputes.show', $case))->assertNotFound();
        $this->actingAs($supplier)->post(route('supplier.disputes.update', $case), [
            'action' => 'respond', 'version' => 1, 'note' => 'The packing photos support the report.',
        ])->assertSessionHasNoErrors();

        $review = route('admin.disputes.update', $case);
        $this->actingAs($staff)->post($review, ['action' => 'claim', 'version' => 2])->assertSessionHasNoErrors();
        $proposal = ['action' => 'propose', 'version' => 3, 'outcome' => 'partial_refund', 'amount' => '400.00', 'note' => 'Adjust the four affected bags.'];
        $this->post($review, array_replace($proposal, ['amount' => '400.01']))->assertSessionHasErrors('settlement');
        $this->post($review, $proposal)->assertSessionHasNoErrors();
        $approval = ['action' => 'approve', 'version' => 4, 'note' => 'Evidence and amount reviewed.'];
        $this->post($review, $approval)->assertSessionHasErrors('settlement');
        $this->actingAs($approver)->post($review, $approval)->assertSessionHasNoErrors();
        $this->post($review, $approval)->assertSessionHasErrors('settlement');
        $this->assertSame('closed', $case->fresh()->status);
        $this->assertSame(40000, $order->testSettlementEntries()->sole()->amount_minor);
        $this->assertSame(65000, app(TestSettlement::class)->balance($order)['available']);
        $this->actingAs($buyer)->get(route('buyer.disputes.show', $case))->assertSee('simulated adjustment');
    }

    public function test_simulated_payout_uses_separate_approval_and_retries_without_duplicate_posting(): void
    {
        [$order, $buyer, $supplier] = $this->order();
        $staff = $this->actor(Role::FinanceInitiator);
        $approver = $this->actor(Role::FinanceApprover);
        $url = route('admin.settlements.update', $order);
        $this->actingAs($supplier)->get(route('supplier.settlements.show', $order))->assertOk();
        $this->post($url, ['action' => 'prepare'])->assertForbidden();
        $this->actingAs($staff)->get(route('admin.settlements.index'))->assertOk()->assertSee($order->reference);
        $order->forceFill(['test_payment_amount_minor' => 104999])->save();
        $this->get(route('admin.settlements.show', $order))->assertSee('Funding mismatch');
        $this->post($url, ['action' => 'prepare', 'amount_minor' => 104999, 'note' => 'Do not settle a mismatch.'])->assertSessionHasErrors('settlement');
        $order->forceFill(['test_payment_amount_minor' => 105000])->save();
        $this->post($url, ['action' => 'prepare', 'amount_minor' => 105000, 'note' => 'Prepare reconciled funds.'])->assertSessionHasNoErrors();
        $entry = $order->testSettlementEntries()->sole();
        $data = ['entry_id' => $entry->id, 'note' => 'Checked against test records.'];
        $this->post($url, $data + ['action' => 'approve', 'version' => 1])->assertForbidden();
        $this->actingAs($approver)->post($url, $data + ['action' => 'approve', 'version' => 1])->assertSessionHasNoErrors();
        $this->actingAs($staff)->post($url, $data + ['action' => 'fail', 'version' => 2])->assertSessionHasNoErrors();
        $this->post($url, $data + ['action' => 'retry', 'version' => 3])->assertSessionHasNoErrors();
        $confirm = $data + ['action' => 'confirm', 'version' => 4, 'reference' => 'TEST-PAYOUT-001'];
        $this->actingAs($buyer)->post(route('buyer.disputes.store', $order), ['event' => 0, 'note' => 'Report needs financial review.'])->assertSessionHasNoErrors();
        $this->actingAs($staff)->post($url, $confirm)->assertSessionHasErrors('settlement');
        $this->post($url, $data + ['action' => 'void', 'version' => 4])->assertSessionHasNoErrors();

        $this->actingAs($staff)->post($url, ['action' => 'prepare', 'amount_minor' => 65000, 'note' => 'Prepare unaffected funds.'])->assertSessionHasNoErrors();
        $next = ['entry_id' => $order->testSettlementEntries()->latest('id')->firstOrFail()->id, 'note' => 'Unaffected amount checked.'];
        $this->actingAs($approver)->post($url, $next + ['action' => 'approve', 'version' => 1])->assertSessionHasNoErrors();
        $confirm = $next + ['action' => 'confirm', 'version' => 2, 'reference' => 'TEST-PAYOUT-001'];
        $this->actingAs($staff)->post($url, $confirm)->assertSessionHasNoErrors();
        $this->post($url, $confirm)->assertSessionHasErrors('settlement');
        $this->assertSame(65000, app(TestSettlement::class)->balance($order)['paid']);
        $this->assertSame(40000, app(TestSettlement::class)->balance($order)['held']);
        $this->actingAs($supplier)->get(route('supplier.settlements.show', $order))->assertOk()->assertSee('TEST-PAYOUT-001');
    }

    private function order(): array
    {
        $buyer = $this->actor(Role::Buyer);
        $owner = $this->actor(Role::Supplier);
        $supplier = Supplier::factory()->create(['owner_id' => $owner->id]);
        $product = Product::factory()->create(['supplier_id' => $supplier->id]);
        $order = DirectOrder::create([
            'buyer_id' => $buyer->id, 'supplier_id' => $supplier->id, 'product_id' => $product->id,
            'offer' => [
                'product_name' => 'Cement', 'supplier_name' => $supplier->name, 'currency' => 'NGN',
                'unit' => 'bag', 'quantity' => 10, 'unit_price_minor' => 10000, 'order_total_minor' => 105000,
            ],
        ]);
        $order->forceFill(['status' => 'completed', 'test_payment_recorded_at' => now(), 'test_payment_reference' => 'TEST-ORDER-001'])->save();
        $order->shipment()->create([
            'batch_reference' => 'LOT-9', 'packed_quantity' => 10, 'received_quantity' => 10,
            'events' => [['type' => 'shortage', 'issue' => 'damaged', 'quantity' => 4, 'case_open' => true, 'note' => 'Four damaged bags']],
        ]);

        return [$order, $buyer, $owner];
    }

    private function actor(Role $role): User
    {
        $user = User::factory()->create();
        $user->roleAssignments()->create(['role' => $role]);

        return $user;
    }
}
