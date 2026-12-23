<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureClientPackagePayloadSize
{
    private const MAX_BYTES = 10_485_760;

    public function handle(Request $request, Closure $next): Response
    {
        $contentLength = (int) $request->header('Content-Length', 0);
        abort_if($contentLength > self::MAX_BYTES || strlen($request->getContent()) > self::MAX_BYTES, 413, 'The exam package exceeds the 10 MB limit.');

        return $next($request);
    }
}
