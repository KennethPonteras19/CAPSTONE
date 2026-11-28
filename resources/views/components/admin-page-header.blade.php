@props(['title', 'subtitle'])

@php($now = now('Asia/Manila'))
<header class="admin-page-header">
    <div>
        <h1>{{ $title }}</h1>
        <p>{{ $subtitle }}</p>
    </div>
    <div class="admin-page-controls">
        {{ $slot }}
        <div class="admin-page-meta">
            <time class="admin-page-clock" data-admin-clock datetime="{{ $now->toIso8601String() }}">{{ $now->format('M j, Y | g:i:s A') }}</time>
            <span class="admin-page-role">Admin</span>
        </div>
    </div>
</header>
