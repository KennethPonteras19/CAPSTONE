@if(!$masterLogin && (!$role || $role === 'customer'))
    <a class="password-help-link" href="{{ route('password.recovery.create') }}">Forgot password?</a>
@endif
