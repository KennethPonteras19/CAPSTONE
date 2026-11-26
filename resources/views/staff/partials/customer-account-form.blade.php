@php($accountOld = fn (string $field) => is_string($value = old($field)) ? $value : '')

<section class="panel" id="customerAccountForm" tabindex="-1" aria-labelledby="customerAccountHeading">
    <h2 id="customerAccountHeading">Create Customer Account</h2>

    <form method="POST" action="{{ route('staff.customers.accounts.store') }}">
        @csrf

        <div class="form-grid">
            <label class="full">
                In-store receipt number
                <input name="receipt_number" value="{{ $accountOld('receipt_number') }}" maxlength="255" autocomplete="off" aria-describedby="accountReceiptHelp" required>
                <small id="accountReceiptHelp">Verify the customer’s paid in-store purchase before issuing their login.</small>
                @error('receipt_number', 'customerAccount')<span class="field-error">{{ $message }}</span>@enderror
            </label>

            <label class="full">
                Full name
                <input name="full_name" value="{{ $accountOld('full_name') }}" minlength="2" maxlength="255" autocomplete="name" required>
                @error('full_name', 'customerAccount')<span class="field-error">{{ $message }}</span>@enderror
            </label>

            <label>
                Username
                <input name="username" value="{{ $accountOld('username') }}" maxlength="255" autocomplete="off" autocapitalize="none" spellcheck="false" required>
                @error('username', 'customerAccount')<span class="field-error">{{ $message }}</span>@enderror
            </label>

            <label>
                Contact no. (required)
                <input name="contact_number" type="tel" value="{{ $accountOld('contact_number') }}" maxlength="40" autocomplete="tel" placeholder="0917 123 4567" aria-describedby="accountContactHelp" required>
                <small id="accountContactHelp">Use the customer’s mobile number for SMS password recovery.</small>
                @error('contact_number', 'customerAccount')<span class="field-error">{{ $message }}</span>@enderror
            </label>

            <label class="full">
                Password
                <input name="password" type="password" minlength="8" maxlength="72" autocomplete="new-password" aria-describedby="accountPasswordHelp" required>
                <small id="accountPasswordHelp">Use at least 8 characters.</small>
                @error('password', 'customerAccount')<span class="field-error">{{ $message }}</span>@enderror
            </label>
        </div>

        <div class="form-actions">
            <button type="submit">Create Customer Account</button>
        </div>
    </form>
</section>
