<?php

// Bunny Stream. Values live only in .env. With any of the first four empty, the portal says "Video storage not configured".
return [
    'library' => env('BUNNY_STREAM_LIBRARY_ID', ''),
    'key' => env('BUNNY_STREAM_API_KEY', ''),
    'host' => env('BUNNY_STREAM_CDN_HOSTNAME', ''),
    'token' => env('BUNNY_STREAM_TOKEN_KEY', ''),
    'webhook' => env('BUNNY_STREAM_WEBHOOK_KEY', ''),
];
