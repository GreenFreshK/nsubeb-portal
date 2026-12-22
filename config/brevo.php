<?php

// Brevo sends the emails of the portal (brevo.com, SMTP & API, API keys). The key lives only in .env.
return ['key' => env('BREVO_API_KEY', ''), 'url' => 'https://api.brevo.com/v3/smtp/email'];
