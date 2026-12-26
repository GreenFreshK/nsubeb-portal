<?php

// Cloudinary, where pictures are kept (owner decision, 22 December 2026). Values live only in .env. With the cloud
// name, key or secret empty, pictures stay on this server's disk as before.
return [
    'cloud' => env('CLOUDINARY_CLOUD_NAME', ''),
    'key' => env('CLOUDINARY_API_KEY', ''),
    'secret' => env('CLOUDINARY_API_SECRET', ''),
    // A folder in the Cloudinary account, so test and live pictures never mix.
    'folder' => env('CLOUDINARY_FOLDER', 'nsubeb'),
    // Keep a copy on this server as well. On while the test account is in use, so the pictures can move to the
    // Board's own account later.
    'keep_local' => filter_var(env('CLOUDINARY_KEEP_LOCAL', false), FILTER_VALIDATE_BOOL),
];
