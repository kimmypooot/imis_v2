<?php

return [

    // Shared secret URRS sends as a bearer token to read the staff who hold a
    // URRS role and to change them (its Collecting Officers page). Empty = off.
    'api_token' => env('URRS_API_TOKEN'),

    // Short name of URRS's entry in the application directory.
    'application' => env('URRS_APPLICATION', 'URRS'),

    // The URRS role that may manage who else holds a role.
    'admin_role' => 'administrator',

];
