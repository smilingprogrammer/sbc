<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\DirectOrder;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DirectOrdersTest extends TestCase
{
    use RefreshDatabase;

    public function test_order_keeps_reviewed_terms_and_only_the_parties_can_view_or_decide_it(): void
    {
        $listing = $this->listing();
        $buyer = $this->actor(Role::Buyer);
        $this->actingAs($buyer)->get(route('products.show', $listing->slug))->assertSee('Request direct order');
        $this->get(route('buyer.orders.create', $listing))->assertOk();
        $confirmation = $this->review($listing);
        $submit = route('buyer.orders.store', $listing);
        $this->post($submit, ['confirmation' => $confirmation, 'price_minor' => 1])->assertRedirect();
        $order = DirectOrder::sole();
        $this->assertSame(63001500, $order->offer['goods_total_minor']);
        $this->assertSame('Lagos', $order->offer['market']);
        $this->post($submit, ['confirmation' => $confirmation])->assertRedirect(route('buyer.orders.show', $order));
        $this->assertDatabaseCount('direct_orders', 1);

        $buyerDetail = route('buyer.orders.show', $order);
        $supplierDetail = route('supplier.orders.show', $order);
        $decision = route('supplier.orders.decide', $order);
        $this->actingAs($this->actor(Role::Buyer))->get($buyerDetail)->assertNotFound();
        $this->actingAs($this->actor(Role::Supplier))->get($supplierDetail)->assertNotFound();
        $this->post($decision, ['decision' => 'accepted'])->assertNotFound();
        $this->actingAs($buyer)->post($decision, ['decision' => 'accepted'])->assertForbidden();

        $listing->update(['price_minor' => 800000, 'status' => 'paused']);
        $this->actingAs($listing->supplier->owner)->get(route('supplier.orders.index'))->assertOk()->assertSee($order->reference);
        $this->get($supplierDetail)->assertOk()->assertSee('₦630,015')->assertSee('Grade 32.5R, 50kg');
        $this->post($decision, ['decision' => 'accepted'])->assertRedirect($supplierDetail);
        $this->from($supplierDetail)->post($decision, ['decision' => 'declined', 'reason' => 'Changed mind'])->assertSessionHasErrors('decision');
        $this->actingAs($buyer)->get(route('buyer.orders.index'))->assertOk()->assertSee($order->reference);
        $this->get($buyerDetail)->assertOk()->assertSee('Accepted')->assertSee('₦630,015')->assertDontSee('New specification');
        $cancel = route('buyer.orders.lifecycle', $order);
        $this->post($cancel, ['action' => 'cancel', 'reason' => 'Project postponed'])->assertSessionHasNoErrors();
        $this->post($cancel, ['action' => 'cancel', 'reason' => 'Duplicate'])->assertSessionHasErrors('action');
        $this->assertSame(500, (int) $listing->fresh()->stock_quantity);
        $this->assertNotNull($order->fresh()->stock_released_at);
        $listing->update(['specification' => 'New specification']);
        $this->actingAs($listing->supplier->owner)->get($supplierDetail)->assertSee('Project postponed')->assertDontSee('New specification');
    }

    public function test_stale_or_foreign_reviews_are_rejected_and_decline_is_visible_to_the_buyer(): void
    {
        $listing = $this->listing();
        $buyer = $this->actor(Role::Buyer);
        $this->actingAs($buyer);
        $this->post(route('buyer.orders.review', $listing), ['quantity' => 501, 'market' => 'Abuja'])
            ->assertSessionHasErrors(['quantity', 'market']);
        $confirmation = $this->review($listing);
        $submit = route('buyer.orders.store', $listing);
        $this->actingAs($this->actor(Role::Buyer))->post($submit, ['confirmation' => $confirmation])->assertSessionHasErrors('offer');
        $this->actingAs($buyer);
        $listing->update(['price_tiers' => [['minimum_quantity' => 100, 'price_minor' => 640015]]]);
        $this->post($submit, ['confirmation' => $confirmation])->assertSessionHasErrors('offer');
        $this->assertDatabaseCount('direct_orders', 0);
        $confirmation = $this->review($listing, '₦640,015');
        $this->post($submit, ['confirmation' => $confirmation])->assertSessionHasNoErrors();
        $order = DirectOrder::sole();

        $supplier = $listing->supplier;
        $supplier->update(['status' => 'suspended']);
        $decision = route('supplier.orders.decide', $order);
        $this->actingAs($supplier->owner)->post($decision, ['decision' => 'accepted'])->assertSessionHasErrors('decision');
        $this->post($decision, ['decision' => 'declined', 'reason' => 'Unable to supply the requested quantity.'])->assertSessionHasNoErrors();
        $this->actingAs($buyer)->get(route('buyer.orders.show', $order))->assertOk()->assertSee('Declined')->assertSee('Unable to supply the requested quantity.');
    }

    public function test_delivery_total_stock_reservation_and_manual_test_payment_across_portals(): void
    {
        $listing = $this->listing();
        $listing->update(['stock_quantity' => 150, 'delivery_fee_minor' => 250050]);
        $buyer = $this->actor(Role::Buyer);
        $this->actingAs($buyer);
        $review = route('buyer.orders.review', $listing);
        $submit = route('buyer.orders.store', $listing);
        $delivery = ['quantity' => 100, 'market' => 'Lagos', 'fulfillment' => 'delivery'];
        $this->post($review, $delivery)->assertSessionHasErrors('delivery_address');
        $confirmation = $this->post($review, $delivery + ['delivery_address' => '14 Example Road, Ikeja'])
            ->assertOk()->assertSee('₦632,515.50')->assertSee('14 Example Road, Ikeja')->viewData('confirmation');
        $this->post(route('buyer.orders.edit', $listing), ['confirmation' => $confirmation])
            ->assertRedirect(route('buyer.orders.create', $listing))
            ->assertSessionHasInput('delivery_address', '14 Example Road, Ikeja');
        $this->post($submit, ['confirmation' => $confirmation])->assertSessionHasNoErrors();
        $deliveryOrder = DirectOrder::sole();
        $this->assertSame(63251550, $deliveryOrder->offer['order_total_minor']);
        $this->assertSame('14 Example Road, Ikeja', $deliveryOrder->offer['delivery_address']);

        $pickup = $this->review($listing);
        $this->post($submit, ['confirmation' => $pickup])->assertSessionHasNoErrors();
        $pickupOrder = DirectOrder::where('id', '!=', $deliveryOrder->id)->sole();
        $this->assertSame(63001500, $pickupOrder->offer['order_total_minor']);
        $this->assertNull($pickupOrder->offer['delivery_address']);

        $owner = $listing->supplier->owner;
        $this->actingAs($owner)->get(route('supplier.orders.index'))->assertOk()->assertSee('New activity');
        $this->get(route('supplier.orders.show', $deliveryOrder))->assertOk()->assertSee('14 Example Road, Ikeja');
        $this->assertSame(1, $owner->unreadDirectOrderUpdates()->count());
        $this->post(route('supplier.orders.decide', $deliveryOrder), ['decision' => 'accepted'])->assertSessionHasNoErrors();
        $this->post(route('supplier.orders.decide', $pickupOrder), ['decision' => 'accepted'])->assertSessionHasErrors('decision');
        $this->assertSame(50, (int) $listing->fresh()->stock_quantity);
        $this->assertSame('pending', $pickupOrder->fresh()->status);
        $this->assertNotNull($deliveryOrder->fresh()->stock_reserved_at);

        $payment = route('admin.test-payments.store', $deliveryOrder);
        $entry = ['reference' => 'TEST-SBC-001', 'amount' => '632515.50'];
        $this->post($payment, $entry)->assertForbidden();
        $this->actingAs($this->actor(Role::AccessAdministrator));
        $this->get(route('admin.test-payments.index'))->assertOk()->assertSee('₦632,515.50');
        $this->post($payment, array_replace($entry, ['amount' => '632515.49']))->assertSessionHasErrors('amount');
        $this->post($payment, $entry)->assertSessionHasNoErrors();
        $this->post($payment, array_replace($entry, ['reference' => 'TEST-SBC-002']))->assertSessionHasErrors('reference');
        $this->assertSame(2, $buyer->unreadDirectOrderUpdates()->count());
        $this->actingAs($buyer)->get(route('buyer.orders.show', $deliveryOrder))->assertOk()->assertSee('Test payment recorded')->assertSee('TEST-SBC-001');
        $this->assertSame(0, $buyer->unreadDirectOrderUpdates()->count());
        $buyerLifecycle = route('buyer.orders.lifecycle', $deliveryOrder);
        $supplierLifecycle = route('supplier.orders.lifecycle', $deliveryOrder);
        $this->post($buyerLifecycle, ['action' => 'complete'])->assertSessionHasErrors('action');
        $this->actingAs($owner)->post($supplierLifecycle, ['action' => 'handoff'])->assertSessionHasNoErrors();
        $this->actingAs($buyer)->post($buyerLifecycle, ['action' => 'cancel', 'reason' => 'Too late'])->assertSessionHasErrors('action');
        $this->post($buyerLifecycle, ['action' => 'complete'])->assertSessionHasNoErrors();
        $this->assertSame('completed', $deliveryOrder->fresh()->status);
        $this->assertSame(50, (int) $listing->fresh()->stock_quantity);
    }

    private function actor(Role $role): User
    {
        $user = User::factory()->create();
        $user->roleAssignments()->create(['role' => $role]);

        return $user;
    }

    private function listing(): Product
    {
        $supplier = Supplier::factory()->create([
            'owner_id' => $this->actor(Role::Supplier)->id,
            'status' => 'approved',
            'approved_materials' => ['cement'],
            'approved_markets' => ['Lagos'],
        ]);

        return Product::factory()->create([
            'supplier_id' => $supplier->id,
            'status' => 'published',
            'published_at' => now(),
            'minimum_quantity' => 50,
            'price_tiers' => [['minimum_quantity' => 100, 'price_minor' => 630015]],
        ]);
    }

    private function review(Product $listing, string $expectedTotal = '₦630,015'): string
    {
        return $this->post(route('buyer.orders.review', $listing), ['quantity' => 100, 'market' => 'Lagos'])
            ->assertOk()
            ->assertSee($expectedTotal)
            ->viewData('confirmation');
    }
}
