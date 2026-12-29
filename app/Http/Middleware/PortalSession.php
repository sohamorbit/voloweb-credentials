<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession;

final class PortalSession extends StartSession
{
    // ignore asset URLs for form redirects
    protected function storeCurrentUrl(Request $request, $session)
    {
        if ($request->is('brand/*', 'sign/pad.js', 'admin/workspace-ui.js', 'admin/communication/editor.js')
            || in_array($request->header('Sec-Fetch-Dest'), ['image', 'script', 'font', 'style', 'video'], true)) {
            return;
        }

        parent::storeCurrentUrl($request, $session);
    }
}
