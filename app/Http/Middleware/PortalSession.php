<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession;

final class PortalSession extends StartSession
{
    // Laravel redirects failed forms to the last visited page. A logo or script
    // requested after that page must never replace it in the session history.
    protected function storeCurrentUrl(Request $request, $session)
    {
        if ($request->is('brand/*', 'sign/pad.js', 'admin/workspace-ui.js', 'admin/communication/editor.js')
            || in_array($request->header('Sec-Fetch-Dest'), ['image', 'script', 'font', 'style', 'video'], true)) {
            return;
        }

        parent::storeCurrentUrl($request, $session);
    }
}
