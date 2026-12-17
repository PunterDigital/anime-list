<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Google tag (Analytics)
    |--------------------------------------------------------------------------
    |
    | The ID is public: it is shipped in the page markup. Empty, the Google tag
    | is not loaded at all (the E2E suite does this so test runs never record
    | visits).
    |
    | Google Ads is out while it isn't used (card 6403). Uncomment the line to
    | bring it back: the page and the CSP follow this value. It is commented out
    | rather than emptied so a GOOGLE_ADS_ID on the server can't turn it on.
    |
    */

    'ga_id' => env('GOOGLE_ANALYTICS_ID', 'G-4K6RNYTM27'),

    // 'ads_id' => env('GOOGLE_ADS_ID', 'AW-18128258525'),

    /*
    |--------------------------------------------------------------------------
    | Consent Mode default (card 5529)
    |--------------------------------------------------------------------------
    |
    | Visitors in these regions (EEA, UK, Switzerland: ISO 3166-1 codes) start
    | with Google's ad and analytics storage denied, so the tag sets no
    | cookies before they answer the consent message. Google's Privacy &
    | messaging CMP (loaded by AdSense) then sends the visitor's choice as a
    | consent update. wait_for_update gives it that long, in ms, first.
    |
    */

    'consent_denied_regions' => [
        'AT', 'BE', 'BG', 'CH', 'CY', 'CZ', 'DE', 'DK', 'EE', 'ES', 'FI', 'FR', 'GB', 'GR',
        'HR', 'HU', 'IE', 'IS', 'IT', 'LI', 'LT', 'LU', 'LV', 'MT', 'NL', 'NO', 'PL', 'PT',
        'RO', 'SE', 'SI', 'SK',
    ],

    'consent_wait_for_update' => 500,
];
