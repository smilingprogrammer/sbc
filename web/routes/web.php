<?php

use App\Enums\Role;
use App\Http\Controllers\AdminInvitationController;
use App\Http\Controllers\AdminOperationsController;
use App\Http\Controllers\AdminSupplierController;
use App\Http\Controllers\BuyerOnboardingController;
use App\Http\Controllers\BuyerProjectController;
use App\Http\Controllers\CartController;
use App\Http\Controllers\DemandPoolController;
use App\Http\Controllers\DirectOrderController;
use App\Http\Controllers\GuidedSearchController;
use App\Http\Controllers\MaterialRequestController;
use App\Http\Controllers\OrderDisputeController;
use App\Http\Controllers\PasswordResetController;
use App\Http\Controllers\ProductComparisonController;
use App\Http\Controllers\ProductListingController;
use App\Http\Controllers\RegistrationController;
use App\Http\Controllers\SessionController;
use App\Http\Controllers\ShipmentController;
use App\Http\Controllers\SourcingController;
use App\Http\Controllers\SourcingConversionController;
use App\Http\Controllers\SupplierApplicationController;
use App\Http\Controllers\SupplierInvitationController;
use App\Http\Controllers\TestOrderPaymentController;
use App\Http\Controllers\TestSettlementController;
use App\Http\Controllers\VerificationController;
use App\Http\Controllers\WorkspaceAccessController;
use App\Http\Middleware\EnsurePortalDomain;
use App\Http\Middleware\EnsureWorkspaceAccess;
use App\Http\Middleware\RequireVerifiedContact;
use App\Livewire\Catalog;
use App\Models\Product;
use App\Support\AccountDestination;
use Illuminate\Support\Facades\Route;

$buyerRoutes = function () {
    Route::get('/guided-search', [GuidedSearchController::class, 'show'])->middleware(EnsurePortalDomain::class.':buyer')->name('search.guided');
    Route::post('/guided-search', [GuidedSearchController::class, 'search'])->middleware([EnsurePortalDomain::class.':buyer', 'throttle:10,1'])->name('search.guided.submit');
    Route::get('/compare-materials', ProductComparisonController::class)->middleware(EnsurePortalDomain::class.':buyer')->name('products.compare');
    Route::get('/material-images/{image}', [ProductListingController::class, 'publicImage'])->middleware(EnsurePortalDomain::class.':buyer')->name('products.image');
    Route::get('/', Catalog::class)->middleware(EnsurePortalDomain::class.':buyer')->name('catalog');
    Route::get('/materials/{slug}', function (string $slug) {
        $product = Product::visibleToBuyers()->with(['supplier', 'images'])->where('slug', $slug)->firstOrFail();

        return view('product', compact('product'));
    })->middleware(EnsurePortalDomain::class.':buyer')->name('products.show');
};
$buyerDomain = config('portals.buyer.domain');
Route::group($buyerDomain ? ['domain' => $buyerDomain] : [], $buyerRoutes);

foreach (['buyer', 'supplier', 'admin'] as $workspace) {
    $domain = config("portals.$workspace.domain");
    $attributes = ['prefix' => $workspace, 'as' => $workspace.'.', 'middleware' => [EnsurePortalDomain::class.':'.$workspace]];
    if ($domain) {
        $attributes['domain'] = $domain;
    }
    Route::group($attributes, function () use ($workspace) {
        Route::get('/sign-in', [SessionController::class, 'create'])->defaults('workspace', $workspace)->name('login');
        Route::post('/sign-in', [SessionController::class, 'store'])->defaults('workspace', $workspace)->middleware('throttle:10,1,'.$workspace.':login.store:')->name('login.store');
        Route::get('/forgot-password', [PasswordResetController::class, 'request'])->defaults('workspace', $workspace)->name('password.request');
        Route::post('/forgot-password', [PasswordResetController::class, 'send'])->defaults('workspace', $workspace)->middleware('throttle:5,1,'.$workspace.':password.email:')->name('password.email');
        Route::get('/reset-link-sent', [PasswordResetController::class, 'sent'])->defaults('workspace', $workspace)->name('password.sent');
        Route::get('/reset-password/{token}', [PasswordResetController::class, 'edit'])->defaults('workspace', $workspace)->name('password.reset');
        Route::post('/reset-password', [PasswordResetController::class, 'update'])->defaults('workspace', $workspace)->middleware('throttle:10,1,'.$workspace.':password.update:')->name('password.update');
        if ($workspace !== 'admin') {
            Route::get('/register', [RegistrationController::class, 'create'])->defaults('workspace', $workspace)->name('register');
            Route::post('/register', [RegistrationController::class, 'store'])->defaults('workspace', $workspace)->middleware('throttle:5,1,'.$workspace.':register.store:')->name('register.store');
        }
        if ($workspace === 'supplier') {
            Route::get('/invitations/{token}', [SupplierInvitationController::class, 'show'])->where('token', '[A-Za-z0-9]{64}')->name('invitation.show');
            Route::post('/invitations/{token}', [SupplierInvitationController::class, 'accept'])->where('token', '[A-Za-z0-9]{64}')->middleware('throttle:5,1,'.$workspace.':invitation.accept:')->name('invitation.accept');
        }
        if ($workspace !== 'buyer') {
            Route::get('/team-invitations/{token}', [WorkspaceAccessController::class, 'show'])->where('token', '[A-Za-z0-9]{64}')->name('team.accept');
            Route::post('/team-invitations/{token}', [WorkspaceAccessController::class, 'accept'])->where('token', '[A-Za-z0-9]{64}')->middleware('throttle:5,1')->name('team.accept.store');
        }
        Route::post('/sign-out', [SessionController::class, 'destroy'])->defaults('workspace', $workspace)->middleware('auth')->name('logout');
        Route::middleware(['auth', 'auth.session', EnsureWorkspaceAccess::class.':'.$workspace])->group(function () use ($workspace) {
            Route::get('/verify-email', [VerificationController::class, 'show'])->defaults('workspace', $workspace)->name('verification.notice');
            Route::post('/verify-email', [VerificationController::class, 'verify'])->defaults('workspace', $workspace)->middleware('throttle:10,1,'.$workspace.':verification.verify:')->name('verification.verify');
            Route::post('/verification-code', [VerificationController::class, 'resend'])->defaults('workspace', $workspace)->middleware('throttle:5,1,'.$workspace.':verification.send:')->name('verification.send');
            Route::middleware(RequireVerifiedContact::class)->group(function () use ($workspace) {
                Route::get('/', function () use ($workspace) {
                    if ($workspace === 'buyer' && ! request()->user()->buyer_onboarded_at) {
                        return redirect(AccountDestination::for(request()->user(), $workspace));
                    }

                    if ($workspace === 'supplier') {
                        $supplier = request()->user()->supplier()->first();

                        if ($supplier?->status === 'approved') {
                            return redirect()->route('supplier.products.index');
                        }

                        if (request()->user()->team_owner_id) {
                            return redirect()->route('supplier.products.index');
                        }

                        return redirect()->route(! $supplier || $supplier->isEditable() ? 'supplier.application.edit' : 'supplier.application.status');
                    }
                    if ($workspace === 'admin' && request()->user()->hasRole(Role::SupplierReviewer)) {
                        return redirect()->route('admin.suppliers.index');
                    }

                    if ($workspace === 'admin') {
                        return redirect()->route('admin.operations');
                    }

                    return view('workspaces.home', ['workspace' => $workspace]);
                })->name('home');
                if ($workspace !== 'buyer') {
                    Route::get('/team', [WorkspaceAccessController::class, 'index'])->name('team.index');
                    Route::post('/team/invitations', [WorkspaceAccessController::class, 'invite'])->middleware('throttle:10,1')->name('team.invite');
                    Route::post('/team/invitations/{invitation}/revoke', [WorkspaceAccessController::class, 'revoke'])->whereNumber('invitation')->name('team.revoke');
                    Route::post('/team/members/{member}', [WorkspaceAccessController::class, 'update'])->whereNumber('member')->name('team.update');
                }
                if ($workspace !== 'supplier') {
                    Route::get('/material-requests', [MaterialRequestController::class, 'index'])->name('material-requests.index');
                    Route::get('/material-requests/{materialRequest}', [MaterialRequestController::class, 'show'])->whereNumber('materialRequest')->name('material-requests.show');
                    Route::get('/material-requests/{materialRequest}/attachment', [MaterialRequestController::class, 'download'])->whereNumber('materialRequest')->name('material-requests.attachment');
                    Route::post('/material-requests/{materialRequest}/response', [MaterialRequestController::class, 'respond'])->whereNumber('materialRequest')->name('material-requests.respond');
                }
                if ($workspace === 'buyer') {
                    Route::get('/cart', [CartController::class, 'index'])->name('cart.index');
                    Route::post('/cart/items/{product}', [CartController::class, 'save'])->whereNumber('product')->name('cart.save');
                    Route::post('/cart/review', [CartController::class, 'review'])->name('cart.review');
                    Route::post('/cart/submit', [CartController::class, 'store'])->middleware('throttle:15,1')->name('cart.store');
                    Route::get('/projects', [BuyerProjectController::class, 'index'])->name('projects.index');
                    Route::post('/projects', [BuyerProjectController::class, 'store'])->name('projects.store');
                    Route::get('/projects/{project}', [BuyerProjectController::class, 'show'])->whereNumber('project')->name('projects.show');
                    Route::post('/projects/{project}/lines', [BuyerProjectController::class, 'addLine'])->whereNumber('project')->name('projects.lines.store');
                    Route::post('/projects/{project}/lines/{line}', [BuyerProjectController::class, 'revise'])->whereNumber(['project', 'line'])->name('projects.lines.revise');
                    Route::post('/projects/{project}/import', [BuyerProjectController::class, 'import'])->whereNumber('project')->middleware('throttle:10,1,'.$workspace.':projects.import:')->name('projects.import');
                    Route::get('/projects/{project}/export', [BuyerProjectController::class, 'export'])->whereNumber('project')->name('projects.export');
                    Route::post('/projects/{project}/lines/{line}/request', [BuyerProjectController::class, 'requestMaterial'])->whereNumber(['project', 'line'])->name('projects.lines.request');
                    Route::get('/material-requests/create', [MaterialRequestController::class, 'create'])->name('material-requests.create');
                    Route::post('/material-requests', [MaterialRequestController::class, 'store'])->middleware('throttle:10,1,'.$workspace.':material-requests.store:')->name('material-requests.store');
                }
                if ($workspace === 'admin') {
                    Route::post('/material-requests/{material}/convert', [SourcingConversionController::class, 'order'])->name('material-requests.convert');
                    Route::post('/material-requests/{material}/group', [SourcingConversionController::class, 'pool'])->name('material-requests.group');
                    Route::post('/material-requests/{material}/matches', [SourcingController::class, 'matchSupplier'])->name('material-requests.match');
                    Route::post('/material-requests/{material}/quotes/{quote}/award', [SourcingController::class, 'award'])->name('material-requests.award');
                } elseif ($workspace === 'buyer') {
                    Route::post('/material-requests/{material}/quotes/{quote}/accept', [SourcingController::class, 'accept'])->name('material-requests.accept');
                } else {
                    Route::get('/sourcing', [SourcingController::class, 'opportunities'])->name('sourcing.index');
                    Route::get('/sourcing/{match}', [SourcingController::class, 'opportunity'])->whereNumber('match')->name('sourcing.show');
                    Route::post('/sourcing/{match}/quotes', [SourcingController::class, 'quote'])->whereNumber('match')->name('sourcing.quote');
                    Route::post('/sourcing/quotes/{quote}/withdraw', [SourcingController::class, 'withdraw'])->whereNumber('quote')->name('sourcing.withdraw');
                }
                Route::get('/pools', [DemandPoolController::class, 'index'])->name('pools.index');
                Route::get('/pools/{pool}', [DemandPoolController::class, 'show'])->whereNumber('pool')->name('pools.show');
                if ($workspace === 'admin') {
                    Route::get('/pools/create', [DemandPoolController::class, 'create'])->name('pools.create');
                    Route::post('/pools', [DemandPoolController::class, 'store'])->name('pools.store');
                    Route::post('/pools/{pool}/contributions/{contribution}/fund', [DemandPoolController::class, 'funding'])->whereNumber(['pool', 'contribution'])->name('pools.fund');
                }
                if ($workspace === 'buyer') {
                    Route::post('/pools/{pool}/review', [DemandPoolController::class, 'review'])->whereNumber('pool')->name('pools.review');
                    Route::post('/pools/{pool}/contribute', [DemandPoolController::class, 'contribute'])->whereNumber('pool')->name('pools.contribute');
                    Route::post('/pools/{pool}/contributions/{contribution}/release', [DemandPoolController::class, 'funding'])->whereNumber(['pool', 'contribution'])->name('pools.release');
                } else {
                    Route::post('/pools/{pool}/transition', [DemandPoolController::class, 'transition'])->whereNumber('pool')->name('pools.transition');
                }
                Route::get('/disputes', [OrderDisputeController::class, 'index'])->name('disputes.index');
                Route::get('/disputes/{case}', [OrderDisputeController::class, 'show'])->whereNumber('case')->name('disputes.show');
                Route::post('/disputes/{case}', [OrderDisputeController::class, 'update'])->whereNumber('case')->name('disputes.update');
                if ($workspace === 'buyer') {
                    Route::post('/orders/{order}/disputes', [OrderDisputeController::class, 'store'])->whereUuid('order')->name('disputes.store');
                } else {
                    Route::get('/test-settlements', [TestSettlementController::class, 'index'])->name('settlements.index');
                    Route::get('/test-settlements/{order}', [TestSettlementController::class, 'show'])->whereUuid('order')->name('settlements.show');
                }
                if ($workspace === 'admin') {
                    Route::post('/test-settlements/{order}', [TestSettlementController::class, 'update'])->whereUuid('order')->name('settlements.update');
                }
                Route::get('/shipments/{order}', [ShipmentController::class, 'show'])->whereUuid('order')->name('shipments.show');
                Route::post('/shipments/{order}', [ShipmentController::class, 'update'])->whereUuid('order')->name('shipments.update');
                Route::get('/shipments/{order}/files/{event}', [ShipmentController::class, 'download'])->whereUuid('order')->whereNumber('event')->name('shipments.download');
                if ($workspace === 'admin') {
                    Route::get('/shipments', [ShipmentController::class, 'index'])->name('shipments.index');
                }
                if ($workspace !== 'admin') {
                    Route::get('/orders', [DirectOrderController::class, 'index'])->name('orders.index');
                    Route::get('/orders/{order}', [DirectOrderController::class, 'show'])->whereUuid('order')->name('orders.show');
                    Route::post('/orders/{order}/lifecycle', [DirectOrderController::class, 'lifecycle'])->whereUuid('order')->name('orders.lifecycle');
                }
                if ($workspace === 'buyer') {
                    Route::get('/order-request/{product}', [DirectOrderController::class, 'create'])->whereNumber('product')->name('orders.create');
                    Route::post('/order-request/{product}/edit', [DirectOrderController::class, 'editReview'])->whereNumber('product')->name('orders.edit');
                    Route::post('/order-request/{product}/review', [DirectOrderController::class, 'review'])->whereNumber('product')->name('orders.review');
                    Route::post('/order-request/{product}', [DirectOrderController::class, 'store'])->whereNumber('product')->middleware('throttle:15,1,'.$workspace.':orders.store:')->name('orders.store');
                }
                if ($workspace === 'supplier') {
                    Route::post('/orders/{order}/decision', [DirectOrderController::class, 'decide'])->whereUuid('order')->name('orders.decide');
                    Route::post('/products/{product}/images/{image}', [ProductListingController::class, 'updateImage'])->whereNumber('image')->name('products.images.update');
                    Route::post('/products/{product}/technical/{document}/remove', [ProductListingController::class, 'removeDocument'])->whereNumber('document')->name('products.documents.remove');
                    Route::get('/product-documents/{document}', [ProductListingController::class, 'downloadDocument'])->whereNumber('document')->name('products.documents.download');
                    Route::get('/products', [ProductListingController::class, 'index'])->name('products.index');
                    Route::get('/products/create', [ProductListingController::class, 'create'])->name('products.create');
                    Route::post('/products', [ProductListingController::class, 'store'])->name('products.store');
                    Route::get('/products/{product}', [ProductListingController::class, 'edit'])->name('products.edit');
                    Route::post('/products/{product}', [ProductListingController::class, 'store'])->name('products.update');
                    Route::post('/products/{product}/action', [ProductListingController::class, 'action'])->name('products.action');
                    Route::post('/products/{product}/images/{image}/remove', [ProductListingController::class, 'remove'])->whereNumber('image')->name('products.images.remove');
                    Route::get('/product-images/{image}', [ProductListingController::class, 'privateImage'])->name('products.image');
                    Route::get('/application', [SupplierApplicationController::class, 'edit'])->name('application.edit');
                    Route::post('/application', [SupplierApplicationController::class, 'store'])->name('application.store');
                    Route::get('/application/status', [SupplierApplicationController::class, 'status'])->name('application.status');
                    Route::get('/documents/{document}', [SupplierApplicationController::class, 'download'])->whereNumber('document')->name('documents.download');
                    Route::post('/documents/{document}/remove', [SupplierApplicationController::class, 'remove'])->whereNumber('document')->name('documents.remove');
                    Route::post('/application/updates/read', [SupplierApplicationController::class, 'readNotifications'])->name('notifications.read');
                }
                if ($workspace === 'admin') {
                    Route::get('/operations', AdminOperationsController::class)->name('operations');
                    Route::get('/test-payments', [TestOrderPaymentController::class, 'index'])->name('test-payments.index');
                    Route::post('/test-payments/{order}', [TestOrderPaymentController::class, 'store'])->whereUuid('order')->name('test-payments.store');
                    Route::get('/product-documents/{document}', [ProductListingController::class, 'downloadDocument'])->whereNumber('document')->name('products.documents.download');
                    Route::get('/products', [ProductListingController::class, 'index'])->name('products.index');
                    Route::get('/products/{product}', [ProductListingController::class, 'review'])->name('products.show');
                    Route::post('/products/{product}/decision', [ProductListingController::class, 'preview'])->name('products.preview');
                    Route::get('/products/{product}/confirmation', [ProductListingController::class, 'confirmation'])->name('products.confirmation');
                    Route::post('/products/{product}/confirmation', [ProductListingController::class, 'confirm'])->name('products.confirm');
                    Route::get('/product-images/{image}', [ProductListingController::class, 'privateImage'])->name('products.image');
                    Route::get('/suppliers', [AdminSupplierController::class, 'index'])->name('suppliers.index');
                    Route::get('/applications', [AdminSupplierController::class, 'index'])->name('suppliers.queue');
                    Route::get('/suppliers/{supplier}', [AdminSupplierController::class, 'show'])->name('suppliers.show');
                    Route::post('/suppliers/{supplier}/assign', [AdminSupplierController::class, 'assign'])->name('suppliers.assign');
                    Route::post('/suppliers/{supplier}/decision', [AdminSupplierController::class, 'preview'])->name('suppliers.preview');
                    Route::get('/suppliers/{supplier}/confirmation', [AdminSupplierController::class, 'confirmation'])->name('suppliers.confirmation');
                    Route::post('/suppliers/{supplier}/confirmation', [AdminSupplierController::class, 'confirm'])->name('suppliers.confirm');
                    Route::get('/documents/{document}', [SupplierApplicationController::class, 'download'])->whereNumber('document')->name('documents.download');
                    Route::get('/invitations', [AdminInvitationController::class, 'index'])->name('invitations.index');
                    Route::get('/invitations/create', [AdminInvitationController::class, 'create'])->name('invitations.create');
                    Route::post('/invitations', [AdminInvitationController::class, 'store'])->middleware('throttle:10,1,'.$workspace.':invitations.store:')->name('invitations.store');
                    Route::get('/invitations/{invitation}', [AdminInvitationController::class, 'show'])->name('invitations.show');
                    Route::post('/invitations/{invitation}/resend', [AdminInvitationController::class, 'resend'])->middleware('throttle:5,1,'.$workspace.':invitations.resend:')->name('invitations.resend');
                    Route::post('/invitations/{invitation}/revoke', [AdminInvitationController::class, 'revoke'])->name('invitations.revoke');
                }
                if ($workspace === 'buyer') {
                    Route::get('/onboarding/profile', [BuyerOnboardingController::class, 'profile'])->name('onboarding.profile');
                    Route::post('/onboarding/profile', [BuyerOnboardingController::class, 'saveProfile'])->name('onboarding.profile.store');
                    Route::get('/onboarding/location', [BuyerOnboardingController::class, 'location'])->name('onboarding.location');
                    Route::post('/onboarding/location', [BuyerOnboardingController::class, 'saveLocation'])->name('onboarding.location.store');
                    Route::get('/onboarding/welcome', [BuyerOnboardingController::class, 'welcome'])->name('onboarding.welcome');
                    Route::post('/onboarding/complete', [BuyerOnboardingController::class, 'complete'])->name('onboarding.complete');
                }
            });
        });
    });
}
