@props(['account', 'label', 'layout' => null, 'loginUrl' => null])
<div class="workspace-account-row {{ ($layout ?? null) === 'storefront' ? 'workspace-account-row--storefront' : '' }}">
    @unless($loginUrl)
        <div class="workspace-account-name"><strong>{{ $account?->name ?? $label }}</strong><small>{{ $label }}</small></div>
    @endunless
    @if($account?->single_session_exempt)
        @php($workspaceRoles = ['superadmin' => 'Super Admin', 'admin' => 'Admin', 'staff' => 'Staff', 'customer' => 'Customer'])
        <form action="{{ route('account.workspace.switch') }}" method="POST" class="workspace-account-switch" aria-label="Switch workspace">
            @csrf
            <label class="sr-only" for="workspace-role">Switch workspace</label>
            <select id="workspace-role" name="role" aria-label="Switch workspace">
                @foreach($workspaceRoles as $workspaceKey => $workspaceLabel)
                    <option value="{{ $workspaceKey }}" @selected($label === $workspaceLabel)>{{ $workspaceLabel }}</option>
                @endforeach
            </select>
        </form>
    @endif
    <div class="workspace-account-actions">
        <button type="button" class="workspace-icon-button" data-theme-toggle aria-label="Switch to dark mode" title="Switch color theme" aria-pressed="false">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M20.5 13A8.5 8.5 0 0 1 11 3.5 8.5 8.5 0 1 0 20.5 13Z"/></svg>
        </button>
        @if($loginUrl)
            <a class="storefront-login" href="{{ $loginUrl }}">Log in</a>
        @else
            {{ $afterThemeToggle ?? '' }}
            <form action="{{ route('logout') }}" method="POST" data-confirm-logout>@csrf
                <button type="submit" class="workspace-icon-button workspace-logout-icon" aria-label="Logout" title="Logout" aria-haspopup="dialog">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M10 4H4v16h6M14 7l5 5-5 5M8 12h11"/></svg>
                </button>
            </form>
        @endif
    </div>
</div>
@unless($loginUrl)
    @include('partials.logout-confirmation')
@endunless
