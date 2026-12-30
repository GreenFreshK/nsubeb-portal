<?php

// The online demonstration (owner request, 30 December 2026). Only when DEMO_SITE=true in .env may
// nsubeb:demo-fill --real and nsubeb:demo-usage add made-up people and learning to the real schools of that server.
// Every person they make is tagged sample, so nsubeb:sample-purge removes them before real use.
return [
    'site' => (bool) env('DEMO_SITE', false),
];
