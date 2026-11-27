<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\BuyerProject;
use App\Models\MaterialRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class BuyerProjectsTest extends TestCase
{
    use RefreshDatabase;

    public function test_buyer_can_convert_a_private_project_line_to_one_sourcing_request(): void
    {
        $buyer = User::factory()->create();
        $other = User::factory()->create();
        foreach ([$buyer, $other] as $user) {
            $user->roleAssignments()->create(['role' => Role::Buyer]);
        }

        $this->actingAs($buyer)->get(route('buyer.projects.index'))->assertOk();
        $this->post(route('buyer.projects.store'), ['name' => 'Ikeja build'])->assertSessionHasNoErrors();
        $project = BuyerProject::sole();
        $details = ['material' => 'Washed sand', 'specification' => 'Fine grade, 2 mm maximum', 'quantity' => 12, 'unit' => 'tonnes'];
        $this->post(route('buyer.projects.lines.store', $project), $details)->assertSessionHasNoErrors();
        $line = $project->lines()->sole();
        $this->assertDatabaseCount('material_requests', 0);

        $revise = route('buyer.projects.lines.revise', [$project, $line]);
        $this->post($revise, array_replace($details, ['quantity' => 14, 'estimated_unit_price' => '125.25', 'revision' => 0]))->assertSessionHasNoErrors();
        $this->post($revise, $details + ['revision' => 0])->assertSessionHasErrors('revision');
        $details['quantity'] = 14;
        $this->assertSame(12, $line->fresh()->revision_history[0]['quantity']);
        $this->assertSame(12525, $line->fresh()->estimated_unit_minor);
        $csv = "material,specification,quantity,unit,estimated_unit_price\nSand,Fine,3,tonnes,12.50\n";
        $upload = fn (string $contents) => UploadedFile::fake()->createWithContent('boq.csv', $contents);
        $import = route('buyer.projects.import', $project);
        $this->post($import, ['csv' => $upload($csv."Bad,Invalid,-1,tonne,0\n")])->assertSessionHasErrors('csv');
        $this->assertSame(1, $project->lines()->count());
        $this->post($import, ['csv' => $upload($csv)])->assertSessionHasNoErrors();
        $this->get(route('buyer.projects.export', $project))->assertDownload('project-'.$project->id.'-boq.csv');

        $page = route('buyer.projects.show', $project);
        $convert = route('buyer.projects.lines.request', [$project, $line]);
        $delivery = ['revision' => 1, 'destination' => 'Ikeja', 'needed_on' => now()->addWeek()->toDateString()];
        $this->actingAs($other)->get($page)->assertNotFound();
        $this->post($convert, $delivery)->assertNotFound();
        $this->actingAs($buyer)->get($page)->assertSee('Fine grade, 2 mm maximum');
        $this->post($convert, $delivery + ['quantity' => 999])->assertSessionHasNoErrors();
        $material = MaterialRequest::sole();
        $this->assertDatabaseHas('material_requests', $details + ['destination' => $delivery['destination'], 'buyer_id' => $buyer->id]);
        $this->assertSame($delivery['needed_on'], $material->needed_on->toDateString());
        $this->post($convert, $delivery)->assertRedirect(route('buyer.material-requests.show', $material));
        $this->assertDatabaseCount('material_requests', 1);
        $this->assertDatabaseCount('direct_orders', 0);
        $this->get($page)->assertSee('View sourcing request');
    }
}
