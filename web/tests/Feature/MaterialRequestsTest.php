<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\DirectOrder;
use App\Models\MaterialRequest;
use App\Models\Product;
use App\Models\SourcingMatch;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MaterialRequestsTest extends TestCase
{
    use RefreshDatabase;

    public function test_buyer_submits_a_private_request_and_staff_can_clarify_and_close_it(): void
    {
        Storage::fake('local');
        $buyer = $this->actor(Role::Buyer);
        $this->actingAs($buyer)->get(route('buyer.material-requests.create'))->assertOk();
        $this->post(route('buyer.material-requests.store'), [
            'material' => 'Washed plaster sand',
            'specification' => 'Fine grade. Include a sieve analysis.',
            'quantity' => 10,
            'unit' => 'tonnes',
            'destination' => 'Ikeja, Lagos',
            'needed_on' => now()->addWeek()->toDateString(),
            'attachment' => UploadedFile::fake()->image('spec.png'),
        ])->assertSessionHasNoErrors();

        $material = MaterialRequest::sole();
        Storage::disk('local')->assertExists($material->attachment_path);
        $buyerPage = route('buyer.material-requests.show', $material);
        $attachment = route('buyer.material-requests.attachment', $material);
        $this->get($buyerPage)->assertOk()->assertSee('Fine grade.');
        $this->get($attachment)->assertDownload('material-specification.png');
        $this->actingAs($this->actor(Role::Buyer))->get($buyerPage)->assertNotFound();
        $this->get($attachment)->assertNotFound();
        $this->get(route('admin.material-requests.attachment', $material))->assertForbidden();

        $staff = $this->actor(Role::ProcurementSpecialist);
        $adminResponse = route('admin.material-requests.respond', $material);
        $this->actingAs($staff)->get(route('admin.material-requests.index'))->assertOk()->assertSee('Washed plaster sand');
        $this->get(route('admin.material-requests.attachment', $material))->assertDownload();
        $this->post($adminResponse, ['action' => 'needs_clarification', 'message' => 'What is the maximum grain size?'])->assertSessionHasNoErrors();
        $this->actingAs($buyer)->get($buyerPage)->assertSee('What is the maximum grain size?');
        $this->post(route('buyer.material-requests.respond', $material), ['action' => 'submitted', 'message' => 'Maximum 2 mm.'])->assertSessionHasNoErrors();
        $this->actingAs($staff)->post($adminResponse, ['action' => 'unmatched', 'message' => 'No suitable source found.'])->assertSessionHasNoErrors();
        $this->post($adminResponse, ['action' => 'needs_clarification', 'message' => 'Stale action'])->assertSessionHasErrors('action');
        $this->actingAs($buyer)->get($buyerPage)->assertSee('Unmatched')->assertSee('Maximum 2 mm.')->assertSee('No suitable source found.');
        $this->assertDatabaseCount('direct_orders', 0);
    }

    public function test_scoped_matching_quote_revisions_and_exact_buyer_consent(): void
    {
        $buyer = $this->actor(Role::Buyer);
        $staff = $this->actor(Role::ProcurementSpecialist);
        $owner = $this->actor(Role::Supplier);
        $supplier = Supplier::factory()->create([
            'owner_id' => $owner->id, 'status' => 'approved',
            'approved_materials' => ['aggregates'], 'approved_markets' => ['Lagos'],
        ]);
        $material = MaterialRequest::create([
            'buyer_id' => $buyer->id, 'material' => 'Plaster sand', 'specification' => 'Fine grade',
            'quantity' => 10, 'unit' => 'tonnes', 'destination' => 'Ikeja, Lagos', 'needed_on' => now()->addWeek(),
        ]);
        $matchUrl = route('admin.material-requests.match', $material);
        $data = ['supplier_id' => $supplier->id, 'category' => 'aggregates', 'market' => 'Lagos', 'reason' => 'Approved for Lagos aggregate supply.'];
        $this->actingAs($staff)->post($matchUrl, array_replace($data, ['market' => 'Abuja']))->assertSessionHasErrors('quote');
        $this->post($matchUrl, $data)->assertSessionHasNoErrors();
        $match = SourcingMatch::sole();
        $page = route('supplier.sourcing.show', $match);
        $this->actingAs($this->actor(Role::Supplier))->get($page)->assertNotFound();
        $this->actingAs($owner)->get($page)->assertOk()->assertSee('Fine grade');

        $quoteUrl = route('supplier.sourcing.quote', $match);
        $terms = [
            'specification' => 'Washed fine sand', 'price' => '3250.15',
            'delivery_terms' => 'Delivered to Ikeja', 'fulfillment' => 'delivery', 'dispatch_origin' => 'Ikeja depot', 'available_on' => now()->addDay()->toDateString(),
            'valid_until' => now()->addDays(2)->format('Y-m-d\TH:i'),
            'previous_version' => 0, 'request_revision' => 0,
        ];
        $this->post($quoteUrl, $terms)->assertSessionHasNoErrors();
        $incomplete = $match->quotes()->sole();
        $award = fn ($quote) => route('admin.material-requests.award', [$material, $quote]);
        $accept = fn ($quote) => route('buyer.material-requests.accept', [$material, $quote]);
        $this->actingAs($staff)->get(route('admin.material-requests.show', $material))->assertOk()->assertSee('Delivery cost missing');
        $this->post($award($incomplete), ['reason' => 'Review'])->assertSessionHasErrors('quote');

        $this->actingAs($owner)->post($quoteUrl, array_replace($terms, ['delivery_fee' => '500.50', 'previous_version' => 1]))->assertSessionHasNoErrors();
        $firstComplete = $match->quotes()->where('version', 2)->sole();
        $this->actingAs($staff)->post($award($firstComplete), ['reason' => 'Specification and delivery match.'])->assertSessionHasNoErrors();
        $this->actingAs($owner)->post($quoteUrl, array_replace($terms, ['delivery_fee' => '600.50', 'previous_version' => 2]))->assertSessionHasNoErrors();
        $revised = $match->quotes()->where('version', 3)->sole();
        $this->actingAs($buyer)->post($accept($firstComplete), ['consent' => '1'])->assertSessionHasErrors('quote');
        $this->actingAs($staff)->post($award($revised), ['reason' => 'Complete updated price.'])->assertSessionHasNoErrors();
        $this->actingAs($buyer)->get(route('buyer.material-requests.show', $material))->assertOk()->assertSee('₦33,102');
        $this->post($accept($revised), ['consent' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(3310200, $material->fresh()->accepted_terms['total_minor']);
        $this->assertSame(3, $material->fresh()->accepted_terms['quote_version']);
        $this->actingAs($owner)->post(route('supplier.sourcing.withdraw', $revised))->assertSessionHasErrors('quote');
        $this->assertDatabaseCount('direct_orders', 0);
        $listing = Product::factory()->create([
            'supplier_id' => $supplier->id, 'category' => 'aggregates', 'unit' => 'tonnes',
            'specification' => 'Wrong material', 'location' => 'Ikeja depot', 'served_markets' => ['Lagos'],
            'status' => 'published', 'published_at' => now(), 'stock_quantity' => 10,
        ]);
        $convert = route('admin.material-requests.convert', $material);
        $this->actingAs($staff)->post($convert, ['product_id' => $listing->id])->assertSessionHasErrors('conversion');
        $listing->update(['specification' => 'Washed fine sand']);
        $this->post($convert, ['product_id' => $listing->id])->assertSessionHasNoErrors();
        $this->post($convert, ['product_id' => $listing->id])->assertSessionHasNoErrors();
        $order = DirectOrder::sole();
        $this->assertSame(3310200, $order->offer['order_total_minor']);
        $this->assertSame(0, (int) $listing->fresh()->stock_quantity);
    }

    private function actor(Role $role): User
    {
        $user = User::factory()->create();
        $user->roleAssignments()->create(['role' => $role]);

        return $user;
    }
}
