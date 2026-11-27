@props(['title','workspace','description'=>''])
<x-layout :title="$title">
<div class="page workflow-page">
    <x-workspace-nav :workspace="$workspace" />
    <header class="workflow-heading"><p class="eyebrow">{{ match (true) {
        $workspace === 'admin' => 'Supplier operations',
        request()->routeIs('supplier.products.*') => 'Supplier catalog',
        request()->routeIs('supplier.orders.*') => 'Supplier orders',
        request()->routeIs('supplier.sourcing.*') => 'Supplier sourcing',
        default => 'Business onboarding',
    } }}</p><h1>{{ $title }}</h1>@if($description)<p>{{ $description }}</p>@endif</header>
    @if(session('status'))<p class="form-status" role="status">{{ session('status') }}</p>@endif
    <x-validation-summary />
    {{ $slot }}
</div>
</x-layout>
