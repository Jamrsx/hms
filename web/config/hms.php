<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Hotel Name
    |--------------------------------------------------------------------------
    |
    | Shown until Front Office saves the hotel's own name under Setup.
    |
    */

    'hotel_name' => 'Hotel Management',

    /*
    |--------------------------------------------------------------------------
    | Front Office Account
    |--------------------------------------------------------------------------
    |
    | Details for the account FrontOfficeSeeder creates. Set both the email and
    | the password, or neither: local use then gets a random password, shown
    | once in the console. Clear a set password once the account exists.
    |
    */

    'front_office' => [
        'name' => env('HMS_FO_NAME'),
        'email' => env('HMS_FO_EMAIL'),
        'password' => env('HMS_FO_PASSWORD'),
    ],

];
