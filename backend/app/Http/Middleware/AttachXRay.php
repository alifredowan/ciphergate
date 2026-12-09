<?php

namespace App\Http\Middleware;

use App\Services\XRay;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AttachXRay
{
    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);

        $steps = app(XRay::class)->steps();
        if (config('ciphergate.demo') && $steps && $response instanceof JsonResponse) {
            $response->setData((array) $response->getData(true) + ['xray' => $steps]);
        }

        return $response;
    }
}
