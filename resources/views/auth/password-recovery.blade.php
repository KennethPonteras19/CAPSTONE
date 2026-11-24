@php
    $verify = $verify ?? false;
    $heading = $verify ? 'Enter your reset code' : 'Reset your password';
    $enabled = filled(config('services.textbee.api_key'));
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $heading }} - TMTA POS</title>
    @include('partials.password-toggle-assets')
    <link rel="stylesheet" href="{{ asset('css/login-animation.css') }}?v={{ filemtime(public_path('css/login-animation.css')) }}">
</head>
<body class="tmta-login">
    <main @class(['login-card', 'recovery-card', 'recovery-unavailable' => !$enabled]) aria-labelledby="recovery-heading">
        <section class="login-form-panel">
            <h1 id="recovery-heading">{{ $heading }}</h1>
            <div class="heading-accent" aria-hidden="true"></div>

            @unless($enabled)
                <p class="error recovery-copy" role="status">SMS delivery is temporarily unavailable. Please try again later.</p>
            @endunless

            @if($verify)
                <p class="recovery-copy">If the account details match, you’ll receive a six-digit code by SMS. Enter it within five minutes and choose a new password.</p>
                <form action="{{ route('password.recovery.update') }}" method="POST" class="login-form">
                    @csrf
                    <div class="input-group">
                        <label for="otp">SMS verification code</label>
                        <div class="input-box">
                            <input id="otp" name="otp" type="text" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" required>
                        </div>
                    </div>
                    <div class="input-group">
                        <label for="password">New password</label>
                        <div class="input-box">
                            <input id="password" name="password" type="password" autocomplete="new-password" minlength="8" maxlength="72" required>
                        </div>
                    </div>
                    <div class="input-group">
                        <label for="password_confirmation">Confirm new password</label>
                        <div class="input-box">
                            <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" minlength="8" maxlength="72" required>
                        </div>
                    </div>
                    @if($errors->any())<div class="error" role="alert">{{ $errors->first() }}</div>@endif
                    <button type="submit" class="login-btn" @disabled(!$enabled)>Reset password</button>
                </form>
                <a class="master-link" href="{{ route('password.recovery.create', ['role' => $role]) }}">Request a new code</a>
            @else
                <p class="recovery-copy">Enter your username and recovery mobile number to receive a six-digit code by SMS.</p>
                <form action="{{ route('password.recovery.send') }}" method="POST" class="login-form">
                    @csrf
                    <div class="input-group">
                        <label for="role">Account type</label>
                        <select id="role" name="role" required>
                            <option value="">Select account type</option>
                            @foreach($roles as $key => $label)
                                <option value="{{ $key }}" @selected(old('role', $role) === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="input-group">
                        <label for="username">Username</label>
                        <div class="input-box">
                            <input id="username" name="username" type="text" value="{{ is_string(old('username')) ? old('username') : '' }}" autocomplete="username" autocapitalize="none" spellcheck="false" maxlength="255" required>
                        </div>
                    </div>
                    <div class="input-group">
                        <label for="recovery_phone">Recovery mobile number</label>
                        <div class="input-box">
                            <input id="recovery_phone" name="recovery_phone" type="tel" value="{{ is_string(old('recovery_phone')) ? old('recovery_phone') : '' }}" autocomplete="tel" placeholder="09XX XXX XXXX" maxlength="40" required>
                        </div>
                    </div>
                    @if($enabled)
                        @include('auth.partials.login-captcha', ['captchaAction' => 'send the code'])
                    @endif
                    @if($errors->any())<div class="error" role="alert">{{ $errors->first() }}</div>@endif
                    <button type="submit" class="login-btn" @disabled(!$enabled)>Send SMS code</button>
                </form>
            @endif

            <a class="master-link" href="{{ route($role ? 'login.'.$role : 'login') }}">Back to sign in</a>
        </section>
    </main>
</body>
</html>
