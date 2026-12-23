<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerifyCrmToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $expected = (string) config('services.crm.token');

        // Token tanımlı değilse API kapalıdır.
        if ($expected === '' || ! hash_equals($expected, (string) $request->bearerToken())) {
            return response()->json(['message' => 'Geçersiz API anahtarı.'], 401);
        }

        return $next($request);
    }
}
