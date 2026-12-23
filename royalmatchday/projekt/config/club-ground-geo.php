<?php
return array(
    'enabled' => true,

    'user_agent' => 'BlueprintFM-Grounds/1.0 (+https://testwebsoccer.football-to-glory.de/?page=support-tickets)',

    'overpass_endpoints' => array(
        'https://ovp.dresel.systems/api/interpreter',
        'https://overpass-api.de/api/interpreter',
        'https://overpass.private.coffee/api/interpreter',
        'https://overpass.osm.ch/api/interpreter', // Regional coverage: empty results are verified once elsewhere.
    ),
    // Optional: Google Maps Geocoding API key (server-side only). No key = disabled.
    'google_geocoding_api_key' => '',
    'timeout_seconds' => 25
);