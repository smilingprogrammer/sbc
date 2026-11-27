<?php

return [
    'proxies' => array_values(array_filter(
        array_map('trim', explode(',', (string) env('SBC_TRUSTED_PROXIES', ''))),
        fn (string $address) => $address !== '' && ! in_array($address, ['*', '**', 'REMOTE_ADDR'], true),
    )),
];
