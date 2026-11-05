@props(['account', 'label'])
<div class="workspace-account-row">
    <div class="workspace-account-name"><strong>{{ $account?->name ?? $label }}</strong><small>{{ $label }}</small></div>
    <div class="workspace-account-actions">
        <button type="button" class="workspace-icon-button" data-theme-toggle aria-label="Switch to dark mode" title="Switch color theme" aria-pressed="false">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M20.5 13A8.5 8.5 0 0 1 11 3.5 8.5 8.5 0 1 0 20.5 13Z"/></svg>
        </button>
        <form action="{{ route('logout') }}" method="POST">@csrf
            <button type="submit" class="workspace-icon-button workspace-logout-icon" aria-label="Logout" title="Logout">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M10 4H4v16h6M14 7l5 5-5 5M8 12h11"/></svg>
            </button>
        </form>
    </div>
</div>
