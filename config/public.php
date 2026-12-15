<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Require shared password for the public view
    |--------------------------------------------------------------------------
    |
    | When true, visitors must enter PUBLIC_VIEW_PASSWORD before seeing the
    | public standings/leaderboards. Set to false to make the public view open.
    |
    */

    'require_password' => (bool) env('PUBLIC_VIEW_REQUIRE_PASSWORD', true),

    /*
    |--------------------------------------------------------------------------
    | Shared public view password
    |--------------------------------------------------------------------------
    |
    | Single team-shared password for the public gate. Not a user account.
    |
    */

    'password' => env('PUBLIC_VIEW_PASSWORD', ''),

];
