<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Login panel admin (/dapur-belakang)
    |--------------------------------------------------------------------------
    |
    | Sementara memakai HTTP Basic Auth sampai login admin sungguhan dibuat.
    | Kalau ADMIN_PASSWORD kosong, panel bebas diakses di lokal tetapi
    | ditutup (403) di production.
    |
    */

    'username' => env('ADMIN_USERNAME', 'admin'),

    'password' => env('ADMIN_PASSWORD'),

];
