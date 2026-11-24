
@extends('staff.layout')

@section('title', 'Customers')
@section('subtitle', 'Manage customer contact details and access customer orders.')

@push('styles')
<link rel="stylesheet" href="{{ asset('css/staff/customer-directory.css') }}?v={{ filemtime(public_path('css/staff/customer-directory.css')) }}">
@include('partials.password-toggle-assets')
@endpush

@section('content')

@if($selected)
    @moduleRoute('staff', 'customers')
        <x-back-link
            :fallback="route('customers', request()->except(['customer', 'history_page']))"
            :preserve-context="false"
            label="Back to Customers"
        />
    @endmoduleRoute
@endif

<form class="workspace-toolbar" method="GET">
    <input
        name="search"
        value="{{ request('search') }}"
        placeholder="Search name, phone, email, or address…"
        aria-label="Search customers"
        maxlength="255"
    >

    <select name="sort" aria-label="Sort">
        <option value="asc">A–Z</option>
        <option value="desc" @selected(request('sort') === 'desc')>Z–A</option>
    </select>

    <button type="submit">Search</button>

    @moduleRoute('staff', 'customers')
        <a href="{{ route('customers') }}">Clear</a>
    @endmoduleRoute
</form>

<div class="two-columns">

    {{-- CUSTOMER DIRECTORY --}}
    <section class="panel customer-directory">
        <h2>Customer Directory</h2>

        <div class="table-scroll">
            <table class="workspace-table" role="table" aria-label="Customer Directory">
                <thead>
                    <tr>
                        <th>Name</th>
                        <th>Phone</th>
                        <th>Actions</th>
                    </tr>
                </thead>

                <tbody role="rowgroup">
                    @forelse($customers as $customer)
                        <tr role="row">
                            <td role="cell" data-label="Name">
                                {{ $customer->name }}

                                @if(!$customer->is_active)
                                    <span class="badge">Inactive</span>
                                @endif
                            </td>

                            <td role="cell" data-label="Phone"><div>{{ $customer->phone ?? '—' }}</div>@if($customer->backup_phone)<div class="muted">Backup: {{ $customer->backup_phone }}</div>@endif</td>

                            <td role="cell" data-label="Actions">
                                <div class="customer-action-buttons">

                                    @moduleRoute('staff', 'orders')
                                        <a
                                            class="customer-action customer-view"
                                            href="{{ route('orders', ['customer' => $customer->id]) }}"
                                            aria-label="View orders for {{ $customer->name }}"
                                        >
                                            <i class="fa-solid fa-eye" aria-hidden="true"></i>
                                            View
                                        </a>
                                    @endmoduleRoute

                                    @moduleRoute('staff', 'customers')
                                        <a
                                            class="customer-action customer-edit"
                                            data-customer-action
                                            href="{{ route('customers', array_merge(request()->except(['customer', 'history_page']), ['customer' => $customer->id])) }}#customerForm"
                                            aria-label="Edit {{ $customer->name }}"
                                        >
                                            <i class="fa-solid fa-pen-to-square" aria-hidden="true"></i>
                                            Edit
                                        </a>
                                    @endmoduleRoute

                                </div>
                            </td>
                        </tr>

                    @empty
                        <tr>
                            <td colspan="3" class="empty-state">
                                No customers found.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @include('staff.partials.pagination', ['paginator' => $customers])
    </section>

    <div class="customer-forms">
        {{-- CUSTOMER FORM --}}
        <section class="panel" id="customerForm" tabindex="-1">
            <h2>{{ $selected ? 'Edit Customer Details' : 'Add Customer' }}</h2>

            <form
                method="POST"
                data-customer-contact-form
                action="{{ $selected ? route('staff.customers.update', $selected) : route('staff.customers.store') }}"
            >
                @csrf

                @if($selected)
                    @method('PUT')
                @endif

                <div class="form-grid">
                    <label class="full">
                        Name
                        <input
                            name="name"
                            value="{{ old('name', $selected?->name) }}"
                            required
                            minlength="2"
                            pattern="[\p{L}\p{M}][\p{L}\p{M}0-9\s.'’&\(\),\-]*"
                            maxlength="255"
                            autocomplete="name"
                        >
                        @error('name')<span class="field-error">{{ $message }}</span>@enderror
                    </label>

                    <label>
                        Primary contact number (required)
                        <input
                            name="phone"
                            type="tel"
                            required
                            minlength="7"
                            pattern="\+?[0-9\(\)\s.\-]{7,40}"
                            value="{{ old('phone', $selected?->phone) }}"
                            maxlength="40"
                            autocomplete="tel"
                        >
                        @error('phone')<span class="field-error">{{ $message }}</span>@enderror
                    </label>

                    <label>
                        Backup contact number (required)
                        <input type="tel" name="backup_phone" value="{{ old('backup_phone', $selected?->backup_phone) }}" required minlength="7" maxlength="40" pattern="\+?[0-9\(\)\s.\-]{7,40}" autocomplete="tel" aria-describedby="backupPhoneHelp">
                        <small id="backupPhoneHelp">Enter a different number in case the primary contact cannot be reached.</small>
                        @error('backup_phone')<span class="field-error">{{ $message }}</span>@enderror
                    </label>

                    <label>
                        Email
                        <input
                            type="email"
                            name="email"
                            value="{{ old('email', $selected?->email) }}"
                            maxlength="255"
                            autocomplete="email"
                        >
                    </label>

                    <label class="full">
                        Address
                        <textarea
                            name="address"
                            maxlength="2000"
                            autocomplete="street-address"
                        >{{ old('address', $selected?->address) }}</textarea>
                    </label>
                </div>

                <div class="form-actions">
                    <button type="submit">
                        {{ $selected ? 'Save Changes' : 'Save Customer' }}
                    </button>

                    @if($selected)
                        @moduleRoute('staff', 'customers')
                            <a href="{{ route('customers') }}">
                                Add another
                            </a>
                        @endmoduleRoute
                    @endif
                </div>
            </form>
        </section>

        @moduleRoute('staff', 'staff.customers.accounts.store')
            @include('staff.partials.customer-account-form')
        @endmoduleRoute
    </div>

</div>

@endsection
