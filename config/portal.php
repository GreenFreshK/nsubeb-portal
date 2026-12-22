<?php

// Addresses the portal answers to. Any other Host header is refused (protection against a forged host in links and
// password emails). Local: 127.0.0.1 and localhost. Online: the domain, for example nsubeb.org,www.nsubeb.org.
return [
    'hosts' => array_values(array_filter(array_map('trim', explode(',', (string) env('APP_HOSTS', '127.0.0.1,localhost'))))),
];
