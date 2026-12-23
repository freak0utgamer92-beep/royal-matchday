<?php
/** Copy to club-ground-geo.php and enter your real application contact. No API key required. */
return array(
 'enabled'=>false,
 // Example: BlueprintFM-Grounds/1.0 (+https://testwebsoccer.football-to-glory.de/?page=support-tickets)
 'user_agent'=>'',
 // Optional: https://overpass.private.coffee/api/interpreter
 'overpass_endpoint'=>'https://overpass-api.de/api/interpreter',
 'manual_overpass'=>false,
 'overpass_policies'=>array('overpass-api.de'=>array('min_interval_seconds'=>30,'retry_429_seconds'=>120,'retry_503_seconds'=>60))
);
