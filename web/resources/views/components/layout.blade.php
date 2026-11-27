@php
    $portal = \App\Support\Portal::current(request());
    $portalHome = \App\Support\Portal::home($portal);
    $brandDescription = match ($portal) {
        'supplier' => 'Supplier Workspace',
        'admin' => 'Admin Operations',
        default => 'Buyers Club',
    };
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? 'Materials' }} · SBC</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body>
<a class="skip-link" href="#main">Skip to content</a>
<header class="site-header">
    <div class="header-inner">
        <a class="brand" href="{{ $portalHome }}"><span>SBC <span class="brand-description">{{ $brandDescription }}</span></span></a>
        <nav class="primary-nav" aria-label="Main navigation">
            @if($portal === 'buyer')
                <a href="{{ route('catalog') }}" @if(request()->routeIs('catalog','products.show','products.compare')) aria-current="page" @endif>Materials</a>
                @if(auth()->check() && auth()->user()->canEnterWorkspace('buyer'))<a href="{{ route('buyer.home') }}" @if(request()->routeIs('buyer.*') && !request()->routeIs('buyer.login','buyer.register','buyer.password.*','buyer.orders.*','buyer.pools.*','buyer.material-requests.*','buyer.disputes.*','buyer.projects.*','buyer.shipments.*','buyer.cart.*')) aria-current="page" @endif>{{ auth()->user()->buyer_onboarded_at ? 'My account' : 'Finish setup' }}</a>@endif
                @if(auth()->user()?->canEnterWorkspace('buyer') && auth()->user()->hasVerifiedEmail())
                    <a href="{{ route('buyer.cart.index') }}" @if(request()->routeIs('buyer.cart.*')) aria-current="page" @endif>Cart</a>
                    <a href="{{ route('buyer.projects.index') }}" @if(request()->routeIs('buyer.projects.*')) aria-current="page" @endif>Projects</a>
                    <a href="{{ route('buyer.material-requests.index') }}" @if(request()->routeIs('buyer.material-requests.*')) aria-current="page" @endif>Material requests</a>
                    @if(\App\Support\SimulatedCommerce::enabled())
                        <a href="{{ route('buyer.pools.index') }}" @if(request()->routeIs('buyer.pools.*')) aria-current="page" @endif>Demand pools</a>
                    @endif
                    <a href="{{ route('buyer.disputes.index') }}" @if(request()->routeIs('buyer.disputes.*')) aria-current="page" @endif>Disputes</a>
                    @php($orderUpdates = auth()->user()->unreadDirectOrderUpdates()->count())
                    <a href="{{ route('buyer.orders.index') }}" @if(request()->routeIs('buyer.orders.*','buyer.shipments.*','buyer.cart.*')) aria-current="page" @endif>My orders @if($orderUpdates)<span>({{ $orderUpdates }} new)</span>@endif</a>
                @endif
            @elseif(auth()->check() && auth()->user()->canEnterWorkspace($portal))
                <a href="{{ $portalHome }}">Workspace</a>
                @if(($portal === 'admin' && auth()->user()->hasRole(\App\Enums\Role::AccessAdministrator)) || ($portal === 'supplier' && !auth()->user()->team_owner_id && auth()->user()->supplier()->exists()))<a href="{{ route($portal.'.team.index') }}" @if(request()->routeIs($portal.'.team.*')) aria-current="page" @endif>{{ $portal === 'admin' ? 'Staff access' : 'Team settings' }}</a>@endif
                @if($portal === 'admin' && auth()->user()->hasVerifiedEmail())
                    <a href="{{ route('admin.operations') }}" @if(request()->routeIs('admin.operations')) aria-current="page" @endif>Operations inbox</a>
                @endif
                @if($portal === 'admin' && auth()->user()->hasVerifiedEmail())
                    @foreach(['support'=>['admin.disputes.index','Support cases'],'logistics'=>['admin.shipments.index','Shipments'],'procurement'=>['admin.material-requests.index','Material requests']] as $area=>$item)
                        @if(auth()->user()->canOperate($area))<a href="{{ route($item[0]) }}">{{ $item[1] }}</a>@endif
                    @endforeach
                    @if(\App\Support\SimulatedCommerce::enabled())
                        @if(auth()->user()->canOperate('procurement'))<a href="{{ route('admin.pools.index') }}">Demand pools</a>@endif
                        @if(auth()->user()->canOperate('finance'))<a href="{{ route('admin.settlements.index') }}">Test settlement</a>@endif
                        @if(auth()->user()->canOperate('finance_initiate'))<a href="{{ route('admin.test-payments.index') }}">Test payments</a>@endif
                    @endif
                @endif
            @endif
        </nav>
        <div class="header-account">
            @auth
                <span class="account-name">{{ auth()->user()->name }}</span>
                <form method="post" action="{{ route($portal.'.logout') }}">@csrf<button class="button button-secondary" type="submit">Sign out</button></form>
            @else
                <a class="button button-secondary" href="{{ route($portal.'.login') }}">Sign in <span aria-hidden="true">↗</span></a>
            @endauth
        </div>
    </div>
</header>
<main id="main" tabindex="-1">{{ $slot }}</main>
<footer class="site-footer"><div class="footer-inner"><div><strong>SBC</strong><span>Construction materials, brought together.</span></div><span>{{ match($portal) { 'supplier' => 'Supplier portal', 'admin' => 'Staff portal', default => 'Buyers Club' } }}</span></div></footer>
@livewireScripts
</body>
</html>
