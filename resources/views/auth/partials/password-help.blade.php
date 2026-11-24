<a class="password-help-link" href="{{ route('password.recovery.create', $role ? ['role' => $role] : []) }}">{{ $masterLogin ? 'Forgot account password?' : 'Forgot password?' }}</a>
