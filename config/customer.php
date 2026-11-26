<?php

return [
    // Matches the delivery fee and schedule offered by the existing checkout.
    'delivery_fee' => 50,
    'payment_reference_minutes' => 15,
    'address_lookup_url' => env('PHOTON_ADDRESS_URL', 'https://photon.komoot.io/api/'),
];
