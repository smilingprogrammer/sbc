@props(['workspace'])
<nav class="workspace-nav" aria-label="{{ ucfirst($workspace) }} workspace navigation">
@if($workspace === 'admin')
@if(auth()->user()->hasRole(\App\Enums\Role::SupplierReviewer))
@foreach(['admin.products.index'=>'Product review','admin.suppliers.index'=>'Supplier directory','admin.suppliers.queue'=>'Applications','admin.invitations.index'=>'Invitations','admin.invitations.create'=>'Invite supplier'] as $route=>$label)<a href="{{ route($route) }}" @if(request()->routeIs($route) || ($route === 'admin.products.index' && request()->routeIs('admin.products.*')) || ($route === 'admin.suppliers.index' && request()->routeIs('admin.suppliers.show')) || ($route === 'admin.invitations.index' && request()->routeIs('admin.invitations.show'))) aria-current="page" @endif>{{ $label }}</a>@endforeach
@endif
@else
@if(auth()->user()->supplier()->exists())
    @if(\App\Support\SimulatedCommerce::enabled())
        <a href="{{ route('supplier.pools.index') }}" @if(request()->routeIs('supplier.pools.*')) aria-current="page" @endif>Pool orders</a>
    @endif
    <a href="{{ route('supplier.sourcing.index') }}" @if(request()->routeIs('supplier.sourcing.*')) aria-current="page" @endif>Sourcing opportunities</a>
    <a href="{{ route('supplier.disputes.index') }}" @if(request()->routeIs('supplier.disputes.*')) aria-current="page" @endif>Disputes</a>
    @if(\App\Support\SimulatedCommerce::enabled())
        <a href="{{ route('supplier.settlements.index') }}" @if(request()->routeIs('supplier.settlements.*')) aria-current="page" @endif>Test statements</a>
    @endif
    @php($orderUpdates = auth()->user()->unreadDirectOrderUpdates()->count())
    <a href="{{ route('supplier.orders.index') }}" @if(request()->routeIs('supplier.orders.*')) aria-current="page" @endif>Order requests @if($orderUpdates)<span>({{ $orderUpdates }} new)</span>@endif</a>
@endif
<a href="{{ route('supplier.products.index') }}" @if(request()->routeIs('supplier.products.*')) aria-current="page" @endif>My catalog</a>@if(!auth()->user()->team_owner_id)<a href="{{ route('supplier.application.status') }}" @if(request()->routeIs('supplier.application.status')) aria-current="page" @endif>Application status</a>
@endif
@if(!auth()->user()->team_owner_id && (!auth()->user()->supplier()->exists() || auth()->user()->supplier()->first()->isEditable()))<a href="{{ route('supplier.application.edit') }}" @if(request()->routeIs('supplier.application.edit')) aria-current="page" @endif>Edit application</a>@endif
@endif
</nav>
