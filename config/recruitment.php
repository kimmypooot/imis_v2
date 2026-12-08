<?php

return [

    // Shared secret the Recruitment Portal sends as a bearer token to read
    // the vacant plantilla items and report its selections. Empty = off.
    'api_token' => env('RECRUITMENT_API_TOKEN'),

    // Short name of the Online Recruitment System's entry in the application directory.
    'application' => env('RECRUITMENT_APPLICATION', 'ORS'),

    // Short name of the committee that is the HRMPSB; its members' positions are their board roles there.
    'committee' => env('RECRUITMENT_COMMITTEE', 'HRMPSB'),

];
