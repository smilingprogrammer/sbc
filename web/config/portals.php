<?php

return [
    // Hostnames only, without scheme, port, or path. Blank keeps local path-based entry points.
    'buyer' => ['domain' => env('BUYER_DOMAIN') ?: null],
    'supplier' => ['domain' => env('SUPPLIER_DOMAIN') ?: null],
    'admin' => ['domain' => env('ADMIN_DOMAIN') ?: null],
];
