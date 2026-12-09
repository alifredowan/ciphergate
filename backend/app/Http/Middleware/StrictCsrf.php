<?php

namespace App\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;

/**
 * Laravel also trusts the browser's Sec-Fetch-Site header. We require the
 * secret CSRF token on every state-changing request, with no shortcut.
 */
class StrictCsrf extends PreventRequestForgery
{
    protected function hasValidOrigin($request)
    {
        return false;
    }
}
