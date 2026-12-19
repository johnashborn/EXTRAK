<?php

return [
    /*
     * Which proxies may say who the visitor is (X-Forwarded-* headers). In development any may ('*'), so a sharing
     * tunnel such as ngrok works. In production none may unless listed here: otherwise anyone could pretend to be at
     * another address and get around the sign-in limit. Example: TRUSTED_PROXIES=10.0.0.5,10.0.0.6
     */
    'proxies' => env('TRUSTED_PROXIES', env('APP_ENV', 'production') === 'production' ? null : '*'),
];
