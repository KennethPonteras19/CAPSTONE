@php
    $sidebarRole = $sidebarRole ?? 'admin';
    $sidebarLabel = match ($sidebarRole) {
        'staff' => 'Staff',
        'superadmin' => 'Super Admin',
        default => 'Admin',
    };
    $sidebarLanding = $sidebarRole === 'superadmin'
        ? 'dashboard.superadmin'
        : \App\Support\ModuleAccess::landingRoute($sidebarRole);
@endphp
<aside class="admin-sidebar" aria-label="{{ $sidebarLabel }} navigation">
    <x-sidebar-toggle />
    <div class="admin-sidebar-brand">
        <a href="{{ route($sidebarLanding) }}">
            <img src="{{ $storeSetting?->logo ? asset('storage/'.$storeSetting->logo) : asset('images/logo.png') }}"
                 class="admin-sidebar-logo" alt="Store Logo">
            <h2 class="admin-sidebar-name">{{ $storeSetting?->brand_name ?? 'TMTA POS' }}</h2>
        </a>
    </div>

    <ul class="admin-sidebar-menu">
        @if($sidebarRole === 'superadmin')
            @include('superadmin.partials.module-links')
        @else
            @include('partials.workspace.module-links', ['moduleRole' => $sidebarRole])
        @endif
    </ul>

    <div class="admin-sidebar-logout">
        <x-workspace-account :account="Auth::guard($sidebarRole)->user()" :label="$sidebarLabel" />
    </div>
</aside>
