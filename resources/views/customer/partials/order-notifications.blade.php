<button type="button" class="workspace-icon-button customer-notification-button" data-open-order-notifications
        aria-label="Order notifications" title="Order notifications" aria-haspopup="dialog" aria-controls="customer-order-notifications">
    @include('customer.partials.icon', ['icon' => 'bell'])
    <span class="customer-notification-count" data-order-notification-count aria-hidden="true" hidden></span>
</button>

<dialog id="customer-order-notifications" class="service-info-dialog customer-notifications-dialog"
        aria-labelledby="customer-order-notifications-title" data-notifications-url="{{ route('customer.checkout.notifications') }}"
        data-notifications-read-url="{{ route('customer.checkout.notifications.read') }}"
        data-notifications-clear-url="{{ route('customer.checkout.notifications.clear') }}" data-csrf-token="{{ csrf_token() }}">
    <div class="service-dialog-header">
        <h2 id="customer-order-notifications-title">Order notifications</h2>
        <form method="dialog">
            <button type="button" class="dashboard-page" data-clear-order-notifications hidden>Clear all</button>
            <button type="submit" class="service-dialog-close" aria-label="Close order notifications" autofocus>&times;</button>
        </form>
    </div>
    <div class="service-dialog-content">
        <p class="customer-notifications-status" role="status" data-order-notification-status hidden></p>
        <ul class="customer-notification-list" data-order-notification-list></ul>
        <button type="button" class="dashboard-page" data-more-order-notifications hidden>Load older updates</button>
    </div>
</dialog>
