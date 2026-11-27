<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\DemandPool;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DemandPoolsTest extends TestCase
{
    use RefreshDatabase;

    public function test_fixed_offer_converts_only_funded_consented_quantities_once(): void
    {
        [$pool, $product, $staff, $supplier] = $this->publishPool();
        $first = $this->actor(Role::Buyer);
        $second = $this->actor(Role::Buyer);
        $this->contribute($pool, $first, 40);
        $this->contribute($pool, $second, 60);
        [$firstEntry, $secondEntry] = $pool->contributions()->orderBy('id')->get();
        $transition = route('admin.pools.transition', $pool);
        $checklist = ['action' => 'lock', 'quote_confirmed' => '1', 'logistics_confirmed' => '1'];
        $this->actingAs($staff)->get(route('admin.pools.show', $pool))->assertOk()->assertSee('Record test funding');
        $this->post($transition, $checklist)->assertSessionHasErrors('pool');
        $this->post(route('admin.pools.fund', [$pool, $firstEntry]))->assertSessionHasNoErrors();
        $this->post($transition, $checklist)->assertSessionHasErrors('pool');
        $this->post(route('admin.pools.fund', [$pool, $secondEntry]))->assertSessionHasNoErrors();
        $this->post($transition, ['action' => 'lock'])->assertSessionHasErrors(['quote_confirmed', 'logistics_confirmed']);
        $this->post($transition, $checklist)->assertSessionHasNoErrors();
        $this->assertSame(400, (int) $product->fresh()->stock_quantity);
        $this->actingAs($first)->post(route('buyer.pools.release', [$pool, $firstEntry]))->assertSessionHasErrors('pool');

        $accept = route('supplier.pools.transition', $pool);
        $this->actingAs($this->actor(Role::Supplier))->post($accept, ['action' => 'accept'])->assertNotFound();
        $this->actingAs($supplier)->get(route('supplier.pools.show', $pool))->assertOk()->assertSee('Accept consolidated order');
        $this->post($accept, ['action' => 'accept'])->assertSessionHasNoErrors();
        $this->post($accept, ['action' => 'accept'])->assertSessionHasErrors('pool');
        $this->assertDatabaseCount('direct_orders', 2);
        $this->assertSame('converted', $pool->fresh()->status);
        $this->assertSame(60000000, (int) $pool->contributions()->where('status', 'allocated')->sum('amount_minor'));
        $this->assertSame(400, (int) $product->fresh()->stock_quantity);

        $order = $firstEntry->fresh()->direct_order_id;
        $this->post(route('supplier.orders.lifecycle', $order), ['action' => 'handoff'])->assertSessionHasNoErrors();
        $this->actingAs($first)->get(route('buyer.pools.show', $pool))->assertOk()->assertSee('View order');
        $this->get(route('buyer.orders.show', $order))->assertOk()->assertSee('Confirm collection');
        $this->post(route('buyer.orders.lifecycle', $order), ['action' => 'complete'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('direct_orders', ['id' => $order, 'status' => 'completed']);
    }

    public function test_expired_purchase_order_releases_stock_without_rolling_buyers_into_a_revision(): void
    {
        [$pool, $product, $staff, $supplier] = $this->publishPool();
        $buyer = $this->actor(Role::Buyer);
        $this->contribute($pool, $buyer, 100);
        $entry = $pool->contributions()->sole();
        $this->actingAs($staff)->post(route('admin.pools.fund', [$pool, $entry]))->assertSessionHasNoErrors();
        $this->post(route('admin.pools.transition', $pool), ['action' => 'lock', 'quote_confirmed' => '1', 'logistics_confirmed' => '1'])->assertSessionHasNoErrors();
        $this->travel(2)->hours();
        $this->actingAs($supplier)->post(route('supplier.pools.transition', $pool), ['action' => 'accept'])->assertSessionHasErrors('pool');
        $this->artisan('pools:expire')->assertSuccessful();
        $this->artisan('pools:expire')->assertSuccessful();
        $this->assertSame('expired', $pool->fresh()->status);
        $this->assertSame('released', $entry->fresh()->status);
        $this->assertSame(500, (int) $product->fresh()->stock_quantity);
        $this->assertDatabaseCount('direct_orders', 0);

        $this->actingAs($staff)->post(route('admin.pools.store'), $this->offer($product) + ['replaces_id' => $pool->id])->assertSessionHasNoErrors();
        $replacement = DemandPool::where('replaces_id', $pool->id)->sole();
        $this->assertSame(0, $replacement->contributions()->count());
    }

    public function test_funding_the_last_slot_rejects_a_competing_contribution_and_stale_review(): void
    {
        [$pool, , $staff] = $this->publishPool();
        $first = $this->actor(Role::Buyer);
        $second = $this->actor(Role::Buyer);
        $late = $this->actor(Role::Buyer);
        $this->contribute($pool, $first, 100);
        $this->contribute($pool, $second, 100);
        $confirmation = $this->actingAs($late)
            ->post(route('buyer.pools.review', $pool), ['quantity' => 100])
            ->assertOk()->viewData('confirmation');

        [$winner, $other] = $pool->contributions()->orderBy('id')->get();
        $this->actingAs($staff)->post(route('admin.pools.fund', [$pool, $winner]))->assertSessionHasNoErrors();
        $this->post(route('admin.pools.fund', [$pool, $other]))->assertSessionHasErrors('pool');
        $this->assertSame(100, (int) $pool->contributions()->where('status', 'funded')->sum('quantity'));

        $this->actingAs($late)->post(route('buyer.pools.contribute', $pool), [
            'confirmation' => $confirmation,
            'consent' => '1',
        ])->assertSessionHasErrors('pool');
        $this->assertFalse($pool->contributions()->where('buyer_id', $late->id)->exists());
        $this->get(route('buyer.pools.show', $pool))->assertSee('This offer has reached its funding target.');
    }

    private function contribute(DemandPool $pool, User $buyer, int $quantity): void
    {
        $confirmation = $this->actingAs($buyer)->post(route('buyer.pools.review', $pool), ['quantity' => $quantity])
            ->assertOk()->assertSee('Review contribution')->viewData('confirmation');
        $data = ['confirmation' => $confirmation, 'consent' => '1'];
        $this->post(route('buyer.pools.contribute', $pool), $data)->assertSessionHasNoErrors();
        $this->post(route('buyer.pools.contribute', $pool), $data)->assertSessionHasNoErrors();
        $this->assertSame(1, $pool->contributions()->where('buyer_id', $buyer->id)->count());
    }

    private function publishPool(): array
    {
        $owner = $this->actor(Role::Supplier);
        $supplier = Supplier::factory()->create([
            'owner_id' => $owner->id,
            'status' => 'approved',
            'approved_materials' => ['cement'],
            'approved_markets' => ['Lagos'],
        ]);
        $product = Product::factory()->create([
            'supplier_id' => $supplier->id,
            'status' => 'published',
            'published_at' => now(),
            'price_tiers' => [['minimum_quantity' => 100, 'price_minor' => 600000]],
        ]);
        $staff = $this->actor(Role::ProcurementSpecialist);
        $this->actingAs($staff)->get(route('admin.pools.create'))->assertOk()->assertSee($product->name);
        $this->post(route('admin.pools.store'), $this->offer($product))->assertSessionHasNoErrors();

        return [DemandPool::sole(), $product, $staff, $owner];
    }

    private function offer(Product $product): array
    {
        return ['product_id' => $product->id, 'market' => 'Lagos', 'target' => 100, 'buyer_minimum' => 20, 'deadline' => now()->addHour()->format('Y-m-d H:i:s')];
    }

    private function actor(Role $role): User
    {
        $user = User::factory()->create();
        $user->roleAssignments()->create(['role' => $role]);

        return $user;
    }
}
