<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\MaterialRequest;
use App\Models\OrderDispute;
use App\Models\Product;
use App\Support\SimulatedCommerce;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class AdminOperationsController extends Controller
{
    public function __invoke(Request $request): View
    {
        $queues = [];
        $user = $request->user();
        if ($user->hasRole(Role::SupplierReviewer)) {
            $queues[] = ['Supplier applications', 'Review business evidence and assign applications.', route('admin.suppliers.queue'), null];
            $queues[] = ['Product reviews', 'Review submitted listings and their evidence.', route('admin.products.index', ['status' => 'under_review']), Product::where('status', 'under_review')->count()];
        }
        if ($user->canOperate('procurement')) {
            $queues[] = ['Material requests', 'Match buyers with suppliers and review quotes.', route('admin.material-requests.index'), MaterialRequest::where('status', 'submitted')->count()];
            if (SimulatedCommerce::enabled()) {
                $queues[] = ['Demand pools', 'Review funded contributions and coordinate pool closing.', route('admin.pools.index'), null];
            }
        }
        if ($user->canOperate('support')) {
            $queues[] = ['Support cases', 'Review open disputes and proposed resolutions.', route('admin.disputes.index'), OrderDispute::whereIn('status', ['open', 'proposed'])->count()];
        }
        if ($user->canOperate('logistics')) {
            $queues[] = ['Shipments', 'Plan handoffs and monitor delivery exceptions.', route('admin.shipments.index'), null];
        }
        if (SimulatedCommerce::enabled() && $user->canOperate('finance')) {
            $queues[] = ['Test settlement', 'Review simulated balances and payouts.', route('admin.settlements.index'), null];
        }
        if (SimulatedCommerce::enabled() && $user->canOperate('finance_initiate')) {
            $queues[] = ['Test payments', 'Record and verify simulated order funding.', route('admin.test-payments.index'), null];
        }
        if ($user->hasRole(Role::AccessAdministrator)) {
            $queues[] = ['Staff access', 'Invite staff and manage workspace permissions.', route('admin.team.index'), null];
        }

        return view('admin.operations', compact('queues'));
    }
}
