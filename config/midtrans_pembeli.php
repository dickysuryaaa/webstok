
<?php

return [
    'server_key' => env('MIDTRANS_PEMBELI_SERVER_KEY', env('MIDTRANS_SERVER_KEY')),
    'client_key' => env('MIDTRANS_PEMBELI_CLIENT_KEY', env('MIDTRANS_CLIENT_KEY')),
    'is_production' => (bool) env('MIDTRANS_PEMBELI_IS_PRODUCTION', env('MIDTRANS_IS_PRODUCTION', false)),
];
