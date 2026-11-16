<?php

return [
    // Temporary account-free storefront access for evaluations. Keep disabled
    // after evaluation so customer routes require a real customer account.
    'evaluation_mode' => (bool) env('CUSTOMER_EVALUATION_MODE', false),

    // Matches the delivery fee and schedule offered by the existing checkout.
    'delivery_fee' => 50,
];
