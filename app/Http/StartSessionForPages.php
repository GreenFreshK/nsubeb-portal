<?php

namespace App\Http;

use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession;

/**
 * Laravel remembers the last GET request as the "previous page", and a refused form (validation error) redirects
 * there. The browser fetches /brand.css and branding images after every page, so they became the previous page and
 * refused forms showed raw CSS. Those asset requests are not pages and are not remembered.
 */
class StartSessionForPages extends StartSession
{
    protected function storeCurrentUrl(Request $request, $session)
    {
        if ($request->is('brand.css', 'brand/asset/*')) {
            return;
        }
        parent::storeCurrentUrl($request, $session);
    }
}
