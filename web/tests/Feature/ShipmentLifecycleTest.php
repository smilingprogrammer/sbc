<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\DirectOrder;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ShipmentLifecycleTest extends TestCase
{
    use RefreshDatabase;

    public function test_hub_events_do_not_complete_the_buyer_allocation_and_receipts_cannot_be_replayed(): void
    {
        Storage::fake('local');
        $owner = $this->actor(Role::Supplier);
        $buyer = $this->actor(Role::Buyer);
        $staff = $this->actor(Role::LogisticsCoordinator);
        $supplier = Supplier::factory()->create([
            'owner_id' => $owner->id, 'status' => 'approved', 'approved_materials' => ['cement'], 'approved_markets' => ['Lagos'],
        ]);
        $product = Product::factory()->create(['supplier_id' => $supplier->id]);
        $order = DirectOrder::create([
            'buyer_id' => $buyer->id, 'supplier_id' => $supplier->id, 'product_id' => $product->id,
            'offer' => ['category' => 'cement', 'market' => 'Lagos', 'quantity' => 50, 'fulfillment' => 'delivery'],
        ]);
        $order->forceFill(['status' => 'accepted', 'stock_reserved_at' => now(), 'decided_at' => now()])->save();

        $supplierUpdate = route('supplier.shipments.update', $order);
        $staffUpdate = route('admin.shipments.update', $order);
        $buyerUpdate = route('buyer.shipments.update', $order);
        $this->actingAs($owner)->post($supplierUpdate, ['action' => 'pack', 'version' => 0, 'batch_reference' => 'LOT-1', 'packed_quantity' => 50])->assertSessionHasNoErrors();
        $this->post(route('supplier.orders.lifecycle', $order), ['action' => 'handoff'])->assertSessionHasErrors('action');
        $this->post($supplierUpdate, ['action' => 'document', 'version' => 1, 'document_type' => 'packing_list', 'document' => UploadedFile::fake()->image('packing.png')])->assertSessionHasNoErrors();
        $this->actingAs($this->actor(Role::Buyer))->get(route('buyer.shipments.download', [$order, 1]))->assertNotFound();
        $this->actingAs($buyer)->get(route('buyer.shipments.download', [$order, 1]))->assertDownload();
        $plan = ['action' => 'plan', 'version' => 2, 'carrier' => 'Carrier', 'hub' => 'Depot', 'instructions' => 'Gate A', 'capacity' => 50];
        $this->actingAs($staff)->post($staffUpdate, array_replace($plan, ['capacity' => 49]))->assertSessionHasErrors('shipment');
        $this->post($staffUpdate, $plan)->assertSessionHasNoErrors();
        $this->actingAs($owner)->post($supplierUpdate, ['action' => 'handoff', 'version' => 3])->assertSessionHasNoErrors();
        $this->actingAs($staff)->post($staffUpdate, ['action' => 'hub_received', 'version' => 4, 'quantity' => 50])->assertSessionHasNoErrors();
        $this->assertSame('dispatched', $order->fresh()->status);
        $this->actingAs($buyer)->post($buyerUpdate, ['action' => 'receipt', 'version' => 5, 'quantity' => 20])->assertSessionHasErrors('shipment');
        $this->actingAs($staff)->post($staffUpdate, ['action' => 'hub_dispatched', 'version' => 5, 'quantity' => 50])->assertSessionHasNoErrors();
        $receipt = ['action' => 'receipt', 'version' => 6, 'quantity' => 20];
        $this->actingAs($buyer)->post($buyerUpdate, $receipt)->assertSessionHasNoErrors();
        $this->post($buyerUpdate, $receipt)->assertSessionHasErrors('shipment');
        $this->post($buyerUpdate, ['action' => 'shortage', 'version' => 7, 'issue' => 'damaged', 'quantity' => 10, 'note' => 'Ten damaged units'])->assertSessionHasNoErrors();
        $this->post($buyerUpdate, ['action' => 'receipt', 'version' => 8, 'quantity' => 31])->assertSessionHasErrors('shipment');
        $this->assertSame(20, $order->shipment()->firstOrFail()->received_quantity);
        $this->post($buyerUpdate, ['action' => 'receipt', 'version' => 8, 'quantity' => 30])->assertSessionHasNoErrors();
        $this->assertSame('completed', $order->fresh()->status);
        $this->actingAs($staff)->post($staffUpdate, ['action' => 'resolve', 'version' => 9, 'exception' => 7, 'note' => 'Replacement was received.'])->assertSessionHasNoErrors();
        $this->assertSame([], $order->shipment()->firstOrFail()->openExceptions());
    }

    private function actor(Role $role): User
    {
        $user = User::factory()->create();
        $user->roleAssignments()->create(['role' => $role]);

        return $user;
    }
}
