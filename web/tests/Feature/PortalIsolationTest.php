<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\User;
use Database\Seeders\DemoCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class PortalIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_account_pages_keep_navigation_inside_their_portal(): void
    {
        foreach (['buyer', 'supplier', 'admin'] as $portal) {
            foreach (['sign-in', 'forgot-password', 'reset-link-sent', 'reset-password/test-token'] as $page) {
                $response = $this->get('/'.$portal.'/'.$page)->assertOk();
                foreach (array_diff(['buyer', 'supplier', 'admin'], [$portal]) as $other) {
                    $response->assertDontSee('href="'.route($other.'.login').'"', false);
                }
                if ($portal !== 'buyer') {
                    $response->assertDontSee('href="'.route('catalog').'"', false);
                }
            }
        }
        $this->get('/')->assertDontSee('href="'.route('supplier.login').'"', false)->assertDontSee('href="'.route('admin.login').'"', false);
    }

    public function test_supplier_and_staff_workspace_and_logout_stay_in_their_portal(): void
    {
        foreach (['supplier' => Role::Supplier, 'admin' => Role::SupplierReviewer] as $portal => $role) {
            $user = User::factory()->create();
            $user->roleAssignments()->create(['role' => $role]);
            $this->actingAs($user)->get('/'.$portal)->assertRedirect($portal === 'supplier' ? '/supplier/application' : '/admin/suppliers');
            $this->post('/'.$portal.'/sign-out')->assertRedirect('/'.$portal.'/sign-in');
            $this->assertGuest();
        }
    }

    public function test_staging_requires_explicit_simulation_and_production_hides_simulation_and_demo_listings(): void
    {
        $this->seed(DemoCatalogSeeder::class);
        $user = User::factory()->create();
        $user->roleAssignments()->create(['role' => Role::AccessAdministrator]);
        $this->actingAs($user);

        $this->app->instance('env', 'staging');
        config(['commerce.simulation_enabled' => false]);
        $this->get(route('admin.test-payments.index'))->assertNotFound();
        config(['commerce.simulation_enabled' => true]);
        $this->get(route('admin.test-payments.index'))->assertOk();

        $this->app->instance('env', 'production');
        $this->get(route('admin.test-payments.index'))->assertNotFound();
        $this->get(route('products.show', 'cement-50kg-grade-425'))->assertNotFound();
    }

    private function configureDomains(array $domains): void
    {
        foreach ($domains as $portal => $domain) {
            config(["portals.$portal.domain" => $domain]);
        }
        $this->app['router']->setRoutes(new RouteCollection);
        Route::middleware('web')->group(base_path('routes/web.php'));
        $this->app['router']->getRoutes()->refreshNameLookups();
    }

    public function test_configured_domains_only_serve_their_own_portal_routes(): void
    {
        $this->configureDomains(['buyer' => 'buyers.sbc.test', 'supplier' => 'suppliers.sbc.test', 'admin' => 'staff.sbc.test']);
        $this->get('http://buyers.sbc.test/')->assertOk();
        $this->get('http://suppliers.sbc.test/supplier/sign-in')->assertOk();
        $this->get('http://staff.sbc.test/admin/sign-in')->assertOk();
        $this->get('http://buyers.sbc.test/supplier/sign-in')->assertNotFound();
        $this->get('http://suppliers.sbc.test/buyer/sign-in')->assertNotFound();
        $this->get('http://suppliers.sbc.test/')->assertNotFound();
        $this->get('http://staff.sbc.test/buyer/sign-in')->assertNotFound();
    }

    public function test_partial_domain_configuration_does_not_expose_buyer_routes_on_supplier_host(): void
    {
        $this->configureDomains(['supplier' => 'suppliers.sbc.test']);
        $this->get('http://suppliers.sbc.test/supplier/sign-in')->assertOk();
        $this->get('http://suppliers.sbc.test/')->assertNotFound();
        $this->get('http://suppliers.sbc.test/buyer/sign-in')->assertNotFound();
        $this->get('http://suppliers.sbc.test/materials/any')->assertNotFound();
    }
}
