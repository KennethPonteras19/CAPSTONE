<?php

return [
    // Match the original upload, not the product name. A replacement upload
    // automatically uses its own photo; originals remain available to staff.
    'customer_cutouts' => [
        'products/XNdu4VJDlrNUwXPkqUlu7wgISJXmOtKHt1fC11Yg.png' => 'images/products/hollow-block-4-cutout.png',
        'products/yIt9PsYzQA1GHNxoJuD9ZQokljQFp0NiMJ1iriLB.png' => 'images/products/hollow-block-5-cutout.png',
        'products/8BOUsrTqsqV0eDDMYb317MPlynYPm5g5FwVcnqwX.png' => 'images/products/hollow-block-6-cutout.png',
        'products/SD3Ycs3te9t4T6J1CsmWb5ABEaumTwaIVWX9o6QU.png' => 'images/products/steel-bars-cutout.png',
        'products/GXt83y9lgNYDm89RECkJRn91ceRTA6MaSdZUS3CQ.png' => 'images/products/steel-bars-cutout.png',
    ],

    // Show a matching product-family photo for each brand using the original shared THHN photo.
    'customer_thhn_photos' => [
        'phelps dodge' => 'images/products/catalog-reference/thhn-phelps-dodge.jpg',
        'omega' => 'images/products/catalog-reference/thhn-omega.jpg',
        'boston' => 'images/products/catalog-reference/thhn-boston.jpg',
        'powerflex' => 'images/products/catalog-reference/thhn-powerflex.jpg',
    ],
];
